<?php

namespace App\Livewire;

use App\Actions\Star\ToggleStar;
use App\Livewire\Concerns\ReadsServerUsage;
use App\Livewire\Concerns\RemembersCanvasView;
use App\Models\PrivateKey;
use App\Models\Project;
use App\Models\Server;
use App\Models\Star;
use App\Models\TeamInvitation;
use App\Services\Access\AccessResolver;
use App\Services\ImageScan\TeamVulnerabilities;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Dashboard extends Component
{
    use ReadsServerUsage;
    use RemembersCanvasView;

    public Collection $projects;

    public Collection $servers;

    public Collection $privateKeys;

    /**
     * Resource count per project ID. Set in mount: Livewire loads $projects again without the withCount()
     * values after a request (a star toggle), so the counts would read 0.
     *
     * @var array<int, int>
     */
    #[Locked]
    public array $projectResourceCounts = [];

    /**
     * Members limited to some projects do not see team-level sections such as servers.
     */
    #[Locked]
    public bool $showsTeamSections = true;

    /**
     * UUIDs of the resources the user can see that need a security update now (update_now).
     *
     * @var list<string>
     */
    #[Locked]
    public array $securityUpdateNow = [];

    public function mount()
    {
        $this->showsTeamSections = app(AccessResolver::class)->coversWholeTeam(auth()->user(), currentTeam()->id);

        if ($this->showsTeamSections && $this->prefersCanvasView('dashboard')) {
            $this->redirectRoute('dashboard.canvas', navigate: true);

            return;
        }

        $this->securityUpdateNow = TeamVulnerabilities::updateNowResources(currentTeam()->id);
        $this->privateKeys = $this->showsTeamSections ? PrivateKey::ownedByCurrentTeamCached() : collect();
        $this->servers = $this->showsTeamSections ? Server::ownedByCurrentTeamCached() : collect();
        $this->projects = Project::ownedByCurrentTeam()
            ->with(['environments:id,uuid,name,project_id'])
            ->withCount([
                'applications',
                'services',
                'postgresqls',
                'redis',
                'keydbs',
                'dragonflies',
                'clickhouses',
                'mongodbs',
                'mysqls',
                'mariadbs',
                'sqlites',
            ])
            ->get();
        $this->projectResourceCounts = $this->projects->mapWithKeys(fn (Project $project) => [
            $project->id => $project->applications_count + $project->services_count + $project->postgresqls_count
                + $project->redis_count + $project->keydbs_count + $project->dragonflies_count
                + $project->clickhouses_count + $project->mongodbs_count + $project->mysqls_count
                + $project->mariadbs_count + $project->sqlites_count,
        ])->all();
    }

    public function render()
    {
        // Home shows the starred projects and servers (Favorites and Servers islands); the lists show all of them.
        // In name order; the tables sort in the browser (x-ui.table) and keep the user's sort.
        $user = auth()->user();
        $starredProjectIds = ToggleStar::starredIds($user, Project::class);
        $starredServerIds = ToggleStar::starredIds($user, Server::class);
        $dashboardProjects = $this->byName($this->projects)->filter(fn (Project $project) => in_array($project->id, $starredProjectIds, true))->values();
        $dashboardServers = $this->byName($this->servers)->filter(fn (Server $server) => in_array($server->id, $starredServerIds, true))->values();

        return view('livewire.dashboard', [
            'pendingInvitations' => $this->pendingInvitations(),
            'starredResources' => $this->starredResources(),
            'dashboardProjects' => $dashboardProjects,
            'dashboardServers' => $dashboardServers,
            // The card and row facts (with the status badge, serverBadge()), once per server.
            'serverFacts' => $dashboardServers->mapWithKeys(fn (Server $server) => [$server->id => $this->serverTableFacts($server)]),
        ]);
    }

    /**
     * Star toggle on the Favorites and Servers cards (unstar from home). The render drops the card.
     */
    public function toggleStar(string $uuid): bool
    {
        $resource = Project::ownedByCurrentTeam()->where('uuid', $uuid)->first()
            ?? ($this->showsTeamSections ? Server::ownedByCurrentTeam()->where('uuid', $uuid)->first() : null);
        abort_unless($resource, 404);

        return app(ToggleStar::class)->handle(auth()->user(), $resource);
    }

    public function unstar(int $starId): void
    {
        auth()->user()->stars()->whereKey($starId)->delete();
    }

    /**
     * Saves the order of the starred cards after a drag and drop. Stars of other teams keep their positions.
     *
     * @param  list<int>  $starIds
     */
    public function reorderStars(array $starIds): void
    {
        $stars = auth()->user()->stars()->whereKey($starIds)->get()->keyBy('id');

        foreach (array_values($starIds) as $position => $starId) {
            $stars->get((int) $starId)?->update(['position' => $position]);
        }
    }

    /**
     * Resources the user starred, in the current team, that the user can still see, in the order the user chose.
     * Starred projects and servers have their own islands (Favorites, Servers), so they are not in this list.
     *
     * @return Collection<int, array{star_id: int, resource: Model, name: string, context: string, href: string}>
     */
    private function starredResources(): Collection
    {
        $user = auth()->user();
        $teamId = currentTeam()->id;

        return $user->stars()
            ->whereIn('starrable_type', $types = array_values(array_diff(Star::STARRABLE_TYPES, [Server::class, Project::class])))
            ->with(['starrable' => fn (MorphTo $morphTo) => $morphTo->morphWith(
                collect($types)->mapWithKeys(fn (string $type) => [$type => ['environment.project']])->all()
            )])
            ->orderBy('position')
            ->orderBy('id')
            ->get()
            ->filter(function (Star $star) use ($user, $teamId): bool {
                $resource = $star->starrable;

                if (! $resource) {
                    return false;
                }

                return $resource->environment?->project?->team_id === $teamId && $user->can('view', $resource);
            })
            ->map(fn (Star $star) => [
                'star_id' => $star->id,
                'resource' => $star->starrable,
                'name' => $star->starrable->name,
                'context' => $star->starrable->environment->project->name.' / '.$star->starrable->environment->name,
                'href' => $star->starrable->link(),
            ])
            ->values();
    }

    private function byName(Collection $items): Collection
    {
        return $items->sortBy(fn ($item) => $item->name, SORT_NATURAL | SORT_FLAG_CASE)->values();
    }

    /**
     * "1 resource needs a security update now." / "3 resources need a security update now."
     */
    public static function securityCalloutTitle(int $count): string
    {
        return $count === 1
            ? '1 resource needs a security update now.'
            : "{$count} resources need a security update now.";
    }

    /**
     * Unexpired invitations for the user's email to teams the user has not joined yet.
     *
     * Uses hasExpired() instead of isValid() so rendering never deletes invitations or users.
     *
     * @return Collection<int, TeamInvitation>
     */
    private function pendingInvitations(): Collection
    {
        $user = auth()->user();

        if (! $user) {
            return collect();
        }

        return TeamInvitation::query()
            ->where('email', strtolower($user->email))
            ->whereHas('team')
            ->whereNotIn('team_id', $user->teams()->select('teams.id'))
            ->with('team:id,name')
            ->oldest()
            ->get()
            ->reject(fn (TeamInvitation $invitation) => $invitation->hasExpired())
            ->values();
    }
}
