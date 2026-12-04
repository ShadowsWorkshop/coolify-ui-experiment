<?php

use App\Actions\Proxy\ApplyTraefikSettings;
use App\Actions\Proxy\GetTraefikRunningSettings;
use App\Livewire\Server\Proxy\TraefikConfiguration;
use App\Models\InstanceSettings;
use App\Models\PrivateKey;
use App\Models\Server;
use App\Models\Team;
use App\Models\User;
use App\Support\TraefikFeatures;
use App\Support\TraefikSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    InstanceSettings::forceCreate(['id' => 0]);
    Queue::fake();
    config(['constants.ssh.mux_enabled' => false]);
    $this->team = Team::factory()->create();
    $this->user = User::factory()->create();
    $this->user->teams()->attach($this->team, ['role' => 'owner']);
    $this->actingAs($this->user);
    session(['currentTeam' => $this->team]);
    $key = PrivateKey::factory()->create(['team_id' => $this->team->id]);
    $this->server = Server::factory()->create(['team_id' => $this->team->id, 'private_key_id' => $key->id]);
    $this->server->proxy->set('type', 'TRAEFIK');
    $this->server->save();
});

/** Saves as the real action does, without SSH; returns the list of what was saved. */
function fakeTraefikApply(): ArrayObject
{
    $saved = new ArrayObject;
    ApplyTraefikSettings::mock()->shouldReceive('handle')->andReturnUsing(function ($server, array $settings, ?array $env = null) use ($saved) {
        TraefikSettings::save($server, $settings);
        if ($env !== null) {
            TraefikSettings::setEnv($server, $env);
        }
        $saved[] = ['settings' => $settings, 'env' => $env];

        return '';
    });

    return $saved;
}

it('is managed for Coolify\'s own file and manual for a file that someone changed', function () {
    $this->server->proxy->set('last_saved_proxy_configuration', buildDefaultProxyConfiguration($this->server));
    $this->server->save();
    expect(TraefikSettings::mode($this->server->fresh()))->toBe('managed');

    $this->server->proxy->set('last_saved_proxy_configuration', buildDefaultProxyConfiguration($this->server)."\n# my change\nx-extra: true\n");
    $this->server->save();
    expect(TraefikSettings::mode($this->server->fresh()))->toBe('manual');
});

it('shows the configuration fields, the features by kind, the flow and every feature to add', function () {
    TraefikSettings::save($this->server, [...TraefikSettings::defaults(), 'rate_limit' => 50, 'entrypoints' => [['name' => 'postgres', 'port' => 5432, 'protocol' => 'tcp']]]);

    Livewire::test(TraefikConfiguration::class, ['server' => $this->server])
        ->assertSee(['Traefik configuration', 'Version', 'Traefik log', 'Traefik features', 'Certificate resolvers', 'Request flow', 'Your resources', 'Add features'])
        ->assertSeeHtml(['data-traefik-fields', 'data-traefik-section="certificates"', 'data-traefik-section="ports"', 'data-traefik-section="protection"',
            'data-traefik-section="dashboard"', 'data-traefik-gallery-group="frontline"', 'data-traefik-gallery-show',
            'data-traefik-box="certificates:0"', 'data-traefik-box="web:http"', 'data-traefik-box="web:https"', 'data-traefik-box="tls"', 'data-traefik-box="port:0"', 'data-traefik-box="ratelimit"', 'data-traefik-flow', 'data-traefik-step="Rate limit"'])
        // Every feature is a card of "Add features"; the ones that are on cannot be added again.
        ->assertSeeHtml(['data-traefik-add="cloudflare"', 'data-traefik-add="hsts"', 'data-traefik-add="wildcard:cloudflare"', 'data-traefik-add="flag"'])
        ->assertDontSeeHtml(['type="checkbox"', 'data-traefik-add="port:mysql"', 'id="settings.http_port'])
        ->assertViewHas('gallery', fn ($cards) => collect($cards)->firstWhere('key', 'ratelimit')['on'] && ! collect($cards)->firstWhere('key', 'port')['on']);
});

