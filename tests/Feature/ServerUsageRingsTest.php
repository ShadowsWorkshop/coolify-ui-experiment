<?php

use App\Actions\Star\ToggleStar;
use App\Livewire\Dashboard;
use App\Livewire\Server\Index as ServerIndex;
use App\Livewire\Server\Show as ServerShow;
use App\Models\InstanceSettings;
use App\Models\Server;
use App\Models\Team;
use App\Models\User;
use App\Services\ServerCanvas;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Queue::fake();

    InstanceSettings::unguarded(fn () => InstanceSettings::query()->create(['id' => 0]));

    $this->user = User::factory()->create();
    $this->team = Team::factory()->create();
    $this->user->teams()->attach($this->team, ['role' => 'owner']);
    $this->server = Server::factory()->create(['team_id' => $this->team->id]);
    $this->server->settings->update(['is_reachable' => true, 'is_usable' => true, 'force_disabled' => false]);

    $this->actingAs($this->user);
    session(['currentTeam' => $this->team]);
});

it('reports metrics off without asking Sentinel', function () {
    $this->server->settings->update(['is_metrics_enabled' => false]);
    $this->mock(ServerCanvas::class)->shouldNotReceive('usage');

    Livewire::test(ServerIndex::class)
        ->call('serverUsage', $this->server->uuid)
        ->assertReturned(['state' => 'off', 'cpu' => null, 'memory' => null, 'disk' => null, 'load' => null, 'rx' => null, 'tx' => null]);
});

it('says why a server has no usage: unreachable, not validated or disabled', function () {
    $this->mock(ServerCanvas::class)->shouldNotReceive('usage');
    $empty = ['cpu' => null, 'memory' => null, 'disk' => null, 'load' => null, 'rx' => null, 'tx' => null];
    $usage = fn () => Livewire::test(ServerIndex::class)->call('serverUsage', $this->server->uuid);

    $this->server->settings->update(['is_reachable' => false]);
    $usage()->assertReturned(['state' => 'unreachable'] + $empty);

    $this->server->settings->update(['is_reachable' => true, 'is_usable' => false]);
    $usage()->assertReturned(['state' => 'unusable'] + $empty);

    $this->server->settings->update(['force_disabled' => true]);
    $usage()->assertReturned(['state' => 'disabled'] + $empty);
});

it('returns the cached usage of a server with metrics', function () {
    $this->server->settings->update(['is_metrics_enabled' => true]);
    $this->mock(ServerCanvas::class)->shouldReceive('usage')->once()->andReturn(['cpu' => 12.5, 'memory' => 40.0, 'disk' => null]);

    Livewire::test(ServerIndex::class)
        ->call('serverUsage', $this->server->uuid)
        ->assertReturned(['state' => 'ok', 'cpu' => 12.5, 'memory' => 40.0, 'disk' => null, 'load' => null, 'rx' => null, 'tx' => null]);
});

it('returns the usage, load, network and containers of a server table row', function () {
    $this->server->settings->update(['is_metrics_enabled' => true]);
    $this->mock(ServerCanvas::class)->shouldReceive('usage')->once()
        ->andReturn(['cpu' => 0.9, 'memory' => 21.5, 'disk' => 23.3, 'load' => 0.04, 'rx' => 7270.0, 'tx' => 10137.0]);
    ServerCanvas::rememberContainerCounts($this->server, collect([['state' => 'running'], ['state' => 'running'], ['state' => 'exited']]));

    Livewire::test(Dashboard::class)
        ->call('serverStats', $this->server->uuid)
        ->assertReturned([
            'state' => 'ok', 'cpu' => 0.9, 'memory' => 21.5, 'disk' => 23.3, 'load' => 0.04, 'rx' => 7270.0, 'tx' => 10137.0,
            'containers' => ['running' => 2, 'total' => 3],
        ]);
});

it('shows no containers when Sentinel did not push', function () {
    $this->server->settings->update(['is_metrics_enabled' => false]);

    Livewire::test(ServerIndex::class)
        ->call('serverStats', $this->server->uuid)
        ->assertReturned(['state' => 'off', 'cpu' => null, 'memory' => null, 'disk' => null, 'load' => null, 'rx' => null, 'tx' => null, 'containers' => null]);
});

it('does not read the table row stats of a server of another team', function () {
    $other = Server::factory()->create(['team_id' => Team::factory()->create()->id]);
    ServerCanvas::rememberContainerCounts($other, collect([['state' => 'running']]));

    expect(fn () => Livewire::test(Dashboard::class)->call('serverStats', $other->uuid))
        ->toThrow(ModelNotFoundException::class);
});

