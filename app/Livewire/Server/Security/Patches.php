<?php

namespace App\Livewire\Server\Security;

use App\Actions\Server\CheckUpdates;
use App\Actions\Server\ConfigureAutomaticSecurityUpdates;
use App\Jobs\ServerPatchCheckJob;
use App\Livewire\Concerns\ManagesServerPackageUpdates;
use App\Models\AuditEvent;
use App\Models\Server;
use App\Traits\ListensToTeamChannel;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;
use Spatie\Activitylog\Models\Activity;

/**
 * Security › Updates of a server. What an operator wants to know and do: is the server up to date, what does an
 * update do (the update plan: security fixes, what restarts, a reboot), update all or some packages, reboot when an
 * update needs it, remove unused packages, and see what changed on the server and when (the history of the package
 * manager, with the Coolify runs and their logs). When Coolify checks and installs updates by itself: Automation.
 * The data comes from the last check (App\Actions\Server\CheckUpdates, saved by ServerPatchCheckJob).
 */
class Patches extends Component
{
    use AuthorizesRequests;
    use ListensToTeamChannel;
    use ManagesServerPackageUpdates;
    use WithPagination;

    /** The filters of the update list: label of each. */
    public const KINDS = ['all' => 'All updates', 'security' => 'Security', 'restart' => 'Restart something', 'held' => 'Held back'];

    public Server $server;

    /**
     * The saved result of the last check (see ServerPatchCheckJob).
     */
    #[Locked]
    public ?array $result = null;

    #[Locked]
    public ?string $error = null;

    #[Locked]
    public bool $checking = false;

    /** Package names are short, so a longer search can match nothing. */
    private const SEARCH_MAX_LENGTH = 100;

    public int $perPage = 10;

    public int $historyPerPage = 10;

    public int $unusedPerPage = 10;

    public string $search = '';

    /** The filter of the update list (KINDS). */
    public string $kind = 'all';

    /** @var list<string> Packages of the last check that the user selected to update. */
    public array $selectedPackages = [];

    /** @var list<string> Unused packages of the last check that the user selected to remove. */
    public array $selectedUnused = [];

    public function updatedSearch(): void
    {
        $this->search = mb_substr($this->search, 0, self::SEARCH_MAX_LENGTH);
        $this->resetPage();
    }

    public function updatedKind(): void
    {
        $this->kind = array_key_exists($this->kind, self::KINDS) ? $this->kind : 'all';
        $this->resetPage();
    }

    public function updatedPerPage(): void
    {
        $this->perPage = max(1, min(100, $this->perPage));
        $this->resetPage();
    }

    public function updatedUnusedPerPage(): void
    {
        $this->unusedPerPage = max(1, min(100, $this->unusedPerPage));
        $this->resetPage('unusedPage');
    }

    public function updatedHistoryPerPage(): void
    {
        $this->historyPerPage = max(1, min(100, $this->historyPerPage));
        $this->resetPage('historyPage');
    }

    public function getListeners()
    {
        return $this->teamChannelListeners([
            'ServerPatchCheckFinished' => 'patchCheckFinished',
        ]);
    }

    public function mount(string $server_uuid)
    {
        $this->server = Server::ownedByCurrentTeam()->whereUuid($server_uuid)->firstOrFail();
        $this->authorize('viewSecurity', $this->server);
        $this->loadResult();
    }

    public function loadResult(): void
    {
        $this->server->settings->refresh();
        $this->result = $this->server->settings->patch_check_result;
        $this->error = $this->server->settings->patch_check_error;
        $this->checking = Cache::has(ServerPatchCheckJob::runningCacheKey($this->server));
        $this->selectedPackages = array_values(array_intersect($this->selectedPackages, $this->savedPackages()));
        $this->selectedUnused = array_values(array_intersect($this->selectedUnused, $this->unusedNames()));
    }