it('saves the draft with the floating bar and keeps a wrong value in its field', function () {
    TraefikSettings::save($this->server, TraefikSettings::defaults());
    $saved = fakeTraefikApply();

    Livewire::test(TraefikConfiguration::class, ['server' => $this->server])
        ->set('settings.log_level', 'DEBUG')
        ->set('settings.image', '3.6.4')
        ->set('settings.rate_limit', '30')
        ->call('apply')
        ->assertDispatched('success')
        ->assertSet('saved.image', 'traefik:v3.6.4')
        ->assertSet('settings.image', 'traefik:v3.6.4')
        // The HTTPS port cannot be the HTTP port: nothing is saved, the value stays to correct it.
        ->set('settings.https_port', 80)
        ->call('apply')
        ->assertDispatched('error')
        ->assertSet('settings.https_port', 80)
        ->assertSet('saved.https_port', 443);

    expect($saved)->toHaveCount(1)
        ->and($saved[0]['settings'])->toMatchArray(['log_level' => 'DEBUG', 'image' => 'traefik:v3.6.4', 'rate_limit' => 30]);
});

it('asks only for the port in the port form, and opens the wildcard form with the DNS provider chosen', function () {
    TraefikSettings::save($this->server, TraefikSettings::defaults());
    TraefikSettings::setEnv($this->server, ['HETZNER_API_TOKEN' => 'saved-token']);
    $saved = fakeTraefikApply();

    Livewire::test(TraefikConfiguration::class, ['server' => $this->server])
        ->set('catalog', true)
        ->call('add', 'port')
        ->assertSeeHtml('id="form.host_port')
        ->assertDontSeeHtml('data-traefik-preset')
        ->set('catalog', true)
        // A feature with a form: the form takes the place of "Add features".
        ->call('add', 'wildcard:hetzner')
        ->assertSet('catalog', false)
        ->assertSet('dialog', true)
        ->assertSet('editing', 'certificates')
        ->assertSet('form.challenge', 'dns')
        ->assertSet('form.dns_provider', 'hetzner')
        // Every variable of the provider, the required one first and filled with the saved value.
        ->assertSet('form.rows.0', ['key' => 'HETZNER_API_TOKEN', 'label' => 'HETZNER_API_TOKEN', 'help' => 'API token', 'required' => true, 'value' => 'saved-token'])
        ->assertSet('form.rows.1.key', 'HETZNER_POLLING_INTERVAL')
        ->assertSet('form.rows.1.required', false)
        // A required variable cannot be empty.
        ->set('form.rows.0.value', '')
        ->call('saveForm')
        ->assertDispatched('error')
        ->assertSet('dialog', true)
        ->call('add', 'wildcard:nothing');

    expect($saved)->toHaveCount(0);
});

it('shows one settings button on a card: the form, or a dialog with Turn off for a feature without a form', function () {
    TraefikSettings::save($this->server, [...TraefikSettings::defaults(), 'rate_limit' => 50, 'security_headers' => true]);
    $saved = fakeTraefikApply();

    Livewire::test(TraefikConfiguration::class, ['server' => $this->server])
        ->assertSeeHtml(['data-traefik-settings="ratelimit"', 'data-traefik-settings="headers"', 'data-traefik-settings="certificates:0"'])
        ->assertDontSeeHtml(['data-traefik-edit', 'data-traefik-remove', 'data-traefik-show'])
        ->call('open', 'ratelimit')
        ->assertSet('editing', 'ratelimit')
        ->call('show', 'headers')
        ->assertSet('editing', 'details')
        ->assertSee('HSTS')
        ->assertSeeHtml('data-traefik-dialog-remove')
        ->call('remove', 'headers')
        ->assertSet('dialog', false)
        ->assertSet('saved.security_headers', false);

    expect($saved)->toHaveCount(1);
});

