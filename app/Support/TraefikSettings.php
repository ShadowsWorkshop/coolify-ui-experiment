<?php

namespace App\Support;

use App\Models\Server;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\Rule;
use Symfony\Component\Yaml\Yaml;

/**
 * The Traefik settings of a server (Proxy › Configuration): stored in the proxy JSON of the server (`traefik`), merged
 * with the defaults. Coolify builds the static configuration (docker-compose.yml) from them (App\Support\TraefikCompose)
 * while the mode is `managed`; in `manual` mode the user edits docker-compose.yml and the settings are read-only.
 * Secrets (the env vars of a DNS provider) are kept apart, encrypted, and never shown again (`traefik_env`).
 */
final class TraefikSettings
{
    public const CAS = [
        'letsencrypt' => "Let's Encrypt",
        'letsencrypt-staging' => "Let's Encrypt staging (test certificates)",
        'custom' => 'Other ACME server',
    ];

    public const CA_URLS = ['letsencrypt-staging' => 'https://acme-staging-v02.api.letsencrypt.org/directory'];

    public const CHALLENGES = ['http' => 'HTTP-01', 'tls' => 'TLS-ALPN-01', 'dns' => 'DNS-01'];

    public const KEY_TYPES = ['EC256', 'EC384', 'RSA2048', 'RSA4096', 'RSA8192'];

    /** The port of the dashboard entry point inside the container (8080 is Traefik's own, 8082 the metrics). */
    public const DASHBOARD_PORT = 8090;

    public const LOG_LEVELS = ['DEBUG', 'INFO', 'WARN', 'ERROR', 'FATAL', 'PANIC'];

    /** What stands in front of the server: its addresses are the trusted proxies. */
    public const FRONTS = ['none' => 'Nothing', 'cloudflare' => 'Cloudflare', 'custom' => 'My own proxy'];

    /** https://www.cloudflare.com/ips/ */
    public const CLOUDFLARE_IPS = [
        '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20',
        '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
        '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
    ];

    /** TLS versions: value => the name of Traefik's option. */
    public const TLS_VERSIONS = ['1.0' => 'VersionTLS10', '1.1' => 'VersionTLS11', '1.2' => 'VersionTLS12', '1.3' => 'VersionTLS13'];

    /** The headers that "Security headers" starts with: name => value. */
    public const DEFAULT_HEADERS = ['X-Content-Type-Options' => 'nosniff', 'Referrer-Policy' => 'strict-origin-when-cross-origin', 'X-Frame-Options' => 'SAMEORIGIN'];

    public static function defaults(): array
    {
        return [
            'mode' => 'managed',
            'image' => 'traefik:v3.7',
            // Entry points: the host ports (inside the container they stay 80 and 443).
            'http_port' => 80,
            'https_port' => 443,
            'http3' => true,
            'redirect_https' => false,
            'front' => 'none',
            'trusted_ips' => [],
            // More ports of your own: [['name' => 'postgres', 'port' => 5432, 'protocol' => 'tcp', 'host_port' => null]]
            // (port: in the container; host_port: of the server, null = the same).
            // HTTP/2 streams for one connection (Traefik's default), the largest request headers (KB, null: Traefik's 1 MB).
            'h2_streams' => 250,
            'max_header_kb' => null,
            // The largest request body (MB) with the buffering middleware; null: no limit.
            'max_body_mb' => null,
            'entrypoints' => [],
            // For every request (middlewares on the entry points, in dynamic/coolify-global.yaml).
            'compress' => false,
            // Response headers for every answer ("Security headers"): [['name' => …, 'value' => …]]; an empty value removes it.
            'security_headers' => false,
            'headers' => [],
            // HSTS (Strict-Transport-Security).
            'hsts' => false,
            'hsts_max_age' => 31536000,
            'hsts_subdomains' => true,
            'hsts_preload' => false,
            // For one visitor: the average a second and the burst (null: twice the average).
            'rate_limit' => null,
            'rate_burst' => null,
            'tls_min' => '1.2',
            'tls_max' => null,
            'proxy_protocol' => false,
            'read_timeout' => null,
            'write_timeout' => null,
            'idle_timeout' => null,
            // Certificates: the ACME resolvers.
            'resolvers' => [self::resolver('letsencrypt')],
            // Logs, metrics, dashboard.
            'dashboard' => true,
            'dashboard_port' => 8080,
            // How the dashboard is reached once it has a user: on a port of the server, or on a domain over HTTPS.
            'dashboard_access' => 'port',
            'dashboard_domain' => null,
            // Basic auth: "user:bcrypt hash". Without it the dashboard has no router (as before the settings).
            'dashboard_auth' => null,
            'log_level' => 'ERROR',
            'access_log' => false,
            'access_log_json' => true,
            'runtime_metrics' => false,
            // Advanced: added as they are.
            'flags' => [],
            'volumes' => [],
            'ports' => [],
            // Not set here: from the custom 502 and 504 pages of the server (Proxy › Config Files). `gateway_defined`: they
            // were on once, so the middleware stays defined for a proxy that still runs with the entry point flag.
            'gateway_pages' => [],
            'gateway_defined' => false,
        ];
    }

