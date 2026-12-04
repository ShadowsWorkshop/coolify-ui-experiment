<?php

use App\Support\ProxyOverview;
use App\Support\TraefikRoutes;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Yaml\Yaml;

function customRoute(array $values = []): array
{
    return [...TraefikRoutes::blank(), 'id' => 'abc12345', 'host' => 'nas.example.com', 'targets' => ['http://192.168.1.20:5000'], ...$values];
}

it('builds the routers and the service of an https route to addresses', function () {
    $config = Yaml::parse(TraefikRoutes::build([customRoute(['targets' => ['http://192.168.1.20:5000', 'http://192.168.1.21:5000']])]))['http'];

    expect($config['routers']['custom-abc12345'])->toBe(['entryPoints' => ['https'], 'rule' => 'Host(`nas.example.com`)', 'service' => 'custom-abc12345', 'tls' => ['certResolver' => 'letsencrypt']])
        ->and($config['routers']['custom-abc12345-http'])->toBe(['entryPoints' => ['http'], 'rule' => 'Host(`nas.example.com`)', 'middlewares' => ['custom-redirect-to-https'], 'service' => 'custom-abc12345'])
        ->and($config['services']['custom-abc12345']['loadBalancer'])->toBe(['servers' => [['url' => 'http://192.168.1.20:5000'], ['url' => 'http://192.168.1.21:5000']]])
        ->and($config['middlewares'])->toBe(['custom-redirect-to-https' => ['redirectScheme' => ['scheme' => 'https']]])
        ->and($config)->not->toHaveKey('serversTransports');
});

it('answers on both protocols without a redirect, or on http only', function () {
    $both = Yaml::parse(TraefikRoutes::build([customRoute(['protocol' => 'both', 'resolver' => 'none'])]))['http'];
    $http = Yaml::parse(TraefikRoutes::build([customRoute(['protocol' => 'http', 'path' => '/files', 'strip_path' => true])], null))['http'];

    expect($both['routers']['custom-abc12345']['tls'])->toBe([])
        ->and($both['routers']['custom-abc12345-http'])->toBe(['entryPoints' => ['http'], 'rule' => 'Host(`nas.example.com`)', 'service' => 'custom-abc12345'])
        ->and($both)->not->toHaveKey('middlewares')
        ->and(array_keys($http['routers']))->toBe(['custom-abc12345'])
        ->and($http['routers']['custom-abc12345'])->toBe(['entryPoints' => ['http'], 'rule' => 'Host(`nas.example.com`) && PathPrefix(`/files`)', 'middlewares' => ['custom-abc12345-strip'], 'service' => 'custom-abc12345'])
        ->and($http['middlewares']['custom-abc12345-strip'])->toBe(['stripPrefix' => ['prefixes' => ['/files']]]);
});

