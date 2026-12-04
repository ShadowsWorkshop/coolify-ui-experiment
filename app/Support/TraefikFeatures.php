<?php

namespace App\Support;

use App\Models\Server;

/**
 * Proxy › Configuration for Traefik as features: what is on or added (rows(), by block: sections()), every feature
 * as a card of "Add features" (gallery()), and the way of a request (flow()). A feature only reads and names keys of
 * App\Support\TraefikSettings; nothing is stored here. The values that every server has (version, log level, web ports) are
 * the fields of the page (fields()).
 */
final class TraefikFeatures
{
    /**
     * The categories of the features, in the order of the page and of "Add features": what a feature does in Traefik.
     * Certificates (who gives them, how a domain is proved), HTTPS (how Traefik answers on it), Frontline (what stands
     * in front and its addresses), Ports (entry points of the server), Protection (limits and rules against abuse),
     * Performance (faster answers, how long Traefik waits), Pages (what visitors see instead of an app), Logs & metrics, Dashboard (Traefik's own page), Plugins,
     * Secrets (environment variables), Advanced (start options and files of the container).
     */
    public const GROUPS = [
        'certificates' => 'Certificates', 'https' => 'HTTPS', 'frontline' => 'Frontline', 'ports' => 'Ports', 'protection' => 'Protection',
        'performance' => 'Performance', 'pages' => 'Pages', 'logs' => 'Logs & metrics', 'dashboard' => 'Dashboard', 'plugins' => 'Plugins', 'secrets' => 'Secrets', 'advanced' => 'Advanced',
    ];

    /** "Traefik features": the title of each block; the certificates that are on are the resolvers. */
    public const SECTIONS = [
        'certificates' => 'Certificate resolvers', 'https' => 'HTTPS', 'frontline' => 'Frontline', 'ports' => 'Ports', 'protection' => 'Protection',
        'performance' => 'Performance', 'pages' => 'Pages', 'logs' => 'Logs & metrics', 'dashboard' => 'Dashboard', 'plugins' => 'Plugins', 'secrets' => 'Secrets', 'advanced' => 'Advanced',
    ];

    /** "Add features": the categories of the dialog (key => [name, icon]). */
    public const GALLERY = [
        'certificates' => ['Certificates', 'circle-transfer-diag'], 'https' => ['HTTPS', 'lock'], 'frontline' => ['Frontline', 'cloud'],
        'ports' => ['Ports', 'link'], 'protection' => ['Protection', 'shield-alert'],
        'performance' => ['Performance', 'bolt'], 'pages' => ['Pages', 'file'], 'logs' => ['Logs', 'file-content'],
        'dashboard' => ['Dashboard', 'window'], 'plugins' => ['Plugins', 'box2'], 'secrets' => ['Secrets', 'keys'], 'advanced' => ['Advanced', 'code'],
    ];

    /**
     * The pages that visitors see: feature => [file (Server::PROXY_ERROR_PAGES), icon, name, line of the card, search words,
     * line of the dialog]. Stored on the server, not in the Traefik settings: a page is added when it has custom content.
     */
    public const PAGES = [
        'errorpage' => ['503.html', 'alert-circle', 'Error page', 'Shown when a domain has no route, or its resource is stopped or unhealthy.', '503 no route not found unavailable stopped unhealthy custom html',
            'Visitors get this page with status 503 when a domain has no route, or its resource is stopped, deploying or unhealthy.'],
        'badgateway' => ['502.html', 'link', 'Bad gateway page', 'Shown when an app sends an answer that the proxy cannot use.', '502 bad gateway upstream custom html',
            'Visitors get this page for a bad gateway. It also replaces a 502 answer that one of your apps sends.'],
        'gatewaytimeout' => ['504.html', 'time-back', 'Gateway timeout page', 'Shown when an app takes too long to answer.', '504 gateway timeout slow upstream custom html',
            'Visitors get this page for a gateway timeout. It also replaces a 504 answer that one of your apps sends.'],
        'maintenancepage' => ['maintenance.html', 'bandage', 'Maintenance page', 'Shown for a resource in maintenance mode that has no page of its own.', 'maintenance mode down template custom html',
            'Visitors get this page for a resource in maintenance mode, unless the resource has a page of its own.'],
    ];

    /** Why a bad gateway or gateway timeout page cannot be added while you manage the proxy file yourself. */
    public const PAGE_NEEDS_MANAGED = 'Needs Coolify to manage the proxy file.';

    /** DNS providers with a card of their own in "Add features": provider => logo under public/svgs. */
    public const WILDCARD_LOGOS = ['cloudflare' => 'cloudflare-cloud', 'hetzner' => 'hetzner'];