    public static function resolver(string $name = 'letsencrypt'): array
    {
        return [
            'name' => $name,
            'email' => null,
            'ca' => 'letsencrypt',
            'ca_url' => null,
            'challenge' => 'http',
            'dns_provider' => null,
            'dns_delay' => null,
            'dns_resolvers' => [],
            'key_type' => 'RSA4096',
        ];
    }

    /** True when the server has saved settings (else it uses the defaults). */
    public static function stored(Server $server): bool
    {
        return is_array($server->proxy->get('traefik'));
    }

    /**
     * managed or manual. A server without saved settings: managed when its saved docker-compose.yml is the file that
     * Coolify builds from the defaults (so Coolify never takes over a file that someone changed by hand), else manual.
     */
    public static function mode(Server $server): string
    {
        $saved = $server->proxy->get('traefik');
        if (is_array($saved) && in_array($saved['mode'] ?? null, ['managed', 'manual'], true)) {
            return $saved['mode'];
        }
        $configuration = (string) $server->proxy->get('last_saved_proxy_configuration');
        if (trim($configuration) === '') {
            return 'managed';
        }
        try {
            $built = buildDefaultProxyConfiguration($server);

            return $built !== null && Yaml::parse($built) == Yaml::parse($configuration) ? 'managed' : 'manual';
        } catch (\Throwable) {
            return 'manual';
        }
    }

    public static function for(Server $server): array
    {
        $saved = $server->proxy->get('traefik');

        return self::normalize([
            ...(is_array($saved) ? $saved : []),
            'gateway_pages' => $server->proxyCustomGatewayPages(),
            'gateway_defined' => (bool) $server->proxy->get('gateway_errors_defined'),
        ]);
    }