it('writes every option of a route as Traefik names it', function () {
    $config = Yaml::parse(TraefikRoutes::build([customRoute([
        'targets' => ['https://nas.lan'], 'insecure' => true, 'pass_host' => false, 'sticky' => true, 'connect_timeout' => 5, 'response_timeout' => 120,
        'health_path' => '/health', 'health_interval' => 10, 'health_timeout' => 3, 'resolver' => 'staging', 'priority' => 50,
        'max_body_mb' => 100, 'compress' => true, 'retry' => 2, 'rate_limit' => 20, 'allow_ips' => ['10.0.0.0/8'],
        'users' => [['name' => 'admin', 'hash' => '$2y$10$'.str_repeat('a', 53)]],
        'request_headers' => [['name' => 'X-Api-Key', 'value' => 'k']], 'response_headers' => [['name' => 'X-Frame-Options', 'value' => 'DENY']],
        'middlewares' => ['my-auth@file'],
        'paths' => [['path' => '/api', 'target' => 'http://192.168.1.30:8080', 'strip' => true]],
    ])]))['http'];
    $name = 'custom-abc12345';

    expect($config['routers'][$name])->toMatchArray(['priority' => 50, 'tls' => ['certResolver' => 'staging'],
        'middlewares' => ["$name-allow", "$name-rate", "$name-auth", "$name-headers", "$name-buffer", "$name-compress", "$name-retry", 'my-auth@file']])
        ->and($config['services'][$name]['loadBalancer'])->toBe([
            // One address: no sticky cookie (it would keep a visitor on the only address there is).
            'servers' => [['url' => 'https://nas.lan']], 'passHostHeader' => false, 'serversTransport' => $name,
            'healthCheck' => ['path' => '/health', 'interval' => '10s', 'timeout' => '3s'],
        ])
        ->and($config['serversTransports'][$name])->toBe(['insecureSkipVerify' => true, 'forwardingTimeouts' => ['dialTimeout' => '5s', 'responseHeaderTimeout' => '120s']])
        ->and($config['middlewares']["$name-allow"])->toBe(['ipAllowList' => ['sourceRange' => ['10.0.0.0/8']]])
        ->and($config['middlewares']["$name-rate"])->toBe(['rateLimit' => ['average' => 20, 'burst' => 40]])
        ->and($config['middlewares']["$name-auth"]['basicAuth']['users'][0])->toStartWith('admin:$2y$10$')
        ->and($config['middlewares']["$name-headers"])->toBe(['headers' => ['customRequestHeaders' => ['X-Api-Key' => 'k'], 'customResponseHeaders' => ['X-Frame-Options' => 'DENY']]])
        ->and($config['middlewares']["$name-buffer"])->toBe(['buffering' => ['maxRequestBodyBytes' => 104857600]])
        ->and($config['middlewares']["$name-retry"])->toBe(['retry' => ['attempts' => 2]])
        // The path rule: its own router and service, the options of the route, its own strip.
        ->and($config['routers']["$name-p1"])->toMatchArray(['rule' => 'Host(`nas.example.com`) && PathPrefix(`/api`)', 'service' => "$name-p1"])
        ->and($config['routers']["$name-p1"]['middlewares'])->toContain("$name-allow", "$name-p1-strip")
        ->and($config['services']["$name-p1"]['loadBalancer'])->toBe(['servers' => [['url' => 'http://192.168.1.30:8080']], 'passHostHeader' => false, 'serversTransport' => $name])
        ->and($config['routers'])->toHaveKeys(["$name-p1-http", "$name-http"]);
});

it('answers to more hostnames, redirects www, and takes an extra condition and your own entry points', function () {
    $config = Yaml::parse(TraefikRoutes::build([customRoute(['aliases' => ['files.example.com'], 'www_redirect' => true, 'path' => '/x', 'rule_extra' => 'Method(`GET`)'])]))['http'];
    $own = Yaml::parse(TraefikRoutes::build([customRoute(['entry_points' => ['admin'], 'tls_domain' => 'example.com', 'tls_options' => 'modern@file'])]))['http'];

    expect($config['routers']['custom-abc12345']['rule'])->toBe('(Host(`nas.example.com`) || Host(`files.example.com`)) && PathPrefix(`/x`) && (Method(`GET`))')
        ->and($config['routers']['custom-abc12345-www'])->toMatchArray(['entryPoints' => ['https'], 'rule' => 'Host(`www.nas.example.com`)', 'service' => 'noop@internal', 'middlewares' => ['custom-abc12345-www']])
        ->and($config['routers'])->toHaveKey('custom-abc12345-www-http')
        ->and($config['middlewares']['custom-abc12345-www']['redirectRegex'])->toBe(['regex' => '^https?://www\\.(.*)', 'replacement' => 'https://${1}', 'permanent' => true])
        ->and(TraefikRoutes::keys(customRoute(['aliases' => ['files.example.com'], 'www_redirect' => true, 'paths' => [['path' => '/api', 'target' => 'http://x']]])))
        ->toBe(['nas.example.com', 'nas.example.com/api', 'files.example.com', 'files.example.com/api', 'www.nas.example.com'])
        ->and(TraefikRoutes::idOf('custom-abc12345-www-http@file'))->toBe('abc12345')
        // Your own entry points: one router, no http redirect; the wildcard certificate and the TLS options.
        ->and(array_keys($own['routers']))->toBe(['custom-abc12345'])
        ->and($own['routers']['custom-abc12345'])->toMatchArray(['entryPoints' => ['admin'], 'tls' => ['certResolver' => 'letsencrypt', 'domains' => [['main' => 'example.com', 'sans' => ['*.example.com']]], 'options' => 'modern@file']]);
});