it('gives the operating system, the architecture and the saved patch check for the table row', function () {
    $this->server->forceFill(['server_metadata' => ['os' => 'Debian GNU/Linux 12 (bookworm)', 'arch' => 'aarch64']])->saveQuietly();
    $this->server->settings->forceFill([
        'patch_checked_at' => now(),
        'patch_check_result' => ['total_updates' => 2, 'security_updates' => 1, 'updates' => []],
    ])->saveQuietly();

    $facts = Livewire::test(ServerIndex::class)->instance()->serverTableFacts($this->server->fresh());

    expect($facts['os'])->toBe('Debian GNU/Linux 12 (bookworm)')
        ->and($facts['arch'])->toBe('aarch64')
        ->and($facts['patchStatus'])->toBe(['failed' => false, 'updates' => 2, 'security' => 1, 'rebootRequired' => false]);
});

it('does not read the usage of a server of another team', function () {
    $other = Server::factory()->create(['team_id' => Team::factory()->create()->id]);

    expect(fn () => Livewire::test(ServerIndex::class)->call('serverUsage', $other->uuid))
        ->toThrow(ModelNotFoundException::class);
});

it('gives the server table rows a status badge', function () {
    $this->server->forceFill(['sentinel_updated_at' => now(), 'sentinel_waiting_since' => null])->saveQuietly();
    $badge = fn () => Livewire::test(ServerIndex::class)->instance()->serverTableFacts($this->server->refresh())['badge'];

    expect($badge())->toBe(['state' => 'online', 'label' => 'Online', 'tone' => 'success', 'note' => null]);

    $this->server->settings->update(['is_reachable' => false]);
    expect($badge())->toBe(['state' => 'unreachable', 'label' => 'Unreachable', 'tone' => 'error', 'note' => null]);

    $this->server->settings->update(['is_reachable' => true, 'is_usable' => false]);
    expect($badge())->toBe(['state' => 'unknown', 'label' => 'Unknown', 'tone' => 'neutral', 'note' => null]);
});

it('shows Issue and the reason, not Online, when the proxy or Sentinel of an online server needs work', function () {
    $this->server->forceFill(['sentinel_updated_at' => now(), 'sentinel_waiting_since' => null])->saveQuietly();
    $this->server->proxy->set('type', 'TRAEFIK');
    $this->server->proxy->set('status', 'running');
    $this->server->save();
    $badge = fn () => Livewire::test(ServerIndex::class)->instance()->serverTableFacts($this->server->refresh())['badge'];

    expect($badge())->toBe(['state' => 'online', 'label' => 'Online', 'tone' => 'success', 'note' => null]);

    $this->server->proxy->set('status', 'exited');
    $this->server->save();
    expect($badge())->toBe(['state' => 'attention', 'label' => 'Issue', 'tone' => 'warning', 'note' => 'Proxy not running']);

    $this->server->forceFill(['sentinel_updated_at' => now()->subDay()])->saveQuietly();
    expect($badge()['note'])->toBe('Proxy not running · Sentinel out of sync');
});

it('counts the problem badges in the summaries of /servers and the home page', function () {
    $badges = [['state' => 'online'], ['state' => 'attention'], ['state' => 'unreachable'], ['state' => 'attention'], ['state' => 'disabled']];

    expect(ServerIndex::serverStatusSummary($badges))->toBe('1 unreachable, 1 disabled, 2 with issues')
        ->and(ServerIndex::serverStatusSummary([['state' => 'attention']]))->toBe('1 with an issue')
        ->and(ServerIndex::serverStatusSummary([['state' => 'online']]))->toBe('');

    $this->server->settings->update(['is_reachable' => false]);
    app(ToggleStar::class)->handle($this->user, $this->server);
    Livewire::test(Dashboard::class)->assertSee('Your pinned servers: 1 unreachable.');
});

it('says on the badge of a disabled server that Coolify does not connect, and why', function () {
    $badge = fn () => Livewire::test(ServerIndex::class)->instance()->serverTableFacts($this->server->refresh())['badge'];

    $this->server->settings->update(['force_disabled' => true]);
    expect($badge())->toBe(['state' => 'disabled', 'label' => 'Disabled', 'tone' => 'error', 'note' => 'Coolify does not connect: unreachable 7+ days']);

    // A transfer disables the server too; the badge names the transfer, not the cleanup.
    $this->server->forceFill(['server_metadata' => ['transfer' => ['status' => 'transferred']]])->saveQuietly();
    expect($badge())->toBe(['state' => 'transferred', 'label' => 'Transferred', 'tone' => 'neutral', 'note' => 'Coolify does not connect: moved away']);
});

it('shows the cause of a disabled server on the list and on the server page', function () {
    $this->server->settings->update(['force_disabled' => true]);

    Livewire::test(ServerIndex::class)
        ->assertSee('Coolify does not connect: unreachable 7+ days');
    Livewire::test(ServerShow::class, ['server_uuid' => $this->server->uuid])
        ->assertSee('unreachable for more than 7 days');
});