it('turns the access log and the metrics on and off as features', function () {
    TraefikSettings::save($this->server, TraefikSettings::defaults());
    $saved = fakeTraefikApply();

    Livewire::test(TraefikConfiguration::class, ['server' => $this->server])
        ->assertDontSeeHtml(['data-traefik-box="accesslog"', 'id="settings.access_log'])
        ->call('add', 'accesslog')
        ->call('add', 'metrics')
        ->assertSet('saved.access_log', true)
        ->assertSet('saved.runtime_metrics', true)
        ->assertSeeHtml(['data-traefik-box="accesslog"', 'data-traefik-box="metrics"', 'data-traefik-section="logs"'])
        ->call('remove', 'accesslog')
        ->assertSet('saved.access_log', false)
        ->assertSet('saved.runtime_metrics', true);

    expect($saved)->toHaveCount(3);
});

it('shows the flow the proxy runs with, and the flow after a restart when a change waits', function () {
    TraefikSettings::save($this->server, [...TraefikSettings::defaults(), 'rate_limit' => null, 'compress' => true]);
    $this->server->proxy->set('status', 'running');
    $this->server->save();
    // The running container: no compression, a rate limit (the saved value is 20 in the dynamic file: none now).
    GetTraefikRunningSettings::mock()->shouldReceive('handle')->andReturn(TraefikSettings::normalize([...TraefikSettings::defaults(), 'rate_limit' => 20]));

    Livewire::test(TraefikConfiguration::class, ['server' => $this->server])
        ->assertSeeHtml(['data-traefik-flow-switch', 'data-traefik-flow="running"', 'data-traefik-flow="next"'])
        ->assertSee(['Running now', 'After restart', 'The proxy runs with these settings', 'Restart the proxy to use these settings'])
        ->assertViewHas('flows', fn ($flows) => collect($flows['running']['steps'])->contains('title', 'Rate limit') && ! collect($flows['running']['steps'])->contains('title', 'Compression')
            && collect($flows['next']['steps'])->contains('title', 'Compression') && $flows['running']['live'] && ! $flows['next']['live']);
});

it('keeps the settings the proxy starts with, for the flow when the container cannot be read', function () {
    TraefikSettings::save($this->server, [...TraefikSettings::defaults(), 'rate_limit' => 20]);
    $this->server->proxy->set('status', 'running');
    $this->server->save();
    $this->server->markProxyConfigurationApplied('compose v1');
    GetTraefikRunningSettings::mock()->shouldReceive('handle')->andReturn(null);
    TraefikSettings::save($this->server, [...TraefikSettings::defaults(), 'rate_limit' => null, 'compress' => true]);

    expect($this->server->fresh()->proxy->get('traefik_applied')['rate_limit'])->toBe(20);
    Livewire::test(TraefikConfiguration::class, ['server' => $this->server->fresh()])
        ->assertViewHas('flows', fn ($flows) => isset($flows['next']) && collect($flows['running']['steps'])->contains('title', 'Rate limit'));
});
it('changes a start option, a folder, a published port, a port and a plugin in their place', function () {
    TraefikSettings::save($this->server, [...TraefikSettings::defaults(),
        'flags' => ['--ping=true', '--experimental.plugins.geo.modulename=github.com/acme/geo', '--experimental.plugins.geo.version=v1.0.0', '--api.debug=true'],
        'volumes' => ['/data/a:/a:ro'], 'ports' => ['8443:8443'], 'entrypoints' => [['name' => 'postgres', 'port' => 5432, 'protocol' => 'tcp']]]);
    $saved = fakeTraefikApply();

    Livewire::test(TraefikConfiguration::class, ['server' => $this->server])
        ->assertSeeHtml(['data-traefik-settings="flag:0"', 'data-traefik-settings="volume:0"', 'data-traefik-settings="publish:0"', 'data-traefik-settings="port:0"', 'data-traefik-settings="plugin:geo"'])
        ->call('open', 'flag', 3)
        ->assertSet('form.value', '--api.debug=true')
        ->assertSee('Save')
        ->set('form.value', '--api.debug=false')
        ->call('saveForm')
        ->assertSet('saved.flags.3', '--api.debug=false')
        ->call('open', 'volume', 0)
        ->assertSet('form', ['source' => '/data/a', 'target' => '/a', 'mode' => 'ro'])
        ->set('form.mode', 'rw')
        ->set('form.target', '/b')
        ->call('saveForm')
        ->assertSet('saved.volumes', ['/data/a:/b'])
        ->call('open', 'publish', 0)
        ->assertSet('form', ['host' => 8443, 'container' => 8443, 'protocol' => 'tcp'])
        ->set('form.protocol', 'udp')
        ->call('saveForm')
        ->assertSet('saved.ports', ['8443:8443/udp'])
        ->call('open', 'port', 0)
        ->assertSet('form.name', 'postgres')
        ->assertSeeHtml('data-traefik-how')
        ->set('form.port', 5433)
        ->call('saveForm')
        ->assertSet('saved.entrypoints', [['name' => 'postgres', 'port' => 5433, 'protocol' => 'tcp', 'host_port' => null]])
        ->call('open', 'plugin', 'geo')
        ->assertSet('editingKey', 'geo')
        ->assertSet('form.version', 'v1.0.0')
        ->set('form.version', 'v1.1.0')
        ->call('saveForm');

    expect(TraefikFeatures::plugins($saved[4]['settings']['flags']))->toBe(['geo' => ['module' => 'github.com/acme/geo', 'version' => 'v1.1.0']])
        ->and($saved)->toHaveCount(5);
});

