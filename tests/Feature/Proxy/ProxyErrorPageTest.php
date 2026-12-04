<?php

use App\Actions\Proxy\ApplyTraefikSettings;
use App\Actions\Proxy\StopProxy;
use App\Enums\ProxyTypes;
use App\Events\ProxyStatusChanged;
use App\Events\ProxyStatusChangedUI;
use App\Livewire\Server\Proxy\ErrorPage;
use App\Livewire\Server\Proxy\TraefikConfiguration;
use App\Models\Application;
use App\Models\InstanceSettings;
use App\Models\PrivateKey;
use App\Models\Server;
use App\Models\Team;
use App\Models\User;
use App\Support\TraefikFeatures;
use App\Support\TraefikSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Process;
use Livewire\Livewire;
use Symfony\Component\Yaml\Yaml;

uses(RefreshDatabase::class);

// Servers stay in a static identity map; do not leak them into later test files.
afterEach(fn () => Server::flushIdentityMap());

beforeEach(function () {
    Server::flushIdentityMap();
    Event::fake([ProxyStatusChanged::class, ProxyStatusChangedUI::class]);
    InstanceSettings::forceCreate(['id' => 0]);
    config(['constants.ssh.mux_enabled' => false]);
    fakeProxyFileUploads();

    $this->team = Team::factory()->create();
    $this->server = Server::factory()->create([
        'team_id' => $this->team->id,
        'user' => 'cooluser',
        'private_key_id' => PrivateKey::factory()->create(['team_id' => $this->team->id])->id,
    ]);
    $this->server->settings->update(['is_reachable' => true, 'is_usable' => true, 'force_disabled' => false]);
});

function useErrorPageProxy(Server $server, string $proxyType, array $proxy = []): Server
{
    $server->proxy->type = $proxyType;
    foreach ($proxy as $key => $value) {
        $server->proxy->{$key} = $value;
    }
    $server->save();

    return $server->refresh();
}

/**
 * @return array<int, string>
 */
function errorPageScriptLines(): array
{
    $lines = [];
    Process::assertRan(function ($process) use (&$lines) {
        array_push($lines, ...explode("\n", remoteProcessScript($process)));

        return true;
    });

    return $lines;
}

it('routes the Traefik catch-all through the errors middleware and keeps the 503', function () {
    $server = useErrorPageProxy($this->server, ProxyTypes::TRAEFIK->value);

    $config = Yaml::parse($server->defaultRedirectConfiguration());

    expect($config['http']['routers']['catchall']['service'])->toBe('noop')
        ->and($config['http']['routers']['catchall']['middlewares'])->toBe(['error-pages'])
        ->and($config['http']['services']['noop']['loadBalancer']['servers'])->toBe([])
        ->and($config['http']['middlewares']['error-pages']['errors'])->toBe([
            'status' => ['503'],
            'service' => 'error-pages',
            'query' => '/503.html',
        ])
        ->and($config['http']['services']['error-pages']['loadBalancer']['servers'])
        ->toBe([['url' => 'http://coolify-proxy-error-pages:80']]);
});

it('catches plain HTTP with a router without TLS', function (array $proxy, array $middlewares) {
    $server = useErrorPageProxy($this->server, ProxyTypes::TRAEFIK->value, $proxy);

    $routers = Yaml::parse($server->defaultRedirectConfiguration())['http']['routers'];

    // A router with `tls` matches only HTTPS, so plain HTTP needs the catchall-http router.
    expect($routers['catchall']['entryPoints'])->toBe(['https'])
        ->and($routers['catchall']['tls'])->toBe(['certResolver' => 'letsencrypt'])
        ->and($routers['catchall-http'])->toBe([
            'entryPoints' => ['http'],
            'service' => 'noop',
            'rule' => 'PathPrefix(`/`)',
            'priority' => -1000,
            'middlewares' => $middlewares,
        ]);
})->with([
    'error page' => [[], ['error-pages']],
    'redirect URL' => [['redirect_url' => 'https://example.com'], ['redirect-regexp']],
]);

it('serves the error page through Caddy with a 503 status', function () {
    $server = useErrorPageProxy($this->server, ProxyTypes::CADDY->value);

    expect($server->defaultRedirectConfiguration())
        ->toContain('reverse_proxy coolify-proxy-error-pages:80 {')
        ->toContain('rewrite /503.html')
        ->toContain('copy_response 503')
        ->not->toContain('respond 503');
});

