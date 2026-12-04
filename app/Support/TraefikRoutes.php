<?php

namespace App\Support;

use App\Models\Server;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Yaml\Yaml;

/**
 * The custom routes of a server (Proxy › Routing): a hostname that Traefik sends to addresses outside Coolify (another
 * server, a device, a container that Coolify does not manage), or redirects to another URL, with the options that
 * Traefik has for a route (path rules, health check, timeouts, upload limit, access, headers). Stored in the proxy JSON
 * of the server (`traefik_routes`); Coolify builds one dynamic file from them (dynamic/coolify-routes.yaml,
 * App\Actions\Proxy\ApplyTraefikRoutes). Traefik reads a dynamic file at once: no restart.
 */
final class TraefikRoutes
{
    public const FILE = 'coolify-routes.yaml';

    public const TYPES = ['forward', 'redirect', 'tcp', 'udp'];

    /** A TCP route: plain TCP, TLS that Traefik ends (with a certificate), or TLS passed through to the address. */
    public const TLS_MODES = ['none' => 'Plain TCP', 'terminate' => 'TLS by Traefik', 'passthrough' => 'TLS passed through'];

    /** How Traefik picks an address when a route has more than one (HTTP). */
    public const STRATEGIES = ['wrr' => 'Round robin', 'p2c' => 'Least busy', 'hrw' => 'Same visitor, same address', 'leasttime' => 'Fastest'];

    /** Ports that a TCP or UDP route cannot use: the dashboard and the metrics of Traefik. */
    public const RESERVED_PORTS = [8080, 8082];

    public const PROTOCOLS = ['https' => 'HTTPS', 'both' => 'HTTPS and HTTP', 'http' => 'HTTP only'];

    /** The routers, services and middlewares of a route start with custom-<id>. */
    public const PREFIX = 'custom-';

    public const MAX_PATHS = 20;

    public const CORS_METHODS = ['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'];

    /** The breaker opens while more than 30 % of the requests fail (no connection, or a 5xx answer). */
    public const BREAKER = 'NetworkErrorRatio() > 0.30 || ResponseCodeRatio(500, 600, 0, 600) > 0.30';

    private const HOST = '/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$/';

    private const URL = '/^(https?|h2c):\/\/[A-Za-z0-9._-]+(:\d{1,5})?(\/[A-Za-z0-9._~\/-]*)?$/';

    private const PATH = '/^\/[A-Za-z0-9._~\/-]*$/';

    private const NUMBERS = ['connect_timeout', 'response_timeout', 'health_interval', 'health_timeout', 'health_status', 'max_body_mb', 'retry', 'rate_limit', 'max_inflight', 'priority', 'port', 'sticky_max_age', 'passive_failures', 'passive_window'];

    public static function blank(): array
    {
        return [
            'id' => null, 'enabled' => true, 'type' => 'forward',
            // TCP and UDP: the port that Traefik listens on (its entry point), and TLS of a TCP route.
            'port' => 0, 'entry_point' => '', 'tls' => 'none',
            // Where: the hostname, the protocol (https: with a certificate, http goes to https; both; http only), a path prefix.
            'host' => '', 'protocol' => 'https', 'path' => '', 'strip_path' => false,
            // More hostnames for the same route; www.<host> redirected to the host.
            'aliases' => [], 'www_redirect' => false,
            // '': the resolver of the server (Routing behavior). none: no resolver (your own certificate). Else: a resolver name.
            // tls_domain: one certificate for the domain and *.domain (needs a DNS challenge). tls_options: a TLS options name such as modern@file.
            'resolver' => '', 'tls_domain' => '', 'tls_options' => '',
            // Forward: the addresses, and how Traefik talks to them.
            'targets' => [], 'insecure' => false, 'pass_host' => true, 'sticky' => false,
            'connect_timeout' => 30, 'response_timeout' => 0,
            // server_name: the name in the certificate of an https address. http2: HTTP/2 to the address. flush: send each part of an answer at once (live streams).
            'server_name' => '', 'http2' => true, 'flush' => false,
            // health_status: the status that counts as healthy (0: any 2xx or 3xx). fallback: the address that gets the requests while every address is down.
            'health_path' => '', 'health_interval' => 30, 'health_timeout' => 5, 'health_status' => 0, 'fallback' => '',
            // More path prefixes of the hostname, each to its own address: [['path' => '/app', 'target' => 'http://x:6001', 'strip' => false]].
            'paths' => [],
            // More than one address: the weight of each (same order as targets), the algorithm, how long a sticky cookie lasts
            // (0: until the browser closes), and the passive health check (take an address out after N failed requests in W s).
            'weights' => [], 'strategy' => 'wrr', 'sticky_max_age' => 0, 'passive_failures' => 0, 'passive_window' => 10,
            // Redirect.
            'to' => '', 'permanent' => true,
            // Requests.
            'max_body_mb' => 0, 'buffer' => false, 'compress' => false, 'retry' => 0, 'rate_limit' => 0,
            // max_inflight: requests at the same time (0: no limit). circuit_breaker: stop sending requests while many fail. add_prefix: a path put before each request path.
            'max_inflight' => 0, 'circuit_breaker' => false, 'add_prefix' => '',
            // Access: only these addresses; users of basic auth [['name' => 'x', 'hash' => '$2y$…']]; forward auth: ask auth_url
            // for each request (Authentik, Authelia…). Behind Cloudflare or a load balancer (Proxy › Configuration) the visitor
            // address comes from X-Forwarded-For (build(): $trusted).
            'allow_ips' => [], 'users' => [], 'auth_url' => '', 'auth_trust' => false, 'auth_headers' => [],
            // Headers: a security set, CORS, your own [['name' => 'X-Frame-Options', 'value' => 'DENY']].
            'security_headers' => false, 'cors_origins' => [], 'cors_methods' => [], 'cors_credentials' => false,
            'request_headers' => [], 'response_headers' => [],
            // Other middlewares by name, the router priority (0: Traefik decides), one more condition of the rule, other entry points than http and https.
            'middlewares' => [], 'priority' => 0, 'rule_extra' => '', 'entry_points' => [],
        ];
    }

