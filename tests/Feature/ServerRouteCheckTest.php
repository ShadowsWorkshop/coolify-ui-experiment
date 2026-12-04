<?php

use App\Helpers\SshMultiplexingHelper;
use App\Livewire\Server\Connection;
use App\Models\InstanceSettings;
use App\Models\PrivateKey;
use App\Models\Server;
use App\Models\Team;
use App\Models\User;
use App\Support\ServerRouteCheck;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Queue::fake();
    InstanceSettings::forceCreate(['id' => 0]);
    config(['constants.coolify.self_hosted' => true, 'constants.ssh.mux_enabled' => false, 'constants.ssh.host_key_checking' => 'off']);
    Storage::fake('ssh-keys');

    $this->user = User::factory()->create();
    $this->team = Team::factory()->create();
    $this->user->teams()->attach($this->team, ['role' => 'owner']);
    $this->server = Server::factory()->create([
        'team_id' => $this->team->id,
        'ip' => '192.0.2.10',
        'private_key_id' => PrivateKey::factory()->create(['team_id' => $this->team->id, 'name' => 'Deploy key'])->id,
    ]);
    $this->server->settings->update(['is_reachable' => true, 'is_usable' => true, 'force_disabled' => false]);

    $this->actingAs($this->user);
    session(['currentTeam' => $this->team]);
});

/** A route check whose network probe is given by the test. The server is read again, as the page does it. */
function routeCheckWithProbe(Server $server, array $probe): ServerRouteCheck
{
    return new class($server->fresh(), $probe) extends ServerRouteCheck
    {
        public function __construct(Server $server, private array $probeResult)
        {
            parent::__construct($server);
        }

        protected function probe(string $ip, int $port, int $timeout): array
        {
            return $this->probeResult + ['connectMs' => 12, 'bannerMs' => 20, 'banner' => "SSH-2.0-OpenSSH_9.2p1 Debian-2+deb12u3\r\n", 'error' => null];
        }
    };
}

it('says which step an SSH error belongs to', function (string $error, string $step, string $kind) {
    expect(ServerRouteCheck::classify($error))->toBe([$step, $kind]);
})->with([
    'host key' => [SshMultiplexingHelper::HOST_KEY_CHANGED_MESSAGE, 'hostkey', 'hostkey'],
    'name' => ['ssh: Could not resolve hostname db.example.com: Name or service not known', 'resolve', 'resolve'],
    'timeout' => ['ssh: connect to host 192.0.2.10 port 22: Connection timed out', 'port', 'port'],
    'refused' => ['ssh: connect to host 192.0.2.10 port 22: Connection refused', 'port', 'port'],
    'handshake' => ['kex_exchange_identification: Connection closed by remote host', 'ssh', 'ssh'],
    'key refused' => ['root@192.0.2.10: Permission denied (publickey,password).', 'auth', 'auth'],
    'key file' => ['Load key "/var/www/html/storage/app/ssh/keys/ssh_key@x": invalid format', 'auth', 'key'],
    'sudo' => ['sudo: a password is required', 'run', 'sudo'],
    'command may not read' => ["ls: cannot open directory '/': Permission denied", 'run', 'command'],
    'disabled' => ['Server skipped.', 'resolve', 'disabled'],
]);

it('reads the SSH software from a banner', function () {
    expect(ServerRouteCheck::software("SSH-2.0-OpenSSH_9.2p1 Debian-2+deb12u3\r\n"))->toBe('OpenSSH 9.2p1')
        ->and(ServerRouteCheck::software('SSH-2.0-dropbear_2022.83'))->toBe('dropbear 2022.83')
        ->and(ServerRouteCheck::software('HTTP/1.1 400 Bad Request'))->toBeNull()
        ->and(ServerRouteCheck::software(null))->toBeNull();
});

it('runs the three parts in order and keeps the result', function () {
    Process::fake();
    $check = routeCheckWithProbe($this->server, []);

    expect($check->part('resolve')[0])->toMatchArray(['key' => 'resolve', 'state' => 'ok', 'detail' => 'An IP address: no lookup needed.']);

    $reach = $check->part('reach');
    expect($reach[0])->toMatchArray(['key' => 'port', 'state' => 'ok', 'ms' => 12])
        ->and($reach[1])->toMatchArray(['key' => 'ssh', 'state' => 'ok', 'ms' => 20, 'detail' => 'OpenSSH 9.2p1 answers.']);

    $login = $check->part('login');
    expect(array_column($login, 'state', 'key'))->toBe(['hostkey' => 'skip', 'auth' => 'ok', 'run' => 'ok'])
        ->and($login[1]['detail'])->toBe('Signed in as root with Deploy key.');

    $last = ServerRouteCheck::last($this->server);
    expect(array_column($last['rows'], 'key'))->toBe(ServerRouteCheck::STEPS)
        ->and($last['at'])->toBeInt();
});

it('does not run a part again or out of order', function () {
    Process::fake();
    $check = routeCheckWithProbe($this->server, []);

    expect(fn () => $check->part('login'))->toThrow(RuntimeException::class, 'out of step');

    $check->part('resolve');
    expect(fn () => $check->part('login'))->toThrow(RuntimeException::class, 'out of step');

    // The failed call used up the run.
    expect(fn () => $check->part('reach'))->toThrow(RuntimeException::class, 'out of step');
    Process::assertNothingRan();
});