it('writes the options of the target, the requests, the access and the headers of the second set', function () {
    $name = 'custom-abc12345';
    $config = Yaml::parse(TraefikRoutes::build([customRoute([
        'targets' => ['https://10.0.0.5'], 'server_name' => 'nas.lan', 'http2' => false, 'flush' => true,
        'health_path' => '/health', 'health_status' => 204, 'fallback' => 'http://10.0.0.9:8080',
        'max_inflight' => 50, 'circuit_breaker' => true, 'add_prefix' => '/app', 'rate_limit' => 10, 'allow_ips' => ['10.0.0.0/8'],
        'auth_url' => 'http://authelia:9091/api/authz/forward-auth', 'auth_trust' => true, 'auth_headers' => ['Remote-User'],
        'security_headers' => true, 'cors_origins' => ['https://app.example.com'], 'cors_methods' => ['GET', 'POST'], 'cors_credentials' => true,
    ])], 'letsencrypt', ['173.245.48.0/20']))['http'];

    expect($config['services'][$name])->toBe(['failover' => ['service' => "$name-main", 'fallback' => "$name-fallback"]])
        ->and($config['services']["$name-main"]['loadBalancer'])->toMatchArray(['serversTransport' => $name, 'responseForwarding' => ['flushInterval' => '1ms'],
            'healthCheck' => ['path' => '/health', 'interval' => '30s', 'timeout' => '5s', 'status' => 204]])
        ->and($config['services']["$name-fallback"]['loadBalancer']['servers'])->toBe([['url' => 'http://10.0.0.9:8080']])
        ->and($config['serversTransports'][$name])->toBe(['serverName' => 'nas.lan', 'disableHTTP2' => true])
        ->and($config['routers'][$name]['middlewares'])->toBe(["$name-allow", "$name-rate", "$name-inflight", "$name-login", "$name-headers", "$name-prefix", "$name-breaker"])
        // Behind Cloudflare: the visitor is the last address of X-Forwarded-For that is not one of Cloudflare.
        ->and($config['middlewares']["$name-allow"])->toBe(['ipAllowList' => ['sourceRange' => ['10.0.0.0/8'], 'ipStrategy' => ['excludedIPs' => ['173.245.48.0/20']]]])
        ->and($config['middlewares']["$name-rate"]['rateLimit']['sourceCriterion'])->toBe(['ipStrategy' => ['excludedIPs' => ['173.245.48.0/20']]])
        ->and($config['middlewares']["$name-inflight"])->toBe(['inFlightReq' => ['amount' => 50]])
        ->and($config['middlewares']["$name-login"])->toBe(['forwardAuth' => ['address' => 'http://authelia:9091/api/authz/forward-auth', 'trustForwardHeader' => true, 'authResponseHeaders' => ['Remote-User']]])
        ->and($config['middlewares']["$name-prefix"])->toBe(['addPrefix' => ['prefix' => '/app']])
        ->and($config['middlewares']["$name-breaker"])->toBe(['circuitBreaker' => ['expression' => TraefikRoutes::BREAKER]])
        ->and($config['middlewares']["$name-headers"]['headers'])->toMatchArray(['stsSeconds' => 31536000, 'frameDeny' => true, 'contentTypeNosniff' => true,
            'accessControlAllowOriginList' => ['https://app.example.com'], 'accessControlAllowMethods' => ['GET', 'POST'], 'accessControlAllowCredentials' => true]);
});

it('builds a redirect that keeps the path, with no service of its own', function () {
    $config = Yaml::parse(TraefikRoutes::build([customRoute(['type' => 'redirect', 'host' => 'old.example.com', 'targets' => [], 'to' => 'https://new.example.com/', 'permanent' => false])]))['http'];

    expect($config['middlewares']['custom-abc12345-to']['redirectRegex'])->toBe(['regex' => '^https?://[^/]+(.*)', 'replacement' => 'https://new.example.com${1}', 'permanent' => false])
        ->and($config['routers']['custom-abc12345'])->toMatchArray(['service' => 'noop@internal', 'middlewares' => ['custom-abc12345-to']])
        ->and($config['routers']['custom-abc12345-http']['middlewares'])->toBe(['custom-abc12345-to'])
        ->and($config)->not->toHaveKey('services');
});

