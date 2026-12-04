<?php

use App\Actions\Server\CheckExposure;
use App\Actions\Server\TerminateSshSession;
use App\Livewire\Server\Security\Index;
use App\Models\InstanceSettings;
use App\Models\PrivateKey;
use App\Models\Server;
use App\Models\Team;
use App\Models\User;
use App\Support\ServerExposure;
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
});

/** Output of CheckExposure::COMMANDS on a real Coolify host (ss, ps and docker ps lines shortened). */
function exposureOutput(array $override = []): string
{
    $sections = array_merge([
        'self' => ['192.168.1.50 51617 192.168.1.99 22'],
        'ss' => ['/usr/bin/ss'],
        'listen' => [
            'udp UNCONN 0      0      100.100.100.99:53    0.0.0.0:* users:(("netbird",pid=588,fd=22))',
            'udp UNCONN 0      0             0.0.0.0:443   0.0.0.0:* users:(("docker-proxy",pid=1422,fd=8))',
            'tcp LISTEN 0      4096          0.0.0.0:6379  0.0.0.0:* users:(("docker-proxy",pid=1364,fd=8))',
            'tcp LISTEN 0      128           0.0.0.0:22    0.0.0.0:* users:(("sshd",pid=611,fd=6))',
            'tcp LISTEN 0      4096          0.0.0.0:443   0.0.0.0:* users:(("docker-proxy",pid=1409,fd=8))',
            'tcp LISTEN 0      4096          0.0.0.0:8080  0.0.0.0:* users:(("docker-proxy",pid=1434,fd=8))',
            'tcp LISTEN 0      4096        127.0.0.1:5433  0.0.0.0:* users:(("postgres",pid=90,fd=5))',
            'tcp LISTEN 0      4096       10.0.0.5:9100  0.0.0.0:* users:(("node_exporter",pid=91,fd=3))',
            'tcp LISTEN 0      128              [::]:22       [::]:* users:(("sshd",pid=611,fd=7))',
        ],
        'docker' => [
            "coolify-proxy\t0.0.0.0:80->80/tcp, 0.0.0.0:443->443/tcp, 0.0.0.0:8080->8080/tcp, 0.0.0.0:443->443/udp",
            "coolify\t8443/tcp, 0.0.0.0:6001-6002->6001-6002/tcp, 0.0.0.0:8000->8080/tcp",
            "coolify-redis\t0.0.0.0:6379->6379/tcp",
        ],
        'sshd' => ['port 22', 'permitrootlogin yes', 'pubkeyauthentication yes', 'passwordauthentication yes', 'kbdinteractiveauthentication no', 'maxauthtries 6'],
        'ufw' => [],
        'firewalld' => [],
        'iptables' => ['-P INPUT ACCEPT'],
        'journal' => ['/usr/bin/journalctl'],
        'failed' => ['37'],
        'now' => ['1794650000 2026-11-14 10:13:20'],
        'procs' => [
            '    611       1 ?        Ss   900000 sshd: /usr/sbin/sshd -D [listener] 0 of 10-100 startups',
            '   9813     611 ?        Ss     4200 sshd: root@notty',
            ' 258360     611 ?        Ss       61 sshd-session: deploy [priv]',
            ' 258413  258360 ?        S        61 sshd-session: deploy@pts/0',
            ' 258414  258413 pts/0    Ss       61 -bash',
            ' 258500  258414 pts/0    S+       40 htop',
            '  30110     611 ?        S     18400 sshd-session: ops@notty',
            '  51010     611 ?        S       190 sshd-session: backup@notty',
            '  51011   51010 ?        Ss      190 /usr/lib/openssh/sftp-server',
        ],
        'sockets' => [
            'LISTEN 0      128          0.0.0.0:22         0.0.0.0:*     users:(("sshd",pid=611,fd=6))',
            'ESTAB  0      0       192.168.1.99:22    192.168.1.50:51617 users:(("sshd",pid=9813,fd=4))',
            'ESTAB  0      0       192.168.1.99:22    203.0.113.77:40022 users:(("sshd-session",pid=258413,fd=7),("sshd-session",pid=258360,fd=7))',
            'ESTAB  0      0       192.168.1.99:22     45.12.8.190:33870 users:(("sshd-session",pid=30110,fd=4))',
            'LISTEN 0      128        127.0.0.1:8443       0.0.0.0:*     users:(("sshd-session",pid=30110,fd=9))',
            'ESTAB  0      0       192.168.1.99:22    198.51.100.7:40312 users:(("sshd-session",pid=51010,fd=4))',
        ],
        'pts' => ['/dev/pts/0 1794649280'],
        'accepted' => [
            'Accepted publickey for deploy from 203.0.113.77 port 40022 ssh2: ED25519 SHA256:Kp7dQz3nV8mXw2Lr5TtYb1Hc6Js9Ge4Fa0UoPi7N9Qe',
            'Nov 14 05:06:40 host sshd[30100]: Accepted publickey for ops from 45.12.8.190 port 33870 ssh2: RSA SHA256:3mZtR8vKq1Xc5Wb7Nd2Lh9Yg4Sj6Pf0Ae3Ti8UoMuV0',
            'Accepted password for backup from 198.51.100.7 port 40312 ssh2',
        ],
        'keys' => ['256 SHA256:Kp7dQz3nV8mXw2Lr5TtYb1Hc6Js9Ge4Fa0UoPi7N9Qe MacBook key (ED25519)', '256 SHA256:other no comment (ED25519)'],
        'fail2ban' => [],
        'ping' => [],
        'jail' => [],
        'banned' => [],
    ], $override);

    return collect($sections)->map(fn ($lines, $name) => implode("\n", ["@@$name", ...$lines]))->implode("\n")."\n@@end";
}

