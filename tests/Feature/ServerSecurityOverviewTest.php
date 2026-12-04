<?php

use App\Livewire\Server\Security\Index;
use App\Models\InstanceSettings;
use App\Models\PrivateKey;
use App\Models\Server;
use App\Models\ServerHostScan;
use App\Models\SslCertificate;
use App\Models\Team;
use App\Models\User;
use App\Support\ServerSecurityAttention;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Server::flushIdentityMap();
    Storage::fake('ssh-keys');
    $this->withoutVite();
    config(['constants.ssh.host_key_checking' => 'warn']);
    InstanceSettings::forceCreate(['id' => 0]);

    $this->team = Team::factory()->create();
    $this->admin = User::factory()->create();
    $this->team->members()->attach($this->admin, ['role' => 'admin']);
    $this->server = Server::factory()->create([
        'team_id' => $this->team->id,
        'private_key_id' => PrivateKey::factory()->create(['team_id' => $this->team->id])->id,
    ]);
    $this->server->settings->forceFill(['is_reachable' => true, 'is_usable' => true])->saveQuietly();
    $this->server->sslCertificates()->where('is_ca_certificate', true)->delete();
    $this->actingAs($this->admin);
    session(['currentTeam' => $this->team]);
});

/** The result of an exposure check: SSH open to all networks, plus the given published ports and settings. */
function securityExposure(Server $server, array $ssh = [], array $published = [], array $fail2ban = [], int $failed = 0): Server
{
    $server->settings->forceFill(['exposure_checked_at' => now(), 'exposure_check_result' => [
        'self' => '192.168.1.50', 'has_ss' => true,
        'listeners' => [['proto' => 'tcp', 'address' => '0.0.0.0', 'interface' => null, 'port' => 22, 'process' => 'sshd']],
        'published' => $published,
        'ssh' => ['port' => ['22'], 'permitrootlogin' => 'prohibit-password', 'passwordauthentication' => 'no', ...$ssh],
        'firewall' => null, 'failed_logins' => $failed, 'sessions' => [],
        'fail2ban' => ['installed' => false, 'running' => false, 'jail' => false, 'total_banned' => null, 'banned' => [], ...$fail2ban],
    ]])->saveQuietly();

    return $server->fresh();
}

function securityAttentionKeys(Server $server): array
{
    return collect(ServerSecurityAttention::for($server->fresh())['items'])->map(fn (array $item) => $item['tone'].' '.$item['key'])->all();
}

it('has nothing to fix on a new and on a safe server', function () {
    expect(securityAttentionKeys($this->server))->toBe([]);

    SslCertificate::create(['server_id' => $this->server->id, 'common_name' => 'Coolify CA', 'is_ca_certificate' => true, 'ssl_certificate' => 'cert', 'ssl_private_key' => 'key', 'valid_until' => now()->addYears(10)]);

    expect(securityAttentionKeys(securityExposure($this->server)))->toBe([]);
});

it('lists what to fix, most urgent first', function () {
    $this->server->settings->forceFill([
        'patch_checked_at' => now(), 'patch_check_result' => ['total_updates' => 5, 'security_updates' => 2],
        'ssh_host_key' => 'ssh-ed25519 AAAAold', 'ssh_host_key_pending' => 'ssh-ed25519 AAAAnew',
    ])->saveQuietly();
    ServerHostScan::create([
        'server_id' => $this->server->id, 'summary' => ['critical' => 3, 'high' => 12],
        'eol' => ['name' => 'Ubuntu', 'version' => '18.04'], 'scanned_at' => now(),
    ]);
    SslCertificate::create(['server_id' => $this->server->id, 'common_name' => 'Coolify CA', 'is_ca_certificate' => true, 'ssl_certificate' => 'cert', 'ssl_private_key' => 'key', 'valid_until' => now()->addDays(10)]);
    $server = securityExposure($this->server, ['permitrootlogin' => 'yes', 'passwordauthentication' => 'yes'], [
        ['proto' => 'tcp', 'address' => '0.0.0.0', 'port' => 5432, 'container' => 'db'],
        ['proto' => 'tcp', 'address' => '0.0.0.0', 'port' => 2375, 'container' => 'dind'],
    ], failed: 1234);

    $items = collect(ServerSecurityAttention::for($server)['items'])->keyBy('key');

    expect(securityAttentionKeys($server))->toEqualCanonicalizing([
        'error host-key', 'error host-critical', 'error os-eol', 'error docker-api', 'error ssh-password',
        'warning ca', 'warning ports', 'info patches',
    ])
        ->and(collect(securityAttentionKeys($server))->map(fn ($key) => explode(' ', $key)[0])->all())->toBe(['error', 'error', 'error', 'error', 'error', 'warning', 'warning', 'info'])
        ->and($items['ports']['title'])->toBe('1 database port open to all networks')
        ->and($items['ports']['reason'])->toContain('5432 (PostgreSQL)')->toContain('Ignore this if a firewall in front of the server blocks it.')
        ->and($items['ssh-password']['title'])->toBe('Root can log in over SSH with a password')
        ->and($items['ssh-password']['reason'])->toContain('1,234 failed logins in the last 24 hours.')
        ->and($items['ssh-password']['href'])->toBe(route('server.security.login-guard', ['server_uuid' => $server->uuid]));
});