    /** The defaults with the given values over them; every resolver complete. */
    public static function normalize(array $settings): array
    {
        // Saved before HSTS and the header list existed: "Security headers" was HSTS, nosniff and the referrer policy.
        if (($settings['security_headers'] ?? false) && ! array_key_exists('hsts', $settings)) {
            $settings['hsts'] = true;
        }
        if (($settings['security_headers'] ?? false) && ! array_key_exists('headers', $settings)) {
            $settings['headers'] = [['name' => 'X-Content-Type-Options', 'value' => 'nosniff'], ['name' => 'Referrer-Policy', 'value' => 'strict-origin-when-cross-origin']];
        }
        $merged = array_replace(self::defaults(), array_intersect_key($settings, self::defaults()));
        $merged['resolvers'] = array_values(array_map(fn ($resolver) => array_replace(self::resolver(), array_intersect_key((array) $resolver, self::resolver())), (array) $merged['resolvers']));
        foreach (['http_port', 'https_port', 'dashboard_port'] as $key) {
            $merged[$key] = $merged[$key] === null || $merged[$key] === '' ? null : (int) $merged[$key];
        }
        $merged['front'] = array_key_exists((string) $merged['front'], self::FRONTS) ? $merged['front'] : 'none';
        $merged['tls_min'] = array_key_exists((string) $merged['tls_min'], self::TLS_VERSIONS) ? (string) $merged['tls_min'] : '1.2';
        $merged['tls_max'] = in_array((string) $merged['tls_max'], ['1.2', '1.3'], true) ? (string) $merged['tls_max'] : null;
        foreach (['rate_limit', 'rate_burst', 'max_header_kb', 'max_body_mb', 'hsts_max_age', 'h2_streams'] as $key) {
            $merged[$key] = filled($merged[$key]) ? (int) $merged[$key] : null;
        }
        $merged['h2_streams'] ??= 250;
        $merged['hsts_max_age'] ??= 31536000;
        $merged['headers'] = array_values(array_filter(array_map(fn ($header) => ['name' => trim((string) ($header['name'] ?? '')), 'value' => trim((string) ($header['value'] ?? ''))],
            (array) $merged['headers']), fn ($header) => $header['name'] !== ''));
        $merged['entrypoints'] = array_values(array_map(fn ($entry) => [
            'name' => strtolower(trim((string) ($entry['name'] ?? ''))), 'port' => (int) ($entry['port'] ?? 0),
            'protocol' => ($entry['protocol'] ?? 'tcp') === 'udp' ? 'udp' : 'tcp',
            'host_port' => filled($entry['host_port'] ?? null) && (int) $entry['host_port'] !== (int) ($entry['port'] ?? 0) ? (int) $entry['host_port'] : null,
        ], (array) $merged['entrypoints']));
        // A choice always has a value: Traefik's own defaults when nothing is set (they add no flag).
        $merged['log_level'] = filled($merged['log_level']) ? strtoupper((string) $merged['log_level']) : 'ERROR';
        foreach ($merged['resolvers'] as $index => $resolver) {
            $merged['resolvers'][$index]['key_type'] = filled($resolver['key_type']) ? $resolver['key_type'] : 'RSA4096';
        }
        $merged['gateway_pages'] = array_values(array_intersect(['502', '504'], array_map('strval', (array) $merged['gateway_pages'])));
        $merged['gateway_defined'] = (bool) $merged['gateway_defined'];
        foreach (['trusted_ips', 'flags', 'volumes', 'ports'] as $key) {
            $merged[$key] = array_values(array_filter(array_map('trim', (array) $merged[$key]), fn ($value) => $value !== ''));
        }
        // The trusted proxies follow what stands in front.
        if ($merged['front'] === 'cloudflare') {
            $merged['trusted_ips'] = self::CLOUDFLARE_IPS;
        } elseif ($merged['front'] === 'none') {
            $merged['trusted_ips'] = [];
        }

        return $merged;
    }

    public static function save(Server $server, array $settings): void
    {
        $server->proxy->traefik = self::normalize($settings);
        $server->save();
    }

    /** The env vars of the proxy (DNS provider credentials): KEY => value. */
    public static function env(Server $server): array
    {
        $stored = $server->proxy->get('traefik_env');
        if (! is_string($stored) || $stored === '') {
            return [];
        }
        try {
            $env = json_decode(Crypt::decryptString($stored), true);
        } catch (\Throwable) {
            return [];
        }

        return is_array($env) ? $env : [];
    }

    public static function setEnv(Server $server, array $env): void
    {
        $env = array_filter($env, fn ($value, $key) => preg_match('/^[A-Z_][A-Z0-9_]*$/', (string) $key) && $value !== null && $value !== '', ARRAY_FILTER_USE_BOTH);
        $server->proxy->traefik_env = $env === [] ? null : Crypt::encryptString(json_encode($env));
        $server->save();
    }

