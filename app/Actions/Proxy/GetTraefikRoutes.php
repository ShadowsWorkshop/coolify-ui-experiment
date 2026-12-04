<?php

namespace App\Actions\Proxy;

use App\Enums\ProxyTypes;
use App\Models\Server;
use Lorisleiva\Actions\Concerns\AsAction;
use Symfony\Component\Yaml\Yaml;

/**
 * The HTTP routes of the Traefik of a server, in the shape of the Traefik API: routers and services. They come from
 * the labels of the containers (with the container state) and from the dynamic configuration files, so this works
 * without the API. When the API answers (only with `--api.insecure=true`, as in development), it adds the routes
 * that Traefik refused (`error`) and the health of each target (`serverStatus`).
 */
class GetTraefikRoutes
{
    use AsAction;

    private const SPLIT = '__COOLIFY_PROXY_SPLIT__';

    private const FILE = '__COOLIFY_PROXY_FILE__';

    /** Before the start arguments of the running proxy (its entry points). */
    private const ARGS = '__COOLIFY_PROXY_ARGS__';

    /** @return array{routers: list<array<string, mixed>>, services: array<string, array<string, mixed>>, api: bool}|null */
    public function handle(Server $server): ?array
    {
        if ($server->proxyType() !== ProxyTypes::TRAEFIK->value) {
            return null;
        }

        $dynamic = escapeshellarg(rtrim($server->proxyPath(), '/').'/dynamic');
        $api = 'http://127.0.0.1:8080/api/http';
        $script = implode('; ', [
            "docker ps -aq --filter label=traefik.enable=true | xargs -r docker inspect --format '{{json .Name}}\t{{json .State}}\t{{json .Config.Labels}}' 2>/dev/null",
            'echo '.self::SPLIT,
            "for f in {$dynamic}/*.yaml {$dynamic}/*.yml; do [ -f \"\$f\" ] && echo \"".self::FILE.' $f" && cat "$f"; done',
            'echo '.self::SPLIT,
            "docker exec coolify-proxy sh -c \"wget -qO- -T 3 '{$api}/routers?per_page=1000' && echo ".self::SPLIT." && wget -qO- -T 3 '{$api}/services?per_page=1000'\" 2>/dev/null",
            'echo '.self::ARGS,
            "docker inspect coolify-proxy --format '{{json .Args}}' 2>/dev/null",
            'true',
        ]);

        try {
            $output = instant_remote_process(['sh -c '.escapeshellarg($script)], $server, false);
        } catch (\Throwable) {
            return null;
        }

        return self::parse((string) $output);
    }

