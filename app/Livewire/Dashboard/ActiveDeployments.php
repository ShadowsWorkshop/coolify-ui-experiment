<?php

namespace App\Livewire\Dashboard;

use App\Enums\ApplicationDeploymentStatus;
use App\Models\ApplicationDeploymentQueue;
use App\Models\AuditEvent;
use App\Services\Access\AccessResolver;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Recent activity on the dashboard: the team's deployments and, for team admins, its audit log, newest first.
 * The lists are computed, not public properties: Livewire would restore them with SELECT * on every poll.
 */
class ActiveDeployments extends Component
{
    private const COLUMNS = [
        'id',
        'application_id',
        'application_name',
        'deployment_url',
        'deployment_uuid',
        'pull_request_id',
        'server_name',
        'server_id',
        'status',
        'scan_gate_result',
        'created_at',
        'finished_at',
    ];

    /** Entries in Recent activity. */
    private const ACTIVITY_SIZE = 8;

    private const ACTIVE_STATUSES = [
        ApplicationDeploymentStatus::IN_PROGRESS->value,
        ApplicationDeploymentStatus::QUEUED->value,
    ];

    /**
     * Not dehydrated, so it is loaded once per request and shared by both lists.
     *
     * @var Collection<int, string>|null
     */
    private ?Collection $teamApplicationIds = null;

    /**
     * Polling target. The lists are loaded again on every render.
     */
    public function refreshDeployments(): void {}

    #[Computed]
    public function activeDeployments(): Collection
    {
        return $this->deploymentsQuery()
            ->whereIn('application_id', $this->teamApplicationIds())
            ->whereIn('status', self::ACTIVE_STATUSES)
            ->orderBy('status')
            ->orderBy('id')
            ->limit(5)
            ->get(self::COLUMNS);
    }