    /** Common response headers for "Security headers": name => usual value (empty: Traefik removes the header). */
    public const COMMON_HEADERS = [
        'X-Content-Type-Options' => 'nosniff',
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
        'X-Frame-Options' => 'SAMEORIGIN',
        'Permissions-Policy' => 'camera=(), microphone=(), geolocation=()',
        'Content-Security-Policy' => "default-src 'self'",
        'Cross-Origin-Opener-Policy' => 'same-origin',
        'Server' => '',
        'X-Powered-By' => '',
    ];

        /** Start flags that people often need (Traefik's static configuration reference has all of them). */
    public const FLAG_EXAMPLES = [
        '--ping=true' => 'A health check address for Traefik',
        '--serverstransport.insecureskipverify=true' => 'Accept self-signed certificates of your apps',
        '--entrypoints.https.http.encodequerysemicolons=true' => 'Keep ; in query strings',
        '--accesslog.filters.statuscodes=400-599' => 'Access log: errors only',
        '--tracing.otlp.http.endpoint=http://collector:4318/v1/traces' => 'Send traces to OpenTelemetry',
        '--api.debug=true' => 'Debug and profiling addresses',
    ];

    public const FLAGS_URL = 'https://doc.traefik.io/traefik/reference/install-configuration/configuration-options/';

    private const PLUGIN_PREFIX = '--experimental.plugins.';

    /** The rows that always show: [group, icon, logo, name]. */
    private const CORE = [
        'certificates' => ['certificates', 'circle-transfer-diag', null, 'Certificates'],
        'web' => ['ports', 'globe', null, 'Web port'],
        'tls' => ['https', 'lock', null, 'TLS versions'],
    ];

    /**
     * What you can add: key => [group, icon, logo, name, one line, search words, form (true: it opens a form; false:
     * it turns on at once), many (true: you can add it again)].
     */
    public static function catalog(): array
    {
        return [
            'cloudflare' => ['frontline', 'cloud', 'cloudflare-cloud', 'Cloudflare in front', 'Your apps see the real visitor, not an address of Cloudflare.', 'cdn real ip orange cloud forwarded headers trusted proxy', false, false],
            'ownproxy' => ['frontline', 'servers', null, 'My own load balancer in front', 'Trust its addresses, so your apps see the real visitor.', 'haproxy nginx load balancer forwarded headers trusted ips real ip reverse proxy protocol tcp hetzner aws nlb', true, false],
            'port' => ['ports', 'network', null, 'Another port', 'For a database, a game server or MQTT: any TCP or UDP port.', 'tcp udp entry point entrypoint postgres postgresql mysql redis mongodb mqtt minecraft rabbitmq 5432 3306 6379 open expose database', true, true],
            'redirect' => ['https', 'lock', null, 'Always HTTPS', 'A visitor who types http:// lands on https://, for every domain.', 'redirect http to https force ssl', false, false],
            'wildcard' => ['certificates', 'shield-star', null, 'Wildcard certificates', 'One certificate for *.example.com, proved with a DNS record.', 'dns challenge dns-01 wildcard cloudflare hetzner route53 digitalocean token lego acme subdomains', true, false],
            'tlsalpn' => ['certificates', 'lock', null, 'Certificates without port 80', 'Prove a domain over port 443, when port 80 is closed.', 'tls challenge tls-alpn-01 port 80 closed blocked firewall', false, false],
            'resolver' => ['certificates', 'circle-transfer-diag', null, 'Another certificate authority', "A second resolver: Let's Encrypt staging for tests, or your own ACME server.", 'acme staging step-ca zerossl resolver certresolver authority ca test', true, true],
            'ratelimit' => ['protection', 'history', null, 'Rate limit', 'One visitor can send only so many requests a second.', 'ddos flood brute force throttle limit requests abuse', true, false],
            'headers' => ['protection', 'shield-star', null, 'Security headers', 'Headers on every answer: add, change or remove them.', 'nosniff referrer policy x-frame-options content security policy csp permissions headers server x-powered-by', true, false],
            'hsts' => ['https', 'shield-star', null, 'HSTS', 'Browsers use only https:// for your domains, for as long as you choose.', 'hsts strict transport security preload subdomains', true, false],
            'http3' => ['performance', 'bolt', null, 'HTTP/3', 'The newest web protocol (QUIC), on UDP port 443.', 'quic udp h3 fast protocol', false, false],
            'buffering' => ['performance', 'sliders', null, 'Buffers & limits', 'The largest upload and request headers, and HTTP/2 streams for one connection.', 'buffer buffering body size upload limit 413 header size maxheaderbytes http2 streams', true, false],
            'compress' => ['performance', 'layers', null, 'Compression', 'Smaller answers: gzip, Brotli or Zstandard for text.', 'gzip brotli zstd zstandard compress smaller faster', false, false],
            'accesslog' => ['logs', 'file-content', null, 'Access log', 'Traefik writes one line for each request. Proxy › Requests reads it.', 'requests log analytics who asked', false, false],
            'metrics' => ['logs', 'pie-chart', null, 'Metrics', 'Traefik counts its requests and answers. Proxy › Metrics reads them.', 'prometheus stats runtime counters', false, false],
            'dashboard' => ['dashboard', 'window', null, 'Traefik dashboard', "Traefik's own page with its routers and services, behind a user and password.", 'api dashboard ui 8080 routers services basic auth password domain', true, false],
            'timeouts' => ['performance', 'time-back', null, 'Timeouts', 'How long Traefik waits for a slow upload, download or idle connection.', 'timeout read write idle upload large file 504 websocket slow', true, false],
            'plugin' => ['plugins', 'box2', null, 'Plugin', 'A plugin from plugins.traefik.io, for example CrowdSec or GeoBlock.', 'plugin crowdsec geoblock bouncer middleware experimental fail2ban', true, true],
            'flag' => ['advanced', 'flag', null, 'Any Traefik option', 'Every other static option of Traefik, as a start flag.', 'flag command argument static option cli tracing otel opentelemetry ping serverstransport insecureskipverify custom', true, true],
            'volume' => ['advanced', 'folder', null, 'Folder or file', 'Mount a folder or file of the server in Traefik.', 'volume mount certs file bind certificate', true, true],
            'publish' => ['ports', 'external-link', null, 'Published port', 'Publish a port of the Traefik container without an entry point.', 'ports publish docker', true, true],
            'env' => ['secrets', 'variables', null, 'Environment variables', 'Secrets for a plugin or a DNS provider, kept encrypted.', 'env secret token api key credentials variable', true, true],
        ];
    }