it('follows the Login Guard for the SSH items', function () {
    $server = securityExposure($this->server, ['passwordauthentication' => 'yes']);
    expect(securityAttentionKeys($server))->toBe(['warning ssh-password']);

    // An external firewall: the user said that SSH is not open to everyone.
    $server->settings->forceFill(['login_guard' => 'external'])->saveQuietly();
    expect(securityAttentionKeys($server))->toBe([]);

    // fail2ban that does not run protects nothing.
    $server->settings->forceFill(['login_guard' => 'fail2ban'])->saveQuietly();
    expect(securityAttentionKeys($server))->toBe(['warning login-guard', 'warning ssh-password']);

    $server = securityExposure($this->server, ['passwordauthentication' => 'yes'], fail2ban: ['installed' => true, 'running' => true, 'jail' => true]);
    expect(securityAttentionKeys($server))->toBe([]);
});

it('shows the state of each SSH session', function () {
    $result = securityExposure($this->server)->settings->exposure_check_result;
    $result['sessions'] = [
        ['pid' => 258413, 'user' => 'deploy', 'tty' => 'pts/0', 'seconds' => 900, 'from' => '203.0.113.77', 'port' => 40022, 'type' => 'interactive', 'idle' => 720, 'running' => 'htop', 'auth' => null],
        ['pid' => 51010, 'user' => 'backup', 'tty' => null, 'seconds' => 190, 'from' => '198.51.100.7', 'port' => 40312, 'type' => 'sftp', 'idle' => 0, 'running' => '/usr/lib/openssh/sftp-server', 'auth' => null],
    ];
    $this->server->settings->forceFill(['exposure_check_result' => $result])->saveQuietly();

    Livewire::test(Index::class, ['server_uuid' => $this->server->uuid])
        ->assertSeeInOrder(['Authentication', 'Type', 'State', 'Connected'])
        ->assertSee('Idle 12 min')
        ->assertSee('Active');
});

it('says when the port check failed', function () {
    $this->server->settings->forceFill(['exposure_check_error' => 'Permission denied', 'exposure_checked_at' => now()])->saveQuietly();

    expect(securityAttentionKeys($this->server))->toBe(['warning exposure-check']);
});

it('ignores and restores an item, with the list of the server Overview', function () {
    securityExposure($this->server, ['passwordauthentication' => 'yes']);

    $component = Livewire::test(Index::class, ['server_uuid' => $this->server->uuid])
        ->assertSee('data-attention="ssh-password"', false)
        ->call('ignoreAttention', 'ssh-password')
        ->assertDontSee('data-attention="ssh-password"', false)
        ->assertSee('data-ignored="ssh-password"', false)
        ->assertSee('data-testid="server-security-all-good"', false);

    expect(array_keys($this->server->settings->fresh()->ignored_attention))->toBe(['ssh-password']);

    $component->call('ignoreAttention', 'not-an-item')->call('restoreAttention', 'ssh-password')
        ->assertSee('data-attention="ssh-password"', false);

    expect($this->server->settings->fresh()->ignored_attention)->toBeNull();
});

it('keeps the action required list of the server Overview', function () {
    $this->server->settings->forceFill(['patch_checked_at' => now(), 'patch_check_result' => ['total_updates' => 5, 'security_updates' => 2]])->saveQuietly();

    $this->get(route('server.show', ['server_uuid' => $this->server->uuid]))
        ->assertOk()
        ->assertSee('id="server-attention-section"', false)
        ->assertSee('data-attention="patches"', false)
        ->assertSee('data-attention-tab="ignored"', false);
});

it('keeps the CA certificate on its own page', function () {
    $this->get(route('server.ca-certificate', ['server_uuid' => $this->server->uuid]))
        ->assertOk()
        ->assertDontSee('server-security-attention-section', false);
});

it('has terminal access as a field of General', function () {
    $this->get(route('server.security.terminal-access', ['server_uuid' => $this->server->uuid]))
        ->assertRedirect(route('server.general', ['server_uuid' => $this->server->uuid]).'#server-configuration-section');

    $this->get(route('server.general', ['server_uuid' => $this->server->uuid]))
        ->assertOk()
        ->assertSee('data-terminal-access="on"', false)
        ->assertSee('Turn off terminal access?');

    $this->get(route('server.security', ['server_uuid' => $this->server->uuid]))
        ->assertOk()
        ->assertDontSee('data-terminal-access', false);

    $this->server->settings->forceFill(['is_terminal_enabled' => false])->saveQuietly();
    $this->get(route('server.command', ['server_uuid' => $this->server->uuid]))
        ->assertOk()
        ->assertSee('Terminal access is off')
        ->assertSee('data-terminal-access="off"', false)
        ->assertSee(route('server.general', ['server_uuid' => $this->server->uuid]).'#server-configuration-section', false);
});

it('has the scanner on its own page and the findings on Vulnerabilities', function () {
    $route = ['server_uuid' => $this->server->uuid];

    $this->get(route('server.security.scanner', $route))
        ->assertOk()
        ->assertSee('id="server-image-scanning-section"', false)
        ->assertSee('Package list time limit')
        ->assertSee('uc-card', false)
        ->assertSee('Vulnerability check')
        ->assertDontSee('1 · ')
        ->assertSee('server-scanner-database-section', false)
        ->assertDontSee('The scanner is off for');

    $this->get(route('server.security.vulnerabilities', $route))
        ->assertOk()
        ->assertSee('The scanner is off for')
        ->assertSee(route('server.security.scanner', $route), false)
        ->assertDontSee('id="server-image-scanning-section"', false);
});