it('leaves a disabled route out of the file, and writes no file without routes', function () {
    expect(TraefikRoutes::build([customRoute(['enabled' => false])]))->toBeNull()
        ->and(TraefikRoutes::build([]))->toBeNull()
        ->and(TraefikRoutes::preview(customRoute(['enabled' => false])))->toContain('custom-abc12345');
});

it('checks a route and gives it an id', function () {
    $route = TraefikRoutes::validate(['host' => ' NAS.example.com ', 'path' => 'files/', 'targets' => ['http://10.0.0.5:8080/', 'http://10.0.0.5:8080'], 'insecure' => true, 'retry' => '', 'paths' => [['path' => 'api', 'target' => 'http://10.0.0.6:80/']]]);

    expect($route)->toMatchArray(['host' => 'nas.example.com', 'path' => '/files', 'targets' => ['http://10.0.0.5:8080'], 'retry' => 0, 'paths' => [['path' => '/api', 'target' => 'http://10.0.0.6:80', 'strip' => false]]])
        // Only an https address has a certificate to accept.
        ->and($route['insecure'])->toBeFalse()
        ->and($route['id'])->toMatch('/^[a-z0-9]{8}$/')
        ->and(TraefikRoutes::keys($route))->toBe(['nas.example.com/files', 'nas.example.com/api'])
        ->and(TraefikRoutes::address($route))->toBe('https://nas.example.com/files');
});

it('refuses a wrong route', function (array $input, array $taken = []) {
    expect(fn () => TraefikRoutes::validate(['targets' => ['http://10.0.0.5'], ...$input], $taken))->toThrow(ValidationException::class);
})->with([
    'no hostname' => [['host' => '']],
    'a scheme in the hostname' => [['host' => 'https://nas.example.com']],
    'a port in the hostname' => [['host' => 'nas.example.com:8443']],
    'a backtick in the path' => [['host' => 'nas.example.com', 'path' => '/a`b']],
    'no address' => [['host' => 'nas.example.com', 'targets' => []]],
    'an address without a scheme' => [['host' => 'nas.example.com', 'targets' => ['10.0.0.5:8080']]],
    'a redirect without a URL' => [['host' => 'old.example.com', 'type' => 'redirect', 'to' => '']],
    'a hostname that has a route' => [['host' => 'app.example.com'], ['app.example.com']],
    'a path rule that has a route' => [['host' => 'app.example.com', 'path' => '/x', 'paths' => [['path' => '/api', 'target' => 'http://10.0.0.6']]], ['app.example.com/api']],
    'a path rule with the path of the route' => [['host' => 'nas.example.com', 'path' => '/x', 'paths' => [['path' => '/x', 'target' => 'http://10.0.0.6']]]],
    'a user without a password' => [['host' => 'nas.example.com', 'users' => [['name' => 'admin', 'hash' => '']]]],
    'a wrong header name' => [['host' => 'nas.example.com', 'request_headers' => [['name' => 'X Api', 'value' => 'k']]]],
    'a wrong allowed address' => [['host' => 'nas.example.com', 'allow_ips' => ['everyone']]],
    'a health check without /' => [['host' => 'nas.example.com', 'health_path' => 'health check']],
    'a wrong other hostname' => [['host' => 'nas.example.com', 'aliases' => ['https://x.example.com']]],
    'a fallback without a health check' => [['host' => 'nas.example.com', 'fallback' => 'http://10.0.0.9']],
    'a wrong healthy status' => [['host' => 'nas.example.com', 'health_path' => '/h', 'health_status' => 42]],
    'a wrong login service' => [['host' => 'nas.example.com', 'auth_url' => 'authelia:9091']],
    'a wrong CORS origin' => [['host' => 'nas.example.com', 'cors_origins' => ['app.example.com']]],
    'a wrong CORS method' => [['host' => 'nas.example.com', 'cors_methods' => ['FETCH']]],
    'an extra condition that does not close' => [['host' => 'nas.example.com', 'rule_extra' => 'Method(`GET`']],
    'a wrong entry point' => [['host' => 'nas.example.com', 'entry_points' => ['My Port']]],
    'an other hostname that has a route' => [['host' => 'nas.example.com', 'aliases' => ['app.example.com']], ['app.example.com']],
]);

