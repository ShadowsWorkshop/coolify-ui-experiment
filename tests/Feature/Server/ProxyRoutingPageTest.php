<?php

use App\Actions\Proxy\ApplyTraefikRoutes;
use App\Actions\Proxy\ApplyTraefikSettings;
use App\Actions\Proxy\CheckTraefikTargets;
use App\Actions\Proxy\GetTraefikCertificates;
use App\Actions\Proxy\GetTraefikRoutes;
use App\Livewire\Server\Proxy;
use App\Livewire\Server\Proxy\RouteEditor;
use App\Livewire\Server\Proxy\Routing;
use App\Models\InstanceSettings;
use App\Models\Server;
use App\Models\Team;
use App\Models\User;
use App\Support\ProxyOverview;
use App\Support\TraefikRoutes;
use App\Support\TraefikSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Symfony\Component\Yaml\Yaml;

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
    GetTraefikCertificates::mock()->shouldReceive('handle')->andReturn([]);

    // The routes that Traefik has: one app, plus the saved custom routes (as their dynamic file gives them).
    $server = $this->server;
    GetTraefikRoutes::mock()->shouldReceive('handle')->andReturnUsing(function () use ($server) {
        $routers = [['name' => 'https-0-a@docker', 'provider' => 'docker', 'rule' => 'Host(`app.example.com`)', 'entryPoints' => ['https'], 'service' => 'https-0-a', 'tls' => ['certResolver' => 'letsencrypt']]];
        $services = ['https-0-a@docker' => ['name' => 'https-0-a@docker', 'container' => 'a', 'containerStatus' => 'running', 'loadBalancer' => ['servers' => [['url' => 'http://a:80']]]]];
        $file = Yaml::parse((string) TraefikRoutes::build(TraefikRoutes::for($server->fresh())))['http'] ?? [];
        foreach ($file['routers'] ?? [] as $name => $router) {
            $routers[] = ['name' => $name.'@file', 'provider' => 'file', ...$router];
        }
        foreach ($file['services'] ?? [] as $name => $service) {
            $services[$name.'@file'] = ['name' => $name.'@file', 'provider' => 'file', 'loadBalancer' => $service['loadBalancer'] ?? ['servers' => []]];
        }

        return ['routers' => $routers, 'services' => $services, 'api' => false];
    });
    $this->applied = new ArrayObject;
    $applied = $this->applied;
    ApplyTraefikRoutes::mock()->shouldReceive('handle')->andReturnUsing(function ($server, array $routes) use ($applied) {
        TraefikRoutes::save($server, $routes);
        ProxyOverview::forget($server);
        $applied[] = $routes;
    });
    $this->route = fn (array $values = []) => [...TraefikRoutes::blank(), 'id' => 'abc12345', 'host' => 'nas.example.com', 'targets' => ['http://192.168.1.20:5000'], ...$values];
});

it('shows the routing behavior first, then the routes of Coolify and the custom ones', function () {
    TraefikRoutes::save($this->server, [($this->route)(), ($this->route)(['id' => 'off00001', 'host' => 'off.example.com', 'enabled' => false])]);

    Livewire::test(Routing::class, ['server_uuid' => $this->server->uuid])
        ->assertSeeInOrder(['Routing behavior', 'A request without a route', 'Routes', 'app.example.com'])
        ->assertSeeHtml(['data-proxy-route="app.example.com"', 'data-proxy-route="nas.example.com"', 'data-proxy-route="off.example.com"', 'data-proxy-route-add'])
        ->assertSee(['Custom route', 'Outside Coolify', 'Disabled'])
        ->set('show', 'custom')
        ->assertDontSeeHtml('data-proxy-route="app.example.com"')
        ->set('show', 'coolify')
        ->assertDontSeeHtml('data-proxy-route="nas.example.com"');
});