    /**
     * The unused packages of the last check (older checks saved the names only).
     *
     * @return list<string>
     */
    private function unusedNames(): array
    {
        return collect(data_get($this->server->settings->patch_check_result, 'unused', []))
            ->map(fn ($package) => is_array($package) ? $package['package'] : $package)->values()->all();
    }

    /** Selects all unused packages, or clears them when they are all selected. */
    public function toggleAllUnused(): void
    {
        $all = $this->unusedNames();
        $this->selectedUnused = array_diff($all, $this->selectedUnused) === [] ? [] : $all;
    }

    public function removeUnusedPackage(string $package)
    {
        return $this->removeUnusedPackages([$package]);
    }

    public function removeSelectedUnused()
    {
        if ($this->selectedUnused === []) {
            $this->dispatch('error', message: 'Select the packages to remove.');

            return;
        }
        if ($this->removeUnusedPackages($this->selectedUnused) === true) {
            $this->selectedUnused = [];
        }
    }

    /** Moves an attention item to the Ignored list (the list of the server Overview and Security › Overview). */
    public function ignoreAttention(string $key): void
    {
        $this->authorize('update', $this->server);
        if (! collect($this->attention()['items'])->contains('key', $key)) {
            return;
        }
        $ignored = (array) ($this->server->settings->ignored_attention ?? []);
        $ignored[$key] = ['at' => now()->toIso8601String(), 'by' => auth()->user()?->name];
        $this->server->settings->update(['ignored_attention' => $ignored]);
        $this->dispatch('refreshServerShow');
    }

    public function restoreAttention(string $key): void
    {
        $this->authorize('update', $this->server);
        $ignored = (array) ($this->server->settings->ignored_attention ?? []);
        unset($ignored[$key]);
        $this->server->settings->update(['ignored_attention' => $ignored ?: null]);
        $this->dispatch('refreshServerShow');
    }

    /**
     * What to do about the updates of this server, most urgent first, in the shape of x-server.attention. The keys
     * patch-check, reboot and patches are those of the server Overview (App\Support\ServerHealth), so an item ignored
     * here is ignored there too. An item has a link (href) or a button (click: an Alpine expression).
     *
     * @return array{items: list<array<string, mixed>>, ignored: list<array<string, mixed>>}
     */
    private function attention(): array
    {
        $settings = $this->server->settings;
        $result = $this->result ?? [];
        $canUpdate = auth()->user()?->can('update', $this->server) ?? false;
        $items = [];
        $add = function (string $key, string $tone, string $icon, string $title, string $reason, ?string $href = null, ?string $link = null, ?string $click = null) use (&$items): void {
            $items[] = compact('key', 'tone', 'icon', 'title', 'reason', 'href', 'link', 'click');
        };
        $names = fn (array $packages, int $shown = 3) => implode(', ', array_slice($packages, 0, $shown)).(count($packages) > $shown ? ' and '.(count($packages) - $shown).' more' : '');

        if ($this->error !== null) {
            $add('patch-check', 'warning', 'refresh', 'Update check failed', str($this->error)->limit(160)->value(), click: $canUpdate ? '$wire.checkForUpdates()' : null, link: 'Check again');
        } elseif ($settings->patch_checked_at === null && ! $this->checking) {
            $add('patch-check', 'info', 'refresh', 'Updates not checked yet', 'Check once to see the updates of this server.', click: $canUpdate ? '$wire.checkForUpdates()' : null, link: 'Check now');
        }
        if (data_get($result, 'reboot_required') === true) {
            $packages = (array) data_get($result, 'reboot_packages', []);
            $add('reboot', 'warning', 'restart', 'Reboot needed',
                ($packages !== [] ? 'The updates of '.$names($packages).' work' : 'Installed updates work').' after a reboot. Containers stop until the server is back.',
                click: $canUpdate ? "document.getElementById('server-updates-reboot-trigger')?.click()" : null, link: 'Reboot server');
        }
        $security = collect(data_get($result, 'updates', []))->where('security', true)->pluck('package')->all();
        if ($security !== []) {
            $add('patches', 'info', 'shield-alert', count($security).' security '.str('update')->plural(count($security)).' waiting',
                $names($security).'. Found '.$settings->patch_checked_at?->diffForHumans().'.', '#server-available-updates-section', 'See updates');
        }
        if (! $settings->is_auto_security_updates_enabled && ConfigureAutomaticSecurityUpdates::supportFor(data_get($result, 'package_manager'))) {
            $add('auto-updates', 'info', 'shield-star', 'Automatic security updates are off', 'Security fixes wait until you install them. Coolify can install them every night.',
                route('server.security.automation', ['server_uuid' => $this->server->uuid]), 'Open Automation');
        }
        $unused = $this->unusedNames();
        if ($unused !== []) {
            $add('unused-packages', 'neutral', 'broom', count($unused).' unused '.str('package')->plural(count($unused)), $names($unused).'. Nothing needs them; removing them frees disk space.', '#server-unused-packages-section', 'See packages');
        }

        $ignoredKeys = (array) ($settings->ignored_attention ?? []);

        return [
            'items' => array_values(array_filter($items, fn (array $item) => ! array_key_exists($item['key'], $ignoredKeys))),
            'ignored' => array_values(array_map(fn (array $item) => [...$item, 'ignored' => $ignoredKeys[$item['key']]], array_filter($items, fn (array $item) => array_key_exists($item['key'], $ignoredKeys)))),
        ];
    }