function exposureServer(Server $server, array $override = []): Server
{
    $server->settings->forceFill(['exposure_check_result' => CheckExposure::parse(exposureOutput($override)), 'exposure_checked_at' => now()])->saveQuietly();

    return $server->fresh();
}

it('parses listeners, published ports, the SSH settings and the sessions', function () {
    $result = CheckExposure::parse(exposureOutput());

    expect($result['self'])->toBe('192.168.1.50')
        ->and($result['has_ss'])->toBeTrue()
        ->and($result['listeners'])->toHaveCount(9)
        ->and($result['listeners'][3])->toBe(['proto' => 'tcp', 'address' => '0.0.0.0', 'interface' => null, 'port' => 22, 'process' => 'sshd'])
        ->and($result['listeners'][8]['address'])->toBe('::')
        ->and(collect($result['published'])->where('container', 'coolify')->pluck('port')->all())->toBe([6001, 6002, 8000])
        ->and($result['ssh'])->toBe(['port' => ['22'], 'permitrootlogin' => 'yes', 'pubkeyauthentication' => 'yes', 'passwordauthentication' => 'yes', 'kbdinteractiveauthentication' => 'no'])
        ->and($result['firewall'])->toBeNull()
        ->and($result['failed_logins'])->toBe(37)
        ->and($result['sessions'])->toBe([
            ['pid' => 9813, 'user' => 'root', 'tty' => null, 'seconds' => 4200, 'from' => '192.168.1.50', 'port' => 51617, 'type' => 'commands', 'idle' => null, 'running' => null, 'auth' => null],
            ['pid' => 258413, 'user' => 'deploy', 'tty' => 'pts/0', 'seconds' => 61, 'from' => '203.0.113.77', 'port' => 40022, 'type' => 'interactive', 'idle' => 720, 'running' => 'htop',
                'auth' => ['method' => 'publickey', 'fingerprint' => 'SHA256:Kp7dQz3nV8mXw2Lr5TtYb1Hc6Js9Ge4Fa0UoPi7N9Qe', 'key' => 'MacBook key']],
            ['pid' => 30110, 'user' => 'ops', 'tty' => null, 'seconds' => 18400, 'from' => '45.12.8.190', 'port' => 33870, 'type' => 'tunnel', 'idle' => null, 'running' => null,
                'auth' => ['method' => 'publickey', 'fingerprint' => 'SHA256:3mZtR8vKq1Xc5Wb7Nd2Lh9Yg4Sj6Pf0Ae3Ti8UoMuV0', 'key' => null]],
            ['pid' => 51010, 'user' => 'backup', 'tty' => null, 'seconds' => 190, 'from' => '198.51.100.7', 'port' => 40312, 'type' => 'sftp', 'idle' => 0, 'running' => '/usr/lib/openssh/sftp-server',
                'auth' => ['method' => 'password', 'fingerprint' => null, 'key' => null]],
        ])
        ->and($result['fail2ban'])->toBe(['installed' => false, 'running' => false, 'jail' => false, 'total_banned' => null, 'jails' => [], 'banned' => []]);
});