it('keeps the redirect URL ahead of the error page', function (string $proxyType) {
    $server = useErrorPageProxy($this->server, $proxyType, ['redirect_url' => 'https://example.com']);
    $server->proxy_error_page = '<h1>custom</h1>';
    $server->save();

    $configuration = $server->defaultRedirectConfiguration();
    $server->setupDefaultRedirect();
    $lines = errorPageScriptLines();

    expect($configuration)->toContain('https://example.com')->not->toContain('error-pages')
        ->and($lines)->toContain('sudo docker rm -f coolify-proxy-error-pages >/dev/null 2>&1 || sudo true')
        ->and(implode("\n", $lines))->not->toContain('docker run');
})->with([ProxyTypes::TRAEFIK->value, ProxyTypes::CADDY->value]);

it('removes the catch-all and the page container when the default redirect is disabled', function () {
    $server = useErrorPageProxy($this->server, ProxyTypes::TRAEFIK->value, ['redirect_enabled' => false]);

    $server->setupDefaultRedirect();
    $lines = errorPageScriptLines();

    expect($lines)
        ->toContain('sudo rm -f /data/coolify/proxy//dynamic/default_redirect_503.yaml')
        ->toContain('sudo docker rm -f coolify-proxy-error-pages >/dev/null 2>&1 || sudo true')
        ->and(writtenProxyFile($lines, '/data/coolify/proxy//dynamic/default_redirect_503.yaml'))->toBeNull();
});

it('starts the page container through sudo before it writes the catch-all', function (string $proxyType, string $catchAll) {
    $server = useErrorPageProxy($this->server, $proxyType);

    $server->setupDefaultRedirect();
    $lines = errorPageScriptLines();

    $runLine = collect($lines)->search(fn (string $line) => str_contains($line, 'docker run -d --name coolify-proxy-error-pages'));
    $catchAllLine = collect($lines)->search(fn (string $line) => str_contains($line, "tee $catchAll"));

    expect($runLine)->toBeInt()
        ->and($catchAllLine)->toBeInt()
        ->and($runLine)->toBeLessThan($catchAllLine)
        ->and($lines[$runLine])->toBe('sudo docker start coolify-proxy-error-pages >/dev/null 2>&1 || sudo docker run -d --name coolify-proxy-error-pages --network coolify --restart unless-stopped --label coolify.managed=true -v /data/coolify/proxy/error-pages:/www:ro busybox:musl httpd -f -p 80 -h /www')
        ->and($lines)->toContain('sudo mkdir -p /data/coolify/proxy/error-pages && sudo find /data/coolify/proxy/error-pages -user root -exec chown -h cooluser:cooluser {} + && sudo chmod o-rwx /data/coolify/proxy/error-pages')
        // The page goes through scp, then sudo moves it into place.
        ->and(collect($lines)->contains(fn (string $line) => preg_match('#^sudo mv -f /tmp/coolify-upload-[0-9a-f]+ /data/coolify/proxy/error-pages/503.html$#', $line) === 1))->toBeTrue()
        ->and($lines)->toContain('sudo chmod 644 /data/coolify/proxy/error-pages/503.html')
        ->and(writtenProxyFile($lines, '/data/coolify/proxy/error-pages/503.html'))->toContain('This site is not available at the moment')
        ->and(writtenProxyFile($lines, $catchAll))->toContain('coolify-proxy-error-pages');
})->with([
    'traefik' => [ProxyTypes::TRAEFIK->value, '/data/coolify/proxy//dynamic/default_redirect_503.yaml'],
    'caddy' => [ProxyTypes::CADDY->value, '/data/coolify/proxy/caddy/dynamic/default_redirect_503.caddy'],
]);

it('pushes the custom page and falls back to the default page after a reset', function () {
    $server = useErrorPageProxy($this->server, ProxyTypes::TRAEFIK->value);
    $server->proxy_error_page = '<h1>Maintenance</h1>';
    $server->save();

    $server->setupDefaultRedirect();
    expect(writtenProxyFile(errorPageScriptLines(), '/data/coolify/proxy/error-pages/503.html'))->toBe('<h1>Maintenance</h1>');

    $server->proxy_error_page = null;
    $server->save();
    $server->setupDefaultRedirect();

    expect(writtenProxyFile(errorPageScriptLines(), '/data/coolify/proxy/error-pages/503.html'))
        ->toContain('This site is not available at the moment')
        ->toContain('https://coolify.io/docs/troubleshoot/applications/no-available-server')
        ->not->toContain($server->name)
        ->not->toContain($server->ip)
        ->not->toContain($this->team->name);
});