    #[Computed]
    public function recentDeployments(): Collection
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return $this->deploymentsQuery()
                ->whereIn('application_id', $this->teamApplicationIds())
                ->whereNotIn('status', self::ACTIVE_STATUSES)
                ->orderByDesc('id')
                ->limit(5)
                ->get(self::COLUMNS);
        }

        // With "application_id IN (...) ORDER BY id DESC" PostgreSQL scans the primary key backwards and can
        // read most of the table for a team without recent deployments. Take the five newest of each
        // application from idx_deployment_queues_app_id instead; the five newest of the team are among them.
        $newestPerApplication = ApplicationDeploymentQueue::query()
            ->select(self::COLUMNS)
            ->whereColumn('application_id', 'team_applications.id')
            ->whereNotIn('status', self::ACTIVE_STATUSES)
            ->orderByDesc('id')
            ->limit(5);

        return $this->deploymentsQuery()
            ->fromRaw('unnest(?::varchar[]) as team_applications(id)', ['{'.$this->teamApplicationIds()->implode(',').'}'])
            ->joinLateral($newestPerApplication, 'application_deployment_queues')
            ->orderByDesc('application_deployment_queues.id')
            ->limit(5)
            ->get(array_map(fn (string $column) => "application_deployment_queues.{$column}", self::COLUMNS));
    }

    /**
     * Team admins with team-wide access see the audit log (team.audit-log), so its events are in their activity.
     */
    #[Computed]
    public function showsAuditLog(): bool
    {
        $user = auth()->user();
        $teamId = currentTeam()->id;

        return $user->isAdminOfTeam($teamId) && app(AccessResolver::class)->coversWholeTeam($user, $teamId);
    }

    /**
     * The newest audit events of the team. Kept for a minute, so the 3 second poll reads only the deployments.
     *
     * @return Collection<int, AuditEvent>
     */
    #[Computed(persist: true, seconds: 60)]
    public function auditEvents(): Collection
    {
        if (! $this->showsAuditLog) {
            return collect();
        }

        $teamId = currentTeam()->id;

        return AuditEvent::query()
            ->visibleToTeam($teamId, $teamId === 0 && isInstanceAdmin())
            ->latestFirst()
            ->limit(self::ACTIVITY_SIZE)
            ->get(['id', 'action', 'actor_name', 'description', 'created_at']);
    }

    /**
     * Deployments and audit events as simple rows, newest first: "<name> <text>", a link and a time.
     *
     * @return Collection<int, array{key: string, href: string, name: string, text: string, tone: string, at: ?CarbonInterface}>
     */
    #[Computed]
    public function activity(): Collection
    {
        $deployments = $this->activeDeployments->concat($this->recentDeployments)
            ->map(fn (ApplicationDeploymentQueue $deployment) => [
                'key' => 'deployment-'.$deployment->deployment_uuid,
                'href' => $deployment->deployment_url,
                'name' => $deployment->application_name,
                ...self::deploymentText($deployment),
                'at' => $deployment->finished_at ?? $deployment->created_at,
            ]);

        $events = $this->auditEvents->map(fn (AuditEvent $event) => [
            'key' => 'audit-'.$event->id,
            'href' => route('team.audit-log'),
            ...self::auditText($event),
            'tone' => 'neutral',
            'at' => $event->created_at,
        ]);

        return $deployments->concat($events)
            ->sortByDesc(fn (array $entry) => $entry['at']?->getTimestamp() ?? 0)
            ->take(self::ACTIVITY_SIZE)
            ->values();
    }

    /**
     * @return array{text: string, tone: 'success'|'warning'|'error'|'neutral'}
     */
    private static function deploymentText(ApplicationDeploymentQueue $deployment): array
    {
        if ($deployment->isImageScanBlocked()) {
            return ['text' => 'was blocked by the image scan', 'tone' => 'error'];
        }

        return match ((string) $deployment->status) {
            ApplicationDeploymentStatus::IN_PROGRESS->value => ['text' => 'is deploying', 'tone' => 'warning'],
            ApplicationDeploymentStatus::QUEUED->value => ['text' => 'is queued to deploy', 'tone' => 'warning'],
            ApplicationDeploymentStatus::FINISHED->value => ['text' => 'deployed', 'tone' => 'success'],
            ApplicationDeploymentStatus::FAILED->value => ['text' => 'failed to deploy', 'tone' => 'error'],
            ApplicationDeploymentStatus::CANCELLED_BY_USER->value => ['text' => 'deployment was cancelled', 'tone' => 'neutral'],
            default => ['text' => 'deployment is '.Str::lower(Str::headline((string) $deployment->status)), 'tone' => 'neutral'],
        };
    }

    /**
     * Coolify's default description is "<resource> <Action>": it reads as "<actor> <action> <resource>".
     *
     * @return array{name: string, text: string}
     */
    private static function auditText(AuditEvent $event): array
    {
        $description = (string) $event->description;

        if (blank($event->actor_name)) {
            return ['name' => $description, 'text' => ''];
        }

        $action = Str::lower((string) $event->action);
        $suffix = ' '.$action;

        return [
            'name' => $event->actor_name,
            'text' => $action !== '' && Str::endsWith(Str::lower($description), $suffix)
                ? $action.' '.Str::substr($description, 0, Str::length($description) - Str::length($suffix))
                : Str::lcfirst($description),
        ];
    }

    private function deploymentsQuery(): Builder
    {
        return ApplicationDeploymentQueue::query()->with([
            'application' => fn ($query) => $query->withoutGlobalScope('withRelations')->select(['id', 'environment_id']),
            'application.environment.project',
        ]);
    }

    /**
     * The Application access grant scope also limits the IDs to the applications the current actor can see.
     *
     * @return Collection<int, string>
     */
    private function teamApplicationIds(): Collection
    {
        return $this->teamApplicationIds ??= ApplicationDeploymentQueue::applicationIdsOwnedByTeam(currentTeam()->id);
    }

    public function render()
    {
        return view('livewire.dashboard.active-deployments');
    }
}