it('refuses a folder or a published port that is not complete', function () {
    TraefikSettings::save($this->server, TraefikSettings::defaults());
    ApplyTraefikSettings::mock()->shouldNotReceive('handle');

    Livewire::test(TraefikConfiguration::class, ['server' => $this->server])
        ->call('open', 'volume')
        ->set('form', ['source' => 'data', 'target' => '/certs', 'mode' => 'ro'])
        ->call('saveForm')
        ->assertDispatched('error')
        ->call('open', 'publish')
        ->set('form', ['host' => 70000, 'container' => 80, 'protocol' => 'tcp'])
        ->call('saveForm')
        ->assertDispatched('error');
});

it('says what a feature without a form does, with a link to its page', function () {
    TraefikSettings::save($this->server, [...TraefikSettings::defaults(), 'compress' => true, 'runtime_metrics' => true]);

    Livewire::test(TraefikConfiguration::class, ['server' => $this->server])
        ->call('show', 'compress')
        ->assertSeeHtml('data-traefik-facts')
        ->assertSee(['Brotli', 'Zstandard'])
        ->call('show', 'metrics')
        ->assertSee(['Prometheus', 'Proxy › Metrics'])->assertDontSee('Open Proxy')
        ->assertSeeHtml('/proxy/metrics');
});

