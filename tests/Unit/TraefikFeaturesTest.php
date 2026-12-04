<?php

use App\Actions\Proxy\GetTraefikRunningSettings;
use App\Support\TraefikFeatures;
use App\Support\TraefikSettings;

it('lists on a new server the certificates, HTTP/3 and the dashboard', function () {
    $rows = TraefikFeatures::rows(TraefikSettings::defaults());

    expect(array_column($rows, 'id'))->toBe(['web:http', 'web:https', 'certificates:0', 'tls', 'http3', 'dashboard'])
        ->and($rows[2]['value'])->toBe("Let's Encrypt · HTTP-01 over port 80")
        ->and($rows[2])->toMatchArray(['edit' => true, 'remove' => false])
        ->and($rows[0])->toMatchArray(['name' => 'HTTP', 'value' => 'Port 80 of the server · http://', 'remove' => false])
        ->and($rows[3]['value'])->toBe('TLS 1.2 to 1.3');
});

it('offers in the catalog only what is not on, and keeps what you can add again', function () {
    $keys = fn (array $settings) => collect(TraefikFeatures::available(TraefikSettings::normalize($settings)))->flatMap(fn ($items) => array_keys($items))->all();

    expect($keys([]))->toContain('cloudflare', 'wildcard', 'ratelimit', 'port', 'flag')->not->toContain('http3', 'dashboard')
        ->and($keys(['front' => 'cloudflare', 'rate_limit' => 50, 'resolvers' => [['name' => 'letsencrypt', 'challenge' => 'dns', 'dns_provider' => 'cloudflare']]]))
        ->not->toContain('cloudflare', 'ratelimit', 'wildcard')->toContain('ownproxy', 'tlsalpn', 'port', 'resolver');
});

it('names each thing that is on or added, with its value', function () {
    $rows = collect(TraefikFeatures::rows(TraefikSettings::normalize([
        'front' => 'cloudflare', 'rate_limit' => 50, 'log_level' => 'DEBUG', 'read_timeout' => '10m',
        'entrypoints' => [['name' => 'postgres', 'port' => 5432, 'protocol' => 'tcp'], ['name' => 'game', 'port' => 19132, 'protocol' => 'udp', 'host_port' => 2000]],
        'resolvers' => [['name' => 'letsencrypt', 'challenge' => 'dns', 'dns_provider' => 'cloudflare'], ['name' => 'staging', 'ca' => 'letsencrypt-staging']],
        'hsts' => true, 'hsts_max_age' => 15552000, 'security_headers' => true, 'headers' => [['name' => 'X-Frame-Options', 'value' => 'DENY']], 'max_body_mb' => 20,
        'flags' => ['--ping=true', '--experimental.plugins.crowdsec.modulename=github.com/acme/bouncer', '--experimental.plugins.crowdsec.version=v1.2.3'],
        'volumes' => ['/data/certs:/certs:ro'],
    ]), ['CF_DNS_API_TOKEN']))->keyBy('id');

    expect($rows['cloudflare']['value'])->toContain('22 address ranges')
        ->and($rows['port:0'])->toMatchArray(['name' => 'postgres', 'logo' => null, 'value' => 'Port 5432 · TCP'])
        ->and($rows['port:1']['value'])->toBe('Port 2000 of the server → 19132 · UDP')
        ->and($rows['hsts']['value'])->toBe('For 6 months, with subdomains')
        ->and($rows['headers']['value'])->toBe('X-Frame-Options')
        ->and($rows['buffering']['value'])->toBe('Uploads up to 20 MB')
        ->and($rows['port:0']['details']['code'])->toContain('traefik.tcp.routers.postgres.entrypoints=postgres')
        ->and($rows['port:1']['name'])->toBe('game')
        ->and($rows['port:1']['details']['code'])->toContain('traefik.udp.routers.game.entrypoints=game')
        ->and($rows['certificates:0']['value'])->toBe("Let's Encrypt · DNS-01 at Cloudflare; wildcards work")
        ->and($rows['certificates:0']['warn'])->toBeNull()
        ->and($rows['certificates:0']['name'])->toBe('letsencrypt')
        ->and($rows['certificates:1'])->toMatchArray(['name' => 'staging', 'remove' => true])
        ->and($rows['ratelimit'])->toMatchArray(['value' => '50 requests a second for one visitor, bursts of 100', 'edit' => true])
        ->and($rows->has('loglevel'))->toBeFalse()
        ->and($rows['timeouts']['value'])->toBe('Read 10m')
        ->and($rows['plugin:crowdsec'])->toMatchArray(['name' => 'Plugin crowdsec', 'value' => 'github.com/acme/bouncer v1.2.3'])
        ->and($rows['flag:0'])->toMatchArray(['name' => 'Health check address', 'edit' => true])
        ->and($rows->has('flag:1'))->toBeFalse()
        ->and($rows['volume:0'])->toMatchArray(['name' => '/certs', 'value' => 'From /data/certs on the server, read only', 'edit' => true])
        ->and($rows['env']['value'])->toBe('CF_DNS_API_TOKEN');
});

