<?php

namespace App\Livewire\Server;

use App\Jobs\DockerCleanupJob;
use App\Models\DockerCleanupExecution;
use App\Models\Server;
use App\Support\ServerHealth;
use Cron\CronExpression;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Validate;
use Livewire\Component;

class DockerCleanup extends Component
{
    use AuthorizesRequests;

    public Server $server;

    public array $parameters = [];

    #[Validate(['string', 'required'])]
    public string $dockerCleanupFrequency = '*/10 * * * *';

    #[Validate(['integer', 'min:1', 'max:99'])]
    public int $dockerCleanupThreshold = 10;

    #[Validate('boolean')]
    public bool $forceDockerCleanup = false;

    #[Validate('boolean')]
    public bool $deleteUnusedVolumes = false;

    #[Validate('boolean')]
    public bool $deleteUnusedNetworks = false;

    #[Validate('boolean')]
    public bool $disableApplicationImageRetention = false;

    /** Schedule presets: key => [cron, label]. Custom shows the cron field. */
    public const SCHEDULES = [
        'hourly' => ['0 * * * *', 'Hourly'],
        'daily' => ['0 0 * * *', 'Daily 00:00'],
        'weekly' => ['0 0 * * 0', 'Sundays 00:00'],
        'monthly' => ['0 0 1 * *', 'Monthly, 1st'],
        'custom' => [null, 'Custom cron'],
    ];

    /** The optional steps of a cleanup, switched on the circuit: property => true when it deletes. */
    private const OPTIONS = ['deleteUnusedVolumes', 'deleteUnusedNetworks', 'disableApplicationImageRetention'];

    public string $schedule = 'custom';


    #[Computed]
    public function isCleanupStale(): bool
    {
        try {
            $lastExecution = DockerCleanupExecution::where('server_id', $this->server->id)
                ->orderBy('created_at', 'desc')
                ->first();

            if (! $lastExecution) {
                return false;
            }

            $frequency = $this->server->settings->docker_cleanup_frequency ?? '0 0 * * *';
            if (isset(VALID_CRON_STRINGS[$frequency])) {
                $frequency = VALID_CRON_STRINGS[$frequency];
            }

            $cron = new CronExpression($frequency);
            $now = Carbon::now();
            $nextRun = Carbon::parse($cron->getNextRunDate($now));
            $afterThat = Carbon::parse($cron->getNextRunDate($nextRun));
            $intervalMinutes = $nextRun->diffInMinutes($afterThat);

            $threshold = max($intervalMinutes * 2, 10);

            return Carbon::parse($lastExecution->created_at)->diffInMinutes($now) > $threshold;
        } catch (\Throwable) {
            return false;
        }
    }

    #[Computed]
    public function lastExecutionTime(): ?string
    {
        return DockerCleanupExecution::where('server_id', $this->server->id)
            ->orderBy('created_at', 'desc')
            ->first()
            ?->created_at
            ?->diffForHumans();
    }

    #[Computed]
    public function isSchedulerHealthy(): bool
    {
        return Cache::get('scheduled-job-manager:heartbeat') !== null;
    }

    public function mount(string $server_uuid)
    {
        try {
            $this->server = Server::ownedByCurrentTeam()->whereUuid($server_uuid)->firstOrFail();
            $this->parameters = get_route_parameters();
            $this->syncData();
        } catch (\Throwable) {
            return redirect()->route('server.index');
        }
    }

    private function syncData(bool $toModel = false): void
    {
        if ($toModel) {
            $this->validate();
            $this->server->settings->force_docker_cleanup = $this->forceDockerCleanup;
            $this->server->settings->docker_cleanup_frequency = $this->dockerCleanupFrequency;
            $this->server->settings->docker_cleanup_threshold = $this->dockerCleanupThreshold;
            $this->server->settings->delete_unused_volumes = $this->deleteUnusedVolumes;
            $this->server->settings->delete_unused_networks = $this->deleteUnusedNetworks;
            $this->server->settings->disable_application_image_retention = $this->disableApplicationImageRetention;
            $changedFields = auditChangedFields($this->server->settings);
            $this->server->settings->save();
            $this->auditSettingsUpdate($changedFields);
        } else {
            $this->forceDockerCleanup = $this->server->settings->force_docker_cleanup;
            $this->dockerCleanupFrequency = $this->server->settings->docker_cleanup_frequency;
            $this->dockerCleanupThreshold = $this->server->settings->docker_cleanup_threshold;
            $this->deleteUnusedVolumes = $this->server->settings->delete_unused_volumes;
            $this->deleteUnusedNetworks = $this->server->settings->delete_unused_networks;
            $this->disableApplicationImageRetention = $this->server->settings->disable_application_image_retention;
            $this->schedule = self::scheduleFor($this->dockerCleanupFrequency);
        }
    }

    public function instantSave()
    {
        try {
            $this->authorize('update', $this->server);
            $this->syncData(true);
            $this->dispatch('success', 'Server updated.');
        } catch (\Throwable $e) {
            return handleError($e, $this);
        }
    }

    public static function scheduleFor(string $frequency): string
    {
        $cron = VALID_CRON_STRINGS[$frequency] ?? $frequency;
        foreach (self::SCHEDULES as $key => [$value]) {
            if ($value === $cron) {
                return $key;
            }
        }

        return 'custom';
    }