it('creates a route in the form with the sidebar', function () {
    CheckTraefikTargets::mock()->shouldReceive('handle')->andReturn([], ['http://192.168.1.20:5000'], []);

    Livewire::test(Routing::class, ['server_uuid' => $this->server->uuid])
        ->assertSeeHtml(['data-proxy-route-editor', 'data-proxy-route-add', 'data-proxy-route-add-kind="tcp"', 'data-proxy-route-add-kind="udp"'])
        ->assertSee(['Send to a service', 'TCP port', 'UDP port']);

    Livewire::test(RouteEditor::class, ['server' => $this->server])
        ->assertSet('open', false)
        ->dispatch('route-editor-open')
        ->assertSet('open', true)
        ->assertSet('routeId', null)
        ->assertSeeHtml(['data-nav', 'menu-item', 'data-proxy-route-flow', 'data-proxy-route-kind="stream"', 'data-proxy-route-tab="reliability"', 'data-proxy-route-tab="config"'])
        ->assertSee(['New route', 'What the route does', 'Send to a service', 'TCP or UDP port', 'Hostname', 'Protocol', 'Check target', 'Domains', 'Protection', 'Reliability', 'Limits', 'Headers', 'Advanced', 'Flow preview', 'Create route'])
        ->assertSeeHtml(['data-proxy-route-preset="form.max_body_mb"', 'tfr-group'])
        ->assertSee(['Load balancer', 'Round robin', 'Least busy', 'Same visitor, same address', 'Fastest'])
        ->assertSeeHtml(['data-proxy-route-weights', 'data-proxy-route-balancer', 'tfr-fork'])
        ->assertDontSeeHtml('ui-setting-row')
        ->set('form.host', 'nas.example.com')
        ->set('form.targets', ['http://192.168.1.20:5000'])
        ->set('form.paths', [['path' => '/api', 'target' => 'http://192.168.1.30:8080', 'strip' => false]])
        ->assertSee(['custom-preview', 'custom-preview-p1', 'PathPrefix(`/api`)'], false)
        ->set('form.paths', [])
        ->call('check')
        ->assertSee('http://192.168.1.20:5000 answers')
        ->call('check')
        ->assertSee('does not answer')
        ->call('save')
        ->assertDispatched('success')
        ->assertDispatched('routes-changed')
        ->assertSet('open', false);

    expect($this->applied[0][0])->toMatchArray(['type' => 'forward', 'host' => 'nas.example.com', 'protocol' => 'https', 'targets' => ['http://192.168.1.20:5000'], 'enabled' => true]);
});

it('does not create a wrong route or one for a hostname that a resource has', function () {
    Livewire::test(RouteEditor::class, ['server' => $this->server])
        ->dispatch('route-editor-open')
        ->set('form.host', 'app.example.com')
        ->set('form.targets', ['http://192.168.1.20:5000'])
        ->call('save')
        ->assertDispatched('error')
        ->assertSet('open', true)
        ->set('form.host', 'https://nas.example.com')
        ->call('save')
        ->assertDispatched('error')
        ->set('form.host', 'old.example.com')
        ->set('form.type', 'redirect')
        ->call('save')
        ->assertDispatched('error')
        ->set('form.type', 'forward')
        ->set('form.aliases', ['app.example.com'])
        ->call('save')
        ->assertDispatched('error');
    Livewire::test(Routing::class, ['server_uuid' => $this->server->uuid])->call('deleteRoute', 'nothing');

    expect($this->applied)->toHaveCount(0);
});