    /** Catalog features that are on now (the ones you cannot add again). */
    public static function on(array $s): array
    {
        $challenge = $s['resolvers'][0]['challenge'] ?? 'http';

        return array_keys(array_filter([
            'cloudflare' => $s['front'] === 'cloudflare',
            'ownproxy' => $s['front'] === 'custom',
            'redirect' => $s['redirect_https'],
            'wildcard' => $challenge === 'dns',
            'tlsalpn' => $challenge === 'tls',
            'ratelimit' => filled($s['rate_limit']),
            'headers' => $s['security_headers'],
            'hsts' => $s['hsts'],
            'buffering' => filled($s['max_body_mb']) || filled($s['max_header_kb']) || $s['h2_streams'] !== 250,
            'http3' => $s['http3'],
            'compress' => $s['compress'],
            'accesslog' => $s['access_log'],
            'metrics' => $s['runtime_metrics'],
            'dashboard' => $s['dashboard'],
            'timeouts' => filled($s['read_timeout']) || filled($s['write_timeout']) || filled($s['idle_timeout']),
        ]));
    }

    /** The catalog without what is on: [group => [key => feature]]. */
    public static function available(array $s): array
    {
        $on = self::on($s);
        $groups = array_fill_keys(array_keys(self::GROUPS), []);
        foreach (self::catalog() as $key => $feature) {
            if (! in_array($key, $on, true)) {
                $groups[$feature[0]][$key] = $feature;
            }
        }

        return array_filter($groups);
    }

    /**
     * The values that every server has ("Traefik configuration"): key => label, kind (version | select | number), help,
     * options, placeholder, when.
     */
    public static function fields(): array
    {
        $field = fn (string $label, string $kind, string $help, array $more = []) => ['label' => $label, 'kind' => $kind, 'help' => $help, 'options' => [], 'placeholder' => null, 'when' => null, ...$more];

        return [
            'image' => $field('Version', 'version', 'A line such as v3.6 gets its newest version each time the proxy restarts. For another version, type it in the search, for example v3.5.2. For an image of your own, type it with its tag.'),
            'log_level' => $field('Traefik log', 'select', 'What Traefik writes in its own log (Proxy › Logs). Debug writes very much: use it only to find a problem.', ['options' => [
                ['value' => 'ERROR', 'label' => 'Errors only'], ['value' => 'WARN', 'label' => 'Warnings and errors'], ['value' => 'INFO', 'label' => 'Info'],
                ['value' => 'DEBUG', 'label' => 'Debug'], ['value' => 'FATAL', 'label' => 'Fatal errors only'], ['value' => 'PANIC', 'label' => 'Panics only'],
            ]]),
        ];
    }

    /** rows() by block of "Traefik features": [group => ['title' => …, 'items' => rows]], without empty blocks. */
    public static function sections(array $rows): array
    {
        $sections = [];
        foreach (self::SECTIONS as $group => $title) {
            $items = array_values(array_filter($rows, fn ($row) => $row['group'] === $group));
            if ($items !== []) {
                $sections[$group] = ['title' => $title, 'items' => $items];
            }
        }

        return $sections;
    }

