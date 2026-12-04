<?php

use App\Actions\Server\CheckExposure;
use App\Actions\Server\ConfigureLoginGuard;
use App\Actions\Server\ManageFail2banBan;
use App\Actions\Server\TerminateSshSession;
use App\Livewire\Server\Security\LoginGuard;
use App\Models\InstanceSettings;
use App\Models\PrivateKey;
use App\Models\Server;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Server::flushIdentityMap();
    Storage::fake('ssh-keys');
    $this->withoutVite();
    InstanceSettings::forceCreate(['id' => 0]);

    $this->team = Team::factory()->create();
    $this->admin = User::factory()->create();
    $this->team->members()->attach($this->admin, ['role' => 'admin']);
    $this->server = Server::factory()->create([
        'team_id' => $this->team->id,
        'private_key_id' => PrivateKey::factory()->create(['team_id' => $this->team->id])->id,
    ]);
    $this->server->settings->forceFill(['is_reachable' => true, 'is_usable' => true, 'exposure_checked_at' => now()])->saveQuietly();
    $this->actingAs($this->admin);
    session(['currentTeam' => $this->team]);
});

it('writes the sshd jail with the settings and never bans Coolify', function () {
    $settings = ConfigureLoginGuard::normalize(['max_retry' => 4, 'ban_minutes' => 120, 'repeat' => false, 'ignore' => ['10.0.0.0/8', ' 203.0.113.9 ', '']]);

    expect(ConfigureLoginGuard::jail($settings, ['22', '2222'], '192.168.1.50'))->toBe(<<<'CONF'
        # Managed by Coolify (Security > Login Guard). Coolify overwrites changes to this file.
        [sshd]
        enabled = true
        port = 22,2222
        backend = __BACKEND__
        maxretry = 4
        findtime = 10m
        bantime = 120m
        bantime.increment = false
        banaction = __BANACTION__
        ignoreip = 127.0.0.1/8 ::1 192.168.1.50 10.0.0.0/8 203.0.113.9

        CONF);

    $commands = implode("\n", ConfigureLoginGuard::enableCommands($settings, ['22'], null));
    expect($commands)->toContain('apt-get install -y fail2ban python3-systemd')
        ->toContain('fw=auto;')
        ->toContain('tee /etc/fail2ban/jail.d/coolify-sshd.local')
        ->toContain('tee /etc/fail2ban/fail2ban.d/coolify.local')
        ->toContain('fail2ban-client set dbpurgeage 2592000')
        // A second apply must work on a running fail2ban, and a changed firewall needs the jails to start again.
        ->toContain('fail2ban-client ping >/dev/null 2>&1 || systemctl start fail2ban')
        ->toContain('fail2ban-client reload --restart')
        ->toContain('fail2ban-client status sshd')
        ->not->toContain('recidive')
        ->and(ConfigureLoginGuard::disableCommands()[0])->toBe('rm -f /etc/fail2ban/jail.d/coolify-sshd.local /etc/fail2ban/fail2ban.d/coolify.local');
});

it('bans repeat offenders longer, and forever after a number of bans', function () {
    $settings = ConfigureLoginGuard::normalize(['repeat_factor' => '3', 'repeat_max_minutes' => '43200', 'forever_after' => '5', 'block' => 'all', 'firewall' => 'nftables']);
    $jail = ConfigureLoginGuard::jail($settings, ['22'], null);

    expect($jail)->toContain("bantime.increment = true\nbantime.multipliers = 1 3 9 27 81 243 729 2187 6561 19683 59049 177147\nbantime.maxtime = 43200m\nbanaction = __BANACTION_ALL__\n")
        ->toContain("[recidive]\nenabled = true\nbackend = auto\nfilter = recidive\nlogpath = /var/log/fail2ban.log\nmaxretry = 5\nfindtime = 30d\nbantime = -1\nbantime.increment = false\nbanaction = __BANACTION_ALL__\n")
        ->and(implode("\n", ConfigureLoginGuard::enableCommands($settings, ['22'], null)))
        ->toContain('fw=nftables;')
        ->toContain('fail2ban-client set dbpurgeage 2592000')
        ->toContain('fail2ban-client get logtarget')
        ->toContain('fail2ban-client status recidive')
        // The same ban time each time still bans forever after a number of bans.
        ->and(ConfigureLoginGuard::jail(ConfigureLoginGuard::normalize(['repeat' => false, 'forever_after' => 5]), ['22'], null))
        ->toContain("bantime.increment = false\n")
        ->toContain("[recidive]\n");
});

