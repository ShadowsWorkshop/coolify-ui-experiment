<?php

namespace App\Livewire\Server\Security;

use App\Actions\Server\CheckExposure;
use App\Actions\Server\ConfigureLoginGuard;
use App\Actions\Server\ManageFail2banBan;
use App\Actions\Server\TerminateSshSession;
use App\Models\Server;
use App\Support\ServerExposure;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Security › Login Guard of a server: what stops SSH password guessing. None, fail2ban (Coolify installs it and
 * writes its jails: the limits, longer bans for repeat offenders, the firewall, the never-ban list; addresses can be
 * banned and unbanned here) or External firewall (a firewall in front of the
 * server limits who reaches SSH, so Coolify stops its SSH login warnings). App\Actions\Server\ConfigureLoginGuard.
 */
class LoginGuard extends Component
{
    use AuthorizesRequests;
    use WithPagination;

    public Server $server;

    /** Rows per page of the Banned addresses table (the shared page size menu). */
    public int $perPage = 10;

    /** The "Ban an address" dialog: open, the address or network, the jail, the time (jail: the ban time of the jail, or seconds) and "end its SSH sessions". */
    public bool $banOpen = false;

    public string $banAddress = '';

    public string $banJail = 'sshd';

    public string $banFor = 'jail';

    public bool $banEndSessions = true;

    /** The saved guard: none, fail2ban or external. */
    public string $guard = 'none';

    public int $maxRetry = 5;

    public int $findMinutes = 10;

    public int $banMinutes = 60;

    /** Repeat offenders: how each next ban grows ("same", or the factor "2", "3", "5", "10"). The choices hold text. */
    public string $growth = '2';

    public string $repeatMax = '10080';

    public string $foreverAfter = '0';

    /** How to block: the firewall (auto, nftables, iptables) and the ports (ports: of the jail, all). */
    public string $firewall = 'auto';

    public string $block = 'ports';

    /** Addresses and networks that are never banned (the chips of the Never ban field). */
    public array $ignore = [];

    /**
     * The values of the form as the server has them. The unsaved-changes bar compares the form with these, so a
     * change stays "not saved" after another request of the page (a table page, a ban, a failed apply).
     */
    #[Locked]
    public array $savedSettings = [];

    public function mount(string $server_uuid)
    {
        try {
            $this->server = Server::ownedByCurrentTeam()->whereUuid($server_uuid)->firstOrFail();
        } catch (\Throwable) {
            return redirect()->route('server.index');
        }
        $this->authorize('update', $this->server);
        $this->syncData();
    }

    private function syncData(): void
    {
        $settings = $this->server->settings;
        $saved = [...ConfigureLoginGuard::DEFAULTS, ...(array) ($settings->login_guard_settings ?? [])];
        $this->guard = in_array($settings->login_guard, ConfigureLoginGuard::GUARDS, true) ? $settings->login_guard : 'none';
        $this->maxRetry = (int) $saved['max_retry'];
        $this->findMinutes = (int) $saved['find_minutes'];
        $this->banMinutes = (int) $saved['ban_minutes'];
        $this->growth = $saved['repeat'] ? (string) $saved['repeat_factor'] : 'same';
        $this->repeatMax = (string) $saved['repeat_max_minutes'];
        $this->foreverAfter = (string) $saved['forever_after'];
        $this->firewall = (string) $saved['firewall'];
        $this->block = (string) $saved['block'];
        $this->ignore = array_values((array) $saved['ignore']);
        $this->savedSettings = $this->only(['maxRetry', 'findMinutes', 'banMinutes', 'growth', 'repeatMax', 'foreverAfter', 'firewall', 'block', 'ignore']);
    }

    /** The values of the form, as ConfigureLoginGuard takes them. */
    private function formSettings(): array
    {
        return [
            'max_retry' => $this->maxRetry, 'find_minutes' => $this->findMinutes, 'ban_minutes' => $this->banMinutes,
            'repeat' => $this->growth !== 'same', 'repeat_factor' => $this->growth === 'same' ? ConfigureLoginGuard::DEFAULTS['repeat_factor'] : $this->growth, 'repeat_max_minutes' => $this->repeatMax, 'forever_after' => $this->foreverAfter,
            'firewall' => $this->firewall, 'block' => $this->block,
            'ignore' => array_values(array_filter(array_map(fn ($entry) => trim((string) $entry), $this->ignore))),
        ];
    }

