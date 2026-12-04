<?php

use App\Actions\Server\ConfigureCloudflared;
use App\Jobs\CoolifyTask;
use App\Livewire\Server\Connection;
use App\Models\AuditEvent;
use App\Models\InstanceSettings;
use App\Models\IntegrationToken;
use App\Models\PrivateKey;
use App\Models\Server;
use App\Models\Team;
use App\Models\User;
use App\Support\RemoteProcessCommand;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Once;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

/**
 * The "token" and "manual" ways of the Cloudflare Tunnel setup on the Connection page, and the cloudflare_tunnel
 * integration token (the token of one tunnel from the Cloudflare dashboard).
 */
beforeEach(function () {
    $this->withoutDefer();
    $this->withoutVite();
    Server::flushIdentityMap();
    Queue::fake();
    Process::fake();
    Http::fake();
    Storage::fake('ssh-keys');
    Storage::fake('ssh-mux');
    config(['constants.ssh.mux_enabled' => false]);
    InstanceSettings::forceCreate(['id' => 0]);
    Once::flush();

    $this->team = Team::factory()->create();
    $this->user = User::factory()->create();
    $this->team->members()->attach($this->user->id, ['role' => 'owner']);
    $this->actingAs($this->user);
    session(['currentTeam' => $this->team]);

    $this->server = Server::factory()->create([
        'team_id' => $this->team->id,
        'private_key_id' => PrivateKey::factory()->create(['team_id' => $this->team->id])->id,
        'ip' => '203.0.113.20',
    ]);
    $this->server->settings->update(['is_reachable' => true, 'is_usable' => true, 'force_disabled' => false]);
    $this->tunnelToken = cloudflareTunnelTokenText();
});

afterEach(function () {
    Server::flushIdentityMap();
});

/**
 * A tunnel token as Cloudflare shows it in the install command: base64 JSON with the account, the tunnel and the secret.
 *
 * @param  array<string, mixed>  $fields
 */
function cloudflareTunnelTokenText(array $fields = ['a' => 'acc-9', 't' => 'tun-9', 's' => 'c2VjcmV0LXZhbHVl']): string
{
    return base64_encode(json_encode($fields));
}

/**
 * The docker-compose.yml that the cloudflared setup activity writes to the server.
 */
function cloudflaredComposeOfActivity(Activity $activity): string
{
    preg_match("/echo '([^']+)' \\| base64 -d/", (string) RemoteProcessCommand::read($activity), $matches);

    return base64_decode($matches[1] ?? '');
}

function savedCloudflareTunnelToken(Team $team, string $token): IntegrationToken
{
    return IntegrationToken::factory()->for($team)->create([
        'provider' => 'cloudflare_tunnel', 'name' => 'Office tunnel', 'token' => $token, 'capabilities' => ['tunnel'],
        'metadata' => IntegrationToken::cloudflareTunnelDetails($token),
    ]);
}

