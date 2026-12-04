<?php

use App\Actions\Proxy\ApplyTraefikSettings;
use App\Actions\Proxy\SaveProxyConfiguration;
use App\Models\InstanceSettings;
use App\Models\PrivateKey;
use App\Models\Server;
use App\Models\Team;
use App\Models\User;
use App\Support\TraefikCompose;
use App\Support\TraefikDnsProviders;
use App\Support\TraefikSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\Yaml\Yaml;

uses(RefreshDatabase::class);

beforeEach(function () {
    InstanceSettings::forceCreate(['id' => 0]);
    $team = Team::factory()->create();
    $this->actingAs($user = User::factory()->create());
    $user->teams()->attach($team, ['role' => 'owner']);
    config(['constants.ssh.mux_enabled' => false]);
    $key = PrivateKey::factory()->create(['team_id' => $team->id]);
    $this->server = Server::factory()->create(['team_id' => $team->id, 'private_key_id' => $key->id]);
    $this->server->proxy->set('type', 'TRAEFIK');
    $this->server->save();
    $this->networks = ['coolify' => ['external' => true]];
});

it('builds the file that Coolify always wrote from the default settings', function () {
    $service = TraefikCompose::build($this->server, TraefikSettings::defaults(), $this->networks, ['coolify'])['services']['traefik'];

    // The command list of generateDefaultProxyConfiguration before the settings existed (not in dev, no swarm).
    expect($service['image'])->toBe('traefik:v3.7')
        ->and($service['ports'])->toBe(['80:80', '443:443', '443:443/udp', '8080:8080'])
        ->and($service['command'])->toBe([
            '--ping=true', '--ping.entrypoint=http', '--api.dashboard=true',
            '--entrypoints.http.address=:80', '--entrypoints.https.address=:443',
            '--entrypoints.http.http.encodequerysemicolons=true', '--entryPoints.http.http2.maxConcurrentStreams=250',
            '--entrypoints.https.http.encodequerysemicolons=true', '--entryPoints.https.http2.maxConcurrentStreams=250',
            '--entrypoints.https.http3', '--providers.file.directory=/traefik/dynamic/', '--providers.file.watch=true',
            '--certificatesresolvers.letsencrypt.acme.httpchallenge=true',
            '--certificatesresolvers.letsencrypt.acme.httpchallenge.entrypoint=http',
            '--certificatesresolvers.letsencrypt.acme.storage=/traefik/acme.json',
            '--api.insecure=false', '--providers.docker=true', '--providers.docker.exposedbydefault=false',
        ])
        ->and($service)->not->toHaveKey('env_file');
});

it('turns the settings into flags: ports, redirect, trusted IPs, timeouts, logs and the three challenges', function () {
    $settings = [...TraefikSettings::defaults(),
        'http_port' => 8000, 'https_port' => 8443, 'http3' => false, 'redirect_https' => true,
        'front' => 'custom', 'trusted_ips' => ['173.245.48.0/20'], 'proxy_protocol' => true, 'read_timeout' => '60s',
        'dashboard' => false, 'log_level' => 'INFO', 'access_log' => true, 'runtime_metrics' => true, 'flags' => ['--global.sendanonymoususage=false'],
        'resolvers' => [
            [...TraefikSettings::resolver('letsencrypt'), 'email' => 'ops@example.com'],
            [...TraefikSettings::resolver('cf'), 'challenge' => 'dns', 'dns_provider' => 'cloudflare', 'dns_delay' => 30, 'dns_resolvers' => ['1.1.1.1:53'], 'ca' => 'letsencrypt-staging', 'key_type' => 'EC384'],
            [...TraefikSettings::resolver('tls'), 'challenge' => 'tls', 'ca' => 'custom', 'ca_url' => 'https://acme.example.com/directory'],
        ],
    ];
    $service = TraefikCompose::build($this->server, $settings, $this->networks, ['coolify'], true)['services']['traefik'];

    expect($service['ports'])->toBe(['8000:80', '8443:443'])
        ->and($service['env_file'])->toBe(['traefik.env'])
        ->and($service['command'])->not->toContain('--api.dashboard=true')
        ->not->toContain('--entrypoints.https.http3')
        ->toContain('--certificatesresolvers.letsencrypt.acme.email=ops@example.com')
        ->toContain('--certificatesresolvers.cf.acme.dnschallenge=true')
        ->toContain('--certificatesresolvers.cf.acme.dnschallenge.provider=cloudflare')
        ->toContain('--certificatesresolvers.cf.acme.dnschallenge.propagation.delayBeforeChecks=30s')
        ->toContain('--certificatesresolvers.cf.acme.dnschallenge.resolvers=1.1.1.1:53')
        ->toContain('--certificatesresolvers.cf.acme.caserver=https://acme-staging-v02.api.letsencrypt.org/directory')
        ->toContain('--certificatesresolvers.cf.acme.keytype=EC384')
        ->toContain('--certificatesresolvers.tls.acme.tlschallenge=true')
        ->toContain('--certificatesresolvers.tls.acme.caserver=https://acme.example.com/directory')
        ->toContain('--entrypoints.http.http.redirections.entrypoint.to=https')
        ->toContain('--entrypoints.https.forwardedHeaders.trustedIPs=173.245.48.0/20')
        ->toContain('--entrypoints.https.proxyProtocol.trustedIPs=173.245.48.0/20')
        ->toContain('--entrypoints.https.transport.respondingTimeouts.readTimeout=60s')
        ->toContain('--log.level=INFO')
        ->toContain('--accesslog.format=json')
        ->toContain('--metrics.prometheus=true')
        ->and(end($service['command']))->toBe('--global.sendanonymoususage=false');
});