    /** @return array{routers: list<array<string, mixed>>, services: array<string, array<string, mixed>>, api: bool}|null */
    public static function parse(string $output): ?array
    {
        // The entry points of the running proxy (null: unknown), from its start arguments.
        $entryPoints = null;
        if (str_contains($output, self::ARGS)) {
            [$output, $args] = explode(self::ARGS, $output, 2);
            $args = json_decode(trim($args), true);
            if (is_array($args)) {
                $entryPoints = collect($args)->map(fn ($arg) => preg_match('/^--entrypoints\.([^.=]+)\.address=/i', (string) $arg, $m) ? strtolower($m[1]) : null)->filter()->unique()->values()->all();
            }
        }
        $parts = explode(self::SPLIT, $output);
        if (count($parts) < 3) {
            return null;
        }
        [$containers, $files] = [$parts[0], $parts[1]];
        $routers = [];
        $services = [];

        // a. Container labels: traefik.http.routers.<name>.<option> and traefik.http.services.<name>.loadbalancer.server.port.
        foreach (preg_split('/\R/', trim($containers)) as $line) {
            $fields = explode("\t", $line);
            if (count($fields) !== 3) {
                continue;
            }
            $container = ltrim((string) json_decode($fields[0]), '/');
            $state = (array) json_decode($fields[1], true);
            $labels = (array) json_decode($fields[2], true);
            $status = (string) ($state['Status'] ?? '');
            $health = (string) data_get($state, 'Health.Status', '');
            $own = [];
            foreach ($labels as $label => $value) {
                if (preg_match('/^traefik\.http\.(routers|services)\.([^.]+)\.(.+)$/i', (string) $label, $m)) {
                    $own[strtolower($m[1])][$m[2]][strtolower($m[3])] = (string) $value;
                }
            }
            foreach ($own['services'] ?? [] as $name => $options) {
                $port = $options['loadbalancer.server.port'] ?? null;
                $services[$name.'@docker'] = [
                    'name' => $name.'@docker', 'provider' => 'docker', 'container' => $container, 'containerStatus' => $status, 'containerHealth' => $health,
                    'loadBalancer' => ['servers' => [['url' => 'http://'.$container.($port ? ':'.$port : '')]]],
                ];
            }
            foreach ($own['routers'] ?? [] as $name => $options) {
                $service = $options['service'] ?? (count($own['services'] ?? []) === 1 ? array_key_first($own['services']) : $name);
                if (! isset($services[$service.'@docker'])) {
                    $services[$service.'@docker'] = ['name' => $service.'@docker', 'provider' => 'docker', 'container' => $container, 'containerStatus' => $status, 'containerHealth' => $health,
                        'loadBalancer' => ['servers' => [['url' => 'http://'.$container]]]];
                }
                $tls = ($options['tls'] ?? null) === 'true' || isset($options['tls.certresolver']);
                $routers[$name.'@docker'] = array_filter([
                    'name' => $name.'@docker', 'provider' => 'docker', 'rule' => $options['rule'] ?? '',
                    'entryPoints' => array_values(array_filter(array_map('trim', explode(',', $options['entrypoints'] ?? '')))),
                    'service' => $service, 'middlewares' => array_values(array_filter(array_map('trim', explode(',', $options['middlewares'] ?? '')))),
                    'tls' => $tls ? array_filter(['certResolver' => $options['tls.certresolver'] ?? null]) ?: (object) [] : null,
                ], fn ($value) => $value !== null);
            }
        }

        // b. Dynamic configuration files (YAML): http.routers and http.services; the files Traefik cannot read.
        // Each file: its marker line with the path, then its text (the part before the first marker is not a file).
        $fileParts = preg_split('/^'.self::FILE.' (.*)$/m', $files, -1, PREG_SPLIT_DELIM_CAPTURE);
        $dynamic = ['total' => 0, 'invalid' => []];
        for ($index = 1; $index + 1 < count($fileParts); $index += 2) {
            $name = basename(trim($fileParts[$index]));
            $yaml = $fileParts[$index + 1];
            $dynamic['total']++;
            try {
                $config = Yaml::parse($yaml);
            } catch (\Throwable) {
                $dynamic['invalid'][] = $name;

                continue;
            }
            foreach ((array) data_get($config, 'http.services', []) as $name => $service) {
                $services[$name.'@file'] = ['name' => $name.'@file', 'provider' => 'file', 'loadBalancer' => ['servers' => array_values((array) data_get($service, 'loadBalancer.servers', []))]];
            }
            foreach ((array) data_get($config, 'http.routers', []) as $name => $router) {
                $routers[$name.'@file'] = array_filter([
                    'name' => $name.'@file', 'provider' => 'file', 'rule' => (string) ($router['rule'] ?? ''),
                    'entryPoints' => array_values((array) ($router['entryPoints'] ?? [])), 'service' => (string) ($router['service'] ?? ''),
                    'middlewares' => array_values((array) ($router['middlewares'] ?? [])),
                    'tls' => isset($router['tls']) ? ((array) $router['tls'] ?: (object) []) : null,
                ], fn ($value) => $value !== null);
            }
        }

        // c. The API, when it answers: refused routes and the health of the targets.
        $api = false;
        if (count($parts) >= 4) {
            $apiRouters = json_decode(trim($parts[2]), true);
            $apiServices = json_decode(trim($parts[3]), true);
            if (is_array($apiRouters) && is_array($apiServices)) {
                $api = true;
                foreach ($apiRouters as $router) {
                    $name = (string) ($router['name'] ?? '');
                    if ($name !== '' && isset($routers[$name])) {
                        $routers[$name]['error'] = (array) ($router['error'] ?? []);
                        $routers[$name]['status'] = $router['status'] ?? null;
                    }
                }
                foreach ($apiServices as $service) {
                    $name = (string) ($service['name'] ?? '');
                    if ($name !== '' && isset($services[$name])) {
                        // Keyed by the address that Traefik uses (an IP for a container); the rows keep the container name.
                        $services[$name]['serverStatus'] = (array) ($service['serverStatus'] ?? []);
                        if (($services[$name]['provider'] ?? '') === 'file') {
                            $services[$name]['loadBalancer']['servers'] = (array) data_get($service, 'loadBalancer.servers', $services[$name]['loadBalancer']['servers']);
                        }
                    }
                }
            }
        }

        return ['routers' => array_values($routers), 'services' => $services, 'api' => $api, 'dynamic' => $dynamic, 'entry_points' => $entryPoints];
    }
}
