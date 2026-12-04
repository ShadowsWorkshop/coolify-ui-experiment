<?php

namespace App\Livewire;

use App\Actions\Server\UpdateCoolify;
use App\Models\InstanceSettings;
use App\Models\Server;
use App\Services\ChangelogService;
use App\Services\CoolifyUpgradeStatus;
use Illuminate\Support\Facades\Cache;
use Livewire\Component;

class Upgrade extends Component
{
    public bool $updateInProgress = false;

    public bool $isUpgradeAvailable = false;

    public string $latestVersion = '';

    public string $currentVersion = '';

    public bool $devMode = false;

    public bool $fullButton = false;

    /** Desktop sidebar: an update card above the user menu (an icon with a dot when the sidebar is collapsed). */
    public bool $sidebarCard = false;

    /** Sidebar card: counts from the release notes between the current and the latest version. */
    public array $releaseSummary = [];

    public string $updateChannel = 'stable';

    protected $listeners = ['updateAvailable' => 'checkUpdate'];

    public function mount()
    {
        $this->refreshUpgradeState();
        $this->refreshReleaseSummary();
    }

    public function checkUpdate()
    {
        try {
            $this->refreshUpgradeState();
            $this->refreshReleaseSummary();
        } catch (\Throwable $e) {
            return handleError($e, $this);
        }
    }

    protected function refreshUpgradeState(): void
    {
        $this->currentVersion = config('constants.coolify.version');
        $this->latestVersion = get_latest_version_of_coolify();
        $this->devMode = isDev();
        $settings = InstanceSettings::find(0);
        $this->updateChannel = (string) data_get($settings, 'update_channel', 'stable');

        if ($this->devMode) {
            $this->isUpgradeAvailable = true;
            // Dev always shows an update. Show a newer version (patch + 2) so the update UI looks real.
            if (! version_compare(ltrim($this->latestVersion, 'v'), ltrim($this->currentVersion, 'v'), '>')
                && preg_match('/^(\d+)\.(\d+)\.(\d+)/', ltrim($this->currentVersion, 'v'), $m) === 1) {
                $this->latestVersion = $m[1].'.'.$m[2].'.'.($m[3] + 2);
            }

            return;
        }

        if (data_get($settings, 'update_channel') === 'custom') {
            $this->latestVersion = (string) $settings->update_custom_tag;
            $this->isUpgradeAvailable = $this->fullButton && $this->latestVersion !== '';

            return;
        }

        $hasNewerVersion = version_compare($this->latestVersion, $this->currentVersion, '>');
        $newVersionAvailable = (bool) data_get($settings, 'new_version_available', false);

        if ($settings && $newVersionAvailable && ! $hasNewerVersion) {
            $settings->update(['new_version_available' => false]);
            $newVersionAvailable = false;
        }

        $this->isUpgradeAvailable = $hasNewerVersion && $newVersionAvailable;
    }

    protected function refreshReleaseSummary(): void
    {
        if (! $this->sidebarCard || ! $this->isUpgradeAvailable) {
            return;
        }
        $this->releaseSummary = $this->summarizeReleases();
        // Dev has no pulled release notes: show sample counts so the card can be designed.
        if ($this->devMode && array_sum(array_intersect_key($this->releaseSummary, array_flip(['features', 'fixes', 'breaking', 'security']))) === 0) {
            $this->releaseSummary = ['features' => 12, 'fixes' => 54, 'breaking' => 2, 'security' => 31, 'releases' => 3, 'sample' => true];
        }
    }

    /**
     * Count the release-note bullets of every release after the current version, up to the latest one.
     * A bullet counts as security when its section or its text says so (security, CVE, GHSA, vulnerability),
     * as breaking when its section or its text says "breaking", else as a feature or a fix by its section heading.
     *
     * @return array{features: int, fixes: int, breaking: int, security: int, releases: int}
     */
    protected function summarizeReleases(): array
    {
        $current = ltrim($this->currentVersion, 'v');
        $latest = ltrim($this->latestVersion, 'v');

        return Cache::remember("upgrade-release-summary-v2:{$current}:{$latest}", 3600, function () use ($current, $latest): array {
            $summary = ['features' => 0, 'fixes' => 0, 'breaking' => 0, 'security' => 0, 'releases' => 0];
            try {
                $entries = app(ChangelogService::class)->getAllEntries();
            } catch (\Throwable) {
                return $summary;
            }
            foreach ($entries as $entry) {
                $version = ltrim((string) data_get($entry, 'tag_name'), 'v');
                if (version_compare($version, $current, '<=') || version_compare($version, $latest, '>')) {
                    continue;
                }
                $summary['releases']++;
                $section = '';
                foreach (preg_split('/\R/', (string) data_get($entry, 'content')) as $line) {
                    $line = trim($line);
                    if (str_starts_with($line, '#')) {
                        $section = strtolower($line);

                        continue;
                    }
                    if (preg_match('/^[-*]\s+/', $line) !== 1) {
                        continue;
                    }
                    $text = strtolower($line);
                    if (str_contains($section, 'secur') || preg_match('/\b(security|cve-\d|ghsa-|vulnerab)/', $text) === 1) {
                        $summary['security']++;
                    } elseif (str_contains($section, 'breaking') || str_contains($text, 'breaking')) {
                        $summary['breaking']++;
                    } elseif (str_contains($section, 'feat') || str_contains($section, 'new')) {
                        $summary['features']++;
                    } elseif (str_contains($section, 'fix') || str_contains($section, 'bug')) {
                        $summary['fixes']++;
                    }
                }
            }

            return $summary;
        });
    }

    public function upgrade()
    {
        try {
            if (! isInstanceAdmin()) {
                abort(403);
            }
            if ($this->updateInProgress) {
                return;
            }
            $this->updateInProgress = true;
            dispatch(function () {
                try {
                    UpdateCoolify::run(manual_update: true);
                } catch (\Throwable $e) {
                    report($e);
                    try {
                        CoolifyUpgradeStatus::writeError(Server::findOrFail(0), $e->getMessage());
                    } catch (\Throwable $statusException) {
                        report($statusException);
                    }
                }
            })->afterResponse();

            auditLog('ui.instance.upgrade_started', [
                'team_id' => null,
                'resource' => 'instance',
                'from_version' => config('constants.coolify.version'),
                'to_version' => $this->latestVersion,
            ]);
        } catch (\Throwable $e) {
            return handleError($e, $this);
        }
    }

    public function getUpgradeStatus(): array
    {
        // Only root team members can view upgrade status
        if (auth()->user()?->currentTeam()?->id !== 0) {
            return ['status' => 'none'];
        }

        $server = Server::find(0);
        if (! $server) {
            return ['status' => 'none'];
        }

        $statusFile = CoolifyUpgradeStatus::FILE;

        try {
            $content = instant_remote_process(
                ["cat {$statusFile} 2>/dev/null || echo ''"],
                $server,
                false
            );
            $content = trim($content ?? '');
        } catch (\Throwable $e) {
            return ['status' => 'none'];
        }

        return CoolifyUpgradeStatus::fromFile(
            content: $content,
            // The version of the container that answers, not $currentVersion: after the restart, that is still the old version of the page.
            runningVersion: (string) config('constants.coolify.version'),
            targetVersion: $this->latestVersion !== '' ? $this->latestVersion : get_latest_version_of_coolify(),
        );
    }
}