it('opens the dashboard with a user and a password, on a port of the server or on a domain', function () {
    TraefikSettings::save($this->server, TraefikSettings::defaults());
    $saved = fakeTraefikApply();

    $page = Livewire::test(TraefikConfiguration::class, ['server' => $this->server])
        ->assertSee('No user yet')
        ->call('add', 'dashboard')
        ->assertSet('editing', 'dashboard')
        ->assertSet('form.access', 'port')
        ->assertSeeHtml('id="form.password')
        // No password: nothing is saved.
        ->set('form.port', 9123)
        ->call('saveForm')
        ->assertSet('dialog', true)
        // A port of the websites: refused.
        ->set('form.password', 'a-good-password')
        ->set('form.port', 80)
        ->call('saveForm')
        ->assertSet('dialog', true)
        ->set('form.port', 9123)
        ->call('saveForm')
        ->assertSet('dialog', false)
        ->assertSet('saved.dashboard_port', 9123)
        ->assertSet('saved.dashboard_access', 'port')
        ->assertSee('user admin');

    $auth = TraefikSettings::for($this->server->fresh())['dashboard_auth'];
    expect($auth)->toStartWith('admin:$2y$')
        ->and(password_verify('a-good-password', substr($auth, 6)))->toBeTrue();

    // The domain, with the saved password kept.
    $page->call('open', 'dashboard')
        ->assertSet('form.password', '')
        ->assertDontSee('a-good-password')
        ->set('form.access', 'domain')
        ->assertSeeHtml('id="form.domain')
        ->set('form.domain', 'Traefik.Example.com')
        ->call('saveForm')
        ->assertSet('saved.dashboard_access', 'domain')
        ->assertSet('saved.dashboard_domain', 'traefik.example.com')
        ->assertSee('https://traefik.example.com/dashboard/');

    expect(TraefikSettings::for($this->server->fresh())['dashboard_auth'])->toBe($auth)
        ->and($saved)->toHaveCount(2);

    // Another user needs a password again.
    $page->call('open', 'dashboard')->set('form.user', 'someone')->call('saveForm')->assertSet('dialog', true);
    expect($saved)->toHaveCount(2);
});

it('says in the flow if the proxy runs with the saved settings', function () {
    TraefikSettings::save($this->server, TraefikSettings::defaults());
    $this->server->proxy->set('status', 'running');
    $this->server->save();
    GetTraefikRunningSettings::mock()->shouldReceive('handle')->andReturn(TraefikSettings::defaults());

    Livewire::test(TraefikConfiguration::class, ['server' => $this->server])
        ->assertViewHas('flows', fn ($flows) => $flows['running']['live'] && ! isset($flows['next']))
        ->assertSee('Running with the saved settings')
        ->assertDontSeeHtml('data-traefik-flow-switch');
});

it('shows the saved flow when the running settings cannot be known', function () {
    TraefikSettings::save($this->server, TraefikSettings::defaults());
    $this->server->proxy->set('status', 'running');
    $this->server->proxy->set('last_saved_settings', 'new');
    $this->server->proxy->set('last_applied_settings', 'old');
    $this->server->save();
    GetTraefikRunningSettings::mock()->shouldReceive('handle')->andReturn(null);

    Livewire::test(TraefikConfiguration::class, ['server' => $this->server])
        ->assertViewHas('flows', fn ($flows) => ! $flows['running']['live'] && ! isset($flows['next']))
        ->assertSee('Restart the proxy to use these settings');
});
it('turns a feature on with one click and off again, and asks for the value of a rate limit', function () {
    TraefikSettings::save($this->server, TraefikSettings::defaults());
    $saved = fakeTraefikApply();

    Livewire::test(TraefikConfiguration::class, ['server' => $this->server])
        ->call('add', 'cloudflare')
        ->assertDispatched('success')
        ->assertDispatched('traefik-added', id: 'cloudflare')
        ->assertSet('saved.front', 'cloudflare')
        ->call('add', 'ratelimit')
        ->assertSet('dialog', true)
        ->assertSeeHtml(['data-traefik-rate="relaxed"', 'data-traefik-rate="custom"'])
        ->assertSet('form.preset', 'normal')
        ->assertSet('form.average', 100)
        ->set('form.preset', 'strict')
        ->assertSet('form.average', 20)
        ->assertSet('form.burst', 40)
        ->call('saveForm')
        ->assertSet('dialog', false)
        ->assertSet('saved.rate_limit', 20)
        ->assertSet('saved.rate_burst', null)
        // Custom numbers; the form opens on Custom again.
        ->call('open', 'ratelimit')
        ->assertSet('form.preset', 'strict')
        ->set('form.preset', 'custom')
        ->set('form.average', 30)
        ->set('form.burst', 90)
        ->call('saveForm')
        ->assertSet('saved.rate_burst', 90)
        ->call('open', 'ratelimit')
        ->assertSet('form.preset', 'custom')
        ->call('remove', 'ratelimit')
        ->assertSet('saved.rate_limit', null);

    expect($saved[0]['settings']['trusted_ips'])->toContain('173.245.48.0/20')
        ->and($saved[1]['settings'])->toMatchArray(['front' => 'cloudflare', 'rate_limit' => 20])
        ->and($saved[3]['settings'])->toMatchArray(['front' => 'cloudflare', 'rate_limit' => null, 'rate_burst' => null]);
});