    /**
     * The packages of the last check that can be updated (not the held back ones).
     *
     * @return list<string>
     */
    private function savedPackages(): array
    {
        return collect(data_get($this->server->settings->patch_check_result, 'updates', []))->pluck('package')->all();
    }

    /**
     * Selects all packages that match the search and the filter, or clears them when they are all selected.
     */
    public function toggleAllPackages(): void
    {
        $matching = $this->rows(collect(data_get($this->result, 'updates', [])))->reject(fn (array $row) => $row['held'])->pluck('package')->all();
        $this->selectedPackages = array_diff($matching, $this->selectedPackages) === []
            ? array_values(array_diff($this->selectedPackages, $matching))
            : array_values(array_unique([...$this->selectedPackages, ...$matching]));
    }

    public function updateSelectedPackages()
    {
        try {
            $this->authorize('update', $this->server);
            $packages = array_values(array_intersect($this->savedPackages(), $this->selectedPackages));
            if ($packages === []) {
                $this->dispatch('error', message: 'Select the packages to update.');

                return;
            }
            if ($this->runUpdate(packages: $packages)) {
                $this->selectedPackages = [];
            }
        } catch (\Throwable $e) {
            return handleError($e, $this);
        }
    }

    public function patchCheckFinished(array $event = []): void
    {
        $serverUuid = data_get($event, 'serverUuid');
        if ($serverUuid !== null && $serverUuid !== $this->server->uuid) {
            return;
        }
        $this->loadResult();
    }

    public function checkForUpdates()
    {
        try {
            $this->authorize('update', $this->server);
            $this->ensureManagedHere();
            ServerPatchCheckJob::dispatchManual($this->server);
            $this->checking = true;
        } catch (\Throwable $e) {
            return handleError($e, $this);
        }
    }

    public function updateAllPackages()
    {
        try {
            $this->authorize('update', $this->server);
            if ($this->runUpdate(all: true)) {
                $this->selectedPackages = [];
            }
        } catch (\Throwable $e) {
            return handleError($e, $this);
        }
    }

    public function updatePackage(string $package)
    {
        try {
            $this->authorize('update', $this->server);
            if (! in_array($package, $this->savedPackages(), true)) {
                $this->dispatch('error', message: 'This package has no update in the last check.');

                return;
            }
            $this->runUpdate(packages: [$package]);
        } catch (\Throwable $e) {
            return handleError($e, $this);
        }
    }

