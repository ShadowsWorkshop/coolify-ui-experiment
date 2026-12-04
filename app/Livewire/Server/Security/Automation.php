<?php

namespace App\Livewire\Server\Security;

use App\Actions\Server\ConfigureAutomaticSecurityUpdates;
use App\Jobs\ServerManagerJob;
use App\Livewire\Concerns\ManagesServerPackageUpdates;
use App\Models\Server;
use Cron\CronExpression;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Security › Automation of a server, two policies.
 * System updates: Coolify checks for package updates on a schedule (frequency and time) and tells the team; with
 * Install on, it installs all updates by itself (App\Jobs\ServerSystemUpdateJob): right after the check, every Sunday
 * or every day at 04:00.
 * Security responses: the server installs security fixes every night by itself (unattended-upgrades or dnf-automatic,
 * App\Actions\Server\ConfigureAutomaticSecurityUpdates); then it reboots after a kernel fix, and installs fixes that
 * restart Docker, when these are on. Each change applies at once.
 */
class Automation extends Component
{
    use AuthorizesRequests;
    use ManagesServerPackageUpdates;

    /** The choices of the check frequency; `custom` shows the cron field. */
    public const FREQUENCIES = ['' => 'Once a week', 'daily' => 'Every day', 'monthly' => 'Once a month', 'custom' => 'Custom (cron)'];

    /** When Coolify installs all package updates (ServerManagerJob::systemUpdateCron()). */
    public const SYSTEM_SCHEDULES = ['after-check' => 'Right after the check', 'sunday' => 'Every Sunday at 04:00', 'daily' => 'Every day at 04:00'];

    public Server $server;

    /** A FREQUENCIES key. */
    public string $frequency = '';

    /** The cron expression or preset when $frequency is custom. */
    public string $cron = '';

    /** The time of the update check (HH:MM), for the frequencies other than custom. */
    public string $checkTime = '04:00';

    #[Locked]
    public bool $systemInstall = false;

    public string $systemWhen = 'after-check';

    #[Locked]
    public bool $autoSecurityUpdates = false;

    #[Locked]
    public bool $autoReboot = false;

    /** Allow security fixes that restart Docker (apt: else on the Package-Blacklist). */
    #[Locked]
    public bool $dockerUpdates = false;

    public string $autoSecurityUpdatesTime = '03:00';

    public function mount(string $server_uuid)
    {
        $this->server = Server::ownedByCurrentTeam()->whereUuid($server_uuid)->firstOrFail();
        $this->authorize('viewSecurity', $this->server);
        $this->syncSettings();
    }

    private function syncSettings(): void
    {
        $settings = $this->server->settings;
        $saved = (string) $settings->patch_check_frequency;
        $this->frequency = in_array($saved, ['', 'daily', 'monthly'], true) ? $saved : 'custom';
        $this->cron = $this->frequency === 'custom' ? $saved : '';
        // The saved check time, else the time of the default schedule of this server.
        $cron = explode(' ', ServerManagerJob::patchCheckCron($this->server));
        $this->checkTime = filled($settings->patch_check_time)
            ? (string) $settings->patch_check_time
            : (ctype_digit($cron[0] ?? '') && ctype_digit($cron[1] ?? '') ? sprintf('%02d:%02d', (int) $cron[1], (int) $cron[0]) : '04:00');
        $this->systemInstall = (bool) $settings->is_auto_system_updates_enabled;
        $this->systemWhen = array_key_exists((string) $settings->auto_system_updates_schedule, self::SYSTEM_SCHEDULES) ? (string) $settings->auto_system_updates_schedule : 'after-check';
        $this->autoSecurityUpdates = (bool) $settings->is_auto_security_updates_enabled;
        $this->autoReboot = (bool) $settings->is_auto_reboot_enabled;
        $this->dockerUpdates = (bool) $settings->is_auto_docker_updates_enabled;
        $this->autoSecurityUpdatesTime = (string) ($settings->auto_security_updates_time ?? '03:00');
    }

    /** The check frequency from its dropdown. Custom waits for the cron expression. */
    public function saveFrequency(string $frequency)
    {
        $this->frequency = $frequency;
        if ($frequency === 'custom') {
            return;
        }

        return $this->submit();
    }

    /** The time of the security fixes from its dropdown. */
    public function saveTime(string $time)
    {
        $this->autoSecurityUpdatesTime = $time;

        return $this->submit();
    }

    /** The time of the update check from its dropdown. */
    public function saveCheckTime(string $time)
    {
        $this->checkTime = $time;

        return $this->submit(saveCheckTime: true);
    }