it('warns when the DNS challenge has no credentials', function () {
    $rows = collect(TraefikFeatures::rows(TraefikSettings::normalize(['resolvers' => [['name' => 'letsencrypt', 'challenge' => 'dns', 'dns_provider' => 'hetzner']]])))->keyBy('id');

    expect($rows['certificates:0']['warn'])->toBe('No credentials yet');
});

it('puts what is on in the blocks of Traefik features, the resolvers first', function () {
    $sections = TraefikFeatures::sections(TraefikFeatures::rows(TraefikSettings::normalize(['rate_limit' => 50, 'entrypoints' => [['name' => 'postgres', 'port' => 5432, 'protocol' => 'tcp']]])));

    expect(array_keys($sections))->toBe(['certificates', 'https', 'ports', 'protection', 'performance', 'dashboard'])
        ->and($sections['certificates']['title'])->toBe('Certificate resolvers')
        ->and(array_column($sections['https']['items'], 'id'))->toBe(['tls'])
        ->and(array_column($sections['performance']['items'], 'id'))->toBe(['http3'])
        ->and(array_column($sections['ports']['items'], 'id'))->toBe(['web:http', 'web:https', 'port:0'])
        ->and(array_column($sections['protection']['items'], 'id'))->toBe(['ratelimit'])
        ->and(array_column($sections['dashboard']['items'], 'id'))->toBe(['dashboard']);
});

it('offers every feature as a card of Add features, with the known ports and DNS providers', function () {
    $cards = collect(TraefikFeatures::gallery(TraefikSettings::normalize([
        'front' => 'cloudflare', 'entrypoints' => [['name' => 'postgres', 'port' => 5432, 'protocol' => 'tcp']],
        'resolvers' => [['name' => 'letsencrypt', 'challenge' => 'dns', 'dns_provider' => 'hetzner']],
    ]), ['HETZNER_API_TOKEN']))->keyBy('key');

    expect($cards['cloudflare'])->toMatchArray(['group' => 'frontline', 'on' => true, 'form' => false, 'logo' => 'cloudflare-cloud'])
        ->and($cards['port'])->toMatchArray(['group' => 'ports', 'on' => false, 'form' => true])
        // The known services are templates in the port form, not cards.
        ->and($cards->keys()->filter(fn ($key) => str_starts_with($key, 'port:'))->all())->toBe([])
        ->and($cards['wildcard']['on'])->toBeTrue()
        ->and($cards['wildcard:hetzner'])->toMatchArray(['group' => 'certificates', 'on' => true, 'logo' => 'hetzner'])
        ->and($cards['wildcard:cloudflare']['on'])->toBeFalse()
        // The saved variables have their card in Traefik features: no second one here.
        ->and($cards->has('env'))->toBeFalse()
        ->and($cards->pluck('group')->unique()->values()->all())->each->toBeIn(array_keys(TraefikFeatures::GALLERY));
});