    /** @return list<array<string, mixed>> */
    public static function for(Server $server): array
    {
        $routes = $server->proxy->get('traefik_routes');

        return array_values(array_map(fn ($route) => array_replace(self::blank(), array_intersect_key((array) $route, self::blank())), is_array($routes) ? $routes : []));
    }

    public static function find(Server $server, ?string $id): ?array
    {
        return $id === null ? null : collect(self::for($server))->firstWhere('id', $id);
    }

    public static function save(Server $server, array $routes): void
    {
        $server->proxy->traefik_routes = array_values($routes);
        $server->save();
    }

    public static function path(?string $path): string
    {
        $path = '/'.trim((string) $path, '/');

        return $path === '/' ? '/' : $path;
    }

    /** The key of a row of the Routes table (App\Support\ProxyOverview::rows): the host, and the path when there is one. */
    public static function key(string $host, ?string $path = null): string
    {
        $path = self::path($path);

        return strtolower(trim($host)).($path === '/' ? '' : $path);
    }

    /** The hostnames of a route: its own and the others that it answers to. */
    public static function hosts(array $route): array
    {
        return array_values(array_unique(array_filter(array_map(fn ($host) => strtolower(trim((string) $host)), [$route['host'] ?? '', ...(array) ($route['aliases'] ?? [])]))));
    }

    public static function isStream(array $route): bool
    {
        return in_array($route['type'] ?? null, ['tcp', 'udp'], true);
    }

    /** Every row key of a route: each hostname with its path and with each path rule, and www.<host> when it redirects. A TCP route: tcp:<port>:<host or *>; UDP: udp:<port>. */
    public static function keys(array $route): array
    {
        if (self::isStream($route)) {
            return [$route['type'].':'.(int) $route['port'].($route['type'] === 'tcp' ? ':'.(strtolower(trim((string) $route['host'])) ?: '*') : '')];
        }
        $keys = [];
        foreach (self::hosts($route) as $host) {
            $keys[] = self::key($host, $route['path'] ?? '');
            foreach ((array) ($route['paths'] ?? []) as $rule) {
                $keys[] = self::key($host, $rule['path'] ?? '');
            }
        }
        if ($route['www_redirect'] ?? false) {
            $keys[] = self::key('www.'.$route['host']);
        }

        return array_values(array_unique($keys));
    }

    /** The id of the custom route that a router of Traefik belongs to (custom-<id>, …-http, …-p1), or null. */
    public static function idOf(string $router): ?string
    {
        return preg_match('/^'.self::PREFIX.'([a-z0-9]{6,12})(?:-p\d+|-www)?(?:-http)?(?:@file)?$/', $router, $match) ? $match[1] : null;
    }

    public static function address(array $route): string
    {
        if (self::isStream($route)) {
            return $route['type'].'://'.($route['host'] ?: 'this-server').':'.(int) $route['port'];
        }

        return ($route['protocol'] === 'http' ? 'http://' : 'https://').$route['host'].(self::path($route['path']) === '/' ? '' : self::path($route['path']));
    }

    /**
     * A route from the form, checked. $taken: the row keys (host + path) that other routes of the proxy use.
     *
     * @throws ValidationException
     */
    /** The weights of the addresses, in their order: 1 when not given, whole numbers from 0. Doubles and empty addresses go. */
    private static function weighted(array $targets, array $weights, callable $clean): array
    {
        $pairs = [];
        foreach (array_values($targets) as $index => $target) {
            $target = $clean($target);
            if ($target !== '' && ! array_key_exists($target, $pairs)) {
                $weight = $weights[$index] ?? 1;
                $pairs[$target] = is_numeric($weight) ? (int) $weight : 1;
            }
        }

        return [array_keys($pairs), array_values($pairs)];
    }