it('keeps the settings in their limits and rejects a wrong address or choice', function (array $settings) {
    expect(ConfigureLoginGuard::normalize(['max_retry' => 0, 'find_minutes' => 99999, 'ban_minutes' => -5, 'protect' => ['proxy-auth']]))
        ->toBe([
            'max_retry' => 1, 'find_minutes' => 1440, 'ban_minutes' => 1,
            'repeat' => true, 'repeat_factor' => 2, 'repeat_max_minutes' => 10080, 'forever_after' => 0,
            'firewall' => 'auto', 'block' => 'ports', 'ignore' => [],
        ])
        ->and(ConfigureLoginGuard::validAddress('2001:db8::/32'))->toBeTrue()
        ->and(ConfigureLoginGuard::validAddress('10.0.0.0/33'))->toBeFalse()
        ->and(ConfigureLoginGuard::validAddress('example.com; rm -rf /'))->toBeFalse();

    ConfigureLoginGuard::normalize($settings);
})->with([
    'address' => [['ignore' => ['10.0.0.1; reboot']]],
    'firewall' => [['firewall' => 'ufw; reboot']],
    'factor' => [['repeat_factor' => 7]],
])->throws(InvalidArgumentException::class);

it('shows the page with the guard of the server', function () {
    $this->get(route('server.security.login-guard', ['server_uuid' => $this->server->uuid]))
        ->assertOk()
        ->assertSee('id="server-login-guard-section"', false)
        ->assertSee('data-guard="fail2ban"', false)
        ->assertSee('Install and turn on')
        ->assertSee('Not checked yet.');
});

it('turns fail2ban on with the settings and reads the server again', function () {
    ConfigureLoginGuard::shouldRun()->once()->withArgs(fn (Server $server, string $guard, array $settings) => $guard === 'fail2ban'
        && ConfigureLoginGuard::normalize($settings) === [
            'max_retry' => 3, 'find_minutes' => 10, 'ban_minutes' => 60,
            'repeat' => true, 'repeat_factor' => 5, 'repeat_max_minutes' => 43200, 'forever_after' => 3,
            'firewall' => 'iptables', 'block' => 'all', 'ignore' => ['203.0.113.9', '10.0.0.0/8'],
        ]);
    CheckExposure::shouldRun()->once();

    Livewire::test(LoginGuard::class, ['server_uuid' => $this->server->uuid])
        ->assertSet('growth', '2')
        ->assertSet('ignore', [])
        ->set('maxRetry', 3)
        ->set('growth', '5')->set('repeatMax', '43200')->set('foreverAfter', '3')
        ->set('firewall', 'iptables')->set('block', 'all')
        ->set('ignore', ['203.0.113.9', ' 10.0.0.0/8 '])
        ->call('apply', 'fail2ban')
        ->assertHasNoErrors()
        ->assertDispatched('success');
});

it('applies a change with the unsaved-changes bar when fail2ban is on', function () {
    Livewire::test(LoginGuard::class, ['server_uuid' => $this->server->uuid])
        ->assertDontSee('You have changes that haven')
        ->assertSee('Install and turn on');

    $this->server->settings->forceFill(['login_guard' => 'fail2ban'])->saveQuietly();
    ConfigureLoginGuard::shouldRun()->once()->withArgs(fn (Server $server, string $guard, array $settings) => $guard === 'fail2ban' && $settings['max_retry'] === 8);
    CheckExposure::shouldRun()->once();

    Livewire::test(LoginGuard::class, ['server_uuid' => $this->server->uuid])
        ->assertSee('You have changes that haven')
        ->assertSee('wire:click="save"', false)
        ->assertSet('savedSettings.maxRetry', 5)
        ->assertDontSee('Save and apply')
        ->set('maxRetry', 8)
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('success');
});

it('does not apply fail2ban with a wrong address or on an unreachable server', function () {
    ConfigureLoginGuard::shouldRun()->never();

    Livewire::test(LoginGuard::class, ['server_uuid' => $this->server->uuid])
        ->set('ignore', ['10.0.0.0/8', 'not-an-address'])
        ->call('apply', 'fail2ban')
        ->assertHasErrors('ignore.1')
        // A choice must be one of the list.
        ->set('ignore', [])->set('growth', '7')
        ->call('apply', 'fail2ban')
        ->assertHasErrors('growth')
        // A longest ban that is not longer than the ban time cannot grow.
        ->set('growth', '2')->set('banMinutes', 1440)->set('repeatMax', '1440')
        ->call('apply', 'fail2ban')
        ->assertHasErrors('repeatMax')
        ->set('growth', 'same')->set('firewall', 'ufw')
        ->call('apply', 'fail2ban')
        ->assertHasErrors('firewall');

    $this->server->settings->forceFill(['is_reachable' => false])->saveQuietly();
    Livewire::test(LoginGuard::class, ['server_uuid' => $this->server->uuid])
        ->call('apply', 'fail2ban')
        ->assertDispatched('error');
});

