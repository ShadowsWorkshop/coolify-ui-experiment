<?php

namespace App\Actions\Proxy;

use App\Models\Server;
use App\Support\TraefikSettings;
use Illuminate\Support\Facades\Cache;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * The Traefik settings the running proxy uses, read from its container (`docker inspect`: the image, the published
 * ports and the start options), for the Request flow of Proxy › Configuration. Kept for 20 seconds. What the start
 * options do not say comes from the saved settings: the rate limit value and the oldest TLS version are in the dynamic
 * file, which Traefik reloads at once, and the volumes and published ports of your own. Null: no container, or the
 * server does not answer.
 */
class GetTraefikRunningSettings
{
    use AsAction;

    /** Entry points of Traefik itself, not ports of your own. */
    private const OWN = ['http', 'https', 'traefik', 'metrics', 'dashboard'];

    public function handle(Server $server, array $saved): ?array
    {
        $container = Cache::remember("server:{$server->id}:traefik-running-container", 20, function () use ($server) {
            $format = '{{.Config.Image}}|{{json .HostConfig.PortBindings}}|{{json .Config.Cmd}}';
            try {
                $output = trim((string) instant_remote_process(['docker inspect coolify-proxy --format '.escapeshellarg($format)], $server, false));
            } catch (\Throwable) {
                return null;
            }
            $parts = explode('|', $output, 3);

            return count($parts) === 3 ? ['image' => $parts[0], 'bindings' => (array) json_decode($parts[1], true), 'command' => (array) json_decode($parts[2], true)] : null;
        });

        return $container === null ? null : self::parse($container['image'], $container['bindings'], $container['command'], $saved);
    }

