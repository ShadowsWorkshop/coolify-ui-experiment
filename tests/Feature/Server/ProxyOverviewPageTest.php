<?php

use App\Actions\Proxy\GetTraefikCertificates;
use App\Actions\Proxy\GetTraefikRoutes;
use App\Livewire\Server\Proxy\Overview;
use App\Models\InstanceSettings;
use App\Models\Server;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
    $this->server->save();
});

it('shows what to fix, and ignores an item', function () {
    GetTraefikRoutes::mock()->shouldReceive('handle')->andReturn([
        'routers' => [
            ['name' => 'https-0-a@docker', 'provider' => 'docker', 'rule' => 'Host(`a.example.com`)', 'entryPoints' => ['https'], 'service' => 'https-0-a', 'tls' => ['certResolver' => 'letsencrypt']],
            ['name' => 'https-0-b@docker', 'provider' => 'docker', 'rule' => 'Host(`b.example.com`)', 'entryPoints' => ['https'], 'service' => 'https-0-b', 'error' => ['middleware "m" does not exist']],
        ],
        'services' => [
            'https-0-a@docker' => ['name' => 'https-0-a@docker', 'container' => 'a', 'containerStatus' => 'running', 'loadBalancer' => ['servers' => [['url' => 'http://a:80']]]],
            'https-0-b@docker' => ['name' => 'https-0-b@docker', 'container' => 'b', 'containerStatus' => 'running', 'loadBalancer' => ['servers' => [['url' => 'http://b:80']]]],
        ],
        'api' => true,
    ]);
    GetTraefikCertificates::mock()->shouldReceive('handle')->andReturn([
        ['id' => '1', 'resolver' => 'letsencrypt', 'main_domain' => 'a.example.com', 'sans' => [], 'store' => null, 'expires_at' => now()->addDays(5)->toIso8601String(), 'in_use' => true],
    ]);

    $page = Livewire::test(Overview::class, ['server_uuid' => $this->server->uuid])
        ->assertSee('b.example.com: Traefik does not use this route')
        ->assertSee('The certificate of a.example.com expires in')
        // The Routes table is on Proxy › Routing.
        ->assertDontSee('data-proxy-route="b.example.com"', false);

    $page->call('ignoreAttention', 'proxy-route-error:b.example.com');
    expect($this->server->settings->fresh()->ignored_attention)->toHaveKey('proxy-route-error:b.example.com');
});

it('does not show the route of a stopped app as an item of Action required', function () {
    GetTraefikRoutes::mock()->shouldReceive('handle')->andReturn([
        'routers' => [
            ['name' => 'http-0-off@docker', 'provider' => 'docker', 'rule' => 'Host(`off.example.com`)', 'entryPoints' => ['http'], 'service' => 'http-0-off'],
        ],
        'services' => [
            'http-0-off@docker' => ['name' => 'http-0-off@docker', 'container' => 'off', 'containerStatus' => 'exited', 'loadBalancer' => ['servers' => [['url' => 'http://off:80']]]],
        ],
        'api' => true,
    ]);
    GetTraefikCertificates::mock()->shouldReceive('handle')->andReturn([]);

    Livewire::test(Overview::class, ['server_uuid' => $this->server->uuid])
        ->assertDontSee('off.example.com')
        ->assertDontSee('the app does not run');
});

it('says when the server does not use Traefik', function () {
    $this->server->proxy->set('type', 'CADDY');
    $this->server->save();

    Livewire::test(Overview::class, ['server_uuid' => $this->server->uuid])
        ->assertSee('The overview reads Traefik only');
});
