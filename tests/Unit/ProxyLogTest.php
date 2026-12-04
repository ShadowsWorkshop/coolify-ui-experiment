<?php

use App\Actions\Proxy\EnableTraefikAccessLog;
use App\Support\ProxyLog;

it('reads requests in Common Log Format and JSON, and Traefik messages with their fields', function () {
    $output = implode("\n", [
        '172.19.0.1 - - [15/Nov/2026:14:57:07 +0000] "GET /v2/page HTTP/2.0" 200 374 "-" "curl/8" 3 "https-0-laravel@docker" "http://172.19.0.14:80" 12ms',
        '{"RequestMethod":"POST","RequestPath":"/api","RequestHost":"Shop.Example.com","DownstreamStatus":502,"Duration":25000000,"OriginDuration":20000000,"Overhead":5000000,"RouterName":"https-0-shop@docker","ClientHost":"10.0.0.9","StartUTC":"2026-11-15T15:00:00Z"}',
        "\e[90m2026-11-15T14:43:17Z\e[0m \e[31mERR\e[0m github.com/x/router.go:266 > error=\"middleware \\\"auth@docker\\\" does not exist\" routerName=https-0-flask@docker",
        '2026-11-15T14:43:18Z DBG github.com/x/wrr.go:1 > Service selected',
        '2026-11-15T14:43:19Z WRN github.com/x/tcp.go:247 > Failed to inspect container 316670c2d5b74160b73152 error="Get http://docker"',
    ]);

    $log = ProxyLog::parse($output);

    expect($log['requests'])->toHaveCount(2)
        ->and($log['requests'][0])->toMatchArray(['method' => 'POST', 'host' => 'shop.example.com', 'status' => 502, 'ms' => 25, 'origin_ms' => 20, 'overhead_ms' => 5])
        ->and($log['requests'][1])->toMatchArray(['method' => 'GET', 'path' => '/v2/page', 'status' => 200, 'ms' => 12, 'router' => 'https-0-laravel@docker', 'agent' => 'curl/8', 'at' => '2026-11-15T14:57:07+00:00'])
        ->and($log['messages'])->toHaveCount(2)
        ->and($log['messages'][1])->toMatchArray(['level' => 'error', 'text' => 'middleware "auth@docker" does not exist', 'router' => 'https-0-flask@docker'])
        ->and($log['messages'][1]['kind']['key'])->toBe('config')
        ->and($log['messages'][0]['level'])->toBe('warn')
        ->and($log['messages'][0]['group'])->toBe('Failed to inspect container …');
});

it('says what a status means, by who answered', function () {
    expect(ProxyLog::meaning(503, 'catchall@file', 'http://coolify-proxy-error-pages:80'))->toContain('No route has this domain')
        ->and(ProxyLog::meaning(502, 'https-0-a@docker', null))->toContain('could not reach the app')
        ->and(ProxyLog::meaning(302, 'http-0-a@docker', null))->toContain('Traefik redirected')
        ->and(ProxyLog::kind('unable to obtain acme certificate')[0]['key'])->toBe('acme');
});

it('knows when the access log is on', function () {
    expect(EnableTraefikAccessLog::isOn("command:\n  - '--accesslog=true'\n"))->toBeTrue()
        ->and(EnableTraefikAccessLog::isOn("command:\n  - '--accesslog.bufferingsize=100'\n"))->toBeTrue()
        ->and(EnableTraefikAccessLog::isOn("command:\n  - '--api.dashboard=true'\n"))->toBeFalse()
        ->and(EnableTraefikAccessLog::isJson("command:\n  - '--accesslog=true'\n  - '--accesslog.format=json'\n"))->toBeTrue()
        ->and(EnableTraefikAccessLog::isJson("command:\n  - '--accesslog=true'\n"))->toBeFalse();
});