it('changes every option of a route in the form', function () {
    TraefikRoutes::save($this->server, [($this->route)()]);
    CheckTraefikTargets::mock()->shouldReceive('handle')->andReturn([]);

    Livewire::test(RouteEditor::class, ['server' => $this->server])
        ->dispatch('route-editor-open', id: 'abc12345')
        ->assertSet('routeId', 'abc12345')
        ->assertSet('form.host', 'nas.example.com')
        ->assertSee(['nas.example.com', 'Custom route', 'custom-abc12345', 'Save'])
        ->set('form.protocol', 'both')
        ->set('form.health_path', '/health')
        ->set('form.fallback', 'http://192.168.1.99:8080')
        ->set('form.max_body_mb', 100)
        ->set('form.allow_ips', ['10.0.0.0/8'])
        ->set('form.targets', ['http://192.168.1.20:5000', 'http://192.168.1.21:5000'])
        ->set('form.weights', [3, 1])
        ->set('form.strategy', 'leasttime')
        ->set('form.aliases', ['files.example.com'])
        ->set('form.security_headers', true)
        ->set('access', 'login')
        ->set('form.auth_url', 'http://authelia:9091/api/authz/forward-auth')
        ->call('addPath')
        ->set('form.paths.0', ['path' => '/api', 'target' => 'http://192.168.1.30:8080', 'strip' => true])
        ->call('addHeader', 'response_headers')
        ->set('form.response_headers.0', ['name' => 'X-Frame-Options', 'value' => 'DENY'])
        ->call('save')
        ->assertDispatched('success')
        ->assertSet('open', false)
        ->dispatch('route-editor-open', id: 'abc12345')
        ->assertSet('access', 'login')
        ->assertSee(['healthCheck', 'ipAllowList', 'forwardAuth', 'failover', 'custom-abc12345-p1'])
        // A password instead of the login service; a saved user keeps the hash when no new password is typed.
        ->set('access', 'password')
        ->call('addUser')
        ->set('users.0', ['name' => 'admin', 'password' => 'secret-pass', 'hash' => ''])
        ->call('removeRow', 'paths', 0)
        ->call('save')
        ->assertDontSee('secret-pass')
        ->dispatch('route-editor-open', id: 'abc12345')
        ->assertSet('access', 'password')
        ->assertSet('users.0.password', '')
        ->call('save');

    [$first, $second, $third] = [$this->applied[0][0], $this->applied[1][0], $this->applied[2][0]];
    expect($this->applied[0])->toHaveCount(1)
        ->and($first)->toMatchArray(['id' => 'abc12345', 'protocol' => 'both', 'health_path' => '/health', 'fallback' => 'http://192.168.1.99:8080', 'max_body_mb' => 100, 'allow_ips' => ['10.0.0.0/8'],
            'aliases' => ['files.example.com'], 'security_headers' => true, 'weights' => [3, 1], 'strategy' => 'leasttime', 'auth_url' => 'http://authelia:9091/api/authz/forward-auth', 'users' => [],
            'paths' => [['path' => '/api', 'target' => 'http://192.168.1.30:8080', 'strip' => true]], 'response_headers' => [['name' => 'X-Frame-Options', 'value' => 'DENY']]])
        ->and($second)->toMatchArray(['auth_url' => '', 'paths' => []])
        ->and($second['users'][0]['name'])->toBe('admin')
        ->and(password_verify('secret-pass', $second['users'][0]['hash']))->toBeTrue()
        ->and($third['users'])->toBe($second['users']);
});

it('does not save a wrong option', function () {
    TraefikRoutes::save($this->server, [($this->route)()]);

    Livewire::test(RouteEditor::class, ['server' => $this->server])
        ->dispatch('route-editor-open', id: 'abc12345')
        ->set('form.health_path', 'no slash')
        ->call('save')
        ->assertDispatched('error')
        ->set('form.health_path', '')
        ->set('form.fallback', 'http://192.168.1.99:8080')
        ->call('save')
        ->assertDispatched('error')
        ->set('form.fallback', '')
        ->set('access', 'password')
        ->call('save')
        ->assertDispatched('error')
        ->call('addUser')
        ->set('users.0', ['name' => 'admin', 'password' => '', 'hash' => ''])
        ->call('save')
        ->assertDispatched('error')
        ->set('access', 'login')
        ->call('save')
        ->assertDispatched('error')
        ->assertSet('open', true);

    expect($this->applied)->toHaveCount(0);
});

it('adds a TCP route: a new port goes to Proxy › Configuration, and opens after a restart', function () {
    TraefikSettings::save($this->server, TraefikSettings::defaults());
    $settings = [];
    ApplyTraefikSettings::mock()->shouldReceive('handle')->once()->andReturnUsing(function ($server, array $values) use (&$settings) {
        $settings = $values;
        TraefikSettings::save($server, $values);

        return '';
    });
    CheckTraefikTargets::mock()->shouldReceive('handle')->never();

    Livewire::test(RouteEditor::class, ['server' => $this->server])
        ->dispatch('route-editor-open', type: 'tcp')
        ->assertSet('form.type', 'tcp')
        ->set('form.port', 5432)
        ->set('form.targets', ['postgres:5432'])
        ->set('form.allow_ips', ['10.0.0.0/8'])
        ->call('save')
        ->assertDispatched('warning')
        ->assertSet('open', false)
        // The same port again: it exists now, no restart.
        ->dispatch('route-editor-open', type: 'udp')
        ->set('form.port', 80)
        ->set('form.targets', ['10.0.0.6:53'])
        ->call('save')
        ->assertDispatched('error');

    expect($settings['entrypoints'])->toBe([['name' => 'tcp-5432', 'port' => 5432, 'protocol' => 'tcp']])
        ->and($this->applied[0][0])->toMatchArray(['type' => 'tcp', 'port' => 5432, 'entry_point' => 'tcp-5432', 'targets' => ['postgres:5432'], 'allow_ips' => ['10.0.0.0/8'], 'host' => '']);

    Livewire::test(Routing::class, ['server_uuid' => $this->server->uuid])
        ->assertSeeHtml('data-proxy-route-custom="'.$this->applied[0][0]['id'].'"')
        ->assertSee(['Port 5432', 'TCP port', 'Plain TCP']);
});