    /**
     * "Add features": every feature as a card. A card: key (what add() gets), group (of GALLERY), icon, logo, name,
     * line, text (to search), on (it is on and cannot be added again), form (it asks for values first), disabled (why it
     * cannot be added now).
     */
    public static function gallery(array $s, array $envKeys = []): array
    {
        $on = self::on($s);
        $cards = [];
        $card = function (string $key, string $group, string $icon, ?string $logo, string $name, string $line, string $words, bool $isOn, bool $form) use (&$cards) {
            $cards[] = ['key' => $key, 'group' => $group, 'icon' => $icon, 'logo' => $logo, 'name' => $name, 'line' => $line, 'text' => strtolower($name.' '.$line.' '.$words), 'on' => $isOn, 'form' => $form, 'disabled' => null];
        };
        $first = $s['resolvers'][0] ?? [];
        foreach (self::catalog() as $key => [$group, $icon, $logo, $name, $line, $words, $form, $many]) {
            if ($key === 'env' && $envKeys !== []) {
                continue;
            }
            $card($key, $group, $icon, $logo, $name, $line, $words, ! $many && in_array($key, $on, true), $form);
            // After "Wildcard certificates": the same with a DNS provider chosen.
            if ($key === 'wildcard') {
                foreach (self::WILDCARD_LOGOS as $provider => $providerLogo) {
                    $label = TraefikDnsProviders::ALL[$provider] ?? ucfirst($provider);
                    $card('wildcard:'.$provider, 'certificates', 'shield-star', $providerLogo, 'Wildcard with '.$label, 'One certificate for *.example.com, proved with a DNS record at '.$label.'.',
                        'dns challenge wildcard '.$provider, ($first['challenge'] ?? '') === 'dns' && ($first['dns_provider'] ?? '') === $provider, true);
                }
            }
        }

        return $cards;
    }

    public static function isGatewayPage(string $feature): bool
    {
        return in_array(self::PAGES[$feature][0] ?? null, Server::PROXY_GATEWAY_PAGES, true);
    }

    /**
     * The cards of the pages in "Add features".
     *
     * @param  array<string, int>  $custom  file => size of its custom page
     */
    public static function pageCards(array $custom, bool $managed): array
    {
        return collect(self::PAGES)->map(fn ($page, $key) => [
            'key' => $key, 'group' => 'pages', 'icon' => $page[1], 'logo' => null, 'name' => $page[2], 'line' => $page[3],
            'text' => strtolower($page[2].' '.$page[3].' '.$page[4]), 'on' => isset($custom[$page[0]]), 'form' => true,
            'disabled' => ! $managed && self::isGatewayPage($key) && ! isset($custom[$page[0]]) ? self::PAGE_NEEDS_MANAGED : null,
        ])->values()->all();
    }

    /**
     * The added pages as rows of "Traefik features" (same keys as rows()).
     *
     * @param  array<string, int>  $custom  file => size of its custom page
     */
    public static function pageRows(array $custom, bool $managed, bool $errorPageUsed): array
    {
        return collect(self::PAGES)->filter(fn ($page) => isset($custom[$page[0]]))->map(fn ($page, $key) => [
            'id' => 'page:'.$key, 'feature' => 'page', 'index' => $key, 'group' => 'pages', 'icon' => $page[1], 'logo' => null, 'name' => $page[2],
            'value' => 'Custom page · '.formatBytes($custom[$page[0]]), 'select' => null,
            'warn' => ($key === 'errorpage' && ! $errorPageUsed) || (self::isGatewayPage($key) && ! $managed) ? 'Not used' : null,
            'edit' => true, 'remove' => true, 'details' => null,
        ])->values()->all();
    }