it('shares the requests of more addresses by weight, with an algorithm, a sticky cookie and a passive health check', function () {
    $name = 'custom-abc12345';
    $config = Yaml::parse(TraefikRoutes::build([customRoute(['targets' => ['http://10.0.0.5:80', 'http://10.0.0.6:80'], 'weights' => [3, 1], 'strategy' => 'p2c',
        'sticky' => true, 'sticky_max_age' => 3600, 'passive_failures' => 3, 'passive_window' => 30])]))['http'];
    $even = Yaml::parse(TraefikRoutes::build([customRoute(['targets' => ['http://10.0.0.5:80', 'http://10.0.0.6:80'], 'weights' => [2, 2]])]))['http'];

    expect($config['services'][$name]['loadBalancer'])->toBe([
        'servers' => [['url' => 'http://10.0.0.5:80', 'weight' => 3], ['url' => 'http://10.0.0.6:80', 'weight' => 1]],
        'strategy' => 'p2c',
        'sticky' => ['cookie' => ['name' => 'custom_abc12345', 'httpOnly' => true, 'secure' => true, 'maxAge' => 3600]],
        'passiveHealthCheck' => ['failureWindow' => '30s', 'maxFailedAttempts' => 3],
    ])
        // The same weight for each: Traefik shares the same, no weights and no strategy in the file.
        ->and($even['services'][$name]['loadBalancer'])->toBe(['servers' => [['url' => 'http://10.0.0.5:80'], ['url' => 'http://10.0.0.6:80']]]);
});

it('keeps each weight with its address, and needs one weight above 0', function () {
    $route = TraefikRoutes::validate(['host' => 'nas.example.com', 'targets' => ['http://a:80/', '', 'http://a:80', 'http://b:80'], 'weights' => [5, 9, 7, 2]]);

    expect($route['targets'])->toBe(['http://a:80', 'http://b:80'])
        ->and($route['weights'])->toBe([5, 2])
        ->and(fn () => TraefikRoutes::validate(['host' => 'nas.example.com', 'targets' => ['http://a:80', 'http://b:80'], 'weights' => [0, 0]]))->toThrow(ValidationException::class)
        ->and(fn () => TraefikRoutes::validate(['host' => 'nas.example.com', 'targets' => ['http://a:80'], 'strategy' => 'random']))->toThrow(ValidationException::class);
});

it('gives a TCP route weights with a weighted service', function () {
    $config = Yaml::parse(TraefikRoutes::build([customRoute(['type' => 'tcp', 'host' => '', 'port' => 5432, 'entry_point' => 'tcp-5432', 'targets' => ['10.0.0.5:5432', '10.0.0.6:5432'], 'weights' => [1, 0]])]))['tcp'];

    expect($config['services'])->toBe([
        'custom-abc12345' => ['weighted' => ['services' => [['name' => 'custom-abc12345-s1', 'weight' => 1], ['name' => 'custom-abc12345-s2', 'weight' => 0]]]],
        'custom-abc12345-s1' => ['loadBalancer' => ['servers' => [['address' => '10.0.0.5:5432']]]],
        'custom-abc12345-s2' => ['loadBalancer' => ['servers' => [['address' => '10.0.0.6:5432']]]],
    ]);
});