    /** Opens the log of an update or cleanup that Coolify ran on this server (from the history). */
    public function showLog(int $activityId): void
    {
        $this->authorize('update', $this->server);
        $activity = Activity::query()->find($activityId);
        if ($activity === null || data_get($activity, 'properties.server_uuid') !== $this->server->uuid) {
            $this->dispatch('error', message: 'The log of this run is no longer kept.');

            return;
        }
        $this->dispatch('startupdate');
        $this->dispatch('activityMonitor', $activity->id);
    }

    /**
     * The updates and the held back updates as one list, with the impact of each, filtered by the search and the
     * kind, security fixes and the updates with an impact first, the held back ones last.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function rows(Collection $updates): Collection
    {
        $held = collect(data_get($this->result, 'held_updates', []))->map(fn (array $update) => [...$update, 'held' => true]);
        $packageManager = data_get($this->result, 'package_manager');
        $search = trim($this->search);

        return $updates->map(fn (array $update) => [...$update, 'held' => false])
            ->concat($held)
            ->map(fn (array $update) => [...$update, 'impact' => CheckUpdates::impactFor($packageManager, (string) $update['package'], $update['risk'] ?? null)])
            ->filter(fn (array $row) => match ($this->kind) {
                'security' => (bool) ($row['security'] ?? false),
                'restart' => $row['impact'] !== null,
                'held' => $row['held'],
                default => true,
            })
            ->filter(fn (array $row) => $search === '' || str($row['package'])->contains($search, ignoreCase: true))
            ->sortBy(fn (array $row) => [$row['held'] ? 1 : 0, ($row['security'] ?? false) ? 0 : 1, $row['impact'] === null ? 1 : 0, $row['package']])
            ->values();
    }

    /**
     * What an update does: the packages (the selected ones, else all), the security fixes among them, what restarts
     * and which packages need a reboot. Built from the impact of each package (CheckUpdates::impactFor()).
     *
     * @return array{mode: string, packages: list<string>, security: int, restarts: array<string, list<string>>, reboot: list<string>}
     */
    private function plan(Collection $updates): array
    {
        $selected = array_values(array_intersect($updates->pluck('package')->all(), $this->selectedPackages));
        $chosen = $selected === [] ? $updates : $updates->whereIn('package', $selected);
        $packageManager = data_get($this->result, 'package_manager');
        $impacts = $chosen->mapWithKeys(fn (array $update) => [$update['package'] => CheckUpdates::impactFor($packageManager, (string) $update['package'], $update['risk'] ?? null)]);
        $restarts = [];
        foreach ($impacts as $package => $impact) {
            if ($impact !== null && $impact !== 'reboot') {
                $restarts[$impact][] = $package;
            }
        }

        return [
            'mode' => $selected === [] ? 'all' : 'selected',
            'packages' => $chosen->pluck('package')->values()->all(),
            'security' => $chosen->where('security', true)->count(),
            'restarts' => $restarts,
            'reboot' => $impacts->filter(fn ($impact) => $impact === 'reboot')->keys()->values()->all(),
        ];
    }