it('keeps Swarm servers on the plain catch-all without a page container', function (string $swarmSetting) {
    $server = useErrorPageProxy($this->server, ProxyTypes::TRAEFIK->value);
    $server->settings->update([$swarmSetting => true]);
    $server->refresh();

    $config = Yaml::parse($server->defaultRedirectConfiguration());
    $server->setupDefaultRedirect();

    expect($config['http']['routers'])->toBe(['catchall' => [
        'entryPoints' => ['http', 'https'],
        'service' => 'noop',
        'rule' => 'PathPrefix(`/`)',
        'tls' => ['certResolver' => 'letsencrypt'],
        'priority' => -1000,
    ]])
        ->and($config['http'])->not->toHaveKey('middlewares')
        ->and(array_keys($config['http']['services']))->toBe(['noop'])
        ->and(implode("\n", errorPageScriptLines()))->not->toContain('coolify-proxy-error-pages');
})->with(['is_swarm_manager', 'is_swarm_worker']);

it('removes the page container when the proxy stops', function () {
    $server = useErrorPageProxy($this->server, ProxyTypes::TRAEFIK->value);

    StopProxy::run($server);

    expect(errorPageScriptLines())->toContain('sudo docker rm -f coolify-proxy-error-pages 2>/dev/null || sudo true');
});

function errorPageUser(Team $team, string $role): User
{
    $user = User::factory()->create();
    $user->teams()->attach($team, ['role' => $role]);

    return $user;
}

function pageAdmin(Team $team): void
{
    test()->actingAs(errorPageUser($team, 'admin'));
    session(['currentTeam' => $team]);
}

it('adds the error page as a Traefik feature and removes it again', function () {
    $server = useErrorPageProxy($this->server, ProxyTypes::TRAEFIK->value);
    TraefikSettings::save($server, TraefikSettings::defaults());
    pageAdmin($this->team);
    $coolifyPage = view('proxy.error-page')->render();

    $component = Livewire::test(TraefikConfiguration::class, ['server' => $server])
        ->call('add', 'errorpage')
        ->assertSet('editing', 'page')
        ->assertSet('form.html', $coolifyPage)
        ->assertSeeHtml('wire:model="form.html"')
        ->set('form.html', '<h1>Maintenance</h1>')
        ->call('saveForm')
        ->assertDispatched('success')
        ->assertSet('dialog', false)
        ->assertSeeHtml('data-traefik-box="page:errorpage"')
        ->assertSee('Custom page');

    expect($server->fresh()->proxy_error_page)->toBe('<h1>Maintenance</h1>')
        ->and(writtenProxyFile(errorPageScriptLines(), '/data/coolify/proxy/error-pages/503.html'))->toBe('<h1>Maintenance</h1>');

    $component->call('remove', 'page', 'errorpage')
        ->assertDispatched('success')
        ->assertDontSeeHtml('data-traefik-box="page:errorpage"');

    expect($server->fresh()->proxy_error_page)->toBeNull();
});

it('stores nothing when the text is the page of Coolify', function () {
    $server = useErrorPageProxy($this->server, ProxyTypes::TRAEFIK->value);
    TraefikSettings::save($server, TraefikSettings::defaults());
    $server->proxy_error_page = '<h1>Old</h1>';
    $server->save();
    pageAdmin($this->team);

    Livewire::test(TraefikConfiguration::class, ['server' => $server])
        ->call('open', 'page', 'errorpage')
        ->assertSet('form.html', '<h1>Old</h1>')
        ->set('form.html', view('proxy.error-page')->render())
        ->call('saveForm')
        ->assertDispatched('success');

    expect($server->fresh()->proxy_error_page)->toBeNull();
});

