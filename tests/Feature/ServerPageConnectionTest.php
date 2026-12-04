<?php

use App\Livewire\Server\Connection;
use App\Livewire\Server\Deployments;
use App\Livewire\Server\Overview;
use App\Livewire\Server\SettingsSection as Advanced;
use App\Livewire\Server\Show;
use App\Models\InstanceSettings;
use App\Models\PrivateKey;
use App\Models\Server;
use App\Models\Team;
use App\Models\User;
use App\Services\ServerCanvas;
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
    $this->key = PrivateKey::factory()->create(['team_id' => $this->team->id, 'name' => 'Current key']);
    $this->server = Server::factory()->create(['team_id' => $this->team->id, 'private_key_id' => $this->key->id]);
    $this->server->settings->update(['is_reachable' => true, 'is_usable' => true, 'force_disabled' => false]);

    $this->actingAs($this->user);
    session(['currentTeam' => $this->team]);
});

it('orders the server sidebar groups: overview, settings, platform, operations', function () {
    $html = $this->get(route('server.general', ['server_uuid' => $this->server->uuid]))->assertSuccessful()->getContent();
    $nav = str($html)->after('aria-label="Server configuration sections"')->before('</nav>')->toString();

    expect(strip_tags($nav))->toMatch('/Overview.*Terminal.*General.*Connection.*Security.*Proxy.*Deployments.*Resources.*Docker.*Observability/s');
});

it('shows only the server details on the General page', function () {
    Livewire::test(Show::class, ['server_uuid' => $this->server->uuid])
        ->assertSeeInOrder(['Identity', 'Name', 'Description', 'Icon', 'Configuration', 'Server timezone', 'Server role', 'Server mode'])
        ->assertDontSee('id="server-overview-section"', false)
        ->assertDontSee('id="server-connection-section"', false)
        ->assertDontSee('id="server-deployments-section"', false);
});

it('shows the wildcard domain and the build limits on the Deployments page', function () {
    Livewire::test(Deployments::class, ['server_uuid' => $this->server->uuid])
        ->assertSeeInOrder(['Deployments', 'Base domain'])
        ->assertDontSee('Server role')
        ->assertSeeLivewire('server.settings-section');

    $this->get(route('server.deployments', ['server_uuid' => $this->server->uuid]))
        ->assertSuccessful()
        ->assertSeeInOrder(['Builds', 'Concurrent builds', 'Deployment timeout', 'Queue limit']);
});

it('shows the backup compression on Docker > Volumes', function () {
    $this->get(route('server.volumes', ['server_uuid' => $this->server->uuid]))
        ->assertSuccessful()
        ->assertSeeInOrder(['Docker', 'Volumes', 'Backup limits', 'Volume backup compression CPU'])
        ->assertDontSee('Soon</span>', false);
});

it('shows the configuration and the route on the Connection page, without a list of SSH keys', function () {
    Livewire::test(Connection::class, ['server_uuid' => $this->server->uuid])
        ->assertSeeInOrder(['Connection type', 'Direct', 'Cloudflare Tunnel', 'Tailscale', 'NetBird', 'WireGuard', 'Direct configuration', 'Address', 'SSH port', 'Timeout', 'Access', 'User', 'SSH key', 'Security', 'Failure history', 'Route check', 'Coolify'])
        ->assertSeeHtml('x-data="serverConnection(')
        ->assertSee('Preview:')
        ->assertDontSee('id="server-ssh-keys-section"', false)
        // The Route check replaced "Test connection".
        ->assertDontSee('Test connection')
        ->assertSet('privateKeyId', $this->key->id);
});

it('does not connect with a private key of another team', function () {
    $foreign = PrivateKey::factory()->create(['team_id' => Team::factory()->create()->id]);

    Livewire::test(Show::class, ['server_uuid' => $this->server->uuid])
        ->set('privateKeyId', $foreign->id)
        ->call('changePrivateKey')
        ->assertDispatched('error', 'You are not allowed to use this private key.')
        ->assertSet('privateKeyId', $this->key->id);

    expect($this->server->fresh()->private_key_id)->toBe($this->key->id);
});

it('does not let a member change the private key', function () {
    $other = PrivateKey::factory()->create(['team_id' => $this->team->id, 'private_key' => PrivateKey::generateNewKeyPair('ed25519')['private_key']]);
    $member = User::factory()->create();
    $member->teams()->attach($this->team, ['role' => 'member']);
    $this->actingAs($member);

    Livewire::test(Show::class, ['server_uuid' => $this->server->uuid])
        ->set('privateKeyId', $other->id)
        ->call('changePrivateKey')
        ->assertForbidden();

    expect($this->server->fresh()->private_key_id)->toBe($this->key->id);
});

it('returns the network throughput with the usage for the Overview usage gauges', function () {
    $this->server->settings->update(['is_metrics_enabled' => true]);
    $canvas = $this->mock(ServerCanvas::class);
    $canvas->shouldReceive('usage')->once()->andReturn(['cpu' => 12.5, 'memory' => 40.0, 'disk' => 70.0]);
    $canvas->shouldReceive('network')->once()->andReturn(5200.0);

    Livewire::test(Overview::class, ['server_uuid' => $this->server->uuid])
        ->call('serverResources', $this->server->uuid)
        ->assertReturned(['state' => 'ok', 'cpu' => 12.5, 'memory' => 40.0, 'disk' => 70.0, 'load' => null, 'rx' => null, 'tx' => null, 'network' => 5200.0, 'deployments' => ['building' => 0, 'queued' => 0]]);
});