it('asks for the values of a port, a plugin and any Traefik option, and removes them again', function () {
    TraefikSettings::save($this->server, TraefikSettings::defaults());
    $saved = fakeTraefikApply();

    Livewire::test(TraefikConfiguration::class, ['server' => $this->server])
        ->call('add', 'port')
        ->assertSet('dialog', true)
        ->set('form', ['name' => 'postgres', 'port' => 5432, 'protocol' => 'tcp'])
        ->call('saveForm')
        ->assertSet('dialog', false)
        ->assertDispatched('traefik-added', id: 'port:0')
        ->assertSeeHtml('data-traefik-box="port:0"')
        // An added port has no form: its box shows the container labels.
        ->call('show', 'port:0')
        ->assertSet('editing', 'details')
        ->assertSet('form.id', 'port:0')
        ->assertSee(['Use it in a resource', 'Container labels', 'Docker Compose'])
        ->call('add', 'plugin')
        ->set('form', ['name' => 'crowdsec', 'module' => 'github.com/acme/bouncer', 'version' => 'v1.2.3'])
        ->call('saveForm')
        ->assertSee('Plugin crowdsec')
        ->call('add', 'flag')
        ->set('form.value', 'ping=true')
        ->call('saveForm')
        ->assertSeeHtml('data-traefik-box="flag:2"')
        ->call('remove', 'plugin', 'crowdsec')
        ->assertDontSee('Plugin crowdsec')
        ->call('remove', 'port', 0)
        ->assertDontSeeHtml('data-traefik-box="port:0"');

    expect($saved[0]['settings']['entrypoints'])->toBe([['name' => 'postgres', 'port' => 5432, 'protocol' => 'tcp', 'host_port' => null]])
        ->and($saved[1]['settings']['flags'])->toBe(['--experimental.plugins.crowdsec.modulename=github.com/acme/bouncer', '--experimental.plugins.crowdsec.version=v1.2.3'])
        ->and($saved[2]['settings']['flags'][2])->toBe('--ping=true')
        ->and($saved[3]['settings']['flags'])->toBe(['--ping=true'])
        ->and($saved[4]['settings']['entrypoints'])->toBe([]);
});

it('sets up wildcard certificates: the DNS provider with its known credential fields', function () {
    TraefikSettings::save($this->server, TraefikSettings::defaults());
    $saved = fakeTraefikApply();

    Livewire::test(TraefikConfiguration::class, ['server' => $this->server])
        ->call('add', 'wildcard')
        ->assertSet('editing', 'certificates')
        ->assertSet('editingIndex', 0)
        ->assertSet('form.challenge', 'dns')
        // Without a provider nothing is saved, and the form stays open.
        ->call('saveForm')
        ->assertDispatched('error')
        ->assertSet('dialog', true)
        ->set('form.dns_provider', 'cloudflare')
        ->assertSet('form.rows.0.key', 'CF_DNS_API_TOKEN')
        ->assertSee('API token')
        ->set('form.rows.0.value', 'secret-token')
        ->call('saveForm')
        ->assertSet('dialog', false)
        ->assertDontSee('secret-token')
        ->assertSee('DNS-01 at Cloudflare');

    expect($saved)->toHaveCount(1)
        ->and($saved[0]['settings']['resolvers'][0])->toMatchArray(['name' => 'letsencrypt', 'challenge' => 'dns', 'dns_provider' => 'cloudflare'])
        ->and($saved[0]['env'])->toBe(['CF_DNS_API_TOKEN' => 'secret-token']);
});

