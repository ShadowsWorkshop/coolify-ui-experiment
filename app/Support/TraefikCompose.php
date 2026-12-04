<?php

namespace App\Support;

use App\Actions\Proxy\EnableTraefikMetrics;
use App\Models\Server;
use Symfony\Component\Yaml\Yaml;

/**
 * The Traefik service of the proxy's docker-compose.yml, built from the settings (App\Support\TraefikSettings). With
 * the defaults it gives the file that Coolify always wrote (generateDefaultProxyConfiguration), flag for flag.
 */
final class TraefikCompose
{
    /**
     * @param  array<string, array>  $networks  name => ['external' => true]
     * @param  list<string>  $serviceNetworks
     * @param  list<string>  $extraFlags  flags from elsewhere (GetProxyConfiguration keeps the user's own)
     */
    public static function build(Server $server, array $settings, array $networks, array $serviceNetworks, bool $hasEnv = false, array $extraFlags = []): array
    {
        $settings = TraefikSettings::normalize($settings);
        $labels = ['traefik.enable=false', 'coolify.managed=true', 'coolify.proxy=true'];
        $ports = [$settings['http_port'].':80', $settings['https_port'].':443'];
        if ($settings['http3']) {
            $ports[] = $settings['https_port'].':443/udp';
        }
        // The dashboard with a user: its own entry point, published on the chosen port (or none: on a domain). Without a
        // user: the port of Traefik's own entry point, as Coolify always wrote it.
        $dashboard = self::dashboardWithUser($settings);
        if ($settings['dashboard'] && $settings['dashboard_port'] && (! $dashboard || $settings['dashboard_access'] === 'port')) {
            $ports[] = $settings['dashboard_port'].':'.($dashboard ? TraefikSettings::DASHBOARD_PORT : 8080);
        }

        $command = ['--ping=true', '--ping.entrypoint=http'];
        if ($settings['dashboard']) {
            $command[] = '--api.dashboard=true';
        }
        array_push($command,
            '--entrypoints.http.address=:80',
            '--entrypoints.https.address=:443',
            '--entrypoints.http.http.encodequerysemicolons=true',
            '--entryPoints.http.http2.maxConcurrentStreams='.$settings['h2_streams'],
            '--entrypoints.https.http.encodequerysemicolons=true',
            '--entryPoints.https.http2.maxConcurrentStreams='.$settings['h2_streams'],
        );
        if ($settings['http3']) {
            $command[] = '--entrypoints.https.http3';
        }
        if ($dashboard && $settings['dashboard_access'] === 'port') {
            $command[] = '--entrypoints.dashboard.address=:'.TraefikSettings::DASHBOARD_PORT;
        }
        // Your own ports: an entry point each (TCP or UDP), published on the port of the server (the same by default).
        foreach ($settings['entrypoints'] as $entry) {
            $udp = $entry['protocol'] === 'udp' ? '/udp' : '';
            $command[] = '--entrypoints.'.$entry['name'].'.address=:'.$entry['port'].$udp;
            $ports[] = ($entry['host_port'] ?? $entry['port']).':'.$entry['port'].$udp;
        }
        array_push($command, '--providers.file.directory=/traefik/dynamic/', '--providers.file.watch=true');
        foreach ($settings['resolvers'] as $resolver) {
            array_push($command, ...self::resolverFlags($resolver));
        }

        $service = [
            'container_name' => 'coolify-proxy',
            'image' => $settings['image'],
            'restart' => RESTART_MODE,
            'extra_hosts' => ['host.docker.internal:host-gateway'],
            'networks' => $serviceNetworks,
            'ports' => [...$ports, ...$settings['ports']],
            'healthcheck' => ['test' => 'wget -qO- http://localhost:80/ping || exit 1', 'interval' => '4s', 'timeout' => '2s', 'retries' => 5],
            'volumes' => ['/var/run/docker.sock:/var/run/docker.sock:ro'],
            'command' => $command,
            'labels' => $labels,
        ];
        // The secrets (DNS provider credentials) come from traefik.env next to docker-compose.yml, not from this file.
        if ($hasEnv) {
            $service['env_file'] = ['traefik.env'];
        }

        if (isDev()) {
            array_push($service['command'], '--api.insecure=true', '--log.level=debug', '--accesslog.bufferingsize=100');
        } else {
            $service['command'][] = '--api.insecure=false';
        }
        $service['volumes'][] = devHostDockerPath($server, $server->proxyPath()).':/traefik';
        array_push($service['volumes'], ...$settings['volumes']);

        $config = ['name' => 'coolify-proxy', 'networks' => $networks, 'services' => ['traefik' => $service]];
        if ($server->isSwarm()) {
            data_forget($config, 'services.traefik.container_name');
            data_forget($config, 'services.traefik.restart');
            data_forget($config, 'services.traefik.labels');
            $config['services']['traefik']['command'][] = '--providers.swarm.endpoint=unix:///var/run/docker.sock';
            $config['services']['traefik']['command'][] = '--providers.swarm.exposedbydefault=false';
            $config['services']['traefik']['deploy'] = ['labels' => $labels, 'placement' => ['constraints' => ['node.role==manager']]];
        } else {
            $config['services']['traefik']['command'][] = '--providers.docker=true';
            $config['services']['traefik']['command'][] = '--providers.docker.exposedbydefault=false';
        }

        $config['services']['traefik']['command'] = [...$config['services']['traefik']['command'], ...self::optionFlags($settings), ...$settings['flags'], ...$extraFlags];

        return $config;
    }