    protected function rules(): array
    {
        return [
            'maxRetry' => ['required', 'integer', 'min:1', 'max:20'],
            'findMinutes' => ['required', 'integer', 'min:1', 'max:1440'],
            'banMinutes' => ['required', 'integer', 'min:1', 'max:43200'],
            'growth' => [Rule::in(['same', ...array_map('strval', ConfigureLoginGuard::REPEAT_FACTORS)])],
            'repeatMax' => [Rule::in(array_map('strval', array_keys(ConfigureLoginGuard::REPEAT_MAX))), function (string $attribute, mixed $value, \Closure $fail) {
                if ($this->growth !== 'same' && (int) $value <= $this->banMinutes) {
                    $fail('The longest ban must be longer than the ban time.');
                }
            }],
            'foreverAfter' => [Rule::in(array_map('strval', ConfigureLoginGuard::FOREVER_AFTER))],
            'firewall' => [Rule::in(ConfigureLoginGuard::FIREWALLS)],
            'block' => [Rule::in(ConfigureLoginGuard::BLOCK)],
            'ignore' => ['array', 'max:100'],
            'ignore.*' => ['string', function (string $attribute, mixed $value, \Closure $fail) {
                if (! ConfigureLoginGuard::validAddress(trim((string) $value))) {
                    $fail("\"{$value}\" is not an IP address or a network (for example 203.0.113.5 or 10.0.0.0/8).");
                }
            }],
        ];
    }

    protected $validationAttributes = [
        'maxRetry' => 'failed logins', 'findMinutes' => 'time window', 'banMinutes' => 'ban time', 'ignore' => 'never ban list',
    ];

    public function updatedPerPage(): void
    {
        $this->resetPage();
    }

    /** Runs on load (wire:init): reads the state of the server when the last check is old. */
    public function checkIfStale(): void
    {
        $checkedAt = $this->server->settings->exposure_checked_at;
        if ($checkedAt === null || $checkedAt->lt(now()->subMinutes(Index::STALE_AFTER_MINUTES))) {
            $this->check();
        }
    }

    public function check(): void
    {
        $this->authorize('update', $this->server);
        if ($this->server->isFunctional()) {
            CheckExposure::run($this->server);
            $this->server->settings->refresh();
        }
    }

    /** Saves the chosen guard and applies it on the server. */
    public function apply(string $guard): void
    {
        try {
            $this->authorize('update', $this->server);
            if (! in_array($guard, ConfigureLoginGuard::GUARDS, true)) {
                return;
            }
            $touchesServer = $guard === 'fail2ban' || $this->guard === 'fail2ban';
            if ($touchesServer && ! $this->server->isFunctional()) {
                $this->dispatch('error', 'Coolify cannot reach this server. Validate the connection first.');

                return;
            }
            $settings = [];
            if ($guard === 'fail2ban') {
                $this->validate();
                $settings = $this->formSettings();
            }

            ConfigureLoginGuard::run($this->server, $guard, $settings);
            auditLog('ui.server.login_guard.updated', [
                'team_id' => $this->server->team_id,
                'server_uuid' => $this->server->uuid,
                'server_name' => $this->server->name,
                'login_guard' => $guard,
            ]);
            if ($touchesServer) {
                CheckExposure::run($this->server);
            }
            $this->server->settings->refresh();
            $this->syncData();
            $this->dispatch('success', match ($guard) {
                'fail2ban' => 'fail2ban protects SSH on this server.',
                'external' => 'Login Guard set to External firewall.',
                default => 'Login Guard turned off.',
            });
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            handleError($e, $this);
        }
    }

    /** The Save of the unsaved-changes bar: applies the fail2ban settings on the server. */
    public function save(): void
    {
        $this->apply('fail2ban');
    }