    public static function validate(array $input, array $taken = []): array
    {
        $route = array_replace(self::blank(), array_intersect_key($input, self::blank()));
        [$route['targets'], $route['weights']] = self::weighted((array) $route['targets'], array_values((array) $route['weights']), fn ($target) => rtrim(trim((string) $target), '/'));
        if (self::isStream($route)) {
            return self::validateStream($route, $taken);
        }
        $trimUrl = fn ($url) => rtrim(trim((string) $url), '/');
        $list = fn ($values) => array_values(array_unique(array_filter(array_map(fn ($value) => trim((string) $value), (array) $values), fn ($value) => $value !== '')));
        $route['host'] = strtolower(trim((string) $route['host']));
        $route['path'] = self::path($route['path']) === '/' ? '' : self::path($route['path']);
        $route['to'] = trim((string) $route['to']);
        $route['resolver'] = trim((string) $route['resolver']);
        $route['health_path'] = trim((string) $route['health_path']);
        foreach (['tls_domain', 'server_name'] as $key) {
            $route[$key] = strtolower(trim((string) $route[$key]));
        }
        foreach (['tls_options', 'auth_url', 'rule_extra'] as $key) {
            $route[$key] = trim((string) $route[$key]);
        }
        $route['fallback'] = $trimUrl($route['fallback']);
        $route['add_prefix'] = self::path($route['add_prefix']) === '/' ? '' : self::path($route['add_prefix']);
        $route['aliases'] = array_values(array_diff(array_map('strtolower', $list($route['aliases'])), [$route['host']]));
        $route['auth_headers'] = $list($route['auth_headers']);
        $route['cors_origins'] = $list($route['cors_origins']);
        $route['cors_methods'] = array_map('strtoupper', $list($route['cors_methods']));
        $route['entry_points'] = $list($route['entry_points']);
        foreach (['enabled', 'strip_path', 'insecure', 'pass_host', 'sticky', 'permanent', 'buffer', 'compress', 'www_redirect', 'http2', 'flush', 'circuit_breaker', 'auth_trust', 'security_headers', 'cors_credentials'] as $key) {
            $route[$key] = filter_var($route[$key], FILTER_VALIDATE_BOOLEAN);
        }
        foreach (self::NUMBERS as $key) {
            $route[$key] = blank($route[$key]) ? 0 : $route[$key];
        }
        $route['allow_ips'] = $list($route['allow_ips']);
        $route['middlewares'] = $list($route['middlewares']);
        $route['paths'] = array_values(array_map(fn ($rule) => ['path' => self::path($rule['path'] ?? ''), 'target' => $trimUrl($rule['target'] ?? ''), 'strip' => filter_var($rule['strip'] ?? false, FILTER_VALIDATE_BOOLEAN)],
            array_filter((array) $route['paths'], fn ($rule) => filled($rule['path'] ?? null) || filled($rule['target'] ?? null))));
        foreach (['request_headers', 'response_headers'] as $key) {
            $route[$key] = array_values(array_map(fn ($header) => ['name' => trim((string) ($header['name'] ?? '')), 'value' => trim((string) ($header['value'] ?? ''))],
                array_filter((array) $route[$key], fn ($header) => filled($header['name'] ?? null) || filled($header['value'] ?? null))));
        }
        $route['users'] = array_values(array_map(fn ($user) => ['name' => trim((string) ($user['name'] ?? '')), 'hash' => (string) ($user['hash'] ?? '')], array_filter((array) $route['users'], fn ($user) => filled($user['name'] ?? null))));
        $forward = $route['type'] !== 'redirect';

        Validator::make($route, [
            'type' => ['required', Rule::in(['forward', 'redirect'])],
            'weights.*' => ['integer', 'between:0,1000'],
            'strategy' => ['required', Rule::in(array_keys(self::STRATEGIES))],
            'sticky_max_age' => ['integer', 'between:0,31536000'],
            'passive_failures' => ['integer', 'between:0,100'],
            'passive_window' => ['integer', 'between:1,3600'],
            // It goes in a Host(`…`) rule: a plain hostname, no port.
            'host' => ['required', 'max:253', 'regex:'.self::HOST],
            'aliases' => ['array', 'max:20'],
            'aliases.*' => ['max:253', 'regex:'.self::HOST],
            'tls_domain' => ['nullable', 'max:253', 'regex:'.self::HOST],
            'tls_options' => ['nullable', 'max:100', 'regex:/^[A-Za-z0-9_.-]+(@[a-z]+)?$/'],
            'server_name' => ['nullable', 'max:253', 'regex:/^[a-z0-9]([a-z0-9.-]*[a-z0-9])?$/'],
            'fallback' => ['nullable', 'regex:'.self::URL],
            'health_status' => ['integer', Rule::when(fn ($input) => (int) $input->health_status !== 0, ['between:100,599'])],
            'max_inflight' => ['integer', 'between:0,1000000'],
            'add_prefix' => ['nullable', 'max:200', 'regex:'.self::PATH],
            'auth_url' => ['nullable', 'max:2000', 'regex:/^https?:\/\/[^\s`]+$/'],
            'auth_headers.*' => ['regex:/^[A-Za-z0-9-]+$/', 'max:100'],
            'cors_origins.*' => ['max:300', 'regex:/^(\*|https?:\/\/[A-Za-z0-9.*_-]+(:\d{1,5})?)$/'],
            'cors_methods.*' => [Rule::in(self::CORS_METHODS)],
            'rule_extra' => ['nullable', 'max:500', 'not_regex:/[\r\n]/'],
            'entry_points.*' => ['regex:/^[a-z][a-z0-9-]{0,30}$/'],
            'protocol' => ['required', Rule::in(array_keys(self::PROTOCOLS))],
            'path' => ['nullable', 'max:200', 'regex:'.self::PATH],
            'resolver' => ['nullable', 'max:64', 'regex:/^[A-Za-z0-9_-]+$/'],
            'targets' => [$forward ? 'required' : 'nullable', 'array', 'max:20'],
            'targets.*' => ['regex:'.self::URL],
            'connect_timeout' => ['integer', 'between:1,300'],
            'response_timeout' => ['integer', 'between:0,86400'],
            'health_path' => ['nullable', 'max:200', 'regex:'.self::PATH],
            'health_interval' => ['integer', 'between:1,3600'],
            'health_timeout' => ['integer', 'between:1,300'],
            'paths' => ['array', 'max:'.self::MAX_PATHS],
            'paths.*.path' => ['required', 'max:200', 'regex:'.self::PATH, 'not_in:/', 'distinct'],
            'paths.*.target' => ['required', 'regex:'.self::URL],
            'to' => [$forward ? 'nullable' : 'required', 'max:2000', 'regex:/^https?:\/\/[A-Za-z0-9._-]+(:\d{1,5})?(\/[^\s`${}]*)?$/'],
            'max_body_mb' => ['integer', 'between:0,102400'],
            'retry' => ['integer', 'between:0,10'],
            'rate_limit' => ['integer', 'between:0,100000'],
            'priority' => ['integer', 'between:0,100000'],
            'allow_ips.*' => ['regex:/^[0-9a-fA-F:.]+(\/\d{1,3})?$/'],
            'users.*.name' => ['required', 'regex:/^[A-Za-z0-9._@-]+$/', 'max:64', 'distinct'],
            'users.*.hash' => ['required', 'regex:/^\$2[aby]\$\d{2}\$[.\/A-Za-z0-9]{53}$/'],
            'request_headers.*.name' => ['required', 'regex:/^[A-Za-z0-9-]+$/', 'max:100'],
            'request_headers.*.value' => ['nullable', 'max:1000', 'not_regex:/[\r\n]/'],
            'response_headers.*.name' => ['required', 'regex:/^[A-Za-z0-9-]+$/', 'max:100'],
            'response_headers.*.value' => ['nullable', 'max:1000', 'not_regex:/[\r\n]/'],
            'middlewares.*' => ['regex:/^[A-Za-z0-9_.-]+(@[a-z]+)?$/', 'max:100'],
        ], [
            'host.required' => 'Type the hostname, for example nas.example.com.',
            'host.regex' => 'A hostname looks like nas.example.com: no https://, no port, no path.',
            'weights.*.between' => 'A weight is a whole number from 0 to 1000.',
            'aliases.*.regex' => 'Each other hostname looks like www.example.com: no https://, no port, no path.',
            'tls_domain.regex' => 'The domain of a wildcard certificate looks like example.com.',
            'tls_options.regex' => 'A TLS options name looks like modern@file.',
            'server_name.regex' => 'The name in the certificate looks like nas.lan.',
            'fallback.regex' => 'The fallback address looks like http://192.168.1.21:5000.',
            'health_status.between' => 'The healthy status is a number from 100 to 599, or 0 for any 2xx or 3xx.',
            'add_prefix.regex' => 'The prefix starts with / and has letters, digits and . _ ~ - only, for example /app.',
            'auth_url.regex' => 'The address of the login service looks like http://authelia:9091/api/authz/forward-auth.',
            'auth_headers.*.regex' => 'A header name has letters, digits and - only, for example Remote-User.',
            'cors_origins.*.regex' => 'An origin looks like https://app.example.com, or * for every site.',
            'cors_methods.*.in' => 'A method is one of GET, HEAD, POST, PUT, PATCH, DELETE, OPTIONS.',
            'rule_extra.not_regex' => 'The extra condition is one line.',
            'entry_points.*.regex' => 'An entry point name has lowercase letters, digits and - only, for example postgres.',
            'path.regex' => 'A path starts with / and has letters, digits and . _ ~ - only, for example /files.',
            'resolver.regex' => 'A resolver name has letters, digits, - and _ only.',
            'targets.required' => 'Add the address that gets the requests, for example http://192.168.1.20:5000.',
            'targets.*.regex' => 'An address looks like http://192.168.1.20:5000 or https://nas.lan.',
            'health_path.regex' => 'The path of the health check starts with /, for example /health.',
            'paths.*.path.required' => 'Each path rule needs a path, for example /app.',
            'paths.*.path.regex' => 'The path of a rule starts with / and has letters, digits and . _ ~ - only.',
            'paths.*.path.not_in' => 'The path / is the route itself. Give the rule a longer path, for example /app.',
            'paths.*.path.distinct' => 'Two path rules have the same path.',
            'paths.*.target.required' => 'Each path rule needs an address, for example http://192.168.1.20:6001.',
            'paths.*.target.regex' => 'The address of a path rule looks like http://192.168.1.20:6001.',
            'to.required' => 'Type the URL to redirect to, for example https://new.example.com.',
            'to.regex' => 'A URL looks like https://new.example.com.',
            'allow_ips.*.regex' => 'An address looks like 203.0.113.5 or 203.0.113.0/24.',
            'users.*.name.required' => 'Each user needs a name.',
            'users.*.name.regex' => 'A user name has letters, digits and . _ @ - only.',
            'users.*.name.distinct' => 'Two users have the same name.',
            'users.*.hash.required' => 'Each new user needs a password.',
            'users.*.hash.regex' => 'Each new user needs a password.',
            'request_headers.*.name.regex' => 'A header name has letters, digits and - only, for example X-Api-Key.',
            'response_headers.*.name.regex' => 'A header name has letters, digits and - only, for example X-Frame-Options.',
            'request_headers.*.name.required' => 'Each header needs a name.',
            'response_headers.*.name.required' => 'Each header needs a name.',
            'middlewares.*.regex' => 'A middleware name looks like my-auth@file.',
        ], ['connect_timeout' => 'connect timeout', 'response_timeout' => 'response timeout', 'health_interval' => 'interval of the health check', 'health_timeout' => 'timeout of the health check',
            'max_body_mb' => 'largest upload', 'retry' => 'number of retries', 'rate_limit' => 'rate limit', 'priority' => 'priority', 'max_inflight' => 'number of requests at the same time'])->validate();

        foreach (self::NUMBERS as $key) {
            $route[$key] = (int) $route[$key];
        }
        if (count($route['targets']) > 1 && array_sum($route['weights']) === 0) {
            throw ValidationException::withMessages(['weights' => 'At least one address needs a weight above 0.']);
        }
        if (filled($route['fallback']) && ($route['type'] === 'redirect' || blank($route['health_path']))) {
            throw ValidationException::withMessages(['fallback' => 'A fallback address needs a health check: Traefik uses it while the health check of every address fails. Give the health check a path.']);
        }
        if (substr_count($route['rule_extra'], '(') !== substr_count($route['rule_extra'], ')') || substr_count($route['rule_extra'], '`') % 2 !== 0) {
            throw ValidationException::withMessages(['rule_extra' => 'The extra condition has a ( or a ` that does not close.']);
        }
        if ($forward) {
            $route['to'] = '';
            $route['insecure'] = $route['insecure'] && collect([...$route['targets'], ...array_column($route['paths'], 'target')])->contains(fn ($target) => str_starts_with($target, 'https://'));
            if (in_array(self::path($route['path']), array_column($route['paths'], 'path'), true)) {
                throw ValidationException::withMessages(['paths' => 'A path rule has the path of the route itself.']);
            }
        } else {
            $route = [...$route, 'targets' => [], 'paths' => [], 'insecure' => false, 'sticky' => false, 'health_path' => '', 'strip_path' => false, 'fallback' => '', 'add_prefix' => ''];
        }
        $route = [...$route, 'port' => 0, 'entry_point' => '', 'tls' => 'none'];
        foreach (self::keys($route) as $key) {
            if (in_array($key, $taken, true)) {
                throw ValidationException::withMessages(['host' => $key.' has a route already. Change or delete that one first.']);
            }
        }
        $route['id'] = filled($route['id']) && preg_match('/^[a-z0-9]{6,12}$/', (string) $route['id']) ? $route['id'] : strtolower(Str::random(8));

        return $route;
    }