    /** The flags of one ACME resolver. */
    public static function resolverFlags(array $resolver): array
    {
        $prefix = '--certificatesresolvers.'.$resolver['name'].'.acme';
        $flags = match ($resolver['challenge']) {
            'tls' => [$prefix.'.tlschallenge=true'],
            'dns' => array_values(array_filter([
                $prefix.'.dnschallenge=true',
                $prefix.'.dnschallenge.provider='.$resolver['dns_provider'],
                $resolver['dns_delay'] !== null && $resolver['dns_delay'] !== '' ? $prefix.'.dnschallenge.propagation.delayBeforeChecks='.((int) $resolver['dns_delay']).'s' : null,
                $resolver['dns_resolvers'] ? $prefix.'.dnschallenge.resolvers='.implode(',', $resolver['dns_resolvers']) : null,
            ])),
            default => [$prefix.'.httpchallenge=true', $prefix.'.httpchallenge.entrypoint=http'],
        };
        $flags[] = $prefix.'.storage=/traefik/acme.json';
        if (filled($resolver['email'])) {
            $flags[] = $prefix.'.email='.$resolver['email'];
        }
        $caServer = $resolver['ca'] === 'custom' ? $resolver['ca_url'] : (TraefikSettings::CA_URLS[$resolver['ca']] ?? null);
        if (filled($caServer)) {
            $flags[] = $prefix.'.caserver='.$caServer;
        }
        if (filled($resolver['key_type']) && $resolver['key_type'] !== 'RSA4096') {
            $flags[] = $prefix.'.keytype='.$resolver['key_type'];
        }

        return $flags;
    }

    public const GLOBAL_FILE = 'coolify-global.yaml';

    /** The errors middleware and the service of the custom 502 and 504 pages. */
    public const GATEWAY_PAGES = 'coolify-gateway-pages';

    /** The middlewares for every request (dynamic/coolify-global.yaml), in the order Traefik runs them. */
    public static function middlewares(array $settings): array
    {
        return array_values(array_filter([
            // First: it also takes the 502 and 504 that the middlewares after it pass on.
            ($settings['gateway_pages'] ?? []) !== [] ? self::GATEWAY_PAGES : null,
            filled($settings['rate_limit']) ? 'coolify-rate-limit' : null,
            self::hasHeaders($settings) ? 'coolify-security-headers' : null,
            filled($settings['max_body_mb']) ? 'coolify-buffering' : null,
            $settings['compress'] ? 'coolify-compress' : null,
        ]));
    }

    /**
     * dynamic/coolify-global.yaml: the middlewares for every request and the oldest TLS version, or null when the
     * settings need none (Coolify then removes the file).
     */
    /** HSTS or a response header of "Security headers": the headers middleware. */
    public static function hasHeaders(array $settings): bool
    {
        return $settings['hsts'] || ($settings['security_headers'] && $settings['headers'] !== []);
    }

    /** The dashboard is on and has a user (and, on a domain, its domain): it gets its router. */
    public static function dashboardWithUser(array $settings): bool
    {
        return $settings['dashboard'] && filled($settings['dashboard_auth'])
            && ($settings['dashboard_access'] !== 'domain' || filled($settings['dashboard_domain']));
    }