it('parses fail2ban with the banned addresses of each jail', function () {
    $result = CheckExposure::parse(exposureOutput([
        // The clock of the server is one hour before UTC.
        'now' => ['1794651468 2026-11-14 09:17:48'],
        'fail2ban' => ['/usr/bin/fail2ban-client'],
        'ping' => ['Server replied: pong'],
        'jail' => ['Status for the jail: sshd', '|- Filter', "|  |- Currently failed:\t0", '`- Actions', "   |- Currently banned:\t3", "   |- Total banned:\t7", "   `- Banned IP list:\t203.0.113.47 192.0.2.10 198.51.100.0/24"],
        'banned' => [
            '#jail sshd 3600',
            "203.0.113.47 \t2026-11-14 09:17:48 + 3600 = 2026-11-14 10:17:48",
            "192.0.2.10 \t2026-11-14 09:17:48 + 3600 = 2026-11-14 10:17:48",
            "198.51.100.0/24 \t2026-11-14 09:17:48 + 3600 = 2026-11-14 10:17:48",
            "300 \t2026-11-14 09:17:48 + 3600 = 2026-11-14 10:17:48",
            '#jail recidive 604800',
            "192.0.2.144 \t2026-11-14 08:17:48 + 604800 = 2026-11-21 08:17:48",
        ],
        'bandb' => [
            '{"ip": "203.0.113.47", "jail": "sshd", "at": 1794651400, "time": 3600, "count": 4, "failures": 12, "match": "Nov 14 09:16:40 host sshd[1234]: Failed password for invalid user admin from 203.0.113.47 port 52113 ssh2"}',
            '{"ip": "192.0.2.10", "jail": "sshd", "at": 1794651400, "time": -1, "count": 1, "failures": 0, "match": null}',
        ],
    ]));

    expect($result['fail2ban'])->toMatchArray(['installed' => true, 'running' => true, 'jail' => true, 'total_banned' => 7, 'jails' => ['sshd', 'recidive']])
        ->and($result['fail2ban']['banned'])->toBe([
            // From the database of fail2ban: the real times, the failures, the number of bans and the last match.
            ['ip' => '203.0.113.47', 'jail' => 'sshd', 'since' => '2026-11-14T10:16:40Z', 'until' => '2026-11-14T11:16:40Z', 'permanent' => false, 'failures' => 12, 'count' => 4,
                'match' => 'Nov 14 09:16:40 host sshd[1234]: Failed password for invalid user admin from 203.0.113.47 port 52113 ssh2'],
            // A manual ban that does not end: fail2ban-client prints the ban time of the jail, the database has -1.
            ['ip' => '192.0.2.10', 'jail' => 'sshd', 'since' => '2026-11-14T10:16:40Z', 'until' => null, 'permanent' => true, 'failures' => 0, 'count' => 1, 'match' => null],
            // Not in the database: the times of fail2ban-client, in UTC.
            ['ip' => '198.51.100.0/24', 'jail' => 'sshd', 'since' => '2026-11-14T10:17:48Z', 'until' => '2026-11-14T11:17:48Z', 'permanent' => false, 'failures' => null, 'count' => null, 'match' => null],
            ['ip' => '192.0.2.144', 'jail' => 'recidive', 'since' => '2026-11-14T09:17:48Z', 'until' => '2026-11-21T09:17:48Z', 'permanent' => false, 'failures' => null, 'count' => null, 'match' => null],
        ]);
});