    /** When Coolify installs all package updates. */
    public function saveSystemWhen(string $when)
    {
        try {
            $this->authorize('update', $this->server);
            if (! array_key_exists($when, self::SYSTEM_SCHEDULES)) {
                throw new \Exception('Choose when Coolify installs the updates.');
            }
            $this->server->settings->update(['auto_system_updates_schedule' => $when]);
            $this->auditPatchAction('auto_system_updates_updated', ['enabled' => (bool) $this->server->settings->is_auto_system_updates_enabled, 'schedule' => $when]);
            $this->syncSettings();
            $this->dispatch('success', 'Saved. Updates install '.lcfirst(self::SYSTEM_SCHEDULES[$when]).'.');
        } catch (\Throwable $e) {
            $this->server->settings->refresh();
            $this->syncSettings();

            return handleError($e, $this);
        }
    }

    /** Installing all package updates by itself, on or off (turning on asks first). */
    public function toggleSystemUpdates()
    {
        try {
            $this->authorize('update', $this->server);
            $this->ensureManagedHere();
            $settings = $this->server->settings;
            $enabled = ! $settings->is_auto_system_updates_enabled;
            $settings->update(['is_auto_system_updates_enabled' => $enabled]);
            $this->auditPatchAction('auto_system_updates_updated', ['enabled' => $enabled, 'schedule' => $settings->auto_system_updates_schedule]);
            $this->syncSettings();
            $this->dispatch('success', $enabled ? 'Coolify installs all updates '.lcfirst(self::SYSTEM_SCHEDULES[$this->systemWhen]).'.' : 'Coolify only tells your team about updates.');
        } catch (\Throwable $e) {
            $this->server->settings->refresh();
            $this->syncSettings();

            return handleError($e, $this);
        }
    }

    /** Saves the check frequency, the check time and the time of the security fixes; a new time of the fixes applies on the server when they are on. */
    public function submit(bool $saveCheckTime = false)
    {
        try {
            $this->authorize('update', $this->server);
            $settings = $this->server->settings;

            $frequency = $this->frequency === 'custom' ? trim($this->cron) : $this->frequency;
            if (! array_key_exists($this->frequency, self::FREQUENCIES) || ($this->frequency === 'custom' && $frequency === '')) {
                throw new \Exception('Choose how often Coolify checks for updates.');
            }
            if ($frequency !== '' && ! self::isValidPatchCheckFrequency($frequency)) {
                throw new \Exception('Invalid check frequency. Use a cron expression or a preset (daily, weekly, monthly) that runs at most once per hour.');
            }
            $time = trim($this->autoSecurityUpdatesTime);
            $checkTime = trim($this->checkTime);
            foreach ([$time, $checkTime] as $value) {
                if (preg_match(ConfigureAutomaticSecurityUpdates::TIME_PATTERN, $value) !== 1) {
                    throw new \Exception('Invalid time. Use the 24-hour format HH:MM, for example 03:00.');
                }
            }

            if ($settings->is_auto_security_updates_enabled && $time !== $settings->auto_security_updates_time) {
                $this->apply(true, $time, (bool) $settings->is_auto_reboot_enabled, (bool) $settings->is_auto_docker_updates_enabled);
            }

            $settings->patch_check_frequency = $frequency === '' ? null : $frequency;
            $settings->auto_security_updates_time = $time;
            if ($saveCheckTime) {
                $settings->patch_check_time = $checkTime;
            }
            $changedFields = auditChangedFields($settings);
            $settings->save();
            if ($changedFields !== []) {
                $this->auditPatchAction('patch_settings_updated', ['changed_fields' => $changedFields]);
            }
            $this->syncSettings();
            $this->dispatch('success', 'Automation saved.');
        } catch (\Throwable $e) {
            $this->server->settings->refresh();
            $this->syncSettings();

            return handleError($e, $this);
        }
    }

    /**
     * Turns automatic security updates on or off after the user confirmed it.
     */
    public function toggleAutomaticSecurityUpdates()
    {
        return $this->change(fn ($settings) => ['is_auto_security_updates_enabled' => ! $settings->is_auto_security_updates_enabled],
            fn ($settings) => $settings->is_auto_security_updates_enabled ? 'Automatic security updates turned on.' : 'Automatic security updates turned off.');
    }

    /** Reboot after a kernel fix (asked in a dialog: the containers stop). */
    public function toggleAutoReboot()
    {
        return $this->change(fn ($settings) => ['is_auto_reboot_enabled' => ! $settings->is_auto_reboot_enabled],
            fn ($settings) => $settings->is_auto_reboot_enabled ? 'The server reboots after a kernel fix.' : 'Kernel fixes wait for a reboot by hand.',
            needsUpdates: true);
    }

    /** Allow security fixes that restart Docker (asked in a dialog: all containers restart). apt only. */
    public function toggleDockerUpdates()
    {
        if (! ConfigureAutomaticSecurityUpdates::canSkipDocker(data_get($this->server->settings->patch_check_result, 'package_manager'))) {
            $this->dispatch('error', message: 'Only Debian and Ubuntu servers can leave the Docker fixes out.');

            return;
        }

        return $this->change(fn ($settings) => ['is_auto_docker_updates_enabled' => ! $settings->is_auto_docker_updates_enabled],
            fn ($settings) => $settings->is_auto_docker_updates_enabled ? 'Fixes that restart Docker install by themselves.' : 'Fixes that restart Docker wait for you.',
            needsUpdates: true);
    }