    /**
     * A TCP or UDP route, checked: a port, addresses as host:port; a TCP route can have a hostname (SNI) with TLS, allowed
     * addresses and a limit of connections. The entry point is set by the caller (it depends on the ports of the proxy).
     *
     * @throws ValidationException
     */
    private static function validateStream(array $route, array $taken): array
    {
        $tcp = $route['type'] === 'tcp';
        $route['host'] = strtolower(trim((string) $route['host']));
        $route['allow_ips'] = $tcp ? array_values(array_unique(array_filter(array_map(fn ($value) => trim((string) $value), (array) $route['allow_ips'])))) : [];
        $route['port'] = blank($route['port']) ? 0 : $route['port'];
        $route['max_inflight'] = $tcp && filled($route['max_inflight']) ? $route['max_inflight'] : 0;
        $route['tls'] = $tcp ? (string) $route['tls'] : 'none';
        $route['enabled'] = filter_var($route['enabled'], FILTER_VALIDATE_BOOLEAN);

        Validator::make($route, [
            'port' => ['required', 'integer', 'between:1,65535', Rule::notIn(self::RESERVED_PORTS)],
            'tls' => ['required', Rule::in(array_keys(self::TLS_MODES))],
            'host' => [$route['tls'] !== 'none' ? 'required' : 'nullable', 'max:253', 'regex:'.self::HOST],
            'targets' => ['required', 'array', 'max:20'],
            'targets.*' => ['regex:/^[A-Za-z0-9._-]+:\d{1,5}$/'],
            'allow_ips.*' => ['regex:/^[0-9a-fA-F:.]+(\/\d{1,3})?$/'],
            'max_inflight' => ['integer', 'between:0,1000000'],
            'weights.*' => ['integer', 'between:0,1000'],
        ], [
            'weights.*.between' => 'A weight is a whole number from 0 to 1000.',
            'port.required' => 'Type the port that Traefik listens on, for example 5432.',
            'port.not_in' => 'Traefik uses this port itself. Use another one.',
            'host.required' => 'TLS needs the hostname that clients connect to (SNI), for example db.example.com.',
            'host.regex' => 'A hostname looks like db.example.com: no scheme, no port.',
            'targets.required' => 'Add the address that gets the connections, for example 192.168.1.20:5432.',
            'targets.*.regex' => 'An address is a host and a port, for example 192.168.1.20:5432 or postgres:5432.',
            'allow_ips.*.regex' => 'An address looks like 203.0.113.5 or 203.0.113.0/24.',
        ], ['max_inflight' => 'number of connections at the same time'])->validate();

        $route['port'] = (int) $route['port'];
        $route['max_inflight'] = (int) $route['max_inflight'];
        if (! $tcp) {
            $route['host'] = '';
            $route['weights'] = array_fill(0, count($route['targets']), 1);
        }
        if (count($route['targets']) > 1 && array_sum($route['weights']) === 0) {
            throw ValidationException::withMessages(['weights' => 'At least one address needs a weight above 0.']);
        }
        foreach (self::keys($route) as $key) {
            if (in_array($key, $taken, true)) {
                throw ValidationException::withMessages(['port' => 'Port '.$route['port'].($route['host'] ? ' with '.$route['host'] : '').' has a '.strtoupper($route['type']).' route already. Change or delete that one first.']);
            }
        }
        // Only what a TCP or UDP route has: the options of an HTTP route go back to their defaults.
        $route = [...self::blank(), ...array_intersect_key($route, array_flip(['id', 'enabled', 'type', 'port', 'entry_point', 'tls', 'host', 'targets', 'weights', 'allow_ips', 'max_inflight']))];
        $route['id'] = filled($route['id']) && preg_match('/^[a-z0-9]{6,12}$/', (string) $route['id']) ? $route['id'] : strtolower(Str::random(8));

        return $route;
    }

