<?php

use App\Actions\Proxy\GetProxyConfiguration;
use App\Actions\Proxy\SaveProxyConfiguration;
use App\Livewire\Server\Proxy\Metrics;
use App\Models\InstanceSettings;
use App\Models\Server;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    InstanceSettings::forceCreate(['id' => 0]);
    Queue::fake();
    $this->user = User::factory()->create();
    $this->team = Team::factory()->create();
    $this->user->teams()->attach($this->team, ['role' => 'owner']);
    $this->actingAs($this->user);
    session(['currentTeam' => $this->team]);
    $this->server = Server::factory()->create(['team_id' => $this->team->id]);
    $this->server->settings->forceFill(['is_reachable' => true, 'is_usable' => true])->save();
    $this->server->proxy->set('type', 'TRAEFIK');
    $this->server->proxy->set('status', 'running');
    $this->server->proxy->set('last_saved_proxy_configuration', "services:\n  traefik:\n    command:\n      - '--api.dashboard=true'\n      - '--entrypoints.http.address=:80'\n");
    $this->server->save();
});

it('shows the charts and offers to turn on the runtime metrics on a private entry point', function () {
    GetProxyConfiguration::mock()->shouldReceive('handle')->andReturn($this->server->proxy->get('last_saved_proxy_configuration'));
    SaveProxyConfiguration::mock()->shouldReceive('handle')->once()->withArgs(fn ($server, string $configuration) => str_contains($configuration,
        "      - '--entrypoints.metrics.address=127.0.0.1:8082'\n      - '--metrics.prometheus=true'\n      - '--metrics.prometheus.entrypoint=metrics'\n      - '--api.dashboard=true'"));

    Livewire::test(Metrics::class, ['server_uuid' => $this->server->uuid])
        ->assertSee('Process')
        ->assertSee('Traffic')
        ->assertSee('Runtime metrics are off')
        ->call('turnOnMetrics')
        ->assertDispatched('success');
});

it('gives the chart lines from the kept samples', function () {
    // A sample of a second ago: the page does not read a new one yet.
    $at = (int) now()->getTimestampMs();
    Cache::put("server:{$this->server->id}:proxy-metrics", [
        ['t' => $at - 5000, 'cpu' => 1.0, 'rss' => 1048576, 'rx' => 0, 'tx' => 0, 'goroutines' => 40.0],
        ['t' => $at - 1000, 'cpu' => 1.5, 'rss' => 2097152, 'rx' => 4000, 'tx' => 8000, 'goroutines' => 41.0],
    ], 60);

    $series = Livewire::test(Metrics::class, ['server_uuid' => $this->server->uuid])->instance()->series();

    expect($series['ok'])->toBeTrue()
        ->and($series['runtime'])->toBeTrue()
        ->and($series['memory'])->toHaveCount(2)
        ->and($series['in'])->toBe([[$at - 1000, 1000.0]]);
});

it('shows the history for a time range, and the live samples for Live', function () {
    $at = (int) now()->getTimestampMs();
    Cache::put("server:{$this->server->id}:proxy-metrics:history", [
        ['t' => $at - 7200000, 'cpu' => 1.0, 'rss' => 1048576, 'rx' => 0, 'tx' => 0],
        ['t' => $at - 120000, 'cpu' => 1.0, 'rss' => 1048576, 'rx' => 0, 'tx' => 0],
        ['t' => $at - 60000, 'cpu' => 1.6, 'rss' => 2097152, 'rx' => 6000, 'tx' => 0],
    ], 60);
    Cache::put("server:{$this->server->id}:proxy-metrics", [['t' => $at - 1000, 'cpu' => 2.0, 'rss' => 3145728, 'rx' => 0, 'tx' => 0]], 60);

    $page = Livewire::test(Metrics::class, ['server_uuid' => $this->server->uuid])->set('range', '1h');
    $hour = $page->instance()->series();
    $live = $page->set('range', 'live')->instance()->series();

    // The last hour: the two newer history samples (the one of two hours ago is out), and a rate between them.
    expect($hour['live'])->toBeFalse()
        ->and($hour['window'])->toBe(3600000)
        ->and($hour['memory'])->toHaveCount(2)
        ->and($hour['in'])->toBe([[$at - 60000, 100.0]])
        ->and($live['live'])->toBeTrue()
        ->and($live['memory'])->toBe([[$at - 1000, 3145728]]);
});