it('builds TCP routes (plain, TLS by Traefik, passed through) and UDP routes', function () {
    $plain = Yaml::parse(TraefikRoutes::build([customRoute(['type' => 'tcp', 'host' => '', 'port' => 5432, 'entry_point' => 'tcp-5432', 'targets' => ['postgres:5432'], 'allow_ips' => ['10.0.0.0/8'], 'max_inflight' => 20])]));
    $tls = Yaml::parse(TraefikRoutes::build([customRoute(['type' => 'tcp', 'host' => 'db.example.com', 'port' => 443, 'entry_point' => 'https', 'tls' => 'terminate', 'targets' => ['10.0.0.5:5432']])]));
    $through = Yaml::parse(TraefikRoutes::build([customRoute(['type' => 'tcp', 'host' => 'db.example.com', 'port' => 443, 'entry_point' => 'https', 'tls' => 'passthrough', 'targets' => ['10.0.0.5:5432']])]));
    $udp = Yaml::parse(TraefikRoutes::build([customRoute(['type' => 'udp', 'host' => '', 'port' => 25565, 'entry_point' => 'udp-25565', 'targets' => ['10.0.0.6:25565']])]));

    expect($plain)->not->toHaveKey('http')
        ->and($plain['tcp']['routers']['custom-abc12345'])->toBe(['entryPoints' => ['tcp-5432'], 'rule' => 'HostSNI(`*`)', 'middlewares' => ['custom-abc12345-allow', 'custom-abc12345-inflight'], 'service' => 'custom-abc12345'])
        ->and($plain['tcp']['services']['custom-abc12345'])->toBe(['loadBalancer' => ['servers' => [['address' => 'postgres:5432']]]])
        ->and($plain['tcp']['middlewares'])->toBe(['custom-abc12345-allow' => ['ipAllowList' => ['sourceRange' => ['10.0.0.0/8']]], 'custom-abc12345-inflight' => ['inFlightConn' => ['amount' => 20]]])
        ->and($tls['tcp']['routers']['custom-abc12345'])->toMatchArray(['entryPoints' => ['https'], 'rule' => 'HostSNI(`db.example.com`)', 'tls' => ['certResolver' => 'letsencrypt']])
        ->and($through['tcp']['routers']['custom-abc12345']['tls'])->toBe(['passthrough' => true])
        ->and($udp['udp'])->toBe(['routers' => ['custom-abc12345' => ['entryPoints' => ['udp-25565'], 'service' => 'custom-abc12345']], 'services' => ['custom-abc12345' => ['loadBalancer' => ['servers' => [['address' => '10.0.0.6:25565']]]]]])
        ->and(TraefikRoutes::keys(customRoute(['type' => 'tcp', 'host' => '', 'port' => 5432])))->toBe(['tcp:5432:*'])
        ->and(TraefikRoutes::keys(customRoute(['type' => 'udp', 'port' => 53])))->toBe(['udp:53']);
});

it('checks a TCP or UDP route', function () {
    $route = TraefikRoutes::validate(['type' => 'udp', 'host' => 'x.example.com', 'port' => '25565', 'tls' => 'terminate', 'targets' => [' 10.0.0.6:25565 '], 'allow_ips' => ['10.0.0.0/8'], 'health_path' => '/h']);

    expect($route)->toMatchArray(['type' => 'udp', 'host' => '', 'port' => 25565, 'tls' => 'none', 'targets' => ['10.0.0.6:25565'], 'allow_ips' => [], 'health_path' => ''])
        ->and(fn () => TraefikRoutes::validate(['type' => 'tcp', 'port' => 5432, 'targets' => ['http://10.0.0.5:5432']]))->toThrow(ValidationException::class)
        ->and(fn () => TraefikRoutes::validate(['type' => 'tcp', 'port' => 8080, 'targets' => ['10.0.0.5:5432']]))->toThrow(ValidationException::class)
        ->and(fn () => TraefikRoutes::validate(['type' => 'tcp', 'port' => 5432, 'tls' => 'passthrough', 'targets' => ['10.0.0.5:5432']]))->toThrow(ValidationException::class)
        ->and(fn () => TraefikRoutes::validate(['type' => 'tcp', 'port' => 5432, 'targets' => ['10.0.0.5:5432']], ['tcp:5432:*']))->toThrow(ValidationException::class);
});

it('finds the custom route of a router', function () {
    expect(TraefikRoutes::idOf('custom-abc12345@file'))->toBe('abc12345')
        ->and(TraefikRoutes::idOf('custom-abc12345-http@file'))->toBe('abc12345')
        ->and(TraefikRoutes::idOf('custom-abc12345-p2-http@file'))->toBe('abc12345')
        ->and(TraefikRoutes::idOf('custom-redirect-to-https@file'))->toBeNull()
        ->and(TraefikRoutes::idOf('https-0-abc12345@docker'))->toBeNull();
});

it('shows a redirect as a working route on the Routes table', function () {
    $rows = ProxyOverview::rows([
        'routers' => [['name' => 'custom-redir001@file', 'provider' => 'file', 'rule' => 'Host(`old.example.com`)', 'entryPoints' => ['http'], 'service' => 'noop@internal', 'middlewares' => ['custom-redir001-to']]],
        'services' => [],
    ], [], []);

    expect($rows[0]['state']['text'])->toBe('Working')->and($rows[0]['key'])->toBe('old.example.com');
});