    /**
     * Changes the settings, writes the configuration on the server, and saves the settings only when that worked.
     */
    private function change(\Closure $changes, \Closure $message, bool $needsUpdates = false)
    {
        try {
            $this->authorize('update', $this->server);
            $settings = $this->server->settings;
            if ($needsUpdates && ! $settings->is_auto_security_updates_enabled) {
                throw new \Exception('Turn on automatic security updates first.');
            }
            $time = trim($this->autoSecurityUpdatesTime);
            if (preg_match(ConfigureAutomaticSecurityUpdates::TIME_PATTERN, $time) !== 1) {
                throw new \Exception('Invalid time. Use the 24-hour format HH:MM, for example 03:00.');
            }

            $settings->forceFill([...$changes($settings), 'auto_security_updates_time' => $time]);
            $this->apply((bool) $settings->is_auto_security_updates_enabled, $time, (bool) $settings->is_auto_reboot_enabled, (bool) $settings->is_auto_docker_updates_enabled);
            $settings->save();
            $this->syncSettings();
            $this->dispatch('success', $message($settings));
        } catch (\Throwable $e) {
            $this->server->settings->refresh();
            $this->syncSettings();

            return handleError($e, $this);
        }
    }

    private function apply(bool $enabled, string $time, bool $reboot, bool $allowDocker): void
    {
        $this->ensureManagedHere();
        $packageManager = data_get($this->server->settings->patch_check_result, 'package_manager');
        if (! ConfigureAutomaticSecurityUpdates::supportFor($packageManager)) {
            throw new \Exception('Automatic security updates are supported only on Debian, Ubuntu, and RHEL-family servers. Run "Check now" on the Updates page first, so Coolify knows the package manager.');
        }
        // dnf-automatic cannot leave Docker out: its fixes install with the others.
        $allowDocker = $allowDocker || ! ConfigureAutomaticSecurityUpdates::canSkipDocker($packageManager);

        $auditContext = ['enabled' => $enabled, 'time' => $time, 'reboot' => $reboot, 'allow_docker' => $allowDocker, 'package_manager' => $packageManager];
        try {
            ConfigureAutomaticSecurityUpdates::run($this->server, $packageManager, $enabled, $time, $reboot, $allowDocker);
        } catch (\Throwable $e) {
            $this->auditPatchAction('auto_security_updates_updated', [...$auditContext, 'result' => 'failed', 'error' => class_basename($e)], 'error');

            throw $e;
        }
        $this->auditPatchAction('auto_security_updates_updated', [...$auditContext, 'result' => 'success']);
    }

    /**
     * A valid cron expression or preset that runs at most once per hour, because every check runs the package manager.
     */
    public static function isValidPatchCheckFrequency(string $frequency): bool
    {
        if (! validate_cron_expression($frequency)) {
            return false;
        }
        $runs = (new CronExpression(VALID_CRON_STRINGS[$frequency] ?? $frequency))->getMultipleRunDates(5);
        for ($i = 1; $i < count($runs); $i++) {
            if ($runs[$i]->getTimestamp() - $runs[$i - 1]->getTimestamp() < 3600) {
                return false;
            }
        }

        return true;
    }

    /** The time zone that the scheduler uses for this server. */
    private function timezone(): string
    {
        $timezone = (string) ($this->server->settings->server_timezone ?: config('app.timezone'));

        return validate_timezone($timezone) ? $timezone : config('app.timezone');
    }

    public function render()
    {
        $timezone = $this->timezone();
        $packageManager = data_get($this->server->settings->patch_check_result, 'package_manager');
        // Times in steps of 30 minutes, plus the saved time when it is not one of them.
        $steps = collect(range(0, 47))->map(fn (int $i) => sprintf('%02d:%02d', intdiv($i, 2), ($i % 2) * 30));
        $options = fn (string $saved) => $steps->push($saved)->unique()->sort()->values()->map(fn ($time) => ['value' => $time, 'label' => $time])->all();
        try {
            $nextCheck = Carbon::instance((new CronExpression(ServerManagerJob::patchCheckCron($this->server)))->getNextRunDate(now($timezone)));
        } catch (\Throwable) {
            $nextCheck = null;
        }

        return view('livewire.server.security.automation', [
            'timezone' => $timezone,
            'nextCheck' => $nextCheck,
            'packageManager' => $packageManager,
            'supported' => ConfigureAutomaticSecurityUpdates::supportFor($packageManager),
            'canSkipDocker' => ConfigureAutomaticSecurityUpdates::canSkipDocker($packageManager),
            'timeOptions' => $options($this->autoSecurityUpdatesTime),
            'checkTimeOptions' => $options($this->checkTime),
            'frequencyOptions' => collect(self::FREQUENCIES)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values()->all(),
            'systemWhenOptions' => collect(self::SYSTEM_SCHEDULES)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values()->all(),
        ]);
    }
}
