<?php

namespace App\Support;

use App\Actions\Proxy\GetTraefikCertificates;
use App\Actions\Proxy\GetTraefikRoutes;
use App\Models\Server;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Proxy › Overview of a server: one row for each domain (and path) that the running Traefik routes, with the resource
 * behind it, the targets and their health, and the HTTPS certificate; and what to fix ("Action required").
 * Built from the routes (App\Actions\Proxy\GetTraefikRoutes: container labels, dynamic files, the API when it answers) and acme.json (App\Actions\Proxy\GetTraefikCertificates).
 */
final class ProxyOverview
{
    public const EXPIRES_SOON_DAYS = 14;

    /**
     * The routes and the certificates of the server, read over SSH and kept for a minute (Proxy › Overview and
     * TLS certificates share them). forget() after a change.
     *
     * @return array{routes: ?array, certificates: list<array<string, mixed>>, checked_at: string}
     */
    public static function data(Server $server): array
    {
        return Cache::remember(self::cacheKey($server), 60, fn () => [
            'routes' => GetTraefikRoutes::run($server),
            'certificates' => rescue(fn () => GetTraefikCertificates::run($server), [], false),
            'checked_at' => now()->toIso8601String(),
        ]);
    }

    public static function forget(Server $server): void
    {
        Cache::forget(self::cacheKey($server));
    }

    private static function cacheKey(Server $server): string
    {
        return "server:{$server->id}:proxy-overview";
    }

    /** The resources of the server by UUID: a router name holds the UUID of its resource. */
    public static function resources(Server $server): array
    {
        $resources = [];
        foreach ($server->applications() as $application) {
            $resources[$application->uuid] = ['name' => $application->name, 'kind' => 'Application', 'href' => $application->link(), 'resource' => $application];
        }
        foreach ($server->services()->get() as $service) {
            $resources[$service->uuid] = ['name' => $service->name, 'kind' => 'Service', 'href' => $service->link(), 'resource' => $service];
        }

        return $resources;
    }

    /**
     * One row for each certificate of acme.json: the routes that use it, and its state.
     *
     * @param  list<array<string, mixed>>  $certificates
     * @param  ?list<array<string, mixed>>  $rows  the route rows (null: unknown)
     * @return list<array<string, mixed>>
     */
    public static function certificateRows(array $certificates, ?array $rows): array
    {
        $out = [];
        foreach ($certificates as $certificate) {
            $routes = collect($rows ?? [])->filter(fn ($row) => ($row['certificate']['id'] ?? null) === $certificate['id'])->values()->all();
            $days = $certificate['expires_at'] ? (int) floor(now()->diffInDays(Carbon::parse($certificate['expires_at']), false)) : null;
            $state = match (true) {
                $days !== null && $days < 0 => ['tone' => 'error', 'text' => 'Expired', 'filter' => 'problem'],
                ($certificate['in_use'] ?? null) === false => ['tone' => 'neutral', 'text' => 'Not used', 'filter' => 'unused'],
                $days !== null && $days <= self::EXPIRES_SOON_DAYS => ['tone' => 'warning', 'text' => 'Expires soon', 'filter' => 'problem'],
                default => ['tone' => 'success', 'text' => 'Valid', 'filter' => 'ok'],
            };
            $out[] = [...$certificate, 'routes' => $routes, 'days' => $days, 'state' => $state];
        }
        usort($out, fn ($a, $b) => [$a['state']['filter'] === 'ok', $a['days'] ?? PHP_INT_MAX, $a['main_domain']] <=> [$b['state']['filter'] === 'ok', $b['days'] ?? PHP_INT_MAX, $b['main_domain']]);

        return $out;
    }