it('sorts every feature into one category, with the icon of its kind', function () {
    $catalog = TraefikFeatures::catalog();
    $rows = collect(TraefikFeatures::rows(TraefikSettings::normalize(['rate_limit' => 10, 'flags' => ['--ping=true'], 'volumes' => ['/a:/b']])))->keyBy('id');

    foreach ($catalog as $feature) {
        expect(TraefikFeatures::GROUPS)->toHaveKey($feature[0]);
    }
    expect(array_keys(TraefikFeatures::GROUPS))->toBe(array_keys(TraefikFeatures::SECTIONS))
        ->and(array_keys(TraefikFeatures::GROUPS))->toBe(array_keys(TraefikFeatures::GALLERY))
        ->and(TraefikFeatures::GROUPS['frontline'])->toBe('Frontline')
        ->and($catalog['plugin'][0])->toBe('plugins')
        ->and($catalog['publish'][0])->toBe('ports')
        ->and($catalog['redirect'][0])->toBe('https')
        ->and($catalog['hsts'][0])->toBe('https')
        ->and($catalog['http3'][0])->toBe('performance')
        ->and($catalog['buffering'][0])->toBe('performance')
        ->and($catalog['env'][0])->toBe('secrets')
        ->and($catalog['timeouts'][0])->toBe('performance')
        ->and($catalog['compress'][0])->toBe('performance')
        ->and($catalog['headers'][0])->toBe('protection')
        ->and($catalog['dashboard'][0])->toBe('dashboard')
        ->and($catalog['accesslog'][0])->toBe('logs')
        ->and($rows['ratelimit']['icon'])->toBe('history')
        ->and($rows['dashboard']['icon'])->toBe('window')
        ->and($rows['flag:0']['icon'])->toBe('flag')
        ->and($rows['certificates:0']['icon'])->toBe('circle-transfer-diag')
        ->and($rows['volume:0']['group'])->toBe('advanced');
});

it('has the access log and the metrics as features of Logs & metrics', function () {
    $off = collect(TraefikFeatures::rows(TraefikSettings::defaults()))->pluck('id');
    $on = collect(TraefikFeatures::rows(TraefikSettings::normalize(['access_log' => true, 'runtime_metrics' => true])))->keyBy('id');
    $cards = collect(TraefikFeatures::gallery(TraefikSettings::normalize(['access_log' => true])))->keyBy('key');

    expect($off)->not->toContain('accesslog', 'metrics')
        ->and($on['accesslog'])->toMatchArray(['group' => 'logs', 'remove' => true, 'value' => 'Every request is written down'])
        ->and($on['metrics']['group'])->toBe('logs')
        ->and($cards['accesslog']['on'])->toBeTrue()
        ->and($cards['metrics']['on'])->toBeFalse();
});

it('draws the way of a request from the settings', function () {
    $titles = fn (array $settings) => array_column(TraefikFeatures::flow(TraefikSettings::normalize($settings)), 'title');
    $flow = collect(TraefikFeatures::flow(TraefikSettings::normalize(['front' => 'cloudflare', 'redirect_https' => true, 'rate_limit' => 50, 'tls_min' => '1.3'])))->keyBy('title');

    expect($titles([]))->toBe(['Visitors', 'Port 80', 'Port 443', 'Certificate', 'TLS', 'Your resources'])
        ->and($titles(['front' => 'custom', 'security_headers' => true, 'compress' => true, 'flags' => ['--experimental.plugins.geo.modulename=github.com/acme/geo', '--experimental.plugins.geo.version=v1.0.0']]))
        ->toBe(['Visitors', 'Your load balancer', 'Port 80', 'Port 443', 'Certificate', 'TLS', 'Security headers', 'Compression', 'Plugin', 'Your resources'])
        ->and($flow['Cloudflare']['logo'])->toBe('cloudflare-cloud')
        ->and($flow['Port 80']['value'])->toBe('to https://')
        ->and($flow['Port 443']['value'])->toBe('HTTPS, HTTP/3')
        ->and($flow['Certificate']['value'])->toBe("Let's Encrypt")
        ->and($flow['TLS']['value'])->toBe('1.3 only')
        ->and(collect(TraefikFeatures::flow(TraefikSettings::normalize(['tls_min' => '1.0', 'tls_max' => '1.2'])))->firstWhere('title', 'TLS')['value'])->toBe('1.0 to 1.2')
        ->and($flow['Rate limit']['value'])->toBe('50 a second');
});