    /**
     * The way of a request with these settings, for the flow at the right of the page: rows from the visitor to the
     * resources. A row: kind (end | gate), icon, logo, title, value (short, at the right), detail (the info text).
     */
    public static function flow(array $s): array
    {
        $rows = [['kind' => 'end', 'icon' => 'profile', 'logo' => null, 'title' => 'Visitors', 'value' => '', 'detail' => 'A browser or a program that opens one of your domains.']];
        $gate = function (string $icon, string $title, string $value, string $detail, ?string $logo = null) use (&$rows) {
            $rows[] = ['kind' => 'gate', 'icon' => $icon, 'logo' => $logo, 'title' => $title, 'value' => $value, 'detail' => $detail];
        };
        if ($s['front'] === 'cloudflare') {
            $gate('cloud', 'Cloudflare', '', 'The request comes through Cloudflare. Traefik trusts its '.count($s['trusted_ips']).' address ranges and gives your apps the address of the visitor.', 'cloudflare-cloud');
        } elseif ($s['front'] === 'custom') {
            $gate('servers', 'Your load balancer', '', $s['trusted_ips'] === [] ? 'No address yet: your apps see the load balancer, not the visitor.'
                : 'Traefik trusts '.implode(', ', $s['trusted_ips']).($s['proxy_protocol'] ? ' (PROXY protocol)' : '').' and gives your apps the address of the visitor.');
        }
        $gate('globe', 'Port '.$s['http_port'], $s['redirect_https'] ? 'to https://' : 'HTTP', $s['redirect_https'] ? 'A request on http:// goes to https://, for every domain.' : 'Traefik answers on http://. Nothing is encrypted there.');
        $gate('lock', 'Port '.$s['https_port'], $s['http3'] ? 'HTTPS, HTTP/3' : 'HTTPS', $s['http3'] ? 'HTTPS on TCP, and HTTP/3 on UDP port '.$s['https_port'].'.' : 'HTTPS. HTTP/3 is off.');
        $first = $s['resolvers'][0] ?? TraefikSettings::resolver();
        $authority = $first['ca'] === 'custom' ? 'Own ACME' : explode(' (', TraefikSettings::CAS[$first['ca']] ?? (string) $first['ca'])[0];
        $how = ['dns' => 'with a DNS record at '.(TraefikDnsProviders::ALL[$first['dns_provider'] ?? ''] ?? 'your DNS provider'), 'tls' => 'over port '.$s['https_port']][$first['challenge']] ?? 'over port '.$s['http_port'];
        $gate('shield-star', 'Certificate', $authority, 'The resolver '.$first['name'].' gets the certificates from '.$authority.' and proves a domain '.$how.'.'
            .(count($s['resolvers']) > 1 ? ' '.(count($s['resolvers']) - 1).' more: a resource uses one by its labels.' : ''));
        $gate('lock', 'TLS', self::tlsRange($s), 'Traefik accepts TLS '.self::tlsRange($s, ' to ').'. A browser that has none of these cannot connect.');
        if (filled($s['rate_limit'])) {
            $gate('history', 'Rate limit', $s['rate_limit'].' a second', 'One visitor can send '.$s['rate_limit'].' requests a second ('.((int) $s['rate_limit'] * 2).' in a short burst). More get the answer 429.');
        }
        if (TraefikCompose::hasHeaders($s)) {
            $gate('shield-star', 'Security headers', '', implode(', ', array_filter([$s['hsts'] ? 'HSTS for '.self::duration($s['hsts_max_age']) : null, $s['security_headers'] && $s['headers'] !== [] ? count($s['headers']).' headers of your own' : null])).', on every answer.');
        }
        if ($s['compress']) {
            $gate('layers', 'Compression', '', 'Text answers of 1 KB or larger go out as gzip, Brotli or Zstandard, as the browser asks.');
        }
        $plugins = count(self::plugins($s['flags']));
        if ($plugins > 0) {
            $gate('box2', $plugins === 1 ? 'Plugin' : 'Plugins', (string) $plugins, 'Traefik loads '.$plugins.' '.($plugins === 1 ? 'plugin' : 'plugins').'. A route uses one as a middleware.');
        }
        $rows[] = ['kind' => 'end', 'icon' => 'servers', 'logo' => null, 'title' => 'Your resources', 'value' => '', 'detail' => 'Traefik sends each domain to its resource, from the labels of the resource and from Proxy › Routing.'];

        return $rows;
    }

    /**
     * What a feature without a form does on this server, for its dialog: rows of [label, value], and a page to go to
     * ([text, route name]). Null: nothing more to say than its line.
     */
    public static function facts(string $feature, array $s): ?array
    {
        return match ($feature) {
            'http3' => ['rows' => [
                ['Protocol', 'QUIC, on UDP port '.$s['https_port']],
                ['Firewall', 'Open UDP port '.$s['https_port'].' too'],
                ['Browsers', 'Use it from the second request; Traefik offers it with the Alt-Svc header'],
            ]],
            'compress' => ['rows' => [
                ['Formats', 'Brotli, Zstandard or gzip, as the browser asks'],
                ['Answers', 'Text of 1 KB or larger: HTML, CSS, JavaScript, JSON'],
                ['Not', 'Images, video and files that are compressed already'],
            ]],
            'redirect' => ['rows' => [
                ['From', 'http://example.com/page'],
                ['To', 'https://example.com/page'],
                ['Domains', 'Every domain on this server'],
            ], 'note' => 'A permanent redirect: browsers keep it.'],
            'cloudflare' => ['rows' => [
                ['Trusted', count($s['trusted_ips']).' address ranges of Cloudflare'],
                ['Your apps get', 'The address of the visitor in X-Forwarded-For'],
                ['Other addresses', 'Their headers are ignored, so a visitor cannot fake an address'],
            ]],
            'accesslog' => ['rows' => [
                ['Format', $s['access_log_json'] ? 'JSON' : 'Common Log Format'],
                ['One line for', 'Every request: time, address, path, status, duration'],
            ], 'link' => ['Proxy › Requests', 'server.proxy.requests']],
            'metrics' => ['rows' => [
                ['Format', 'Prometheus'],
                ['Counts', 'Requests, answers by status, open connections, durations'],
            ], 'link' => ['Proxy › Metrics', 'server.proxy.metrics']],
            default => null,
        };
    }