it('shows the banned addresses in pages and the SSH login as a circuit', function () {
    $bans = collect(range(1, 12))->map(fn (int $i) => [
        'ip' => "203.0.113.{$i}", 'jail' => $i === 2 ? 'recidive' : 'sshd', 'since' => now()->subMinutes($i)->toIso8601ZuluString(), 'until' => $i === 3 ? null : now()->addMinutes(60 - $i)->toIso8601ZuluString(),
        'permanent' => $i === 3, 'failures' => $i === 4 ? 0 : 5, 'count' => $i === 1 ? 4 : 1, 'match' => $i === 1 ? 'Failed password for invalid user admin from 203.0.113.1 port 52114 ssh2' : null,
    ])->all();
    $this->server->settings->forceFill(['login_guard' => 'fail2ban', 'exposure_check_result' => [
        'ssh' => ['port' => ['22'], 'permitrootlogin' => 'yes', 'passwordauthentication' => 'yes'], 'failed_logins' => 1284,
        'fail2ban' => ['installed' => true, 'running' => true, 'jail' => true, 'total_banned' => 214, 'jails' => ['sshd', 'recidive'], 'banned' => $bans],
    ]])->saveQuietly();

    Livewire::test(LoginGuard::class, ['server_uuid' => $this->server->uuid])
        ->assertDontSee('since fail2ban started')
        ->assertSee('data-banned="203.0.113.1"', false)
        ->assertDontSee('data-banned="203.0.113.11"', false)
        ->assertSeeInOrder(['203.0.113.1', '4×', 'Last match', 'Failed password for invalid user admin from 203.0.113.1 port 52114 ssh2'])
        ->assertSeeInOrder(['Address', 'Trigger', 'Failures', 'Bans', 'Banned', 'Time left'])
        ->assertSee('Until unbanned')
        // 59 of 61 minutes left: green. A ban without an end: a full bar.
        ->assertSeeInOrder(['data-banned="203.0.113.1"', 'data-time-left="success"', 'data-banned="203.0.113.3"', 'width: 100%'], false)
        ->assertSee('data-trigger="automatic"', false)
        ->assertSeeInOrder(['data-banned="203.0.113.4"', 'data-trigger="manual"', 'Manual'], false)
        ->assertSee('Ban an address')
        ->assertSee('data-password="root"', false)
        ->assertSee('A password · 1,284 failed in 24 h')
        ->assertSee('logs in, also as root')
        ->assertSee('fail2ban bans an address after 5 failed logins in 10 minutes.')
        ->call('nextPage')
        ->assertSee('data-banned="203.0.113.11"', false);

    $this->server->settings->forceFill(['login_guard' => 'none', 'exposure_check_result' => [
        'ssh' => ['port' => ['2222'], 'permitrootlogin' => 'no', 'passwordauthentication' => 'no'], 'failed_logins' => 0,
    ]])->saveQuietly();

    Livewire::test(LoginGuard::class, ['server_uuid' => $this->server->uuid])
        ->assertSee('data-password="off"', false)
        ->assertSee('Port 2222')
        ->assertSee('no root')
        ->assertSee('fail2ban is not on.');
});

it('sets an external firewall without a change on the server', function () {
    CheckExposure::shouldRun()->never();

    Livewire::test(LoginGuard::class, ['server_uuid' => $this->server->uuid])
        ->call('apply', 'external')
        ->assertSet('guard', 'external')
        ->assertDispatched('success')
        ->call('apply', 'unknown')
        ->assertSet('guard', 'external');

    expect($this->server->settings->fresh()->login_guard)->toBe('external');
});

it('does not unban something that is not an address', function () {
    CheckExposure::shouldRun()->never();

    Livewire::test(LoginGuard::class, ['server_uuid' => $this->server->uuid])
        ->call('unban', '203.0.113.5; reboot')
        ->assertDispatched('error')
        ->call('unban', '203.0.113.5', 'sshd; reboot')
        ->assertDispatched('error');
});

it('builds the ban commands', function () {
    expect(ManageFail2banBan::commands('unban', '203.0.113.5', 'recidive', null))->toBe(['fail2ban-client set recidive unbanip 203.0.113.5'])
        ->and(ManageFail2banBan::commands('ban', '203.0.113.0/24', 'sshd', null))->toBe(['fail2ban-client set sshd banip 203.0.113.0/24'])
        ->and(ManageFail2banBan::commands('ban', '203.0.113.5', 'sshd', 86400)[0])
        ->toContain('old=$(fail2ban-client get sshd bantime)')
        ->toContain('fail2ban-client set sshd bantime 86400')
        ->toContain('fail2ban-client set sshd banip 203.0.113.5')
        ->toContain('fail2ban-client set sshd bantime "$old"');

    (new ManageFail2banBan)->handle($this->server, 'ban', '203.0.113.5', 'sshd', 300);
})->throws(InvalidArgumentException::class, 'Not a ban time.');