    /** Validation of the form (Livewire: prefix the keys with the property name). */
    public static function rules(): array
    {
        $name = 'regex:/^[a-z0-9][a-z0-9_-]{0,31}$/';

        return [
            'mode' => ['required', Rule::in(['managed', 'manual'])],
            'image' => ['required', 'regex:/^[a-z0-9][a-z0-9._\/-]*:[A-Za-z0-9._-]+$/'],
            'http_port' => ['required', 'integer', 'between:1,65535'],
            'https_port' => ['required', 'integer', 'between:1,65535', 'different:http_port'],
            'http3' => ['boolean'],
            'redirect_https' => ['boolean'],
            'front' => ['required', Rule::in(array_keys(self::FRONTS))],
            'entrypoints' => ['array', 'max:20'],
            'entrypoints.*.name' => ['required', 'regex:/^[a-z][a-z0-9-]{0,30}$/', 'distinct', Rule::notIn(['http', 'https', 'traefik', 'metrics', 'dashboard'])],
            'entrypoints.*.port' => ['required', 'integer', 'between:1,65535', Rule::notIn([8080, 8082, self::DASHBOARD_PORT])],
            'entrypoints.*.protocol' => ['required', Rule::in(['tcp', 'udp'])],
            'compress' => ['boolean'],
            'security_headers' => ['boolean'],
            'headers' => ['array', 'max:30'],
            'headers.*.name' => ['required', 'regex:/^[A-Za-z0-9-]{1,80}$/', 'distinct:ignore_case'],
            'headers.*.value' => ['nullable', 'string', 'max:2000', 'not_regex:/[\r\n]/'],
            'hsts' => ['boolean'],
            'hsts_max_age' => ['required', 'integer', 'between:0,63072000'],
            'hsts_subdomains' => ['boolean'],
            'hsts_preload' => ['boolean'],
            'rate_limit' => ['nullable', 'integer', 'between:1,100000'],
            'rate_burst' => ['nullable', 'integer', 'between:1,1000000'],
            'tls_min' => ['required', Rule::in(array_keys(self::TLS_VERSIONS))],
            'tls_max' => ['nullable', Rule::in(['1.2', '1.3'])],
            'h2_streams' => ['required', 'integer', 'between:1,10000'],
            'max_header_kb' => ['nullable', 'integer', 'between:1,65536'],
            'max_body_mb' => ['nullable', 'integer', 'between:1,102400'],
            'entrypoints.*.host_port' => ['nullable', 'integer', 'between:1,65535'],
            'trusted_ips' => ['array'],
            'trusted_ips.*' => ['regex:/^[0-9a-fA-F:.]+(\/\d{1,3})?$/'],
            'proxy_protocol' => ['boolean'],
            'read_timeout' => ['nullable', 'regex:/^\d+(ms|s|m|h)$/'],
            'write_timeout' => ['nullable', 'regex:/^\d+(ms|s|m|h)$/'],
            'idle_timeout' => ['nullable', 'regex:/^\d+(ms|s|m|h)$/'],
            'resolvers' => ['array', 'min:1'],
            'resolvers.*.name' => ['required', $name, 'distinct'],
            'resolvers.*.email' => ['nullable', 'email'],
            'resolvers.*.ca' => ['required', Rule::in(array_keys(self::CAS))],
            'resolvers.*.ca_url' => ['nullable', 'required_if:resolvers.*.ca,custom', 'url:https'],
            'resolvers.*.challenge' => ['required', Rule::in(array_keys(self::CHALLENGES))],
            'resolvers.*.dns_provider' => ['nullable', 'required_if:resolvers.*.challenge,dns', Rule::in(array_keys(TraefikDnsProviders::ALL))],
            'resolvers.*.dns_delay' => ['nullable', 'integer', 'between:0,600'],
            'resolvers.*.dns_resolvers' => ['array'],
            'resolvers.*.dns_resolvers.*' => ['regex:/^[0-9a-zA-Z.:\[\]-]+:\d{1,5}$/'],
            'resolvers.*.key_type' => ['nullable', Rule::in(self::KEY_TYPES)],
            'dashboard' => ['boolean'],
            'dashboard_port' => ['nullable', 'integer', 'between:1,65535'],
            'dashboard_access' => ['required', Rule::in(['port', 'domain'])],
            'dashboard_domain' => ['nullable', 'regex:/^(?=.{1,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/i'],
            'dashboard_auth' => ['nullable', 'regex:/^[^:\s]+:\$2[aby]\$\d{2}\$[.\/A-Za-z0-9]{53}$/'],
            'log_level' => ['nullable', Rule::in(self::LOG_LEVELS)],
            'access_log' => ['boolean'],
            'access_log_json' => ['boolean'],
            'runtime_metrics' => ['boolean'],
            'flags' => ['array'],
            'flags.*' => ['regex:/^--[A-Za-z0-9][A-Za-z0-9._\[\]-]*(=[^\s]*)?$/'],
            'volumes' => ['array'],
            'volumes.*' => ['regex:/^[^\s:]+:[^\s:]+(:(ro|rw))?$/'],
            'ports' => ['array'],
            'ports.*' => ['regex:/^(\d{1,5}:)?\d{1,5}(\/(tcp|udp))?$/'],
        ];
    }
}