    /** What Traefik gets for a TCP or UDP route: ['tcp' => …] or ['udp' => …]. */
    private static function streamParts(array $route, ?string $resolver): array
    {
        $name = self::PREFIX.$route['id'];
        $entryPoint = (string) $route['entry_point'];
        $servers = array_map(fn ($target) => ['address' => $target], array_values((array) $route['targets']));
        if ($entryPoint === '' || $servers === []) {
            return [];
        }
        if ($route['type'] === 'udp') {
            return ['udp' => ['routers' => [$name => ['entryPoints' => [$entryPoint], 'service' => $name]], 'services' => [$name => ['loadBalancer' => ['servers' => $servers]]]]];
        }
        $tcp = ['routers' => [], 'services' => [$name => ['loadBalancer' => ['servers' => $servers]]], 'middlewares' => []];
        // TCP has no weight for one server: with different weights, a weighted service of one service for each address.
        $weights = self::weightsOf($route);
        if ($weights !== null) {
            $tcp['services'] = [$name => ['weighted' => ['services' => array_map(fn ($index) => ['name' => $name.'-s'.($index + 1), 'weight' => $weights[$index]], array_keys($servers))]]];
            foreach ($servers as $index => $server) {
                $tcp['services'][$name.'-s'.($index + 1)] = ['loadBalancer' => ['servers' => [$server]]];
            }
        }
        $middlewares = [];
        if ($route['allow_ips']) {
            $tcp['middlewares'][$name.'-allow'] = ['ipAllowList' => ['sourceRange' => array_values($route['allow_ips'])]];
            $middlewares[] = $name.'-allow';
        }
        if ((int) $route['max_inflight'] > 0) {
            $tcp['middlewares'][$name.'-inflight'] = ['inFlightConn' => ['amount' => (int) $route['max_inflight']]];
            $middlewares[] = $name.'-inflight';
        }
        // Without TLS there is no hostname to read: HostSNI(`*`) takes every connection of the port.
        $host = $route['tls'] === 'none' || blank($route['host']) ? '*' : strtolower((string) $route['host']);
        $tls = match ($route['tls']) {
            'passthrough' => ['passthrough' => true],
            'terminate' => filled($resolver) ? ['certResolver' => $resolver] : new \stdClass,
            default => null,
        };
        $tcp['routers'][$name] = array_filter(['entryPoints' => [$entryPoint], 'rule' => 'HostSNI(`'.$host.'`)', 'middlewares' => $middlewares ?: null, 'service' => $name, 'tls' => $tls], fn ($value) => $value !== null);

        return ['tcp' => array_filter($tcp)];
    }

