<?php

use App\Jobs\CoolifyTask;
use App\Livewire\Server\Connection;
use App\Models\AuditEvent;
use App\Models\InstanceSettings;
use App\Models\PrivateKey;
use App\Models\Server;
use App\Models\Team;
use App\Models\User;
use App\Support\RemoteProcessCommand;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

beforeEach(function () {
    Server::flushIdentityMap();
    Queue::fake();
    Storage::fake('ssh-keys');
    Storage::fake('ssh-mux');
    config(['constants.ssh.mux_enabled' => false]);
    InstanceSettings::forceCreate(['id' => 0]);

    $this->team = Team::factory()->create();
    $this->server = Server::factory()->create([
        'team_id' => $this->team->id,
        'private_key_id' => PrivateKey::factory()->create(['team_id' => $this->team->id])->id,
        'ip' => 'ssh.example.com',
    ]);
    $this->server->settings->update(['is_cloudflare_tunnel' => true]);
});

function actingAsCloudflareTunnelUpdateUser(Team $team, string $role): void
{
    $user = User::factory()->create();
    $team->members()->attach($user->id, ['role' => $role]);
    test()->actingAs($user);
    session(['currentTeam' => $team]);
}

test('update pulls and recreates cloudflared from the compose file that older versions wrote to /tmp', function () {
    actingAsCloudflareTunnelUpdateUser($this->team, 'owner');
    Process::fake(['*' => Process::result(output: '/tmp/cloudflared')]);

    $component = Livewire::test(Connection::class, ['server_uuid' => $this->server->uuid])
        ->call('updateCloudflared')
        ->assertNotDispatched('error')
        ->assertDispatched('cloudflare-tunnel-log');

    Queue::assertPushed(CoolifyTask::class);
    $activity = Activity::query()->latest('id')->firstOrFail();
    $component->assertDispatched('activityMonitor', $activity->id);
    expect(RemoteProcessCommand::read($activity))->toContain('cd /tmp/cloudflared')
        ->toContain('docker compose pull')
        ->toContain('nohup setsid sh -c')
        ->and(AuditEvent::query()->where('event', 'ui.server.cloudflare_tunnel.update_started')->count())->toBe(1);
});

test('update stops with an error when the cloudflared compose file is missing', function () {
    actingAsCloudflareTunnelUpdateUser($this->team, 'owner');
    Process::fake(['*' => Process::result(output: '')]);

    Livewire::test(Connection::class, ['server_uuid' => $this->server->uuid])
        ->call('updateCloudflared')
        ->assertDispatched('error')
        ->assertNotDispatched('cloudflare-tunnel-log')
        ->assertNotDispatched('activityMonitor');

    Queue::assertNothingPushed();
});

test('members without update rights cannot update the tunnel', function () {
    actingAsCloudflareTunnelUpdateUser($this->team, 'member');
    Process::fake();

    Livewire::test(Connection::class, ['server_uuid' => $this->server->uuid])
        ->call('updateCloudflared')
        ->assertNotDispatched('cloudflare-tunnel-log')
        ->assertNotDispatched('activityMonitor');

    Process::assertNothingRan();
    Queue::assertNothingPushed();
});