describe('token way', function () {
    test('a new tunnel token is saved for the server team and runs cloudflared', function () {
        $component = Livewire::test(Connection::class, ['server_uuid' => $this->server->uuid])
            ->call('setUpCloudflareTunnel', 'token', 'https://SSH.example.com/', 'new', "  {$this->tunnelToken}\n")
            ->assertReturned(['status' => 'started'])
            ->assertNotDispatched('error')
            ->assertDispatched('cloudflare-tunnel-log');

        $saved = IntegrationToken::query()->sole();
        expect($saved->team_id)->toBe($this->team->id)
            ->and($saved->provider)->toBe('cloudflare_tunnel')
            ->and($saved->name)->toBe('ssh.example.com')
            ->and($saved->token)->toBe($this->tunnelToken)
            ->and($saved->capabilities)->toBe(['tunnel'])
            ->and($saved->metadata)->toBe(['account_id' => 'acc-9', 'tunnel_id' => 'tun-9']);

        Queue::assertPushed(CoolifyTask::class);
        $activity = Activity::query()->latest('id')->firstOrFail();
        $component->assertDispatched('activityMonitor', $activity->id);
        expect(cloudflaredComposeOfActivity($activity))->toContain("TUNNEL_TOKEN={$this->tunnelToken}");

        // The tunnel is turned on when cloudflared is healthy (CloudflareTunnelChanged), not before.
        $settings = $this->server->settings->fresh();
        expect($settings->cloudflare_tunnel_integration_token_id)->toBe($saved->id)
            ->and($settings->is_cloudflare_tunnel)->toBeFalsy()
            ->and(AuditEvent::query()->where('event', 'ui.integration_token.created')->count())->toBe(1)
            ->and(AuditEvent::query()->where('event', 'ui.server.cloudflare_tunnel.configuration_started')->sole()->metadata['ssh_domain'])->toBe('ssh.example.com')
            ->and(AuditEvent::query()->where('metadata', 'like', '%c2VjcmV0LXZhbHVl%')->exists())->toBeFalse();
        Http::assertNothingSent();
    });

    test('a saved tunnel token of the server team runs cloudflared', function () {
        $saved = savedCloudflareTunnelToken($this->team, $this->tunnelToken);

        $component = Livewire::test(Connection::class, ['server_uuid' => $this->server->uuid]);
        expect($component->instance()->cloudflareTokens('cloudflare_tunnel')->pluck('id')->all())->toBe([$saved->id]);

        $component->call('setUpCloudflareTunnel', 'token', 'ssh.example.com', (string) $saved->id)
            ->assertReturned(['status' => 'started'])
            ->assertDispatched('activityMonitor');

        expect(IntegrationToken::query()->count())->toBe(1)
            ->and($this->server->settings->fresh()->cloudflare_tunnel_integration_token_id)->toBe($saved->id)
            ->and(cloudflaredComposeOfActivity(Activity::query()->latest('id')->firstOrFail()))->toContain("TUNNEL_TOKEN={$this->tunnelToken}");
    });

    test('an invalid new tunnel token is not saved and nothing runs', function (string $newToken) {
        ConfigureCloudflared::shouldRun()->never();

        Livewire::test(Connection::class, ['server_uuid' => $this->server->uuid])
            ->call('setUpCloudflareTunnel', 'token', 'ssh.example.com', 'new', $newToken)
            ->assertReturned(['status' => 'error'])
            ->assertDispatched('error', 'This is not a Cloudflare Tunnel token. Paste only the token of the install command (it starts with eyJ).')
            ->assertNotDispatched('activityMonitor');

        expect(IntegrationToken::query()->count())->toBe(0)
            ->and($this->server->settings->fresh()->cloudflare_tunnel_integration_token_id)->toBeNull();
        Queue::assertNothingPushed();
    })->with([
        'not base64' => ['cloudflared service install abc'],
        'no secret' => [cloudflareTunnelTokenText(['a' => 'acc-9', 't' => 'tun-9'])],
    ]);

    test('an empty new tunnel token is invalid', function () {
        ConfigureCloudflared::shouldRun()->never();

        Livewire::test(Connection::class, ['server_uuid' => $this->server->uuid])
            ->call('setUpCloudflareTunnel', 'token', 'ssh.example.com', 'new', '')
            ->assertReturned(['status' => 'invalid'])
            ->assertDispatched('error');

        expect(IntegrationToken::query()->count())->toBe(0);
    });

    test('a saved tunnel token of another team is rejected', function () {
        $foreign = savedCloudflareTunnelToken(Team::factory()->create(), $this->tunnelToken);
        ConfigureCloudflared::shouldRun()->never();

        Livewire::test(Connection::class, ['server_uuid' => $this->server->uuid])
            ->call('setUpCloudflareTunnel', 'token', 'ssh.example.com', (string) $foreign->id)
            ->assertReturned(['status' => 'invalid'])
            ->assertDispatched('error', 'Select a saved tunnel token of this team, or paste a new one.');

        expect($this->server->settings->fresh()->cloudflare_tunnel_integration_token_id)->toBeNull();
        Queue::assertNothingPushed();
    });

    test('a member cannot save a new tunnel token', function () {
        $member = User::factory()->create();
        $this->team->members()->attach($member->id, ['role' => 'member']);
        $this->actingAs($member);
        ConfigureCloudflared::shouldRun()->never();

        Livewire::test(Connection::class, ['server_uuid' => $this->server->uuid])
            ->call('setUpCloudflareTunnel', 'token', 'ssh.example.com', 'new', $this->tunnelToken)
            ->assertReturned(['status' => 'error'])
            ->assertDispatched('error');

        expect(IntegrationToken::query()->count())->toBe(0);
    });

    test('disabling a tunnel of the token way removes cloudflared and keeps the saved token', function () {
        Livewire::test(Connection::class, ['server_uuid' => $this->server->uuid])
            ->call('setUpCloudflareTunnel', 'token', 'ssh.example.com', 'new', $this->tunnelToken)
            ->assertReturned(['status' => 'started']);
        $saved = IntegrationToken::query()->sole();
        // What CloudflareTunnelChanged does when cloudflared is healthy.
        $this->server->settings->update(['is_cloudflare_tunnel' => true]);
        $this->server->update(['ip' => 'ssh.example.com']);
        expect($this->server->fresh()->ip_previous)->toBe('203.0.113.20');

        Livewire::test(Connection::class, ['server_uuid' => $this->server->uuid])
            ->call('disableCloudflareTunnel')
            ->assertDispatched('success', 'Cloudflare Tunnel disabled. Coolify connects to the previous address again.')
            ->assertRedirect(route('server.connection', ['server_uuid' => $this->server->uuid]));

        expect(RemoteProcessCommand::read(Activity::query()->latest('id')->firstOrFail()))->toContain('docker rm -f coolify-cloudflared');
        $settings = $this->server->settings->fresh();
        expect($settings->is_cloudflare_tunnel)->toBeFalsy()
            ->and($settings->cloudflare_tunnel_integration_token_id)->toBeNull()
            ->and($this->server->fresh()->ip)->toBe('203.0.113.20')
            ->and($saved->fresh())->not->toBeNull()
            ->and(AuditEvent::query()->where('event', 'ui.server.cloudflare_tunnel.disabled')->count())->toBe(1);
        Http::assertNothingSent();
    });
});