it('stops at the port that does not answer', function () {
    Process::fake();
    $check = routeCheckWithProbe($this->server, ['connectMs' => null, 'error' => 'Connection refused']);
    $check->part('resolve');

    expect($check->part('reach'))->toBe([['key' => 'port', 'state' => 'fail', 'kind' => 'port', 'message' => 'Connection refused']]);
    expect(fn () => $check->part('login'))->toThrow(RuntimeException::class);
    expect(array_column(ServerRouteCheck::last($this->server)['rows'], 'state', 'key'))->toBe(['resolve' => 'ok', 'port' => 'fail']);
    Process::assertNothingRan();
});

it('forgets the last result when the address of the server changes', function () {
    Process::fake();
    $check = routeCheckWithProbe($this->server, ['connectMs' => null, 'error' => 'Connection refused']);
    $check->part('resolve');
    $check->part('reach');
    expect(ServerRouteCheck::last($this->server)['host'])->toBe((string) $this->server->ip);

    // A Cloudflare Tunnel was set up: the address is now its SSH hostname, and the old route says nothing about it.
    $this->server->update(['ip' => 'ssh.example.com']);
    expect(ServerRouteCheck::last($this->server->fresh()))->toBeNull();
});

it('stops at the SSH handshake when the port answers with something else', function () {
    $check = routeCheckWithProbe($this->server, ['banner' => "HTTP/1.1 400 Bad Request\r\n"]);
    $check->part('resolve');

    expect(array_column($check->part('reach'), 'state', 'key'))->toBe(['port' => 'ok', 'ssh' => 'fail']);
});

it('marks a slow step', function () {
    $check = routeCheckWithProbe($this->server, ['connectMs' => 2400]);
    $check->part('resolve');

    expect($check->part('reach')[0])->toMatchArray(['key' => 'port', 'state' => 'warn', 'ms' => 2400, 'detail' => 'TCP port 22 accepts the connection. Slower than usual.']);
});

it('reports the sign-in that the server refuses', function () {
    Process::fake(['*' => Process::result(errorOutput: 'root@192.0.2.10: Permission denied (publickey).', exitCode: 255)]);
    $check = routeCheckWithProbe($this->server, []);
    $check->part('resolve');
    $check->part('reach');

    $rows = $check->part('login');

    expect(array_column($rows, 'state', 'key'))->toBe(['hostkey' => 'skip', 'auth' => 'fail'])
        ->and($rows[1])->toMatchArray(['kind' => 'auth', 'message' => 'root@192.0.2.10: Permission denied (publickey).'])
        ->and($this->server->settings->fresh()->is_reachable)->toBeFalse();
});

it('reports the test command that needs a sudo password', function () {
    $this->server->update(['user' => 'deploy']);
    Process::fake(['*' => Process::result(errorOutput: 'sudo: a password is required', exitCode: 1)]);
    $check = routeCheckWithProbe($this->server->fresh(), []);
    $check->part('resolve');
    $check->part('reach');

    expect(array_column($check->part('login'), 'state', 'key'))->toBe(['hostkey' => 'skip', 'auth' => 'ok', 'run' => 'fail']);
});

it('does not probe the port of a server behind a Cloudflare tunnel', function () {
    $this->server->settings->update(['is_cloudflare_tunnel' => true]);
    $check = routeCheckWithProbe($this->server->fresh(), ['connectMs' => null, 'error' => 'must not be used']);
    $check->part('resolve');

    expect(array_column($check->part('reach'), 'state', 'key'))->toBe(['port' => 'skip', 'ssh' => 'skip']);
});

it('fails at the address of a server that has none', function () {
    $this->server->update(['ip' => '0.0.0.0']);

    expect((new ServerRouteCheck($this->server->fresh()))->part('resolve'))->toBe([['key' => 'resolve', 'state' => 'fail', 'kind' => 'address', 'message' => null]]);
});

it('runs a part from the Connection page and returns its rows', function () {
    Livewire::test(Connection::class, ['server_uuid' => $this->server->uuid])
        ->call('routeCheckStep', 'resolve')
        ->assertReturned(fn (array $rows) => count($rows) === 1 && $rows[0]['key'] === 'resolve' && $rows[0]['state'] === 'ok');
});

it('returns a failed row when a part of the page runs out of order', function () {
    Process::fake();

    Livewire::test(Connection::class, ['server_uuid' => $this->server->uuid])
        ->call('routeCheckStep', 'login')
        ->assertReturned([['key' => 'hostkey', 'state' => 'fail', 'kind' => 'error', 'message' => 'The check is out of step. Start it again.']]);
    Process::assertNothingRan();
});

it('does not run the route check for a member of the team', function () {
    Process::fake();
    $member = User::factory()->create();
    $member->teams()->attach($this->team, ['role' => 'member']);
    $this->actingAs($member);
    session(['currentTeam' => $this->team]);

    $page = Livewire::test(Connection::class, ['server_uuid' => $this->server->uuid])
        ->call('routeCheckStep', 'resolve')
        ->assertReturned(fn (array $rows) => $rows[0]['state'] === 'fail' && $rows[0]['kind'] === 'error');

    // No run started: the next part is out of step.
    $page->call('routeCheckStep', 'reach')->assertReturned(fn (array $rows) => $rows[0]['state'] === 'fail');
    Process::assertNothingRan();
});

it('gives the last result to the Connection page', function () {
    Process::fake();
    $check = routeCheckWithProbe($this->server, []);
    $check->part('resolve');
    $check->part('reach');
    $check->part('login');

    Livewire::test(Connection::class, ['server_uuid' => $this->server->uuid])
        ->assertSeeHtml('lastCheck')
        ->assertSee('OpenSSH 9.2p1 answers.');
});