it('validates the settings: a DNS challenge needs a known provider, flags must be flags', function () {
    $bad = [...TraefikSettings::defaults(), 'resolvers' => [[...TraefikSettings::resolver('x'), 'challenge' => 'dns', 'dns_provider' => 'nope']], 'flags' => ['rm -rf /']];
    $errors = Validator::make($bad, TraefikSettings::rules())->errors();

    expect($errors->has('resolvers.0.dns_provider'))->toBeTrue()
        ->and($errors->has('flags.0'))->toBeTrue()
        ->and(Validator::make(TraefikSettings::defaults(), TraefikSettings::rules())->passes())->toBeTrue()
        ->and(TraefikDnsProviders::exists('cloudflare'))->toBeTrue()
        ->and(TraefikDnsProviders::options()[0])->toBe(['value' => 'cloudflare', 'label' => 'Cloudflare']);
});

it('keeps the secrets encrypted and writes them to traefik.env, mode 600, then saves the file', function () {
    $commands = [];
    Process::fake(function ($process) use (&$commands) {
        $commands[] = remoteProcessScript($process);

        return Process::result();
    });
    SaveProxyConfiguration::mock()->shouldReceive('handle')->once()->withArgs(fn ($server, string $yaml, string $summary) => str_contains($yaml, 'env_file') && $summary === 'Traefik settings');

    ApplyTraefikSettings::run($this->server, [...TraefikSettings::defaults(), 'resolvers' => [[...TraefikSettings::resolver('cf'), 'challenge' => 'dns', 'dns_provider' => 'cloudflare']]], ['CF_DNS_API_TOKEN' => 'zzsecrettoken', 'bad key' => 'x']);

    $raw = DB::table('servers')->where('id', $this->server->id)->value('proxy');
    expect($raw)->not->toContain('zzsecrettoken')
        ->and(TraefikSettings::env($this->server->fresh()))->toBe(['CF_DNS_API_TOKEN' => 'zzsecrettoken'])
        ->and(TraefikSettings::for($this->server->fresh())['resolvers'][0]['dns_provider'])->toBe('cloudflare')
        ->and(collect($commands)->contains(fn ($c) => str_contains($c, 'traefik.env') && str_contains($c, 'umask 077')))->toBeTrue()
        ->and(collect($commands)->contains(fn ($c) => str_contains($c, 'chmod 600')))->toBeTrue();
});

it('adds your own ports, the trusted addresses of Cloudflare and the rules for every request', function () {
    $settings = [...TraefikSettings::defaults(), 'front' => 'cloudflare', 'compress' => true, 'security_headers' => true, 'hsts' => true, 'rate_limit' => 50, 'rate_burst' => 80, 'tls_min' => '1.3',
        'headers' => [['name' => 'X-Frame-Options', 'value' => 'DENY'], ['name' => 'Server', 'value' => '']], 'max_body_mb' => 50, 'max_header_kb' => 64, 'h2_streams' => 100,
        'entrypoints' => [['name' => 'postgres', 'port' => 5432, 'protocol' => 'tcp', 'host_port' => 15432], ['name' => 'game', 'port' => 27015, 'protocol' => 'udp']]];
    $service = TraefikCompose::build($this->server, $settings, $this->networks, ['coolify'])['services']['traefik'];
    $dynamic = Yaml::parse(TraefikCompose::dynamic($settings));

    expect($service['ports'])->toContain('15432:5432', '27015:27015/udp')
        ->and($service['command'])->toContain('--entrypoints.postgres.address=:5432', '--entrypoints.game.address=:27015/udp')
        ->toContain('--entrypoints.https.http.middlewares=coolify-rate-limit@file,coolify-security-headers@file,coolify-buffering@file,coolify-compress@file')
        ->toContain('--entrypoints.https.http.maxHeaderBytes=65536', '--entryPoints.https.http2.maxConcurrentStreams=100')
        ->and(collect($service['command'])->first(fn ($flag) => str_starts_with($flag, '--entrypoints.https.forwardedHeaders.trustedIPs=')))->toContain('173.245.48.0/20', '2606:4700::/32')
        ->and($dynamic['http']['middlewares']['coolify-rate-limit']['rateLimit'])->toBe(['average' => 50, 'burst' => 80])
        ->and($dynamic['http']['middlewares']['coolify-security-headers']['headers'])->toBe(['stsSeconds' => 31536000, 'stsIncludeSubdomains' => true, 'stsPreload' => false,
            'customResponseHeaders' => ['X-Frame-Options' => 'DENY', 'Server' => '']])
        ->and($dynamic['http']['middlewares']['coolify-buffering']['buffering']['maxRequestBodyBytes'])->toBe(50 * 1024 * 1024)
        ->and($dynamic['http']['middlewares'])->toHaveKey('coolify-compress')
        ->and($dynamic['tls']['options']['default']['minVersion'])->toBe('VersionTLS13')
        ->and(Yaml::parse(TraefikCompose::dynamic([...TraefikSettings::defaults(), 'tls_max' => '1.2']))['tls']['options']['default'])->toBe(['minVersion' => 'VersionTLS12', 'maxVersion' => 'VersionTLS12'])
        // Saved before HSTS existed: "Security headers" keeps HSTS, nosniff and the referrer policy.
        ->and(TraefikSettings::normalize(['security_headers' => true]))->toMatchArray(['hsts' => true, 'headers' => [['name' => 'X-Content-Type-Options', 'value' => 'nosniff'], ['name' => 'Referrer-Policy', 'value' => 'strict-origin-when-cross-origin']]])
        // Nothing to write with the defaults: Coolify removes the file.
        ->and(TraefikCompose::dynamic(TraefikSettings::defaults()))->toBeNull();
});