it('has a field for the values that every server has', function () {
    expect(array_keys(TraefikFeatures::fields()))->toBe(['image', 'log_level']);
    foreach (TraefikFeatures::fields() as $name => $field) {
        expect(TraefikSettings::defaults())->toHaveKey($name);
    }
});

it('reads the running settings from the start options, image and ports of the proxy container', function () {
    $command = ['--ping=true', '--api.dashboard=true', '--entrypoints.http.address=:80', '--entrypoints.https.address=:443', '--entrypoints.https.http3',
        '--entrypoints.postgres.address=:5432', '--entrypoints.game.address=:19132/udp', '--entrypoints.metrics.address=127.0.0.1:8082',
        '--certificatesresolvers.letsencrypt.acme.httpchallenge=true', '--certificatesresolvers.staging.acme.tlschallenge=true',
        '--certificatesresolvers.staging.acme.caserver=https://acme-staging-v02.api.letsencrypt.org/directory',
        '--entrypoints.http.http.middlewares=coolify-rate-limit@file,coolify-compress@file', '--entrypoints.https.http.middlewares=coolify-rate-limit@file,coolify-compress@file',
        '--entrypoints.http.http.redirections.entrypoint.to=https', '--entrypoints.http.forwardedHeaders.trustedIPs=10.0.0.5',
        '--entrypoints.https.transport.respondingTimeouts.readTimeout=10m', '--accesslog=true', '--metrics.prometheus=true',
        '--experimental.plugins.geo.modulename=github.com/acme/geo', '--experimental.plugins.geo.version=v1.0.0', '--ping=true'];
    $bindings = ['80/tcp' => [['HostPort' => '8000']], '443/tcp' => [['HostPort' => '8443']], '8080/tcp' => [['HostPort' => '8080']], '5432/tcp' => [['HostPort' => '15432']], '19132/udp' => [['HostPort' => '19132']]];
    $running = GetTraefikRunningSettings::parse('traefik:v3.6', $bindings, $command, [...TraefikSettings::defaults(), 'rate_limit' => 50, 'security_headers' => true]);

    expect($running)->toMatchArray(['image' => 'traefik:v3.6', 'http_port' => 8000, 'https_port' => 8443, 'http3' => true, 'redirect_https' => true,
        'front' => 'custom', 'trusted_ips' => ['10.0.0.5'], 'rate_limit' => 50, 'security_headers' => false, 'compress' => true, 'read_timeout' => '10m',
        'dashboard' => true, 'access_log' => true, 'runtime_metrics' => true])
        ->and($running['entrypoints'])->toBe([['name' => 'postgres', 'port' => 5432, 'protocol' => 'tcp', 'host_port' => 15432], ['name' => 'game', 'port' => 19132, 'protocol' => 'udp', 'host_port' => null]])
        ->and(array_column($running['resolvers'], 'name'))->toBe(['letsencrypt', 'staging'])
        ->and($running['resolvers'][1])->toMatchArray(['challenge' => 'tls', 'ca' => 'letsencrypt-staging'])
        ->and(TraefikFeatures::plugins($running['flags']))->toHaveKey('geo')
        ->and(GetTraefikRunningSettings::parse('traefik:v3.7', [], ['--entrypoints.http.forwardedHeaders.trustedIPs='.implode(',', TraefikSettings::normalize(['front' => 'cloudflare'])['trusted_ips'])], TraefikSettings::defaults())['front'])->toBe('cloudflare');
});