    /**
     * The history of the package manager of the server (CheckUpdates::parseAptHistory()), with the Coolify runs of
     * the audit log: who started a run and its log. A Coolify run that failed before the package manager changed
     * anything is only in the audit log, so it is added as its own entry.
     *
     * @return list<array<string, mixed>>
     */
    private function history(): array
    {
        $entries = collect(data_get($this->result, 'history', []));
        $runs = AuditEvent::query()
            ->where('resource_type', 'server')->where('resource_uuid', $this->server->uuid)
            ->where('event', 'ui.server.packages_update_finished')
            ->where('created_at', '>=', now()->subDays(90))
            ->latest('created_at')->limit(50)
            ->get(['id', 'created_at', 'metadata', 'actor_name', 'level']);
        $used = [];
        $entries = $entries->map(function (array $entry) use ($runs, &$used) {
            if ($entry['source'] !== 'coolify') {
                return $entry;
            }
            $start = Carbon::parse($entry['at']);
            // The audit row is written when the run ends: at most 30 minutes after the start of the change.
            $run = $runs->first(fn (AuditEvent $run) => ! in_array($run->id, $used, true) && $run->created_at->between($start->copy()->subMinute(), $start->copy()->addMinutes(30)));
            if ($run !== null) {
                $used[] = $run->id;
                $entry['by'] = data_get($run->metadata, 'actor_name') ?? $run->actor_name;
                $entry['activity_id'] = data_get($run->metadata, 'activity_id');
            }

            return $entry;
        });
        $failed = $runs
            ->reject(fn (AuditEvent $run) => in_array($run->id, $used, true) || data_get($run->metadata, 'result') !== 'failed')
            ->map(fn (AuditEvent $run) => [
                'at' => $run->created_at->toIso8601ZuluString(),
                'source' => 'coolify',
                'command' => null,
                'user' => null,
                'counts' => [],
                'packages' => collect((array) data_get($run->metadata, 'packages'))->filter(fn ($package) => is_string($package) && ! in_array($package, ['all', 'unused'], true))
                    ->map(fn (string $package) => ['package' => $package, 'action' => 'upgrade', 'from' => null, 'to' => null])->values()->all(),
                'error' => 'The run failed. Open its log for the reason.',
                'by' => data_get($run->metadata, 'actor_name') ?? $run->actor_name,
                'activity_id' => data_get($run->metadata, 'activity_id'),
                'what' => match (true) {
                    data_get($run->metadata, 'packages') === 'all' => 'Update all packages',
                    data_get($run->metadata, 'packages') === 'unused' => 'Remove unused packages',
                    data_get($run->metadata, 'operation') === 'remove' => 'Remove '.implode(', ', array_slice((array) data_get($run->metadata, 'packages'), 0, 3)),
                    default => null,
                },
            ]);

        return $entries->concat($failed)->sortByDesc('at')->values()->all();
    }

    private function paginate(Collection $rows, int &$perPage, string $pageName): LengthAwarePaginator
    {
        $perPage = max(1, min(100, $perPage));
        $lastPage = max(1, (int) ceil($rows->count() / $perPage));
        $page = max(1, min((int) $this->getPage($pageName), $lastPage));
        if ($page !== (int) $this->getPage($pageName)) {
            $this->setPage($page, $pageName);
        }

        return new LengthAwarePaginator($rows->forPage($page, $perPage)->values(), $rows->count(), $perPage, $page, ['pageName' => $pageName]);
    }

    public function render()
    {
        $updates = collect(data_get($this->result, 'updates', []));
        $rows = $this->rows($updates);
        $selectable = $rows->reject(fn (array $row) => $row['held']);
        $packageManager = data_get($this->result, 'package_manager');
        $counts = collect(self::KINDS)->map(fn ($label, string $kind) => match ($kind) {
            'security' => $updates->where('security', true)->count(),
            'restart' => $updates->concat(data_get($this->result, 'held_updates', []))
                ->filter(fn (array $update) => CheckUpdates::impactFor($packageManager, (string) $update['package'], $update['risk'] ?? null) !== null)->count(),
            'held' => count(data_get($this->result, 'held_updates', [])),
            default => $updates->count() + count(data_get($this->result, 'held_updates', [])),
        });

        return view('livewire.server.security.patches', [
            'attention' => $this->attention(),
            'updates' => $updates->all(),
            'plan' => $this->plan($updates),
            'counts' => $counts->all(),
            'allMatchingSelected' => $selectable->isNotEmpty() && $selectable->pluck('package')->diff($this->selectedPackages)->isEmpty(),
            'shownUpdates' => $this->paginate($rows, $this->perPage, 'page'),
            'history' => $this->paginate(collect($this->history()), $this->historyPerPage, 'historyPage'),
            // Older checks saved the names only.
            'unused' => is_array(data_get($this->result, 'unused'))
                ? $this->paginate(collect(data_get($this->result, 'unused'))->map(fn ($package) => is_array($package) ? $package : ['package' => $package, 'version' => null]), $this->unusedPerPage, 'unusedPage')
                : null,
        ]);
    }
}