    /** The weights of the addresses when they differ, else null (Traefik shares the requests the same). */
    public static function weightsOf(array $route): ?array
    {
        $targets = array_values((array) ($route['targets'] ?? []));
        if (count($targets) < 2) {
            return null;
        }
        $weights = array_map(fn ($index) => (int) (($route['weights'] ?? [])[$index] ?? 1), array_keys($targets));

        return count(array_unique($weights)) > 1 ? $weights : null;
    }

    /**
     * What Traefik gets for one route: ['http' => ['routers' => …, 'services' => …, 'middlewares' => …, 'serversTransports' => …]],
     * or ['tcp' => …] / ['udp' => …].
     * $resolver: the certificate resolver of the server, for a route that names none.
     */
    public static function parts(array $route, ?string $resolver = 'letsencrypt', array $trusted = []): array
    {
        $route = array_replace(self::blank(), $route);
        if (blank($route['id'])) {
            return [];
        }
        if (self::isStream($route)) {
            return self::streamParts($route, $route['resolver'] === 'none' ? null : (filled($route['resolver']) ? $route['resolver'] : $resolver));
        }
        $http = ['routers' => [], 'services' => [], 'middlewares' => [], 'serversTransports' => []];
        $host = strtolower(trim((string) $route['host']));
        if ($host === '') {
            return [];
        }
        // Behind Cloudflare or a load balancer: the visitor is the last address of X-Forwarded-For that is not one of them.
        $visitor = $trusted !== [] ? ['ipStrategy' => ['excludedIPs' => array_values($trusted)]] : [];
        $name = self::PREFIX.$route['id'];
        $path = self::path($route['path']);
        $hosts = self::hosts($route);
        $hostRule = implode(' || ', array_map(fn ($name) => 'Host(`'.$name.'`)', $hosts));
        $rule = fn (string $prefix) => (count($hosts) > 1 && ($prefix !== '/' || filled($route['rule_extra'])) ? '('.$hostRule.')' : $hostRule)
            .($prefix === '/' ? '' : ' && PathPrefix(`'.$prefix.'`)').(filled($route['rule_extra']) ? ' && ('.$route['rule_extra'].')' : '');
        $certResolver = match (true) {
            $route['resolver'] === 'none' => null,
            filled($route['resolver']) => $route['resolver'],
            default => $resolver,
        };
        $tls = array_filter([
            'certResolver' => filled($certResolver) ? $certResolver : null,
            'domains' => filled($route['tls_domain']) ? [['main' => $route['tls_domain'], 'sans' => ['*.'.$route['tls_domain']]]] : null,
            'options' => filled($route['tls_options']) ? $route['tls_options'] : null,
        ]) ?: new \stdClass;
        $own = array_values((array) $route['entry_points']);
        $priority = (int) $route['priority'] > 0 ? ['priority' => (int) $route['priority']] : [];

        // The routers of one prefix, for the protocol of the route.
        $routers = function (string $routerName, string $prefix, array $middlewares, string $service) use (&$http, $route, $rule, $tls, $priority, $own) {
            $base = ['rule' => $rule($prefix), ...($middlewares ? ['middlewares' => $middlewares] : []), 'service' => $service, ...$priority];
            // Your own entry points: one router on them, with TLS unless the route is HTTP only.
            if ($own !== []) {
                $http['routers'][$routerName] = ['entryPoints' => $own, ...$base, ...($route['protocol'] === 'http' ? [] : ['tls' => $tls])];

                return;
            }
            if ($route['protocol'] === 'http') {
                $http['routers'][$routerName] = ['entryPoints' => ['http'], ...$base];

                return;
            }
            $http['routers'][$routerName] = ['entryPoints' => ['https'], ...$base, 'tls' => $tls];
            if ($route['protocol'] === 'both' || $route['type'] === 'redirect') {
                $http['routers'][$routerName.'-http'] = ['entryPoints' => ['http'], ...$base];
            } else {
                $http['middlewares'][self::PREFIX.'redirect-to-https'] = ['redirectScheme' => ['scheme' => 'https']];
                $http['routers'][$routerName.'-http'] = ['entryPoints' => ['http'], 'rule' => $rule($prefix), 'middlewares' => [self::PREFIX.'redirect-to-https'], 'service' => $service, ...$priority];
            }
        };

        // www.<host> goes to the host (the path and the query stay).
        if ($route['www_redirect']) {
            $scheme = $route['protocol'] === 'http' ? 'http' : 'https';
            $http['middlewares'][$name.'-www'] = ['redirectRegex' => ['regex' => '^https?://www\.(.*)', 'replacement' => $scheme.'://${1}', 'permanent' => true]];
            $www = ['rule' => 'Host(`www.'.$host.'`)', 'middlewares' => [$name.'-www'], 'service' => 'noop@internal'];
            if ($route['protocol'] !== 'http') {
                $http['routers'][$name.'-www'] = ['entryPoints' => ['https'], ...$www, 'tls' => $tls];
            }
            $http['routers'][$name.'-www'.($route['protocol'] === 'http' ? '' : '-http')] = ['entryPoints' => ['http'], ...$www];
        }

        // Access comes first: also a redirect can be for some addresses or users only.
        $shared = [];
        if ($route['allow_ips']) {
            $http['middlewares'][$name.'-allow'] = ['ipAllowList' => ['sourceRange' => array_values($route['allow_ips']), ...$visitor]];
            $shared[] = $name.'-allow';
        }
        if ((int) $route['rate_limit'] > 0) {
            $http['middlewares'][$name.'-rate'] = ['rateLimit' => ['average' => (int) $route['rate_limit'], 'burst' => (int) $route['rate_limit'] * 2,
                ...($visitor ? ['sourceCriterion' => $visitor] : [])]];
            $shared[] = $name.'-rate';
        }
        if ((int) $route['max_inflight'] > 0) {
            $http['middlewares'][$name.'-inflight'] = ['inFlightReq' => ['amount' => (int) $route['max_inflight']]];
            $shared[] = $name.'-inflight';
        }
        if ($route['users']) {
            $http['middlewares'][$name.'-auth'] = ['basicAuth' => ['users' => array_map(fn ($user) => $user['name'].':'.$user['hash'], array_values($route['users']))]];
            $shared[] = $name.'-auth';
        }
        if (filled($route['auth_url'])) {
            $http['middlewares'][$name.'-login'] = ['forwardAuth' => array_filter(['address' => $route['auth_url'], 'trustForwardHeader' => $route['auth_trust'] ? true : null,
                'authResponseHeaders' => $route['auth_headers'] ? array_values($route['auth_headers']) : null])];
            $shared[] = $name.'-login';
        }
        $headers = array_filter([
            ...($route['security_headers'] ? ['stsSeconds' => 31536000, 'stsIncludeSubdomains' => true, 'contentTypeNosniff' => true, 'frameDeny' => true, 'referrerPolicy' => 'strict-origin-when-cross-origin'] : []),
            ...($route['cors_origins'] ? ['accessControlAllowOriginList' => array_values($route['cors_origins']),
                'accessControlAllowMethods' => array_values($route['cors_methods'] ?: ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS']), 'accessControlAllowHeaders' => ['*'],
                'accessControlAllowCredentials' => $route['cors_credentials'] ? true : null, 'accessControlMaxAge' => 600, 'addVaryHeader' => true] : []),
            'customRequestHeaders' => collect($route['request_headers'])->mapWithKeys(fn ($header) => [$header['name'] => (string) $header['value']])->all(),
            'customResponseHeaders' => collect($route['response_headers'])->mapWithKeys(fn ($header) => [$header['name'] => (string) $header['value']])->all(),
        ]);
        if ($headers) {
            $http['middlewares'][$name.'-headers'] = ['headers' => $headers];
            $shared[] = $name.'-headers';
        }

        if ($route['type'] === 'redirect') {
            // The path and the query stay: https://old/a?b → <to>/a?b.
            $http['middlewares'][$name.'-to'] = ['redirectRegex' => ['regex' => '^https?://[^/]+(.*)', 'replacement' => rtrim((string) $route['to'], '/').'${1}', 'permanent' => (bool) $route['permanent']]];
            $routers($name, $path, [...$shared, $name.'-to', ...array_values($route['middlewares'])], 'noop@internal');

            return ['http' => array_filter($http)];
        }

        $after = [];
        if (filled($route['add_prefix'])) {
            $http['middlewares'][$name.'-prefix'] = ['addPrefix' => ['prefix' => $route['add_prefix']]];
            $after[] = $name.'-prefix';
        }
        if ($route['buffer'] || (int) $route['max_body_mb'] > 0) {
            $http['middlewares'][$name.'-buffer'] = ['buffering' => (int) $route['max_body_mb'] > 0 ? ['maxRequestBodyBytes' => (int) $route['max_body_mb'] * 1048576] : new \stdClass];
            $after[] = $name.'-buffer';
        }
        if ($route['compress']) {
            $http['middlewares'][$name.'-compress'] = ['compress' => new \stdClass];
            $after[] = $name.'-compress';
        }
        if ($route['circuit_breaker']) {
            $http['middlewares'][$name.'-breaker'] = ['circuitBreaker' => ['expression' => self::BREAKER]];
            $after[] = $name.'-breaker';
        }
        if ((int) $route['retry'] > 0) {
            $http['middlewares'][$name.'-retry'] = ['retry' => ['attempts' => (int) $route['retry']]];
            $after[] = $name.'-retry';
        }
        $after = [...$after, ...array_values($route['middlewares'])];

        // How Traefik talks to the addresses: only when it differs from Traefik's defaults.
        $transport = array_filter([
            'insecureSkipVerify' => $route['insecure'] ? true : null,
            'serverName' => filled($route['server_name']) ? $route['server_name'] : null,
            'disableHTTP2' => $route['http2'] ? null : true,
            'forwardingTimeouts' => array_filter([
                'dialTimeout' => (int) $route['connect_timeout'] !== 30 ? (int) $route['connect_timeout'].'s' : null,
                'responseHeaderTimeout' => (int) $route['response_timeout'] > 0 ? (int) $route['response_timeout'].'s' : null,
            ]),
        ]);
        if ($transport) {
            $http['serversTransports'][$name] = $transport;
        }
        $balancer = fn (array $targets) => array_filter([
            'servers' => array_map(fn ($target) => ['url' => $target], array_values($targets)),
            'passHostHeader' => $route['pass_host'] ? null : false,
            'serversTransport' => $transport ? $name : null,
            'responseForwarding' => $route['flush'] ? ['flushInterval' => '1ms'] : null,
        ], fn ($value) => $value !== null);

        $main = $balancer((array) $route['targets']);
        if (count((array) $route['targets']) > 1) {
            $weights = self::weightsOf($route);
            if ($weights !== null) {
                $main['servers'] = array_map(fn ($server, $weight) => [...$server, 'weight' => $weight], $main['servers'], $weights);
            }
            if (($route['strategy'] ?? 'wrr') !== 'wrr' && array_key_exists($route['strategy'], self::STRATEGIES)) {
                $main['strategy'] = $route['strategy'];
            }
            if ($route['sticky']) {
                $main['sticky'] = ['cookie' => array_filter(['name' => str_replace('-', '_', $name), 'httpOnly' => true, 'secure' => $route['protocol'] !== 'http',
                    'maxAge' => (int) $route['sticky_max_age'] > 0 ? (int) $route['sticky_max_age'] : null], fn ($value) => $value !== null)];
            }
        }
        if ((int) $route['passive_failures'] > 0) {
            $main['passiveHealthCheck'] = ['failureWindow' => (int) $route['passive_window'].'s', 'maxFailedAttempts' => (int) $route['passive_failures']];
        }
        if (filled($route['health_path'])) {
            $main['healthCheck'] = ['path' => $route['health_path'], 'interval' => (int) $route['health_interval'].'s', 'timeout' => (int) $route['health_timeout'].'s',
                ...((int) $route['health_status'] > 0 ? ['status' => (int) $route['health_status']] : [])];
        }
        if (filled($route['fallback']) && filled($route['health_path'])) {
            // While the health check of every address fails, the requests go to the fallback address.
            $http['services'][$name.'-main'] = ['loadBalancer' => $main];
            $http['services'][$name.'-fallback'] = ['loadBalancer' => $balancer([$route['fallback']])];
            $http['services'][$name] = ['failover' => ['service' => $name.'-main', 'fallback' => $name.'-fallback']];
        } else {
            $http['services'][$name] = ['loadBalancer' => $main];
        }
        $strip = [];
        if ($route['strip_path'] && $path !== '/') {
            $http['middlewares'][$name.'-strip'] = ['stripPrefix' => ['prefixes' => [$path]]];
            $strip = [$name.'-strip'];
        }
        $routers($name, $path, [...$shared, ...$strip, ...$after], $name);

        foreach (array_values((array) $route['paths']) as $index => $pathRule) {
            $ruleName = $name.'-p'.($index + 1);
            $http['services'][$ruleName] = ['loadBalancer' => $balancer([$pathRule['target']])];
            $strip = [];
            if ($pathRule['strip'] ?? false) {
                $http['middlewares'][$ruleName.'-strip'] = ['stripPrefix' => ['prefixes' => [self::path($pathRule['path'])]]];
                $strip = [$ruleName.'-strip'];
            }
            $routers($ruleName, self::path($pathRule['path']), [...$shared, ...$strip, ...$after], $ruleName);
        }

        return ['http' => array_filter($http)];
    }

    private static function yaml(array $config): string
    {
        return Yaml::dump($config, 8, 2, Yaml::DUMP_OBJECT_AS_MAP | Yaml::DUMP_EMPTY_ARRAY_AS_SEQUENCE);
    }

    /** The part of the dynamic file for one route (the Configuration section of its form); '' when Traefik gets nothing. */
    public static function preview(array $route, ?string $resolver = 'letsencrypt', array $trusted = []): string
    {
        $config = self::parts($route, $resolver, $trusted);

        return $config === [] ? '' : self::yaml($config);
    }

    /** The dynamic file for the routes that are on; null: no route, no file. $trusted: the addresses in front (Proxy › Configuration). */
    public static function build(array $routes, ?string $resolver = 'letsencrypt', array $trusted = []): ?string
    {
        $config = [];
        foreach ($routes as $route) {
            if (! ($route['enabled'] ?? true)) {
                continue;
            }
            foreach (self::parts($route, $resolver, $trusted) as $protocol => $kinds) {
                foreach ($kinds as $kind => $items) {
                    $config[$protocol][$kind] = [...($config[$protocol][$kind] ?? []), ...$items];
                }
            }
        }

        return $config === [] ? null : "# Written by Coolify from Proxy > Routing. Do not edit: the next save replaces it.\n".self::yaml($config);
    }
}