describe('manual way', function () {
    test('connects through the ssh hostname and keeps the previous address', function () {
        ConfigureCloudflared::shouldRun()->never();

        Livewire::test(Connection::class, ['server_uuid' => $this->server->uuid])
            ->call('setUpCloudflareTunnel', 'manual', 'https://SSH.example.com/')
            ->assertReturned(['status' => 'enabled'])
            ->assertDispatched('success')
            ->assertRedirect(route('server.connection', ['server_uuid' => $this->server->uuid]));

        $server = $this->server->fresh();
        expect((bool) $server->settings->is_cloudflare_tunnel)->toBeTrue()
            ->and($server->ip)->toBe('ssh.example.com')
            ->and($server->ip_previous)->toBe('203.0.113.20')
            ->and($server->settings->cloudflare_tunnel_integration_token_id)->toBeNull()
            ->and(AuditEvent::query()->where('event', 'ui.server.cloudflare_tunnel.enabled')->count())->toBe(1);
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    });

    test('an invalid ssh hostname is rejected', function () {
        Livewire::test(Connection::class, ['server_uuid' => $this->server->uuid])
            ->call('setUpCloudflareTunnel', 'manual', 'not a host!')
            ->assertReturned(['status' => 'invalid'])
            ->assertDispatched('error');

        expect($this->server->fresh()->ip)->toBe('203.0.113.20')
            ->and((bool) $this->server->settings->fresh()->is_cloudflare_tunnel)->toBeFalse();
    });

    test('a server with the tunnel already on cannot set it up again', function () {
        $this->server->settings->update(['is_cloudflare_tunnel' => true]);
        $this->server->update(['ip' => 'ssh.example.com']);

        Livewire::test(Connection::class, ['server_uuid' => $this->server->uuid])
            ->call('setUpCloudflareTunnel', 'manual', 'other.example.com')
            ->assertReturned(['status' => 'error'])
            ->assertDispatched('error', 'This server cannot set up a Cloudflare Tunnel now. Disable the tunnel first.');

        expect($this->server->fresh()->ip)->toBe('ssh.example.com');
    });
});

test('the tunnel state names the way the tunnel was set up', function () {
    $stateOf = fn () => Livewire::test(Connection::class, ['server_uuid' => $this->server->uuid])->instance()->cloudflareTunnelState();

    expect($stateOf())->toBe(['enabled' => false, 'method' => 'manual', 'hostname' => '', 'tokenId' => '']);

    $this->server->settings->update(['is_cloudflare_tunnel' => true]);
    $this->server->update(['ip' => 'ssh.example.com']);
    expect($stateOf())->toBe(['enabled' => true, 'method' => 'manual', 'hostname' => 'ssh.example.com', 'tokenId' => '']);

    $tunnelToken = savedCloudflareTunnelToken($this->team, $this->tunnelToken);
    $this->server->settings->update(['cloudflare_tunnel_integration_token_id' => $tunnelToken->id]);
    expect($stateOf())->toBe(['enabled' => true, 'method' => 'token', 'hostname' => 'ssh.example.com', 'tokenId' => (string) $tunnelToken->id]);

    $apiToken = IntegrationToken::factory()->for($this->team)->create(['capabilities' => ['dns', 'tunnel']]);
    $this->server->settings->update(['cloudflare_tunnel_id' => 'tun-1', 'cloudflare_tunnel_integration_token_id' => $apiToken->id]);
    expect($stateOf())->toBe(['enabled' => true, 'method' => 'api', 'hostname' => 'ssh.example.com', 'tokenId' => (string) $apiToken->id]);
});

test('the tunnel details are read from a tunnel token', function () {
    expect(IntegrationToken::cloudflareTunnelDetails($this->tunnelToken))->toBe(['account_id' => 'acc-9', 'tunnel_id' => 'tun-9'])
        ->and(IntegrationToken::cloudflareTunnelDetails(" {$this->tunnelToken}\n"))->toBe(['account_id' => 'acc-9', 'tunnel_id' => 'tun-9'])
        ->and(IntegrationToken::cloudflareTunnelDetails('not base64 at all!'))->toBeNull()
        ->and(IntegrationToken::cloudflareTunnelDetails(base64_encode('not json')))->toBeNull()
        ->and(IntegrationToken::cloudflareTunnelDetails(cloudflareTunnelTokenText(['a' => 'acc-9', 't' => 'tun-9'])))->toBeNull()
        ->and(IntegrationToken::cloudflareTunnelDetails(cloudflareTunnelTokenText(['a' => 'acc-9', 't' => 'tun-9', 's' => ''])))->toBeNull();
});