it('shares the HTTPS port with a TCP route that has TLS and a hostname', function () {
    TraefikSettings::save($this->server, TraefikSettings::defaults());
    ApplyTraefikSettings::mock()->shouldReceive('handle')->never();
    CheckTraefikTargets::mock()->shouldReceive('handle')->andReturn([]);

    Livewire::test(RouteEditor::class, ['server' => $this->server])
        ->dispatch('route-editor-open', type: 'tcp')
        ->set('form.port', 443)
        ->set('form.targets', ['10.0.0.5:5432'])
        ->call('save')
        ->assertDispatched('error')
        ->set('form.tls', 'passthrough')
        ->set('form.host', 'db.example.com')
        ->call('save')
        ->assertDispatched('success');

    expect($this->applied[0][0])->toMatchArray(['entry_point' => 'https', 'tls' => 'passthrough', 'host' => 'db.example.com']);
});

it('turns a route off and on from its row', function () {
    TraefikRoutes::save($this->server, [($this->route)()]);

    Livewire::test(Routing::class, ['server_uuid' => $this->server->uuid])
        ->call('toggleRoute', 'abc12345')
        ->assertDispatched('success')
        ->assertSee('Disabled')
        ->call('toggleRoute', 'abc12345');

    expect($this->applied[0][0]['enabled'])->toBeFalse()->and($this->applied[1][0]['enabled'])->toBeTrue();
});

it('does not let a member open the form or delete a route', function () {
    TraefikRoutes::save($this->server, [($this->route)()]);
    $member = User::factory()->create();
    $member->teams()->attach($this->team, ['role' => 'member']);
    $this->actingAs($member);

    Livewire::test(Routing::class, ['server_uuid' => $this->server->uuid])
        ->assertSeeHtml('data-proxy-route="nas.example.com"')
        ->assertDontSeeHtml(['data-proxy-route-add', 'data-proxy-route-delete', 'data-proxy-route-editor', 'data-proxy-route-toggle'])
        ->call('deleteRoute', 'abc12345')
        ->call('toggleRoute', 'abc12345');
    Livewire::test(RouteEditor::class, ['server' => $this->server])
        ->set('form.host', 'x.example.com')
        ->set('form.targets', ['http://192.168.1.20:5000'])
        ->call('save')
        ->assertSet('open', false);

    expect($this->applied)->toHaveCount(0)->and(TraefikRoutes::for($this->server->fresh()))->toHaveCount(1);
});

it('has the routing behavior only on the Routing page, with one choice for a request without a route', function () {
    Livewire::test(Proxy::class, ['server' => $this->server])
        ->assertDontSee('Routing behavior')
        ->assertSee('Proxy type');

    $this->server->proxy->set('redirect_url', 'https://example.com');
    $this->server->save();
    Livewire::test(Proxy::class, ['server' => $this->server, 'part' => 'routing'])
        ->assertSee(['Routing behavior', 'Labels of a resource', 'Certificate resolver', 'A request without a route', 'Redirect URL'])
        ->assertDontSee(['Proxy type', 'Error page (HTML)'])
        ->assertSet('unknown', 'redirect');
});

it('reads the routes from Traefik only', function () {
    $this->server->proxy->set('type', 'CADDY');
    $this->server->save();

    Livewire::test(Routing::class, ['server_uuid' => $this->server->uuid])
        ->assertSee(['The routes are read from Traefik only', 'Routing behavior'])
        ->assertDontSeeHtml('data-proxy-route-add');
});