    /** The settings from the image, the port bindings and the start options of the container; the rest from $saved. */
    public static function parse(string $image, array $bindings, array $command, array $saved): array
    {
        $saved = TraefikSettings::normalize($saved);
        $options = [];
        foreach ($command as $flag) {
            [$name, $value] = array_pad(explode('=', ltrim((string) $flag, '-'), 2), 2, 'true');
            $options[strtolower($name)] = $value;
        }
        $on = fn (string $name) => ($options[$name] ?? null) === 'true';
        $host = fn (string $port) => isset($bindings[$port][0]['HostPort']) ? (int) $bindings[$port][0]['HostPort'] : null;
        $middlewares = array_map(fn ($name) => explode('@', trim($name))[0], explode(',', (string) ($options['entrypoints.https.http.middlewares'] ?? '')));
        $trusted = array_values(array_filter(array_map('trim', explode(',', (string) ($options['entrypoints.http.forwardedheaders.trustedips'] ?? '')))));
        $cloudflare = TraefikSettings::normalize(['front' => 'cloudflare'])['trusted_ips'];
        $sorted = fn (array $list) => collect($list)->sort()->values()->all();

        // The dashboard with a user: on its own entry point (a port), or on a domain (only in the dynamic file, which
        // Traefik reads at once: the saved one).
        $dashboardPort = isset($options['entrypoints.dashboard.address']);
        $dashboardDomain = ! $dashboardPort && $saved['dashboard_access'] === 'domain';

        // Ports of your own: an entry point each.
        $entrypoints = [];
        foreach ($options as $name => $value) {
            if (preg_match('/^entrypoints\.([^.]+)\.address$/', $name, $m) && ! in_array($m[1], self::OWN, true) && preg_match('/:(\d+)(\/udp)?$/', $value, $port)) {
                $protocol = isset($port[2]) ? 'udp' : 'tcp';
                $entrypoints[] = ['name' => $m[1], 'port' => (int) $port[1], 'protocol' => $protocol, 'host_port' => $host($port[1].'/'.$protocol)];
            }
        }

        // The certificate resolvers, in the order of the start options.
        $resolvers = [];
        foreach ($options as $name => $value) {
            if (preg_match('/^certificatesresolvers\.([^.]+)\.acme\./', $name, $m) && ! isset($resolvers[$m[1]])) {
                $prefix = 'certificatesresolvers.'.$m[1].'.acme.';
                $own = collect($saved['resolvers'])->firstWhere('name', $m[1]) ?? TraefikSettings::resolver($m[1]);
                $caServer = $options[$prefix.'caserver'] ?? null;
                $ca = $caServer === null ? 'letsencrypt' : (array_search($caServer, TraefikSettings::CA_URLS, true) ?: 'custom');
                $resolvers[$m[1]] = [...$own, 'name' => $m[1], 'email' => $options[$prefix.'email'] ?? null, 'ca' => $ca, 'ca_url' => $ca === 'custom' ? $caServer : null,
                    'challenge' => $on($prefix.'tlschallenge') ? 'tls' : ($on($prefix.'dnschallenge') ? 'dns' : 'http'),
                    'dns_provider' => $options[$prefix.'dnschallenge.provider'] ?? null];
            }
        }

        // The plugins: their start options as they are.
        $plugins = array_values(array_filter($command, fn ($flag) => str_starts_with(strtolower(ltrim((string) $flag, '-')), 'experimental.plugins.')));

        return TraefikSettings::normalize([...$saved,
            'image' => $image,
            'http_port' => $host('80/tcp') ?? $saved['http_port'],
            'https_port' => $host('443/tcp') ?? $saved['https_port'],
            'http3' => array_key_exists('entrypoints.https.http3', $options),
            'redirect_https' => isset($options['entrypoints.http.http.redirections.entrypoint.to']),
            'front' => $trusted === [] ? 'none' : ($sorted($trusted) === $sorted($cloudflare) ? 'cloudflare' : 'custom'),
            'trusted_ips' => $trusted,
            'proxy_protocol' => isset($options['entrypoints.http.proxyprotocol.trustedips']),
            'entrypoints' => $entrypoints,
            'rate_limit' => in_array('coolify-rate-limit', $middlewares, true) ? ($saved['rate_limit'] ?? null) : null,
            'rate_burst' => in_array('coolify-rate-limit', $middlewares, true) ? $saved['rate_burst'] : null,
            // The headers and HSTS: one middleware; its values from the saved settings (Traefik reloads the file at once).
            'security_headers' => in_array('coolify-security-headers', $middlewares, true) && $saved['security_headers'],
            'hsts' => in_array('coolify-security-headers', $middlewares, true) && $saved['hsts'],
            'max_body_mb' => in_array('coolify-buffering', $middlewares, true) ? $saved['max_body_mb'] : null,
            'h2_streams' => (int) ($options['entrypoints.https.http2.maxconcurrentstreams'] ?? 250),
            'max_header_kb' => isset($options['entrypoints.https.http.maxheaderbytes']) ? intdiv((int) $options['entrypoints.https.http.maxheaderbytes'], 1024) : null,
            'compress' => in_array('coolify-compress', $middlewares, true),
            'read_timeout' => $options['entrypoints.https.transport.respondingtimeouts.readtimeout'] ?? null,
            'write_timeout' => $options['entrypoints.https.transport.respondingtimeouts.writetimeout'] ?? null,
            'idle_timeout' => $options['entrypoints.https.transport.respondingtimeouts.idletimeout'] ?? null,
            'resolvers' => $resolvers === [] ? $saved['resolvers'] : array_values($resolvers),
            'dashboard' => $on('api.dashboard'),
            'dashboard_port' => $host(TraefikSettings::DASHBOARD_PORT.'/tcp') ?? $host('8080/tcp') ?? $saved['dashboard_port'],
            'dashboard_access' => $dashboardDomain ? 'domain' : 'port',
            'dashboard_auth' => $dashboardPort || $dashboardDomain ? $saved['dashboard_auth'] : null,
            'log_level' => strtoupper((string) ($options['log.level'] ?? 'ERROR')),
            'access_log' => $on('accesslog'),
            'runtime_metrics' => $on('metrics.prometheus'),
            'flags' => $plugins,
        ]);
    }
}