it('says a start option in plain words', function () {
    expect(TraefikFeatures::optionWords('--tracing.otlp.http.endpoint=http://collector:4318/v1/traces'))->toBe(['Traces to OpenTelemetry', 'Traefik sends a trace of each request to http://collector:4318/v1/traces'])
        ->and(TraefikFeatures::optionWords('--entrypoints.https.http.encodequerysemicolons=true'))->toBe(['Keep ; in query strings', 'On the https entry point, a ; in a query string stays as it is'])
        ->and(TraefikFeatures::optionWords('--accesslog.filters.statuscodes=400-599'))->toBe(['Access log: some answers only', 'Writes only requests with the status 400-599'])
        ->and(TraefikFeatures::optionWords('--ping'))->toBe(['Health check address', 'Traefik answers on /ping, for a load balancer or a monitor'])
        ->and(TraefikFeatures::optionWords('--experimental.something=1'))->toBe(['Traefik option', 'experimental.something=1']);
});

it('reads the way to the dashboard: its own entry point on a port, or the saved domain', function () {
    $auth = 'admin:'.password_hash('a-good-password', PASSWORD_BCRYPT);
    $onPort = GetTraefikRunningSettings::parse('traefik:v3.7', ['8090/tcp' => [['HostPort' => '9123']]], ['--api.dashboard=true', '--entrypoints.dashboard.address=:8090'],
        [...TraefikSettings::defaults(), 'dashboard_auth' => $auth, 'dashboard_port' => 9123]);
    $before = GetTraefikRunningSettings::parse('traefik:v3.7', ['8080/tcp' => [['HostPort' => '8080']]], ['--api.dashboard=true'],
        [...TraefikSettings::defaults(), 'dashboard_auth' => $auth, 'dashboard_port' => 9123]);

    expect($onPort)->toMatchArray(['dashboard_access' => 'port', 'dashboard_port' => 9123, 'dashboard_auth' => $auth, 'entrypoints' => []])
        ->and(TraefikFeatures::dashboardUrl($onPort, '203.0.113.5'))->toBe('http://203.0.113.5:9123/dashboard/')
        ->and($before)->toMatchArray(['dashboard_port' => 8080, 'dashboard_auth' => null])
        ->and(TraefikFeatures::dashboardUrl($before))->toBeNull()
        ->and(collect(TraefikFeatures::rows($before))->firstWhere('id', 'dashboard')['warn'])->toBe('No user yet');
});

it('has the pages as features: a card for each, a row for a custom page', function () {
    $cards = collect(TraefikFeatures::pageCards(['503.html' => 3400], false))->keyBy('key');
    $rows = collect(TraefikFeatures::pageRows(['503.html' => 3400, '502.html' => 10], false, false))->keyBy('id');

    expect($cards['errorpage']['on'])->toBeTrue()
        ->and($cards['badgateway']['disabled'])->toBe(TraefikFeatures::PAGE_NEEDS_MANAGED)
        ->and($cards['maintenancepage']['disabled'])->toBeNull()
        ->and($rows['page:errorpage']['group'])->toBe('pages')
        ->and($rows['page:errorpage']['value'])->toBe('Custom page · 3.32 KB')
        ->and($rows['page:errorpage']['warn'])->toBe('Not used')
        ->and($rows['page:badgateway']['warn'])->toBe('Not used')
        ->and(collect(TraefikFeatures::pageRows(['503.html' => 1], true, true))->first()['warn'])->toBeNull();
});
