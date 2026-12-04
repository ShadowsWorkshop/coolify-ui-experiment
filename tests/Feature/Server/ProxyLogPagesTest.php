<?php

use App\Actions\Proxy\GetProxyConfiguration;
use App\Actions\Proxy\SaveProxyConfiguration;
use App\Livewire\Server\Proxy\Errors;
use App\Livewire\Server\Proxy\Messages;
use App\Livewire\Server\Proxy\Requests;
use App\Models\InstanceSettings;
use App\Models\Server;
use App\Models\Team;
use App\Models\User;
use App\Support\ProxyLog;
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

    // The SSH reads, as the pages keep them.
    Cache::put("server:{$this->server->id}:proxy-overview", ['routes' => ['routers' => [], 'services' => [], 'api' => false], 'certificates' => [], 'checked_at' => now()->toIso8601String()], 60);
    $this->log = fn (string $output, string $within) => Cache::put("server:{$this->server->id}:proxy-log:{$within}", [...ProxyLog::parse($output), 'read_at' => now()->toIso8601String(), 'ok' => true], 60);
});

it('lists the requests with a status filter and search', function () {
    ($this->log)(implode("\n", [
        '10.0.0.1 - - [15/Nov/2026:14:57:07 +0000] "GET /ok HTTP/2.0" 200 10 "-" "-" 1 "https-0-a@docker" "http://a:80" 3ms',
        '10.0.0.2 - - [15/Nov/2026:14:57:08 +0000] "GET /broken HTTP/2.0" 502 10 "-" "-" 2 "https-0-a@docker" "-" 7ms',
    ]), '1h');

    $page = Livewire::test(Requests::class, ['server_uuid' => $this->server->uuid])
        ->set('within', '1h')
        ->assertSee('/ok')
        ->assertSee('/broken')
        ->call('toggle', 'status', '5xx')
        ->assertDontSee('/ok')
        ->assertSee('/broken')
        ->call('resetFilters')
        ->set('search', '10.0.0.1')
        ->assertSee('/ok')
        ->assertDontSee('/broken');

    // A row opens the side sheet with the timing and the fields.
    $key = Requests::key(ProxyLog::parse('10.0.0.1 - - [15/Nov/2026:14:57:07 +0000] "GET /ok HTTP/2.0" 200 10 "-" "-" 1 "https-0-a@docker" "http://a:80" 3ms')['requests'][0]);
    $page->call('openRequest', $key)
        ->assertSet('sheet', true)
        ->assertSee('data-proxy-request-sheet', false)
        ->assertSee('Upstream address')
        ->assertSee('http://a:80');
});

it('counts the requests by status class in the Summary, and a tile shows only that class', function () {
    ($this->log)(implode("\n", [
        '10.0.0.1 - - [15/Nov/2026:14:57:07 +0000] "GET /ok HTTP/2.0" 200 10 "-" "-" 1 "https-0-a@docker" "http://a:80" 3ms',
        '10.0.0.1 - - [15/Nov/2026:14:57:08 +0000] "GET /ok2 HTTP/2.0" 200 10 "-" "-" 2 "https-0-a@docker" "http://a:80" 3ms',
        '10.0.0.2 - - [15/Nov/2026:14:57:09 +0000] "GET /broken HTTP/2.0" 502 10 "-" "-" 3 "https-0-a@docker" "-" 7ms',
    ]), '1h');

    Livewire::test(Requests::class, ['server_uuid' => $this->server->uuid])
        ->set('within', '1h')
        ->assertViewHas('total', 3)
        ->assertViewHas('classCounts', ['2xx' => 2, '3xx' => 0, '4xx' => 0, '5xx' => 1])
        ->assertSee('2 · 67 %')
        ->assertSee('1 · 33 %')
        ->call('showStatus', '5xx')
        ->assertSet('status', ['5xx'])
        ->assertDontSee('/ok2')
        ->assertSee('/broken')
        // The same tile again: all requests.
        ->call('showStatus', '5xx')
        ->assertSet('status', [])
        ->assertSee('/ok2');
});

it('offers to turn on the access log when it is off, and adds the flag to the configuration', function () {
    ($this->log)('', '1h');
    GetProxyConfiguration::mock()->shouldReceive('handle')->andReturn($this->server->proxy->get('last_saved_proxy_configuration'));
    SaveProxyConfiguration::mock()->shouldReceive('handle')->once()->withArgs(function ($server, string $configuration) {
        return str_contains($configuration, "      - '--accesslog=true'\n      - '--accesslog.format=json'\n      - '--api.dashboard=true'");
    });

    Livewire::test(Requests::class, ['server_uuid' => $this->server->uuid])
        ->set('within', '1h')
        ->assertSee('The access log is off')
        ->call('turnOnAccessLog')
        ->assertDispatched('success');
});

it('lists Traefik messages on the Errors page, and has no failed requests', function () {
    ($this->log)(implode("\n", [
        '10.0.0.2 - - [15/Nov/2026:14:57:08 +0000] "GET / HTTP/2.0" 503 10 "-" "-" 2 "catchall@file" "http://coolify-proxy-error-pages:80" 1ms',
        '10.0.0.3 - - [15/Nov/2026:14:57:09 +0000] "GET / HTTP/2.0" 503 10 "-" "-" 3 "catchall@file" "http://coolify-proxy-error-pages:80" 1ms',
        '2026-11-15T14:43:17Z ERR github.com/x/router.go:266 > error="middleware \\"auth@docker\\" does not exist" routerName=https-0-flask@docker',
    ]), '24h');

    Livewire::test(Errors::class, ['server_uuid' => $this->server->uuid])
        ->assertDontSee('Failed requests')
        ->assertDontSee('Proxy messages')
        ->assertDontSeeHtml('data-proxy-request-error')
        ->assertSee('Configuration')
        ->assertSeeHtml('data-proxy-log-details')
        ->assertSeeHtml('data-proxy-error-actions')
        ->assertSee('What it means')
        ->assertSee('middleware &quot;auth@docker&quot; does not exist', false);
});

it('says so on the Errors page when the log has no messages', function () {
    ($this->log)('', '24h');

    Livewire::test(Errors::class, ['server_uuid' => $this->server->uuid])
        ->assertSee('Error log')
        ->assertSee('No warnings or errors')
        ->assertSeeHtml('data-proxy-error-actions');
});

it('groups Traefik messages on the Overview after the page has loaded', function () {
    ($this->log)('2026-11-15T14:43:17Z ERR github.com/x/router.go:266 > error="middleware \\"auth@docker\\" does not exist" routerName=https-0-flask@docker', '24h');

    Livewire::test(Messages::class, ['server' => $this->server])
        ->assertSee('Proxy messages')
        ->assertSeeHtml('data-proxy-messages-loading')
        ->assertDontSeeHtml('data-proxy-message-details')
        ->call('loadMessages')
        ->assertDontSeeHtml('data-proxy-messages-loading')
        ->assertSee('Configuration')
        ->assertSeeHtml('data-proxy-message-details');
});

it('shows nothing of a server of another team', function () {
    $this->actingAs(User::factory()->create());

    expect(fn () => Livewire::test(Requests::class, ['server_uuid' => $this->server->uuid]))->toThrow(Exception::class);
});