    /**
     * @param  array{routers: list<array<string, mixed>>, services: array<string, array<string, mixed>>}  $api  App\Actions\Proxy\GetTraefikRoutes
     * @param  list<array{main_domain: string, sans: list<string>, expires_at: ?string, resolver?: string}>  $certificates
     * @param  array<string, array{name: string, kind: string, href: ?string, resource: mixed}>  $resources  by UUID
     * @return list<array<string, mixed>>
     */
    public static function rows(array $api, array $certificates, array $resources): array
    {
        $uuids = array_keys($resources);
        usort($uuids, fn ($a, $b) => strlen($b) <=> strlen($a));
        $groups = [];

        foreach ($api['routers'] as $router) {
            $provider = (string) ($router['provider'] ?? '');
            $rule = (string) ($router['rule'] ?? '');
            $hosts = self::hosts($rule);
            // Traefik's own routers and the catch-all of Coolify have no domain.
            if ($provider === 'internal' || $hosts === []) {
                continue;
            }
            $path = preg_match('/Path(?:Prefix)?\(`([^`]*)`\)/', $rule, $match) ? $match[1] : '/';
            $secure = ! empty($router['tls']) || in_array('https', (array) ($router['entryPoints'] ?? []), true);
            $name = (string) ($router['name'] ?? '');
            $uuid = collect($uuids)->first(fn (string $uuid) => str_contains($name, $uuid));

            foreach ($hosts as $host) {
                $key = strtolower($host).($path === '/' ? '' : $path);
                $groups[$key] ??= ['host' => strtolower($host), 'path' => $path, 'routers' => [], 'uuid' => null, 'provider' => $provider];
                $groups[$key]['routers'][] = ['router' => $router, 'secure' => $secure];
                $groups[$key]['uuid'] ??= $uuid;
            }
        }

        $rows = [];
        foreach ($groups as $key => $group) {
            $routers = collect($group['routers']);
            $secureRouter = $routers->firstWhere('secure', true)['router'] ?? null;
            $main = $secureRouter ?? $routers->first()['router'];
            $errors = $routers->flatMap(fn ($r) => (array) ($r['router']['error'] ?? []))->unique()->values()->all();
            $service = self::service($api['services'], $main);
            // A service of Traefik itself (noop@internal behind a redirect) has no target, and that is right.
            $internal = str_ends_with((string) ($main['service'] ?? ''), '@internal');
            // A target is down when its container does not run, or when the health check of Traefik fails (API).
            $containerDown = isset($service['containerStatus']) && $service['containerStatus'] !== 'running';
            $targets = collect((array) data_get($service, 'loadBalancer.servers', []))
                ->map(fn ($server) => (string) ($server['url'] ?? ''))->filter()
                ->map(fn (string $url) => ['url' => $url, 'up' => ! $containerDown && (isset($service['container']) ? ! in_array('DOWN', (array) ($service['serverStatus'] ?? []), true) : data_get($service, 'serverStatus.'.$url) !== 'DOWN')])
                ->values()->all();
            $certificate = $secureRouter ? self::certificateFor($group['host'], $certificates) : null;
            $days = $certificate && $certificate['expires_at'] ? (int) floor(now()->diffInDays(Carbon::parse($certificate['expires_at']), false)) : null;
            $resolver = $secureRouter ? data_get($secureRouter, 'tls.certResolver') : null;

            $https = match (true) {
                ! $secureRouter => ['tone' => 'neutral', 'text' => 'HTTP only'],
                $certificate === null && $resolver => ['tone' => 'warning', 'text' => 'No certificate yet'],
                $certificate === null => ['tone' => 'neutral', 'text' => 'Default certificate'],
                $days !== null && $days < 0 => ['tone' => 'error', 'text' => 'Certificate expired'],
                $days !== null && $days <= self::EXPIRES_SOON_DAYS => ['tone' => 'warning', 'text' => 'Expires in '.$days.' '.str('day')->plural($days)],
                default => ['tone' => 'success', 'text' => $days === null ? 'Certificate' : 'Valid for '.$days.' days'],
            };
            $down = $targets !== [] && collect($targets)->every(fn ($t) => ! $t['up']);
            $state = match (true) {
                $errors !== [] => ['tone' => 'error', 'text' => 'Route error', 'filter' => 'problem'],
                $service === null && ! $internal => ['tone' => 'error', 'text' => 'No service', 'filter' => 'problem'],
                $down => ['tone' => 'error', 'text' => $containerDown ? 'Not running' : 'Target down', 'filter' => 'problem'],
                $https['tone'] === 'error' || $https['tone'] === 'warning' => ['tone' => 'warning', 'text' => 'Check HTTPS', 'filter' => 'problem'],
                default => ['tone' => 'success', 'text' => 'Working', 'filter' => 'ok'],
            };
            $resource = $group['uuid'] ? $resources[$group['uuid']] : null;

            $rows[] = [
                'key' => $key,
                'host' => $group['host'],
                'path' => $group['path'],
                'url' => ($secureRouter ? 'https://' : 'http://').$group['host'].($group['path'] === '/' ? '' : $group['path']),
                'source' => $group['provider'] === 'file' ? 'Dynamic configuration' : 'Docker labels',
                'resource' => $resource,
                'targets' => $targets,
                'service' => $service['name'] ?? (string) ($main['service'] ?? ''),
                'routers' => $routers->map(fn ($r) => (string) ($r['router']['name'] ?? ''))->values()->all(),
                'entryPoints' => $routers->flatMap(fn ($r) => (array) ($r['router']['entryPoints'] ?? []))->unique()->values()->all(),
                'middlewares' => $routers->flatMap(fn ($r) => (array) ($r['router']['middlewares'] ?? []))->unique()->values()->all(),
                'rule' => (string) ($main['rule'] ?? ''),
                'errors' => $errors,
                'certificate' => $certificate,
                'days' => $days,
                'resolver' => $resolver,
                'https' => $https,
                'state' => $state,
                'container' => isset($service['container']) ? ['name' => $service['container'], 'status' => $service['containerStatus'] ?? '', 'health' => $service['containerHealth'] ?? ''] : null,
                'redirects' => $secureRouter !== null && $routers->contains(fn ($r) => ! $r['secure'] && collect((array) ($r['router']['middlewares'] ?? []))->contains(fn ($m) => str_contains($m, 'redirect-to-https'))),
            ];
        }

        // Problems first, then by domain.
        usort($rows, fn ($a, $b) => [$a['state']['filter'] === 'ok', $a['host'], $a['path']] <=> [$b['state']['filter'] === 'ok', $b['host'], $b['path']]);

        return $rows;
    }