it('keeps the error page editable for a redirect and says that it is not used', function () {
    $server = useErrorPageProxy($this->server, ProxyTypes::TRAEFIK->value, ['redirect_url' => 'https://example.com']);
    TraefikSettings::save($server, TraefikSettings::defaults());
    $server->proxy_error_page = '<h1>Waiting</h1>';
    $server->save();
    pageAdmin($this->team);

    Livewire::test(TraefikConfiguration::class, ['server' => $server])
        ->assertSee('Not used')
        ->call('open', 'page', 'errorpage')
        ->assertSeeHtml('data-traefik-page-note')
        ->set('form.html', '<h1>Changed</h1>')
        ->call('saveForm')
        ->assertDispatched('success');

    expect($server->fresh()->proxy_error_page)->toBe('<h1>Changed</h1>');
});

it('adds the middleware for a custom 502 page on managed Traefik, and asks for a restart', function () {
    $server = useErrorPageProxy($this->server, ProxyTypes::TRAEFIK->value);
    TraefikSettings::save($server, TraefikSettings::defaults());
    pageAdmin($this->team);
    ApplyTraefikSettings::mock()->shouldReceive('handle')->once()->andReturn('');

    Livewire::test(TraefikConfiguration::class, ['server' => $server])
        ->call('add', 'badgateway')
        ->assertSet('form.html', $server->proxyErrorPageDefault('502.html'))
        ->set('form.html', '<h1>Bad gateway</h1>')
        ->call('saveForm')
        ->assertDispatched('success', 'Saved. Restart the proxy to use it.');

    $server = $server->fresh();
    expect($server->proxy_error_pages)->toBe(['502.html' => '<h1>Bad gateway</h1>'])
        ->and($server->proxyCustomGatewayPages())->toBe(['502'])
        ->and(TraefikSettings::for($server)['gateway_pages'])->toBe(['502'])
        ->and(writtenProxyFile(errorPageScriptLines(), '/data/coolify/proxy/error-pages/502.html'))->toBe('<h1>Bad gateway</h1>');
});

it('offers only the pages that work when you manage the proxy file yourself', function () {
    $server = useErrorPageProxy($this->server, ProxyTypes::TRAEFIK->value);
    TraefikSettings::save($server, [...TraefikSettings::defaults(), 'mode' => 'manual']);
    pageAdmin($this->team);
    ApplyTraefikSettings::mock()->shouldNotReceive('handle');

    $page = Livewire::test(TraefikConfiguration::class, ['server' => $server])
        ->assertViewHas('gallery', function ($cards) {
            $cards = collect($cards)->keyBy('key');

            return $cards->keys()->all() === array_keys(TraefikFeatures::PAGES)
                && $cards['badgateway']['disabled'] === TraefikFeatures::PAGE_NEEDS_MANAGED
                && $cards['errorpage']['disabled'] === null && $cards['maintenancepage']['disabled'] === null;
        })
        ->call('add', 'badgateway')
        ->assertDispatched('error')
        ->assertSet('dialog', false)
        ->call('add', 'maintenancepage')
        ->set('form.html', '<h1>Back soon</h1>')
        ->call('saveForm')
        ->assertDispatched('success');

    expect($server->fresh()->proxyErrorPageSaved('maintenance.html'))->toBe('<h1>Back soon</h1>')
        ->and(TraefikSettings::mode($server->fresh()))->toBe('manual');
    $page->assertSeeHtml('data-traefik-box="page:maintenancepage"');
});

it('opens the error page from the link of Proxy › Routing', function () {
    $server = useErrorPageProxy($this->server, ProxyTypes::TRAEFIK->value);
    TraefikSettings::save($server, TraefikSettings::defaults());
    pageAdmin($this->team);

    Livewire::withQueryParams(['feature' => 'errorpage'])->test(TraefikConfiguration::class, ['server' => $server])
        ->assertSet('dialog', true)
        ->assertSet('editingKey', 'errorpage');
});

it('shows the error and maintenance pages in Config Files for Caddy only', function () {
    $server = useErrorPageProxy($this->server, ProxyTypes::CADDY->value);
    pageAdmin($this->team);

    Livewire::test(ErrorPage::class, ['server' => $server])
        ->assertSeeHtml('data-file="503.html"')
        ->assertSeeHtml('data-file="maintenance.html"')
        ->assertDontSeeHtml('data-file="502.html"')
        ->set('pages.page_503', '<h1>Caddy</h1>')
        ->set('pages.maintenance', view('proxy.maintenance-page')->render())
        ->call('save')
        ->assertDispatched('success');

    expect($server->fresh()->proxy_error_page)->toBe('<h1>Caddy</h1>')
        ->and($server->fresh()->proxy_error_pages)->toBeNull();
});