it('puts the dashboard with a user on its own entry point and the chosen port of the server', function () {
    $auth = 'admin:'.password_hash('a-good-password', PASSWORD_BCRYPT);
    $settings = [...TraefikSettings::defaults(), 'dashboard_auth' => $auth, 'dashboard_port' => 9123];
    $service = TraefikCompose::build($this->server, $settings, $this->networks, ['coolify'])['services']['traefik'];
    $dynamic = Yaml::parse(TraefikCompose::dynamic($settings));

    expect($service['ports'])->toContain('9123:'.TraefikSettings::DASHBOARD_PORT)->not->toContain('9123:8080')
        ->and($service['command'])->toContain('--entrypoints.dashboard.address=:'.TraefikSettings::DASHBOARD_PORT)
        ->and($dynamic['http']['routers']['coolify-dashboard'])->toBe(['rule' => 'PathPrefix(`/`)', 'entryPoints' => ['dashboard'], 'service' => 'api@internal', 'middlewares' => ['coolify-dashboard-auth']])
        ->and($dynamic['http']['middlewares']['coolify-dashboard-auth']['basicAuth']['users'])->toBe([$auth])
        ->and(Validator::make($settings, TraefikSettings::rules())->passes())->toBeTrue();
});

it('puts the dashboard with a user on its domain over HTTPS, without a port of the server', function () {
    $auth = 'admin:'.password_hash('a-good-password', PASSWORD_BCRYPT);
    $settings = [...TraefikSettings::defaults(), 'dashboard_auth' => $auth, 'dashboard_access' => 'domain', 'dashboard_domain' => 'traefik.example.com'];
    $service = TraefikCompose::build($this->server, $settings, $this->networks, ['coolify'])['services']['traefik'];
    $router = Yaml::parse(TraefikCompose::dynamic($settings))['http']['routers']['coolify-dashboard'];

    expect($service['ports'])->toBe(['80:80', '443:443', '443:443/udp'])
        ->and(collect($service['command'])->filter(fn ($flag) => str_contains($flag, 'entrypoints.dashboard'))->all())->toBe([])
        ->and($router['rule'])->toBe('Host(`traefik.example.com`)')
        ->and($router['entryPoints'])->toBe(['https'])
        ->and($router['tls'])->toBe(['certResolver' => 'letsencrypt']);
});

it('refuses a dashboard user that is not a bcrypt hash', function () {
    expect(Validator::make([...TraefikSettings::defaults(), 'dashboard_auth' => 'admin:plain'], TraefikSettings::rules())->fails())->toBeTrue();
});

it('adds the errors middleware only for custom 502 and 504 pages, and keeps it defined for a running proxy', function () {
    $none = TraefikSettings::defaults();
    expect(TraefikCompose::middlewares($none))->toBe([])
        ->and(TraefikCompose::dynamic($none))->toBeNull();

    $settings = [...$none, 'gateway_pages' => ['502']];
    $service = TraefikCompose::build($this->server, $settings, $this->networks, ['coolify'])['services']['traefik'];
    $dynamic = Yaml::parse(TraefikCompose::dynamic($settings));

    expect($service['command'])->toContain('--entrypoints.http.http.middlewares=coolify-gateway-pages@file', '--entrypoints.https.http.middlewares=coolify-gateway-pages@file')
        ->and($dynamic['http']['middlewares']['coolify-gateway-pages']['errors'])->toBe(['status' => ['502'], 'service' => 'coolify-gateway-pages', 'query' => '/{status}.html'])
        ->and($dynamic['http']['services']['coolify-gateway-pages']['loadBalancer']['servers'])->toBe([['url' => 'http://coolify-proxy-error-pages:80']]);

    $after = [...$none, 'gateway_defined' => true];
    expect(TraefikCompose::middlewares($after))->toBe([])
        ->and(Yaml::parse(TraefikCompose::dynamic($after))['http']['middlewares']['coolify-gateway-pages']['errors']['status'])->toBe(['599']);
});