    /**
     * What to fix, most urgent first, in the shape of x-server.attention (ignored keys in the server setting ignored_attention).
     *
     * @param  ?list<array<string, mixed>>  $rows  null: the routes could not be read
     * @return array{items: list<array<string, mixed>>, ignored: list<array<string, mixed>>}
     */
    public static function attention(Server $server, ?array $rows, array $certificates, bool $running): array
    {
        $configuration = route('server.proxy', ['server_uuid' => $server->uuid]);
        $items = [];
        $add = function (string $key, string $tone, string $icon, string $title, string $reason, ?string $href, ?string $link) use (&$items): void {
            $items[] = compact('key', 'tone', 'icon', 'title', 'reason', 'href', 'link');
        };

        if (! $running) {
            $add('proxy-not-running', 'error', 'alert-circle', 'The proxy is not running', 'No domain of this server answers. Start the proxy with Restart Proxy in the top bar.', $configuration, 'Open configuration');
        }

        foreach ($rows ?? [] as $row) {
            $where = $row['resource']['name'] ?? $row['source'];
            if ($row['errors'] !== []) {
                $add('proxy-route-error:'.$row['key'], 'error', 'alert-circle', $row['host'].': Traefik does not use this route', $where.': '.implode(' ', $row['errors']), $row['resource']['href'] ?? null, isset($row['resource']['href']) ? 'Open resource' : null);
            } elseif ($row['state']['text'] === 'Not running') {
                // A stopped app is often stopped on purpose: the Routes table shows it as Not running, Action required does not.
                continue;
            } elseif ($row['state']['text'] === 'Target down') {
                $add('proxy-target-down:'.$row['key'], 'error', 'alert-circle', $row['host'].': the target does not answer', $where.': the health check of '.collect($row['targets'])->pluck('url')->implode(', ').' fails.', $row['resource']['href'] ?? null, isset($row['resource']['href']) ? 'Open resource' : null);
            } elseif ($row['https']['text'] === 'No certificate yet') {
                $add('proxy-no-certificate:'.$row['key'], 'warning', 'shield-alert', $row['host'].': no HTTPS certificate yet', 'Traefik serves its default certificate, so browsers show a warning. Check that the domain points to this server and that port 80 is open for the Let\'s Encrypt check.', $row['resource']['href'] ?? null, isset($row['resource']['href']) ? 'Open resource' : null);
            }
        }

        foreach ($certificates as $certificate) {
            if (($certificate['in_use'] ?? null) === false || ! $certificate['expires_at']) {
                continue;
            }
            $days = (int) floor(now()->diffInDays(Carbon::parse($certificate['expires_at']), false));
            if ($days <= self::EXPIRES_SOON_DAYS) {
                $add('proxy-certificate-expires:'.$certificate['main_domain'], $days < 0 ? 'error' : 'warning', 'shield-alert',
                    $days < 0 ? 'The certificate of '.$certificate['main_domain'].' expired' : 'The certificate of '.$certificate['main_domain'].' expires in '.$days.' '.str('day')->plural($days),
                    'Traefik renews a certificate 30 days before it expires, so the renewal failed. The proxy logs show why.',
                    route('server.proxy.certificates', ['server_uuid' => $server->uuid]), 'Open TLS certificates');
            }
        }

        $ignoredKeys = (array) ($server->settings->ignored_attention ?? []);
        $active = [];
        $ignored = [];
        foreach ($items as $item) {
            if (isset($ignoredKeys[$item['key']])) {
                $ignored[] = [...$item, 'ignored' => (array) $ignoredKeys[$item['key']]];
            } else {
                $active[] = $item;
            }
        }

        return ['items' => $active, 'ignored' => $ignored];
    }

    /** The hosts of a router rule: Host(`a`) and Host(`a`, `b`). */
    public static function hosts(string $rule): array
    {
        preg_match_all('/(?<![A-Za-z])Host\(([^)]*)\)/', $rule, $matches);

        return collect($matches[1])->flatMap(fn (string $args) => preg_match_all('/`([^`]+)`/', $args, $m) ? $m[1] : [])->unique()->values()->all();
    }

    /** The certificate of acme.json whose main domain or SANs cover the host (also *.example.com). */
    public static function certificateFor(string $host, array $certificates): ?array
    {
        $covers = function (string $name) use ($host): bool {
            $name = strtolower($name);
            if (str_starts_with($name, '*.')) {
                return str_ends_with($host, substr($name, 1)) && substr_count($host, '.') === substr_count($name, '.');
            }

            return $name === $host;
        };

        return collect($certificates)
            ->filter(fn ($c) => collect([$c['main_domain'], ...($c['sans'] ?? [])])->contains($covers))
            ->sortByDesc('expires_at')->first();
    }

    private static function service(array $services, array $router): ?array
    {
        $name = (string) ($router['service'] ?? '');
        if ($name === '') {
            return null;
        }
        $full = str_contains($name, '@') ? $name : $name.'@'.($router['provider'] ?? '');

        return $services[$full] ?? null;
    }
}