it('splits the former Advanced page into disk alerts, builds and backups', function () {
    Livewire::test(Advanced::class, ['server_uuid' => $this->server->uuid, 'part' => 'disk-alerts'])
        ->assertSee('Disk usage alerts')
        ->assertDontSee('Concurrent builds');
    Livewire::test(Advanced::class, ['server_uuid' => $this->server->uuid, 'part' => 'builds'])
        ->assertSee('Concurrent builds')
        ->assertDontSee('Volume backup compression CPU');
    Livewire::test(Advanced::class, ['server_uuid' => $this->server->uuid, 'part' => 'backups'])
        ->assertSee('Volume backup compression CPU')
        ->assertDontSee('Concurrent builds');

    $this->get(route('server.advanced', ['server_uuid' => $this->server->uuid]))
        ->assertRedirect(route('server.general', ['server_uuid' => $this->server->uuid]));
});

it('shows the CA certificate under Security', function () {
    $this->get(route('server.ca-certificate', ['server_uuid' => $this->server->uuid]))
        ->assertSuccessful()
        ->assertSeeInOrder(['Security', 'Vulnerabilities', 'CA certificate'])
        ->assertDontSee('>Advanced<', false);
});

it('groups Metrics, Analytics, Alerts and Log Drains under Observability', function () {
    $this->get(route('server.metrics', ['server_uuid' => $this->server->uuid]))
        ->assertSuccessful()
        ->assertSeeInOrder(['Observability', 'Metrics', 'Analytics', 'Alerts', 'Log Drains'])
        ->assertDontSee('Disk usage alerts')
        ->assertSee('aria-controls="page-server-menu-observability"', false);

    $this->get(route('server.alerts', ['server_uuid' => $this->server->uuid]))
        ->assertSuccessful()
        ->assertSee('Disk usage alerts')
        ->assertSee('Notification threshold');
});

it('lists Destinations under Docker', function () {
    $this->get(route('server.destinations', ['server_uuid' => $this->server->uuid]))
        ->assertSuccessful()
        ->assertSeeInOrder(['Docker', 'Cleanup', 'Images', 'Registries', 'Destinations', 'Containers', 'Volumes'])
        ->assertSee('aria-controls="page-server-menu-docker"', false);
});

it('opens Security, Proxy and Observability as toggles and marks one page active', function () {
    $html = $this->get(route('server.sentinel', ['server_uuid' => $this->server->uuid]))->assertSuccessful()->getContent();
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
    $nav = (new DOMXPath($dom))->query('//aside//nav')->item(0);
    $xpath = new DOMXPath($dom);

    $toggles = collect(iterator_to_array($xpath->query('.//button[contains(@class, "menu-item")]', $nav)))
        ->map(fn (DOMElement $button) => trim($button->textContent))->all();
    $active = collect(iterator_to_array($xpath->query('.//*[contains(concat(" ", @class, " "), " menu-item-active ")]', $nav)))
        ->map(fn (DOMElement $item) => trim(preg_replace('/\s+/', ' ', $item->textContent)))->all();

    expect($toggles)->toContain('Security', 'Proxy', 'Docker', 'Observability')
        // Sentinel is inside Observability; the Proxy "Configuration" page is not active on the Sentinel page.
        ->and($active)->toBe(['Sentinel']);
});

it('shows the validation in the top bar of the Connection page of a server that works', function () {
    $this->get(route('server.connection', ['server_uuid' => $this->server->uuid]))
        ->assertSuccessful()
        ->assertSee('id="server-validate-trigger"', false)
        ->assertSee('Revalidate')
        ->assertDontSee('Validate server');
});

it('shows the validation on the other server pages only while the server does not work', function () {
    $general = route('server.general', ['server_uuid' => $this->server->uuid]);

    $this->get($general)->assertSuccessful()->assertDontSee('id="server-validate-trigger"', false);

    $this->server->settings->update(['is_reachable' => false]);

    $this->get($general)->assertSuccessful()
        ->assertSee('id="server-validate-trigger"', false)
        ->assertSee('Validate server');
});

it('starts the validation from the top bar', function () {
    Livewire::test('server.navbar', ['server' => $this->server])
        ->call('validateServer')
        ->assertDispatched('init');
});

it('does not start the validation for a member of the team', function () {
    $member = User::factory()->create();
    $member->teams()->attach($this->team, ['role' => 'member']);
    $this->actingAs($member);
    session(['currentTeam' => $this->team]);

    Livewire::test('server.navbar', ['server' => $this->server])
        ->assertDontSee('id="server-validate-trigger"', false)
        ->call('validateServer')
        ->assertNotDispatched('init');
});

it('sends the old Cloudflare Tunnel page to the Connection page', function () {
    $this->get(route('server.cloudflare-tunnel', ['server_uuid' => $this->server->uuid]))
        ->assertRedirect(route('server.connection', ['server_uuid' => $this->server->uuid]));
    $this->get(route('server.connection', ['server_uuid' => $this->server->uuid]))
        ->assertDontSee(route('server.cloudflare-tunnel', ['server_uuid' => $this->server->uuid]));
});
