<?php

use App\Livewire\Server\ConnectionFailures;
use App\Models\InstanceSettings;
use App\Models\PrivateKey;
use App\Models\Server;
use App\Models\ServerConnectionFailure;
use App\Models\Team;
use App\Models\User;
use App\Support\ServerRouteCheck;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    InstanceSettings::forceCreate(['id' => 0]);
    $this->team = Team::factory()->create();
    $this->user = User::factory()->create();
    $this->user->teams()->attach($this->team, ['role' => 'owner']);
    $this->actingAs($this->user);
    session(['currentTeam' => $this->team]);
    $key = PrivateKey::factory()->create(['team_id' => $this->team->id]);
    $this->server = Server::factory()->create(['team_id' => $this->team->id, 'private_key_id' => $key->id]);
});

it('finds the failed step in the error and counts the same failure on one row', function () {
    ServerConnectionFailure::record($this->server, 'automatic', 'ssh exit 255: user@host: Permission denied (publickey).');
    ServerConnectionFailure::record($this->server, 'automatic', 'ssh exit 255: user@host: Permission denied (publickey).');
    ServerConnectionFailure::record($this->server, 'automatic', 'ssh: connect to host port 22: Connection refused');

    $rows = ServerConnectionFailure::where('server_id', $this->server->id)->orderBy('id')->get();

    expect($rows)->toHaveCount(2)
        ->and($rows[0])->kind->toBe('auth')->step->toBe('auth')->occurrences->toBe(2)
        ->and($rows[1])->kind->toBe('port')->step->toBe('port')->occurrences->toBe(1);
});

it('starts a new row when the same failure comes back later, and keeps the newest rows', function () {
    ServerConnectionFailure::record($this->server, 'connection', 'Connection refused');
    $this->travel(2)->hours();
    ServerConnectionFailure::record($this->server, 'connection', 'Connection refused');
    expect(ServerConnectionFailure::count())->toBe(2);

    foreach (range(1, ServerConnectionFailure::KEEP) as $number) {
        ServerConnectionFailure::record($this->server, 'connection', "Connection refused {$number}");
        $this->travel(1)->seconds();
    }

    expect(ServerConnectionFailure::count())->toBe(ServerConnectionFailure::KEEP)
        ->and(ServerConnectionFailure::where('message', 'Connection refused 1')->exists())->toBeTrue();
});

it('keeps the output of a failed validation, on the connection failure that it comes from', function () {
    ServerConnectionFailure::record($this->server, 'connection', 'Connection refused');
    $this->server->update(['validation_logs' => 'Server is not reachable.<br>Check the firewall.']);

    $failure = ServerConnectionFailure::sole();
    expect($failure)->source->toBe('validation')->kind->toBe('port')
        ->and($failure->output)->toContain('Check the firewall.');

    // Later, and without a connection failure: its own row. Clearing the output adds nothing.
    $this->travel(10)->minutes();
    $this->server->update(['validation_logs' => 'Docker is not installed.']);
    $this->server->update(['validation_logs' => null]);

    expect(ServerConnectionFailure::count())->toBe(2)
        ->and(ServerConnectionFailure::latest('id')->first())->kind->toBe('validation')->message->toBe('Docker is not installed.');
});

it('keeps the steps of a failed route check', function () {
    $this->server->update(['ip' => '1.2.3.4']);

    (new ServerRouteCheck($this->server->fresh()))->part('resolve');

    expect(ServerConnectionFailure::sole())->source->toBe('route_check')->kind->toBe('address')->step->toBe('resolve')
        ->and(ServerConnectionFailure::sole()->checks[0])->toMatchArray(['key' => 'resolve', 'state' => 'fail']);
});

it('shows only the failures of this server, with their details in the row', function () {
    $other = Server::factory()->create(['team_id' => $this->team->id, 'private_key_id' => $this->server->private_key_id]);
    ServerConnectionFailure::record($other, 'connection', 'Other server refused');
    ServerConnectionFailure::record($this->server, 'route_check', 'Permission denied (publickey).', [
        ['key' => 'port', 'state' => 'ok', 'ms' => 12, 'detail' => 'TCP port 22 accepts the connection.'],
        ['key' => 'auth', 'state' => 'fail', 'kind' => 'auth', 'message' => 'Permission denied (publickey).'],
    ], 'auth', 'auth');

    Livewire::test(ConnectionFailures::class, ['server_uuid' => $this->server->uuid])
        ->assertSee(['Failure history', 'Permission denied', 'Route check', 'Sign in', 'TCP port 22 accepts the connection.', '12 ms', 'What to do'])
        ->assertSeeHtml('data-connection-failure-details')
        ->assertDontSee('Other server refused');
});

it('says when no check failed, and escapes an error text', function () {
    Livewire::test(ConnectionFailures::class, ['server_uuid' => $this->server->uuid])->assertSee('No failed checks.');

    ServerConnectionFailure::record($this->server, 'connection', '<script>alert(1)</script>');
    $this->server->update(['validation_logs' => '<script>alert(2)</script>Failed']);

    Livewire::test(ConnectionFailures::class, ['server_uuid' => $this->server->uuid])
        ->assertDontSeeHtml('<script>alert(');
});