it('bans an address by hand and ends its SSH sessions', function () {
    $this->server->settings->forceFill(['login_guard' => 'fail2ban', 'exposure_check_result' => [
        'self' => '10.0.0.2',
        'sessions' => [
            ['pid' => 48213, 'user' => 'root', 'tty' => 'pts/0', 'seconds' => 60, 'from' => '203.0.113.42', 'port' => 52144, 'type' => 'interactive', 'idle' => 5, 'running' => 'htop', 'auth' => null],
            ['pid' => 9813, 'user' => 'root', 'tty' => null, 'seconds' => 600, 'from' => '10.0.0.2', 'port' => 51000, 'type' => 'commands', 'idle' => null, 'running' => null, 'auth' => null],
        ],
        'fail2ban' => ['installed' => true, 'running' => true, 'jail' => true, 'total_banned' => 0, 'jails' => ['sshd'], 'banned' => []],
    ]])->saveQuietly();
    ManageFail2banBan::shouldRun()->once()->withArgs(fn (Server $server, string $operation, string $address, string $jail, ?int $seconds) => [$operation, $address, $jail, $seconds] === ['ban', '203.0.113.0/24', 'sshd', 86400]);
    TerminateSshSession::shouldRun()->once()->withArgs(fn (Server $server, int $pid, string $user) => $pid === 48213)->andReturn(true);
    CheckExposure::shouldRun()->once();

    Livewire::test(LoginGuard::class, ['server_uuid' => $this->server->uuid])
        // Never the address of Coolify, the server itself, a network with one of them, or something that is not an address.
        ->set('banAddress', '10.0.0.2')->call('ban')->assertHasErrors('banAddress')
        ->set('banAddress', '10.0.0.0/8')->call('ban')->assertHasErrors('banAddress')
        ->set('banAddress', '127.0.0.1')->call('ban')->assertHasErrors('banAddress')
        ->set('banAddress', '300')->call('ban')->assertHasErrors('banAddress')
        ->set('banAddress', '203.0.113.0/24')->set('banJail', 'nginx')->call('ban')->assertHasErrors('banJail')
        ->set('banJail', 'sshd')->set('banFor', '300')->call('ban')->assertHasErrors('banFor')
        ->set('banFor', '86400')->set('banOpen', true)
        ->call('ban')
        ->assertHasNoErrors()
        ->assertSet('banOpen', false)
        ->assertSet('banAddress', '')
        ->assertDispatched('success');
});

it('adds a banned address to the never ban list and unbans it', function () {
    $this->server->settings->forceFill(['login_guard' => 'fail2ban', 'login_guard_settings' => ['max_retry' => 4, 'find_minutes' => 10, 'ban_minutes' => 60, 'ignore' => ['10.0.0.0/8']]])->saveQuietly();
    ConfigureLoginGuard::shouldRun()->once()->withArgs(fn (Server $server, string $guard, array $settings) => $guard === 'fail2ban' && $settings['max_retry'] === 4 && $settings['ignore'] === ['10.0.0.0/8', '203.0.113.5']);
    ManageFail2banBan::shouldRun()->once()->withArgs(fn (Server $server, string $operation, string $address, string $jail) => [$operation, $address, $jail] === ['unban', '203.0.113.5', 'sshd']);
    CheckExposure::shouldRun()->once();

    Livewire::test(LoginGuard::class, ['server_uuid' => $this->server->uuid])
        ->call('allow', '203.0.113.5', 'sshd')
        ->assertDispatched('success');
});

it('shows the presets, the values of the rule as fields, and the other settings under them', function () {
    Livewire::test(LoginGuard::class, ['server_uuid' => $this->server->uuid])
        ->assertSeeInOrder(['Presets', 'Relaxed', 'Balanced', 'Strict', 'Custom', 'Failed logins', 'Within', 'Ban for', 'Repeat bans', 'Longest ban', 'Ban forever',
            'Block on', 'Firewall', 'Never ban'])
        ->assertDontSee('What to protect')
        ->assertSee('data-preset="strict"', false)
        ->assertDontSee('Proxy basic auth')
        ->assertDontSee('Design preview')
        ->assertDontSee('ui-inline-select', false)
        ->assertDontSee('Send a message on new bans')
        ->assertDontSee('Add my current IP')
        ->assertDontSee('since fail2ban started')
        ->assertDontSee('data-guard-active', false);
});