    /** Bans the address of the dialog. Never the address of Coolify or the server itself: that locks Coolify out. */
    public function ban(): void
    {
        $this->authorize('update', $this->server);
        $address = trim($this->banAddress);
        $fail2ban = ServerExposure::fail2ban($this->server);
        $self = data_get($this->server->settings->exposure_check_result, 'self');
        $this->resetErrorBag();
        $error = match (true) {
            ! ConfigureLoginGuard::validAddress($address) => 'Enter an IP address or a network, for example 203.0.113.5 or 203.0.113.0/24.',
            IpUtils::checkIp('127.0.0.1', $address) || IpUtils::checkIp('::1', $address) => 'This is the server itself.',
            filled($self) && IpUtils::checkIp($self, $address) => 'This is the address of Coolify. A ban stops Coolify from managing this server.',
            default => null,
        };
        if ($error !== null) {
            $this->addError('banAddress', $error);

            return;
        }
        if (! in_array($this->banJail, $fail2ban['jails'] ?: ['sshd'], true)) {
            $this->addError('banJail', 'This jail is not on the server.');

            return;
        }
        $seconds = $this->banFor === 'jail' ? null : (int) $this->banFor;
        if ($seconds !== null && ! array_key_exists($seconds, ManageFail2banBan::DURATIONS)) {
            $this->addError('banFor', 'Choose a ban time.');

            return;
        }

        try {
            ManageFail2banBan::run($this->server, 'ban', $address, $this->banJail, $seconds);
            $ended = 0;
            if ($this->banEndSessions) {
                foreach (ServerExposure::sessions($this->server) as $session) {
                    if (! $session['coolify'] && $session['from'] !== null && IpUtils::checkIp($session['from'], $address)) {
                        $ended += (int) TerminateSshSession::run($this->server, $session['pid'], $session['user']);
                    }
                }
            }
            auditLog('ui.server.login_guard.banned', [
                'team_id' => $this->server->team_id,
                'server_uuid' => $this->server->uuid,
                'server_name' => $this->server->name,
                'ip' => $address,
                'jail' => $this->banJail,
            ]);
            CheckExposure::run($this->server);
            $this->server->settings->refresh();
            $this->reset('banOpen', 'banAddress', 'banFor');
            $this->dispatch('success', "{$address} is banned.".($ended > 0 ? " {$ended} SSH ".str('session')->plural($ended).' ended.' : ''));
        } catch (\Throwable $e) {
            handleError($e, $this);
        }
    }

    public function unban(string $ip, string $jail = 'sshd'): void
    {
        try {
            $this->authorize('update', $this->server);
            ManageFail2banBan::run($this->server, 'unban', $ip, $jail);
            auditLog('ui.server.login_guard.unbanned', [
                'team_id' => $this->server->team_id,
                'server_uuid' => $this->server->uuid,
                'server_name' => $this->server->name,
                'ip' => $ip,
                'jail' => $jail,
            ]);
            CheckExposure::run($this->server);
            $this->server->settings->refresh();
            $this->dispatch('success', "{$ip} is no longer banned.");
        } catch (\Throwable $e) {
            handleError($e, $this);
        }
    }

    /** Adds a banned address to the never-ban list of the Coolify jail, applies it and removes the ban. */
    public function allow(string $ip, string $jail = 'sshd'): void
    {
        try {
            $this->authorize('update', $this->server);
            if ($this->guard !== 'fail2ban' || ! ConfigureLoginGuard::validAddress($ip)) {
                return;
            }
            $settings = [...ConfigureLoginGuard::DEFAULTS, ...(array) ($this->server->settings->login_guard_settings ?? [])];
            $settings['ignore'] = array_values(array_unique([...(array) $settings['ignore'], $ip]));
            ConfigureLoginGuard::run($this->server, 'fail2ban', $settings);
            ManageFail2banBan::run($this->server, 'unban', $ip, $jail);
            auditLog('ui.server.login_guard.allowed', [
                'team_id' => $this->server->team_id,
                'server_uuid' => $this->server->uuid,
                'server_name' => $this->server->name,
                'ip' => $ip,
            ]);
            CheckExposure::run($this->server);
            $this->server->settings->refresh();
            $this->syncData();
            $this->dispatch('success', "{$ip} is never banned from now on.");
        } catch (\Throwable $e) {
            handleError($e, $this);
        }
    }

    public function render(): View
    {
        $fail2ban = ServerExposure::fail2ban($this->server);

        // The banned addresses, the newest ban first, paged as the Recent activity table of the server Overview.
        $banned = collect($fail2ban['banned'])->sortByDesc('since')->values()->all();
        $this->perPage = max(1, min(100, $this->perPage));
        $lastPage = max(1, (int) ceil(count($banned) / $this->perPage));
        $page = max(1, min((int) $this->getPage(), $lastPage));
        if ($page !== (int) $this->getPage()) {
            $this->setPage($page);
        }

        return view('livewire.server.security.login-guard', [
            'ssh' => ServerExposure::ssh($this->server),
            'fail2ban' => $fail2ban,
            'banned' => new LengthAwarePaginator(array_slice($banned, ($page - 1) * $this->perPage, $this->perPage), count($banned), $this->perPage, $page),
        ]);
    }
}