it('adds a second resolver and removes it, but never the first one', function () {
    TraefikSettings::save($this->server, TraefikSettings::defaults());
    $saved = fakeTraefikApply();

    Livewire::test(TraefikConfiguration::class, ['server' => $this->server])
        ->call('add', 'resolver')
        ->assertSet('editingIndex', null)
        ->assertSet('form.ca', 'letsencrypt-staging')
        ->set('form.name', 'staging')
        ->call('saveForm')
        ->assertSeeHtml('data-traefik-box="certificates:1"')
        ->call('remove', 'certificates', 0)
        ->call('remove', 'certificates', 1)
        ->assertDontSeeHtml('data-traefik-box="certificates:1"');

    expect($saved)->toHaveCount(2)
        ->and(array_column($saved[0]['settings']['resolvers'], 'name'))->toBe(['letsencrypt', 'staging'])
        ->and(array_column($saved[1]['settings']['resolvers'], 'name'))->toBe(['letsencrypt']);
});

it('does not save a wrong value', function () {
    TraefikSettings::save($this->server, TraefikSettings::defaults());
    ApplyTraefikSettings::mock()->shouldNotReceive('handle');

    Livewire::test(TraefikConfiguration::class, ['server' => $this->server])
        ->call('add', 'port')
        ->set('form', ['name' => 'https', 'port' => 9000, 'protocol' => 'tcp'])
        ->call('saveForm')
        ->assertDispatched('error')
        ->assertSet('dialog', true)
        ->call('add', 'ownproxy')
        ->call('saveForm')
        ->assertDispatched('error')
        ->call('add', 'flag')
        ->set('form.value', 'not a flag')
        ->call('saveForm')
        ->assertDispatched('error')
        ->call('add', 'env')
        ->set('form.rows.0', ['key' => 'bad key', 'label' => null, 'value' => 'x'])
        ->call('saveForm')
        ->assertDispatched('error')
        // Not a feature, and not a list row.
        ->call('add', 'nothing')
        ->call('remove', 'ports')
        ->call('remove', 'flag', 5);
});

it('turns the features off while the file is managed manually', function () {
    TraefikSettings::save($this->server, [...TraefikSettings::defaults(), 'mode' => 'manual']);
    ApplyTraefikSettings::mock()->shouldNotReceive('handle');

    Livewire::test(TraefikConfiguration::class, ['server' => $this->server])
        ->assertSee('You manage docker-compose.yml yourself')
        ->assertDontSeeHtml(['data-traefik-fields', 'data-traefik-add="compress"'])
        ->assertSeeHtml('data-traefik-add="errorpage"')
        ->call('add', 'compress')
        ->assertDispatched('error');
});

it('does not let a member change it', function () {
    TraefikSettings::save($this->server, TraefikSettings::defaults());
    $member = User::factory()->create();
    $member->teams()->attach($this->team, ['role' => 'member']);
    $this->actingAs($member);
    ApplyTraefikSettings::mock()->shouldNotReceive('handle');

    Livewire::test(TraefikConfiguration::class, ['server' => $this->server])
        ->assertSeeHtml('data-traefik-fields')
        ->assertDontSeeHtml(['data-traefik-add', 'data-traefik-settings'])
        ->call('add', 'compress')
        ->assertDispatched('error');
});

it('switches the proxy only when it is stopped', function () {
    $this->server->proxy->set('status', 'running');
    $this->server->save();

    Livewire::test('server.proxy', ['server' => $this->server])
        ->assertSee('Proxy type')
        ->assertSeeHtml('data-proxy-type')
        ->set('switchTo', 'CADDY')
        ->call('switchProxy')
        ->assertDispatched('error');

    expect($this->server->fresh()->proxyType())->toBe('TRAEFIK');
});