    public static function dynamic(array $settings): ?string
    {
        $settings = TraefikSettings::normalize($settings);
        $middlewares = [];
        if (filled($settings['rate_limit'])) {
            // For one visitor (source address): the average a second, with a burst (twice the average unless set).
            $middlewares['coolify-rate-limit'] = ['rateLimit' => ['average' => $settings['rate_limit'], 'burst' => $settings['rate_burst'] ?? $settings['rate_limit'] * 2]];
        }
        if (self::hasHeaders($settings)) {
            $headers = [];
            if ($settings['hsts']) {
                $headers = ['stsSeconds' => $settings['hsts_max_age'], 'stsIncludeSubdomains' => $settings['hsts_subdomains'], 'stsPreload' => $settings['hsts_preload']];
            }
            // An empty value: Traefik removes the header from the answer.
            if ($settings['security_headers'] && $settings['headers'] !== []) {
                $headers['customResponseHeaders'] = collect($settings['headers'])->mapWithKeys(fn ($header) => [$header['name'] => $header['value']])->all();
            }
            $middlewares['coolify-security-headers'] = ['headers' => $headers];
        }
        if (filled($settings['max_body_mb'])) {
            $middlewares['coolify-buffering'] = ['buffering' => ['maxRequestBodyBytes' => $settings['max_body_mb'] * 1024 * 1024, 'memRequestBodyBytes' => 2 * 1024 * 1024]];
        }
        if ($settings['compress']) {
            $middlewares['coolify-compress'] = ['compress' => new \stdClass];
        }
        $services = [];
        if ($settings['gateway_pages'] !== [] || $settings['gateway_defined']) {
            // Without a custom page it stays defined for a running proxy, on a status that never comes.
            $middlewares[self::GATEWAY_PAGES] = ['errors' => ['status' => $settings['gateway_pages'] ?: ['599'], 'service' => self::GATEWAY_PAGES, 'query' => '/{status}.html']];
            $services[self::GATEWAY_PAGES] = ['loadBalancer' => ['servers' => [['url' => 'http://'.Server::PROXY_ERROR_PAGE_CONTAINER.':80']]]];
        }
        $config = [];
        // The dashboard behind basic auth: on its entry point, or on its domain over HTTPS with the first resolver.
        $routers = [];
        if (self::dashboardWithUser($settings)) {
            $middlewares['coolify-dashboard-auth'] = ['basicAuth' => ['users' => [$settings['dashboard_auth']]]];
            $domain = $settings['dashboard_access'] === 'domain';
            $routers['coolify-dashboard'] = [
                'rule' => $domain ? 'Host(`'.$settings['dashboard_domain'].'`)' : 'PathPrefix(`/`)',
                'entryPoints' => [$domain ? 'https' : 'dashboard'],
                'service' => 'api@internal',
                'middlewares' => ['coolify-dashboard-auth'],
                ...($domain ? ['tls' => ['certResolver' => $settings['resolvers'][0]['name'] ?? 'letsencrypt']] : []),
            ];
        }
        if ($middlewares !== [] || $routers !== []) {
            $config['http'] = array_filter(['routers' => $routers, 'middlewares' => $middlewares, 'services' => $services]);
        }
        if ($settings['tls_min'] !== '1.2' || $settings['tls_max'] !== null) {
            $config['tls'] = ['options' => ['default' => array_filter([
                'minVersion' => TraefikSettings::TLS_VERSIONS[$settings['tls_min']],
                'maxVersion' => $settings['tls_max'] !== null ? TraefikSettings::TLS_VERSIONS[$settings['tls_max']] : null,
            ])]];
        }

        return $config === [] ? null : "# Written by Coolify from Proxy > Configuration. Do not edit: the next save replaces it.\n".Yaml::dump($config, 8, 2, Yaml::DUMP_OBJECT_AS_MAP);
    }

    /** The flags of the other settings (none with the defaults). */
    private static function optionFlags(array $settings): array
    {
        $flags = [];
        if (($names = self::middlewares($settings)) !== []) {
            $list = implode(',', array_map(fn ($name) => $name.'@file', $names));
            array_push($flags, '--entrypoints.http.http.middlewares='.$list, '--entrypoints.https.http.middlewares='.$list);
        }
        if ($settings['redirect_https']) {
            array_push($flags, '--entrypoints.http.http.redirections.entrypoint.to=https', '--entrypoints.http.http.redirections.entrypoint.scheme=https');
        }
        if ($settings['trusted_ips']) {
            $ips = implode(',', $settings['trusted_ips']);
            foreach (['http', 'https'] as $entryPoint) {
                $flags[] = "--entrypoints.{$entryPoint}.forwardedHeaders.trustedIPs={$ips}";
                if ($settings['proxy_protocol']) {
                    $flags[] = "--entrypoints.{$entryPoint}.proxyProtocol.trustedIPs={$ips}";
                }
            }
        }
        if (filled($settings['max_header_kb'])) {
            foreach (['http', 'https'] as $entryPoint) {
                $flags[] = "--entrypoints.{$entryPoint}.http.maxHeaderBytes=".($settings['max_header_kb'] * 1024);
            }
        }
        foreach (['read_timeout' => 'readTimeout', 'write_timeout' => 'writeTimeout', 'idle_timeout' => 'idleTimeout'] as $key => $name) {
            if (filled($settings[$key])) {
                foreach (['http', 'https'] as $entryPoint) {
                    $flags[] = "--entrypoints.{$entryPoint}.transport.respondingTimeouts.{$name}={$settings[$key]}";
                }
            }
        }
        if (filled($settings['log_level']) && $settings['log_level'] !== 'ERROR' && ! isDev()) {
            $flags[] = '--log.level='.$settings['log_level'];
        }
        if ($settings['access_log']) {
            $flags[] = '--accesslog=true';
            if ($settings['access_log_json']) {
                $flags[] = '--accesslog.format=json';
            }
        }
        if ($settings['runtime_metrics']) {
            array_push($flags, ...EnableTraefikMetrics::FLAGS);
        }

        return $flags;
    }
}