    /** The address of the dashboard with a user: https://its-domain/dashboard/, or the port of the server ({ip} for the host). Null: no user yet. */
    public static function dashboardUrl(array $s, string $ip = '{ip}'): ?string
    {
        if (! TraefikCompose::dashboardWithUser($s)) {
            return null;
        }

        return $s['dashboard_access'] === 'domain' ? 'https://'.$s['dashboard_domain'].'/dashboard/' : 'http://'.$ip.':'.$s['dashboard_port'].'/dashboard/';
    }

    /** The TLS versions Traefik accepts: "1.2 to 1.3", or "1.3" for one version. */
    public static function tlsRange(array $s, string $to = ' to '): string
    {
        $max = $s['tls_max'] ?? '1.3';

        return $s['tls_min'] === $max ? $max.' only' : $s['tls_min'].$to.$max;
    }

    /** Seconds as a short duration: "1 year", "6 months", "1 day". */
    public static function duration(int $seconds): string
    {
        foreach ([31536000 => 'year', 2592000 => 'month', 86400 => 'day', 3600 => 'hour', 60 => 'minute'] as $unit => $name) {
            if ($seconds >= $unit && $seconds % $unit === 0) {
                $count = intdiv($seconds, $unit);

                return $count.' '.$name.($count === 1 ? '' : 's');
            }
        }

        return $seconds.' seconds';
    }

    /**
     * A start option in plain words: [title, line]. The common options of Traefik (a pattern with {ep} for the name of
     * an entry point, {value} for the value); any other: "Traefik option" and the option as it is.
     */
    public static function optionWords(string $flag): array
    {
        [$name, $value] = array_pad(explode('=', ltrim($flag, '-'), 2), 2, 'true');
        $words = [
            'ping' => ['Health check address', 'Traefik answers on /ping, for a load balancer or a monitor'],
            'ping.entrypoint' => ['Health check port', 'The /ping address is on the {value} entry point'],
            'api.debug' => ['Debug and profiling', 'Traefik serves its /debug addresses (memory, goroutines)'],
            'serverstransport.insecureskipverify' => ['Accept self-signed certificates', 'Traefik trusts any certificate of your apps behind it'],
            'tracing.otlp.http.endpoint' => ['Traces to OpenTelemetry', 'Traefik sends a trace of each request to {value}'],
            'tracing.otlp.grpc.endpoint' => ['Traces to OpenTelemetry', 'Traefik sends a trace of each request to {value}'],
            'accesslog.filters.statuscodes' => ['Access log: some answers only', 'Writes only requests with the status {value}'],
            'accesslog.filters.minduration' => ['Access log: slow requests only', 'Writes only requests that take longer than {value}'],
            'accesslog.filepath' => ['Access log file', 'Writes the access log to {value}'],
            'log.format' => ['Log format', 'Traefik writes its log as {value}'],
            'entrypoints.{ep}.http.encodequerysemicolons' => ['Keep ; in query strings', 'On the {ep} entry point, a ; in a query string stays as it is'],
            'entrypoints.{ep}.http2.maxconcurrentstreams' => ['HTTP/2 streams', 'At most {value} requests at once on one connection ({ep})'],
            'entrypoints.{ep}.forwardedheaders.insecure' => ['Trust all forwarded headers', 'On the {ep} entry point, from every address. Use it only behind your own proxy'],
            'entrypoints.{ep}.transport.lifecycle.gracetimeout' => ['Grace time at a stop', 'Open requests on {ep} get {value} to finish when Traefik stops'],
            'providers.docker.network' => ['Docker network', 'Traefik reaches your containers over the {value} network'],
            'providers.docker.defaultrule' => ['Default rule of a container', 'A container without a rule gets {value}'],
            'global.sendanonymoususage' => ['Anonymous usage data', $value === 'true' ? 'Traefik sends anonymous usage data to Traefik Labs' : 'Traefik sends no usage data'],
            'global.checknewversion' => ['Check for a new version', $value === 'true' ? 'Traefik checks for a new version' : 'Traefik does not check for a new version'],
        ];
        foreach ($words as $pattern => [$title, $line]) {
            $regex = '/^'.str_replace('\\{ep\\}', '([^.]+)', preg_quote($pattern, '/')).'$/';
            if (preg_match($regex, strtolower($name), $m)) {
                return [$title, str_replace(['{value}', '{ep}'], [$value, $m[1] ?? ''], $line)];
            }
        }

        return ['Traefik option', ltrim($flag, '-')];
    }