it('maps the web ports and own ports to other ports of the server', function () {
    TraefikSettings::save($this->server, TraefikSettings::defaults());
    $saved = fakeTraefikApply();

    Livewire::test(TraefikConfiguration::class, ['server' => $this->server])
        ->call('open', 'web', 'https')
        ->assertSet('form.host', 443)
        ->assertSee('HTTPS port')
        // The other web port: refused.
        ->set('form.host', 80)
        ->call('saveForm')
        ->assertSet('dialog', true)
        ->set('form.host', 8443)
        ->call('saveForm')
        ->assertSet('saved.https_port', 8443)
        ->assertSet('saved.http_port', 80)
        ->call('add', 'port')
        ->set('form', ['name' => 'postgres', 'port' => 5432, 'protocol' => 'tcp', 'host_port' => 15432])
        ->call('saveForm')
        ->assertSet('saved.entrypoints.0.host_port', 15432)
        ->assertSee('Port 15432 of the server → 5432');

    expect($saved)->toHaveCount(2);
});

it('sets the TLS versions, HSTS, the security headers and the buffers in their forms', function () {
    TraefikSettings::save($this->server, TraefikSettings::defaults());
    $saved = fakeTraefikApply();

    Livewire::test(TraefikConfiguration::class, ['server' => $this->server])
        ->call('open', 'tls')
        ->assertSet('form', ['min' => '1.2', 'max' => '1.3'])
        ->set('form.min', '1.3')
        ->set('form.max', '1.2')
        ->call('saveForm')
        ->assertSet('dialog', true)
        ->set('form.max', '1.3')
        ->call('saveForm')
        ->assertSet('saved.tls_min', '1.3')
        ->assertSee('TLS 1.3 only')
        ->call('add', 'hsts')
        ->assertSet('form.max_age', '31536000')
        ->set('form.max_age', '2592000')
        ->set('form.preload', 'off')
        ->call('saveForm')
        ->assertSet('saved.hsts', true)
        ->assertSet('saved.hsts_max_age', 2592000)
        ->assertSee('For 1 month, with subdomains')
        // Security headers start with the usual ones; a header can be added, changed or removed.
        ->call('add', 'headers')
        ->assertSet('form.rows.0', ['name' => 'X-Content-Type-Options', 'value' => 'nosniff'])
        ->call('removeHeader', 2)
        ->call('addHeader', 'X-Powered-By')
        ->set('form.rows.0.value', 'nosniff')
        ->call('saveForm')
        ->assertSet('saved.security_headers', true)
        ->assertSet('saved.headers', [['name' => 'X-Content-Type-Options', 'value' => 'nosniff'], ['name' => 'Referrer-Policy', 'value' => 'strict-origin-when-cross-origin'], ['name' => 'X-Powered-By', 'value' => '']])
        ->call('add', 'buffering')
        ->set('form.max_body_mb', 100)
        ->call('saveForm')
        ->assertSet('saved.max_body_mb', 100)
        ->assertSee('Uploads up to 100 MB')
        ->call('remove', 'buffering')
        ->assertSet('saved.max_body_mb', null);

    expect($saved)->toHaveCount(5);
});

it('shows the saved environment variables in their fields and saves the list as it is', function () {
    TraefikSettings::save($this->server, TraefikSettings::defaults());
    TraefikSettings::setEnv($this->server, ['PLUGIN_KEY' => 'one', 'OTHER' => 'two']);
    $saved = fakeTraefikApply();

    Livewire::test(TraefikConfiguration::class, ['server' => $this->server])
        ->assertSeeHtml('data-traefik-section="secrets"')
        ->call('open', 'env')
        ->assertSet('form.rows', [['key' => 'PLUGIN_KEY', 'label' => null, 'value' => 'one'], ['key' => 'OTHER', 'label' => null, 'value' => 'two'], ['key' => '', 'label' => null, 'value' => '']])
        ->call('removeRow', 1)
        ->set('form.rows.0.value', 'changed')
        ->call('saveForm');

    expect($saved[0]['env'])->toBe(['PLUGIN_KEY' => 'changed']);
});