    /** The Schedule dropdown of the circuit. Custom waits for the cron field and its Save. */
    public function saveSchedule(string $schedule): void
    {
        if (! array_key_exists($schedule, self::SCHEDULES)) {
            return;
        }
        $this->schedule = $schedule;
        $cron = self::SCHEDULES[$schedule][0];
        if ($cron !== null) {
            $this->dockerCleanupFrequency = $cron;
            $this->instantSave();
        }
    }

    /** The Runs dropdown of the circuit: "always", or the disk usage in percent above which it runs. */
    public function saveTrigger(string $trigger): void
    {
        if ($trigger === 'always') {
            $this->forceDockerCleanup = true;
        } elseif (ctype_digit($trigger) && (int) $trigger >= 1 && (int) $trigger <= 99) {
            $this->forceDockerCleanup = false;
            $this->dockerCleanupThreshold = (int) $trigger;
        } else {
            return;
        }
        $this->instantSave();
    }

    /** A switch on a branch of the circuit. */
    public function toggleOption(string $option): void
    {
        if (! in_array($option, self::OPTIONS, true)) {
            return;
        }
        $this->{$option} = ! $this->{$option};
        $this->instantSave();
    }

    /** The Alpine expression that opens the Run cleanup dialog (the button of the top bar clicks it too). */
    public const RUN_CLICK = "document.getElementById('cleanup-run-trigger')?.click()";

    /**
     * "Action required" of this page: the cleanup items of the server Overview (disk almost full, last cleanup failed)
     * and a stalled schedule. Ignored items share the list of the Overview (settings.ignored_attention).
     *
     * @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>}
     */
    private function attention(): array
    {
        $fix = fn (array $item) => [...$item, 'href' => null, 'click' => self::RUN_CLICK, 'link' => 'Run cleanup'];
        $health = ServerHealth::for($this->server);
        $own = fn (array $list) => collect($list)->filter(fn (array $item) => in_array($item['key'], ['disk', 'cleanup'], true))->map($fix)->values()->all();
        $items = $own($health->items);
        $ignored = $own($health->ignored);
        if (! isCloud() && $this->isCleanupStale) {
            $stalled = $fix([
                'key' => 'cleanup-stalled',
                'tone' => 'warning',
                'icon' => 'broom',
                'title' => 'Docker cleanup may be stalled',
                'reason' => 'The last cleanup ran '.($this->lastExecutionTime ?? 'at an unknown time').'.'
                    .($this->isSchedulerHealthy ? '' : ' The scheduled job manager also looks inactive.')
                    .' On the Coolify instance, run `php artisan cleanup:redis --clear-locks` to clear stale locks.',
            ]);
            $saved = (array) ($this->server->settings->ignored_attention ?? []);
            isset($saved['cleanup-stalled'])
                ? $ignored[] = [...$stalled, 'ignored' => (array) $saved['cleanup-stalled']]
                : $items[] = $stalled;
        }

        return [$items, $ignored];
    }

    public function ignoreAttention(string $key): void
    {
        $this->authorize('update', $this->server);
        if (! collect($this->attention()[0])->contains('key', $key)) {
            return;
        }
        $ignored = (array) ($this->server->settings->ignored_attention ?? []);
        $ignored[$key] = ['at' => now()->toIso8601String(), 'by' => auth()->user()?->name];
        $this->server->settings->update(['ignored_attention' => $ignored]);
    }

    public function restoreAttention(string $key): void
    {
        $this->authorize('update', $this->server);
        $ignored = (array) ($this->server->settings->ignored_attention ?? []);
        unset($ignored[$key]);
        $this->server->settings->update(['ignored_attention' => $ignored ?: null]);
    }

    public function manualCleanup()
    {
        try {
            $this->authorize('update', $this->server);
            DockerCleanupJob::dispatch($this->server, true, $this->deleteUnusedVolumes, $this->deleteUnusedNetworks);
            auditLog('ui.server.docker_cleanup_started', [
                'team_id' => $this->server->team_id,
                'server_uuid' => $this->server->uuid,
                'server_name' => $this->server->name,
                'delete_unused_volumes' => $this->deleteUnusedVolumes,
                'delete_unused_networks' => $this->deleteUnusedNetworks,
            ]);
            $this->dispatch('success', 'Manual cleanup job started. Depending on the amount of data, this might take a while.');
        } catch (\Throwable $e) {
            return handleError($e, $this);
        }
    }

    public function submit()
    {
        try {
            if (! validate_cron_expression($this->dockerCleanupFrequency)) {
                $this->dockerCleanupFrequency = $this->server->settings->getOriginal('docker_cleanup_frequency');
                throw new \Exception('Invalid Cron / Human expression for Docker Cleanup Frequency.');
            }
            $this->authorize('update', $this->server);
            $this->syncData(true);
            $this->dispatch('success', 'Server updated.');
        } catch (\Throwable $e) {
            return handleError($e, $this);
        }
    }

    public function render()
    {
        [$attentionItems, $attentionIgnored] = $this->attention();

        return view('livewire.server.docker-cleanup', ['attentionItems' => $attentionItems, 'attentionIgnored' => $attentionIgnored]);
    }

    /**
     * @param  array<int, string>  $changedFields
     */
    private function auditSettingsUpdate(array $changedFields): void
    {
        if ($changedFields === []) {
            return;
        }

        auditLog('ui.server.docker_cleanup.updated', [
            'team_id' => $this->server->team_id,
            'server_uuid' => $this->server->uuid,
            'server_name' => $this->server->name,
            'changed_fields' => $changedFields,
        ]);
    }
}