it('finds the firewall', function (array $override, ?string $firewall) {
    expect(CheckExposure::parse(exposureOutput($override))['firewall'])->toBe($firewall);
})->with([
    'ufw' => [['ufw' => ['Status: active', 'To Action From']], 'ufw'],
    'firewalld' => [['firewalld' => ['running']], 'firewalld'],
    'iptables drop' => [['iptables' => ['-P INPUT DROP']], 'iptables'],
    'docker rules only' => [['iptables' => ['-P INPUT ACCEPT', '-A INPUT -j f2b-sshd']], null],
]);

it('does not count failed logins without a journal', function () {
    expect(CheckExposure::parse(exposureOutput(['journal' => [], 'failed' => ['0']]))['failed_logins'])->toBeNull();
});

it('puts the risks first and says what to do', function () {
    $ports = collect(ServerExposure::ports(exposureServer($this->server)));

    expect($ports->map(fn ($p) => "{$p['state']} {$p['proto']}/{$p['port']} {$p['scope']}")->all())->toBe([
        'fail tcp/6379 all',
        'warn tcp/22 all',
        'warn tcp/8080 all',
        'open tcp/80 all',
        'open tcp/443 all',
        'open udp/443 all',
        'open tcp/6001 all',
        'open tcp/6002 all',
        'open tcp/8000 all',
        'open tcp/9100 private',
        'open udp/53 vpn',
        'local tcp/5433 local',
    ])
        ->and($ports->first()['owner'])->toBe('Coolify Redis')
        ->and($ports->first()['note'])->toBe('Bind it to 127.0.0.1, or block the port in a firewall')
        ->and($ports->firstWhere('port', 22)['addresses'])->toBe(['0.0.0.0', '::'])
        ->and($ports->firstWhere('port', 8080)['href'])->toBe(route('server.proxy', ['server_uuid' => $this->server->uuid]));
});

it('warns that Docker ports skip ufw', function () {
    $ports = collect(ServerExposure::ports(exposureServer($this->server, ['ufw' => ['Status: active'], 'sshd' => ['port 22', 'passwordauthentication no']])));

    expect($ports->firstWhere('port', 443)['note'])->toBe('Docker publishes it past the ufw rules')
        ->and($ports->firstWhere('port', 22)['state'])->toBe('open');
});

it('does not warn about the SSH port behind an external firewall', function () {
    $this->server->settings->forceFill(['login_guard' => 'external'])->saveQuietly();

    expect(collect(ServerExposure::ports(exposureServer($this->server)))->firstWhere('port', 22)['state'])->toBe('open');
});

it('lists the SSH sessions: what needs a look first, the connection of Coolify last', function () {
    $sessions = collect(ServerExposure::sessions(exposureServer($this->server)));

    expect($sessions->map(fn ($s) => [$s['user'], $s['from'], $s['type'], $s['auth']['state'], $s['auth']['label'], $s['coolify']])->all())->toBe([
        ['ops', '45.12.8.190', 'tunnel', 'unknown-key', 'Unknown key', false],
        ['backup', '198.51.100.7', 'sftp', 'password', 'Password', false],
        ['deploy', '203.0.113.77', 'interactive', 'key', 'MacBook key', false],
        ['root', '192.168.1.50', 'commands', 'coolify', 'Coolify key', true],
    ])
        ->and($sessions[2]['auth']['fingerprint'])->toBe('SHA256:Kp7d…9Qe')
        ->and($sessions[2]['scope'])->toBe('Public address')
        ->and($sessions[3]['scope'])->toBe('Private network')
        ->and($sessions[2]['since']->diffInSeconds(now()))->toBeGreaterThanOrEqual(60);
});