    /** The plugins in the start flags: [name => ['module' => ?string, 'version' => ?string]]. */
    public static function plugins(array $flags): array
    {
        $plugins = [];
        foreach ($flags as $flag) {
            if (preg_match('/^'.preg_quote(self::PLUGIN_PREFIX, '/').'([^.=]+)\.(modulename|version)=(.*)$/i', $flag, $m)) {
                $plugins[$m[1]][strtolower($m[2]) === 'version' ? 'version' : 'module'] = $m[3];
            }
        }

        return $plugins;
    }

    public static function isPluginFlag(string $flag, ?string $name = null): bool
    {
        return str_starts_with(strtolower($flag), strtolower(self::PLUGIN_PREFIX.($name === null ? '' : $name.'.')));
    }


    /**
     * What Traefik does now, in the order of the groups. A row: id, feature, index, group, icon, logo, name, value
     * (text), select (a choice set in the row: ['model', 'options', 'suffix']), warn, edit, remove, details.
     */
    public static function rows(array $s, array $envKeys = []): array
    {
        $catalog = self::catalog();
        $rows = [];
        $add = function (string $feature, ?string $value = null, array $more = []) use (&$rows, $catalog) {
            [$group, $icon, $logo, $name] = self::CORE[$feature] ?? $catalog[$feature];
            $rows[] = [
                'id' => $feature.(isset($more['index']) ? ':'.$more['index'] : ''), 'feature' => $feature, 'index' => null, 'group' => $group, 'icon' => $icon,
                'logo' => $logo, 'name' => $name, 'value' => $value, 'select' => null, 'warn' => null, 'edit' => false, 'remove' => true, 'details' => null, ...$more,
            ];
        };

        // Network.
        if ($s['front'] === 'cloudflare') {
            $add('cloudflare', 'Traefik trusts the '.count($s['trusted_ips']).' address ranges of Cloudflare');
        } elseif ($s['front'] === 'custom') {
            $add('ownproxy', $s['trusted_ips'] === [] ? null : 'Traefik trusts '.implode(', ', $s['trusted_ips']).($s['proxy_protocol'] ? ' · PROXY protocol' : ''), ['edit' => true, 'warn' => $s['trusted_ips'] === [] ? 'No address yet' : null]);
        }
        // The web ports: always there; their form maps them to another port of the server.
        $add('web', 'Port '.$s['http_port'].' of the server · http://', ['index' => 'http', 'name' => 'HTTP', 'edit' => true, 'remove' => false]);
        $add('web', 'Port '.$s['https_port'].' of the server · https://'.($s['http3'] ? ', and UDP for HTTP/3' : ''), ['index' => 'https', 'name' => 'HTTPS', 'icon' => 'lock', 'edit' => true, 'remove' => false]);
        foreach ($s['entrypoints'] as $index => $entry) {
            $udp = $entry['protocol'] === 'udp';
            $hostPort = $entry['host_port'] ?? $entry['port'];
            $add('port', ($hostPort !== $entry['port'] ? 'Port '.$hostPort.' of the server → '.$entry['port'] : 'Port '.$entry['port']).' · '.strtoupper($entry['protocol']), [
                'index' => $index, 'name' => $entry['name'], 'edit' => true,
                'details' => [
                    'text' => 'To send this port to a resource, add these labels to the resource, then redeploy it. The last number is the port that the resource listens on.',
                    'title' => 'Container labels',
                    'code' => $udp
                        ? "traefik.udp.routers.{$entry['name']}.entrypoints={$entry['name']}\ntraefik.udp.services.{$entry['name']}.loadbalancer.server.port={$entry['port']}"
                        : "traefik.tcp.routers.{$entry['name']}.rule=HostSNI(`*`)\ntraefik.tcp.routers.{$entry['name']}.entrypoints={$entry['name']}\ntraefik.tcp.services.{$entry['name']}.loadbalancer.server.port={$entry['port']}",
                ],
            ]);
        }
        if ($s['redirect_https']) {
            $add('redirect', 'Every http:// request goes to https://');
        }

        // Certificates: one row for each resolver.
        foreach ($s['resolvers'] as $index => $resolver) {
            $authority = $resolver['ca'] === 'custom' ? (parse_url((string) $resolver['ca_url'], PHP_URL_HOST) ?: 'Your ACME server') : explode(' (', TraefikSettings::CAS[$resolver['ca']] ?? $resolver['ca'])[0];
            $dns = $resolver['challenge'] === 'dns';
            $how = match ($resolver['challenge']) {
                'dns' => 'DNS-01 at '.(TraefikDnsProviders::ALL[$resolver['dns_provider']] ?? 'your DNS provider').'; wildcards work',
                'tls' => 'TLS-ALPN-01 over port 443',
                default => 'HTTP-01 over port 80',
            };
            $first = $s['resolvers'][0]['name'];
            $add('certificates', $authority.' · '.$how, [
                'index' => $index, 'edit' => true, 'remove' => $index > 0, 'name' => $resolver['name'],
                'warn' => $dns && $envKeys === [] ? 'No credentials yet' : null,
                'details' => $dns ? [
                    'text' => 'For one certificate for all subdomains, add these labels to one resource (with its router name and your domain), then redeploy it.',
                    'title' => 'Container labels',
                    'code' => "traefik.http.routers.<router>.tls.certresolver={$resolver['name']}\ntraefik.http.routers.<router>.tls.domains[0].main=example.com\ntraefik.http.routers.<router>.tls.domains[0].sans=*.example.com",
                ] : ($index > 0 ? [
                    'text' => 'Coolify uses the resolver '.$first.' for your domains. To use this one for a resource, add this label to it, then redeploy it.',
                    'title' => 'Container label',
                    'code' => "traefik.http.routers.<router>.tls.certresolver={$resolver['name']}",
                ] : null),
            ]);
        }

        // Protection.
        if (filled($s['rate_limit'])) {
            $add('ratelimit', $s['rate_limit'].' requests a second for one visitor, bursts of '.($s['rate_burst'] ?? $s['rate_limit'] * 2), ['edit' => true]);
        }
        if ($s['security_headers']) {
            $names = array_column($s['headers'], 'name');
            $add('headers', $names === [] ? null : implode(', ', $names), ['edit' => true, 'warn' => $names === [] ? 'No header yet' : null]);
        }
        $add('tls', 'TLS '.self::tlsRange($s), ['edit' => true, 'remove' => false]);
        if ($s['hsts']) {
            $add('hsts', 'For '.self::duration($s['hsts_max_age']).($s['hsts_subdomains'] ? ', with subdomains' : '').($s['hsts_preload'] ? ', preload' : ''), ['edit' => true]);
        }

        // Speed.
        if ($s['http3']) {
            $add('http3', 'On UDP port '.$s['https_port']);
        }
        if ($s['compress']) {
            $add('compress', 'gzip, Brotli or Zstandard, as the browser asks');
        }
        if (in_array('buffering', self::on($s), true)) {
            $add('buffering', implode(' · ', array_filter([
                filled($s['max_body_mb']) ? 'Uploads up to '.$s['max_body_mb'].' MB' : null,
                filled($s['max_header_kb']) ? 'headers up to '.$s['max_header_kb'].' KB' : null,
                $s['h2_streams'] !== 250 ? $s['h2_streams'].' HTTP/2 streams' : null,
            ])), ['edit' => true]);
        }

        // For experts.
        if (filled($s['read_timeout']) || filled($s['write_timeout']) || filled($s['idle_timeout'])) {
            $add('timeouts', collect(['Read' => $s['read_timeout'], 'write' => $s['write_timeout'], 'idle' => $s['idle_timeout']])->filter()->map(fn ($value, $label) => $label.' '.$value)->implode(' · '), ['edit' => true]);
        }
        foreach (self::plugins($s['flags']) as $name => $plugin) {
            $add('plugin', trim(($plugin['module'] ?? '').' '.($plugin['version'] ?? '')), ['index' => $name, 'name' => 'Plugin '.$name, 'edit' => true]);
        }
        foreach ($s['flags'] as $index => $flag) {
            if (! self::isPluginFlag($flag)) {
                // What the option does in plain words; an unknown option shows as it is.
                [$title, $line] = self::optionWords($flag);
                $add('flag', $line, ['index' => $index, 'name' => $title, 'edit' => true]);
            }
        }
        foreach ($s['volumes'] as $index => $volume) {
            $parts = explode(':', $volume);
            $add('volume', 'From '.$parts[0].' on the server'.(end($parts) === 'ro' ? ', read only' : ''), ['index' => $index, 'name' => $parts[1] ?? $volume, 'edit' => true]);
        }
        foreach ($s['ports'] as $index => $port) {
            $add('publish', preg_match('/^(\d+):(\d+)(\/udp)?$/', $port, $m) ? 'Port '.$m[2].' of Traefik · '.(isset($m[3]) ? 'UDP' : 'TCP') : $port,
                ['index' => $index, 'name' => preg_match('/^(\d+):/', $port, $m) ? 'Server port '.$m[1] : 'Published port', 'edit' => true]);
        }
        if ($envKeys !== []) {
            $add('env', implode(', ', $envKeys), ['edit' => true, 'remove' => false, 'name' => count($envKeys) === 1 ? 'Environment variable' : 'Environment variables']);
        }
        if ($s['access_log']) {
            $add('accesslog', 'Every request is written down');
        }
        if ($s['runtime_metrics']) {
            $add('metrics', 'Requests and answers are counted');
        }
        if ($s['dashboard']) {
            $user = $s['dashboard_auth'] ? strstr($s['dashboard_auth'], ':', true) : null;
            $add('dashboard', $user === null ? 'Nobody can open it yet' : (self::dashboardUrl($s) ?? '').' · user '.$user,
                ['edit' => true, 'warn' => $user === null ? 'No user yet' : null]);
        }

        return $rows;
    }
}
