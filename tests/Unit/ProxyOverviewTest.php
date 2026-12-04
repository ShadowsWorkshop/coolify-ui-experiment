<?php

use App\Actions\Proxy\GetTraefikRoutes;
use App\Support\ProxyOverview;

$labels = fn (array $labels) => json_encode($labels);
$output = function (array $containers, string $files = '', ?array $api = null): string {
    $lines = collect($containers)->map(fn ($c) => json_encode('/'.$c[0])."\t".json_encode($c[1])."\t".json_encode($c[2]))->implode("\n");
    $apiPart = $api ? json_encode($api[0])."\n__COOLIFY_PROXY_SPLIT__\n".json_encode($api[1]) : '';

    return $lines."\n__COOLIFY_PROXY_SPLIT__\n".$files."\n__COOLIFY_PROXY_SPLIT__\n".$apiPart;
};

it('reads routes from container labels and dynamic files, and the API adds errors and health', function () use ($output) {
    $routes = GetTraefikRoutes::parse($output(
        [
            ['web-abc', ['Status' => 'running'], [
                'traefik.http.routers.https-0-abc.rule' => 'Host(`app.example.com`) && PathPrefix(`/api`)',
                'traefik.http.routers.https-0-abc.entryPoints' => 'https',
                'traefik.http.routers.https-0-abc.tls.certresolver' => 'letsencrypt',
                'traefik.http.routers.https-0-abc.service' => 'https-0-abc',
                'traefik.http.services.https-0-abc.loadbalancer.server.port' => '3000',
            ]],
            ['old-xyz', ['Status' => 'exited'], ['traefik.http.routers.http-0-xyz.rule' => 'Host(`old.example.com`)', 'traefik.http.routers.http-0-xyz.entrypoints' => 'http']],
        ],
        "__COOLIFY_PROXY_FILE__ /data/coolify/proxy/dynamic/coolify.yaml\nhttp:\n  routers:\n    coolify-http:\n      rule: Host(`coolify.example.com`)\n      entryPoints: [http]\n      service: coolify\n  services:\n    coolify:\n      loadBalancer:\n        servers:\n          - url: 'http://coolify:8080'\n",
        [[['name' => 'https-0-abc@docker', 'error' => ['middleware "x" does not exist']]], [['name' => 'https-0-abc@docker', 'serverStatus' => ['http://10.0.0.5:3000' => 'DOWN']]]],
    ));

    expect($routes['api'])->toBeTrue()
        ->and(collect($routes['routers'])->pluck('name')->all())->toBe(['https-0-abc@docker', 'http-0-xyz@docker', 'coolify-http@file'])
        ->and($routes['routers'][0]['tls'])->toBe(['certResolver' => 'letsencrypt'])
        ->and($routes['routers'][0]['error'])->toBe(['middleware "x" does not exist'])
        ->and($routes['services']['https-0-abc@docker']['loadBalancer']['servers'][0]['url'])->toBe('http://web-abc:3000')
        ->and($routes['services']['coolify@file']['loadBalancer']['servers'][0]['url'])->toBe('http://coolify:8080')
        ->and(GetTraefikRoutes::parse('no split'))->toBeNull()
        ->and(GetTraefikRoutes::parse($output([]))['api'])->toBeFalse();
});

it('builds one row per domain with its resource, certificate and state, problems first', function () use ($output) {
    $routes = GetTraefikRoutes::parse($output([
        ['web-abc', ['Status' => 'running'], [
            'traefik.http.routers.http-0-abc.rule' => 'Host(`app.example.com`)', 'traefik.http.routers.http-0-abc.entryPoints' => 'http',
            'traefik.http.routers.http-0-abc.middlewares' => 'redirect-to-https', 'traefik.http.routers.http-0-abc.service' => 'https-0-abc',
            'traefik.http.routers.https-0-abc.rule' => 'Host(`app.example.com`)', 'traefik.http.routers.https-0-abc.entryPoints' => 'https',
            'traefik.http.routers.https-0-abc.tls' => 'true', 'traefik.http.routers.https-0-abc.tls.certresolver' => 'letsencrypt',
            'traefik.http.routers.https-0-abc.service' => 'https-0-abc', 'traefik.http.services.https-0-abc.loadbalancer.server.port' => '80',
        ]],
        ['web-new', ['Status' => 'running'], [
            'traefik.http.routers.https-0-new.rule' => 'Host(`new.example.com`)', 'traefik.http.routers.https-0-new.entryPoints' => 'https',
            'traefik.http.routers.https-0-new.tls.certresolver' => 'letsencrypt', 'traefik.http.services.https-0-new.loadbalancer.server.port' => '80',
        ]],
        ['web-off', ['Status' => 'exited'], [
            'traefik.http.routers.http-0-off.rule' => 'Host(`off.example.com`)', 'traefik.http.routers.http-0-off.entryPoints' => 'http',
        ]],
    ]));
    $certificates = [
        ['main_domain' => '*.example.com', 'sans' => [], 'expires_at' => now()->addDays(60)->toIso8601String(), 'in_use' => true],
        ['main_domain' => 'old.example.org', 'sans' => [], 'expires_at' => now()->addDays(3)->toIso8601String(), 'in_use' => true],
    ];
    $resources = ['abc' => ['name' => 'Shop', 'kind' => 'Application', 'href' => '/shop', 'resource' => null]];

    $rows = collect(ProxyOverview::rows($routes, $certificates, $resources))->keyBy('host');

    expect($rows->keys()->all())->toBe(['off.example.com', 'app.example.com', 'new.example.com'])
        ->and($rows['app.example.com']['resource']['name'])->toBe('Shop')
        ->and($rows['app.example.com']['redirects'])->toBeTrue()
        ->and($rows['app.example.com']['https']['text'])->toStartWith('Valid for')
        ->and($rows['app.example.com']['state']['text'])->toBe('Working')
        ->and($rows['new.example.com']['https']['text'])->toStartWith('Valid for')
        ->and($rows['off.example.com']['state']['text'])->toBe('Not running')
        ->and($rows['off.example.com']['https']['text'])->toBe('HTTP only')
        ->and(ProxyOverview::hosts('Host(`a.test`) || Host(`b.test`, `c.test`) && HostRegexp(`x`)'))->toBe(['a.test', 'b.test', 'c.test'])
        ->and(ProxyOverview::certificateFor('deep.sub.example.com', $certificates))->toBeNull();
});

it('counts the dynamic files and the ones that are not valid YAML', function () use ($output) {
    $routes = GetTraefikRoutes::parse($output([], "__COOLIFY_PROXY_FILE__ /p/dynamic/a.yaml\nhttp: {}\n__COOLIFY_PROXY_FILE__ /p/dynamic/broken.yaml\nhttp: [unclosed\n"));

    expect($routes['dynamic'])->toBe(['total' => 2, 'invalid' => ['broken.yaml']]);
});