it('uses the maintenance template of the server for a resource without its own page', function () {
    $server = useErrorPageProxy($this->server, ProxyTypes::TRAEFIK->value);
    $server->setProxyErrorPage('maintenance.html', '<h1>Template</h1>');

    expect((new Application)->maintenancePageHtml($server))->toBe('<h1>Template</h1>')
        ->and((new Application)->forceFill(['maintenance_page' => '<h1>Own</h1>'])->maintenancePageHtml($server))->toBe('<h1>Own</h1>')
        ->and((new Application)->maintenancePageHtml())->toContain('We are doing some maintenance');
});

it('keeps the custom error page when the proxy settings are saved', function () {
    $server = useErrorPageProxy($this->server, ProxyTypes::TRAEFIK->value);
    $server->proxy_error_page = '<h1>Kept</h1>';
    $server->save();
    $this->actingAs(errorPageUser($this->team, 'admin'));
    session(['currentTeam' => $this->team]);

    Livewire::test('server.proxy', ['server' => $server])->call('submit')->assertDispatched('success');

    expect($server->fresh()->proxy_error_page)->toBe('<h1>Kept</h1>');
});

it('uploads a custom page larger than one shell argument', function () {
    $server = useErrorPageProxy($this->server, ProxyTypes::TRAEFIK->value);
    $page = '<h1>Big</h1>'.str_repeat('a', 300 * 1024);
    $server->proxy_error_page = $page;
    $server->save();

    $server->setupDefaultRedirect();
    $lines = errorPageScriptLines();

    // Linux limits one shell argument to 128 KiB, so the page must not be inside a command.
    expect(writtenProxyFile($lines, '/data/coolify/proxy/error-pages/503.html'))->toBe($page)
        ->and(collect($lines)->max(fn (string $line) => strlen($line)))->toBeLessThan(128 * 1024);
});

it('rejects a custom error page larger than the limit', function () {
    $server = useErrorPageProxy($this->server, ProxyTypes::TRAEFIK->value);
    TraefikSettings::save($server, TraefikSettings::defaults());
    pageAdmin($this->team);

    Livewire::test(TraefikConfiguration::class, ['server' => $server])
        ->call('add', 'errorpage')
        ->set('form.html', str_repeat('a', Server::PROXY_ERROR_PAGE_MAX_BYTES + 1))
        ->call('saveForm')
        ->assertDispatched('error');

    expect($server->fresh()->proxy_error_page)->toBeNull();
    Process::assertNothingRan();
});

it('does not let a member change a page', function () {
    $server = useErrorPageProxy($this->server, ProxyTypes::TRAEFIK->value);
    TraefikSettings::save($server, TraefikSettings::defaults());
    $server->proxy_error_page = '<h1>Original</h1>';
    $server->save();
    $this->actingAs(errorPageUser($this->team, 'member'));
    session(['currentTeam' => $this->team]);

    Livewire::test(TraefikConfiguration::class, ['server' => $server])
        ->assertDontSee('Original')
        ->set('editing', 'page')
        ->set('editingKey', 'errorpage')
        ->set('form.html', '<h1>Hacked</h1>')
        ->call('saveForm')
        ->assertDispatched('error')
        ->call('remove', 'page', 'errorpage')
        ->assertDispatched('error');

    expect($server->fresh()->proxy_error_page)->toBe('<h1>Original</h1>');
    Process::assertNothingRan();
});

it('does not open the Caddy pages for a member or another team', function () {
    $server = useErrorPageProxy($this->server, ProxyTypes::CADDY->value);
    $server->proxy_error_page = '<h1>Original</h1>';
    $server->save();
    $this->actingAs(errorPageUser($this->team, 'member'));
    session(['currentTeam' => $this->team]);
    Livewire::test(ErrorPage::class, ['server' => $server])
        ->assertSet('pages', [])
        ->assertDontSee('Original')
        ->set('pages.page_503', '<h1>Hacked</h1>')
        ->call('save')
        ->assertDispatched('error');
    expect($server->fresh()->proxy_error_page)->toBe('<h1>Original</h1>');

    $team = Team::factory()->create();
    $this->actingAs(errorPageUser($team, 'owner'));
    session(['currentTeam' => $team]);
    expect(fn () => Livewire::test(ErrorPage::class, ['server' => $server]))->toThrow(Exception::class);
});