it('knows the connection of Coolify by its key', function () {
    $fingerprint = 'SHA256:'.rtrim((string) $this->server->privateKey->fingerprint, '=');
    $server = exposureServer($this->server, [
        'self' => [],
        'accepted' => ["Accepted publickey for root from 192.168.1.50 port 51617 ssh2: ED25519 {$fingerprint}"],
        'keys' => ["256 {$fingerprint} coolify (ED25519)"],
    ]);

    expect(collect(ServerExposure::sessions($server))->firstWhere('user', 'root'))->toMatchArray(['coolify' => true])
        ->and(collect(ServerExposure::sessions($server))->firstWhere('user', 'root')['auth']['label'])->toBe('Coolify key');
});

it('ends a session, but not the connection of Coolify', function () {
    $this->actingAs($this->admin);
    session(['currentTeam' => $this->team]);
    $this->server->settings->forceFill(['is_reachable' => true, 'is_usable' => true])->saveQuietly();
    exposureServer($this->server);
    TerminateSshSession::shouldRun()->once()->withArgs(fn (Server $server, int $pid, string $user) => $pid === 258413 && $user === 'deploy')->andReturn(true);
    CheckExposure::shouldRun()->once();

    Livewire::test(Index::class, ['server_uuid' => $this->server->uuid])
        ->assertSee('data-auth="unknown-key"', false)
        ->assertSee('Terminate this session?')
        ->call('terminateSession', 9813)
        ->call('terminateSession', 424242)
        ->call('terminateSession', 258413)
        ->assertDispatched('success');
});

it('does not run a command for something that is not a session', function () {
    (new TerminateSshSession)->handle($this->server, 258413, 'deploy; reboot');
})->throws(InvalidArgumentException::class);

it('shows the ports and the sessions on the Overview, in pages', function () {
    $this->actingAs($this->admin);
    session(['currentTeam' => $this->team]);
    $this->server->settings->forceFill(['is_reachable' => true, 'is_usable' => true])->saveQuietly();
    exposureServer($this->server);

    $this->get(route('server.security', ['server_uuid' => $this->server->uuid]))
        ->assertOk()
        ->assertSee('id="server-security-attention-section"', false)
        ->assertSee('data-attention="ports"', false)
        ->assertSee('id="server-open-ports-section"', false)
        ->assertDontSee('open to other machines')
        ->assertSee('Bind it to 127.0.0.1, or block the port in a firewall')
        ->assertSee('data-port="9100"', false)
        ->assertDontSee('data-port="5433"', false)
        ->assertSee('id="server-ssh-sessions-section"', false)
        ->assertSee('data-session="coolify"', false)
        ->assertSee('203.0.113.77')
        ->assertSeeInOrder(['id="server-ssh-sessions-section"', 'id="server-open-ports-section"'], false);

    Livewire::test(Index::class, ['server_uuid' => $this->server->uuid])
        ->call('nextPage', 'portsPage')
        ->assertSee('data-port="5433"', false)
        ->assertDontSee('data-port="6379"', false);
});

it('does not check an unreachable server', function () {
    $this->actingAs($this->admin);
    session(['currentTeam' => $this->team]);
    CheckExposure::shouldRun()->never();

    Livewire::test(Index::class, ['server_uuid' => $this->server->uuid])
        ->call('checkExposureIfStale')
        ->assertSee('data-exposure-state="unreachable"', false)
        ->assertDontSee('id="server-ssh-sessions-section"', false);
});

it('checks again when the last check is old', function () {
    $this->actingAs($this->admin);
    session(['currentTeam' => $this->team]);
    $this->server->settings->forceFill(['is_reachable' => true, 'is_usable' => true, 'exposure_checked_at' => now()->subMinutes(2)])->saveQuietly();
    CheckExposure::shouldRun()->once();

    $component = Livewire::test(Index::class, ['server_uuid' => $this->server->uuid])->call('checkExposureIfStale');
    $this->server->settings->forceFill(['exposure_checked_at' => now()->subMinutes(10)])->saveQuietly();
    Livewire::test(Index::class, ['server_uuid' => $this->server->uuid])->call('checkExposureIfStale');
});
