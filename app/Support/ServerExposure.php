<?php

namespace App\Support;

use App\Models\Server;
use App\Models\ServiceApplication;
use App\Models\ServiceDatabase;
use Illuminate\Support\Carbon;

/**
 * What other machines can reach on a server, how they can log in and who is logged in, from the last exposure check
 * (App\Actions\Server\CheckExposure). The rules (which ports are a risk, what to do) are here, not in the check, so a
 * new rule applies without a new check.
 */
class ServerExposure
{
    /** Ports with a well-known service. */
    public const SERVICES = [
        21 => 'FTP', 22 => 'SSH', 25 => 'SMTP', 53 => 'DNS', 80 => 'HTTP', 443 => 'HTTPS', 1194 => 'OpenVPN',
        1433 => 'SQL Server', 2375 => 'Docker API', 2376 => 'Docker API (TLS)', 3306 => 'MySQL', 3389 => 'RDP',
        5432 => 'PostgreSQL', 5900 => 'VNC', 5984 => 'CouchDB', 6379 => 'Redis', 8123 => 'ClickHouse',
        9042 => 'Cassandra', 9200 => 'Elasticsearch', 11211 => 'Memcached', 27017 => 'MongoDB', 51820 => 'WireGuard',
    ];

    /** Database ports: open to all networks, anyone can try passwords or read data without one. */
    public const DATABASE_PORTS = [1433, 3306, 5432, 5984, 6379, 8123, 9042, 9200, 11211, 27017];

    /** The containers of Coolify itself. */
    private const COOLIFY_CONTAINERS = [
        'coolify' => 'Coolify', 'coolify-proxy' => 'Coolify proxy', 'coolify-db' => 'Coolify database',
        'coolify-redis' => 'Coolify Redis', 'coolify-realtime' => 'Coolify realtime', 'coolify-sentinel' => 'Sentinel',
    ];

    /** Where a port can be reached from, by its bind address. */
    public const SCOPES = [
        'all' => 'All networks', 'public' => 'Public address', 'private' => 'Private network', 'vpn' => 'VPN',
        'local' => 'This server only',
    ];

    /**
     * A row per port: listeners and Docker-published ports with the same protocol, port and scope are one row.
     * State: fail (a risk), warn, open (reachable from other machines) or local. Sorted by risk, then reach, then port.
     *
     * @return list<array{proto: string, port: int, scope: string, addresses: list<string>, service: ?string, owner: ?string, href: ?string, docker: bool, state: string, note: ?string}>
     */
    public static function ports(Server $server): array
    {
        $result = $server->settings->exposure_check_result;
        if (! is_array($result)) {
            return [];
        }
        $ssh = $result['ssh'] ?? null;
        $sshPorts = array_map('intval', $ssh['port'] ?? [22]);
        $passwordLogin = ($ssh['passwordauthentication'] ?? 'no') === 'yes';
        $firewall = $result['firewall'] ?? null;
        $sshGuarded = self::sshGuarded($server);
        $owners = [];

        $rows = [];
        $add = function (string $proto, string $address, ?string $interface, int $port, ?string $process, ?string $container) use (&$rows) {
            $scope = self::scope($address, $interface);
            $key = "$proto/$port/$scope";
            $rows[$key] ??= ['proto' => $proto, 'port' => $port, 'scope' => $scope, 'addresses' => [], 'process' => null, 'container' => null];
            $rows[$key]['addresses'][] = $address;
            $rows[$key]['process'] ??= $process;
            $rows[$key]['container'] ??= $container;
        };
        $published = collect($result['published'] ?? []);
        foreach ($result['listeners'] ?? [] as $listener) {
            $container = $listener['process'] === 'docker-proxy' || $listener['process'] === null
                ? $published->first(fn ($p) => $p['proto'] === $listener['proto'] && $p['port'] === $listener['port'])['container'] ?? null
                : null;
            $add($listener['proto'], $listener['address'], $listener['interface'] ?? null, $listener['port'], $listener['process'], $container);
        }
        // Without the Docker userland proxy, published ports have no listener: they are only firewall (NAT) rules.
        foreach ($published as $p) {
            $scope = self::scope($p['address'], null);
            if (! isset($rows["{$p['proto']}/{$p['port']}/$scope"])) {
                $add($p['proto'], $p['address'], null, $p['port'], null, $p['container']);
            }
        }

        $rows = collect($rows)->map(function (array $row) use ($server, $sshPorts, $passwordLogin, $sshGuarded, $firewall, &$owners) {
            $exposed = in_array($row['scope'], ['all', 'public'], true);
            $docker = $row['container'] !== null;
            [$owner, $href, $isPublicDatabase] = $owners[$row['container'] ?? '-'] ??= self::owner($server, $row['container']);
            $service = self::SERVICES[$row['port']] ?? (in_array($row['port'], $sshPorts, true) && $row['proto'] === 'tcp' ? 'SSH' : null);
            [$state, $note] = match (true) {
                $row['scope'] === 'local' => ['local', null],
                // A private network or a VPN: other machines there can connect, but the risk rules are for all networks.
                ! $exposed => ['open', null],
                $row['port'] === 2375 && $row['proto'] === 'tcp' => ['fail', 'Anyone can control Docker: close the port or use TLS'],
                in_array($row['port'], self::DATABASE_PORTS, true) => ['fail', $isPublicDatabase
                    ? 'Turn off Public in its settings, or limit it in a firewall'
                    : 'Bind it to 127.0.0.1, or block the port in a firewall'],
                $row['container'] === 'coolify-proxy' && $row['port'] === 8080 => ['warn', 'Proxy dashboard: close it when not in use'],
                $service === 'SSH' && $passwordLogin && ! $sshGuarded => ['warn', 'Password login is on: use keys only or a Login Guard'],
                $docker && $firewall !== null && $firewall !== 'iptables' => ['warn', "Docker publishes it past the {$firewall} rules"],
                default => ['open', null],
            };

            return [
                'proto' => $row['proto'], 'port' => $row['port'], 'scope' => $row['scope'],
                'addresses' => array_values(array_unique($row['addresses'])), 'service' => $service,
                'owner' => $owner ?? $row['process'], 'href' => $href, 'docker' => $docker, 'state' => $state, 'note' => $note,
            ];
        });

        $rank = ['fail' => 0, 'warn' => 1, 'open' => 2, 'local' => 3];

        return $rows->sortBy([
            fn ($a, $b) => $rank[$a['state']] <=> $rank[$b['state']],
            fn ($a, $b) => array_search($a['scope'], array_keys(self::SCOPES)) <=> array_search($b['scope'], array_keys(self::SCOPES)),
            fn ($a, $b) => $a['port'] <=> $b['port'],
            fn ($a, $b) => $a['proto'] <=> $b['proto'],
        ])->values()->all();
    }

    /** The types of an SSH session: label and icon. */
    public const SESSION_TYPES = [
        'interactive' => ['Interactive', 'browser-terminal'], 'commands' => ['Commands', 'code'],
        'sftp' => ['SFTP', 'folder'], 'tunnel' => ['Tunnel', 'link'],
    ];

    /**
     * The open SSH sessions at the last check: what needs a look first (a key that is not in authorized_keys, a
     * password login), then the newest first, the connection of Coolify last.
     * `auth.state`: coolify (the key of Coolify), key, unknown-key (a key that is not in authorized_keys any more),
     * password, or unknown (the SSH log has no line for this login).
     * `coolify`: logged in with the key of Coolify, or (without a log line) a connection without a terminal from the
     * address of Coolify.
     *
     * @return list<array{pid: int, user: string, from: ?string, port: ?int, scope: ?string, terminal: ?string, type: string, idle: ?int, running: ?string, since: ?Carbon, coolify: bool, auth: array{state: string, label: string, fingerprint: ?string}}>
     */
    public static function sessions(Server $server): array
    {
        $result = $server->settings->exposure_check_result;
        $checkedAt = $server->settings->exposure_checked_at;
        $self = is_array($result) ? ($result['self'] ?? null) : null;
        $print = fn (?string $fingerprint) => $fingerprint === null ? null : rtrim(str($fingerprint)->after('SHA256:')->value(), '=');
        $coolifyKey = $print($server->privateKey?->fingerprint);
        $rank = ['unknown-key' => 0, 'password' => 1, 'key' => 2, 'unknown' => 2, 'coolify' => 3];

        return collect(is_array($result) ? ($result['sessions'] ?? []) : [])
            ->map(function (array $session) use ($checkedAt, $self, $print, $coolifyKey) {
                $auth = $session['auth'] ?? null;
                $fingerprint = $auth['fingerprint'] ?? null;
                $from = $session['from'] ?? null;
                $terminal = $session['tty'] ?? null;
                $state = match (true) {
                    $auth === null => 'unknown',
                    $fingerprint !== null && $coolifyKey !== null && $print($fingerprint) === $coolifyKey => 'coolify',
                    $fingerprint !== null && ($auth['key'] ?? null) === null => 'unknown-key',
                    $fingerprint !== null => 'key',
                    default => 'password',
                };
                $coolify = $state === 'coolify' || ($state === 'unknown' && $terminal === null && $self !== null && $from === $self);

                return [
                    'pid' => (int) ($session['pid'] ?? 0),
                    'user' => $session['user'],
                    'from' => $from,
                    'port' => $session['port'] ?? null,
                    'scope' => $from === null ? null : ['local' => 'This server', 'private' => 'Private network', 'vpn' => 'VPN', 'public' => 'Public address'][self::scope($from, null)] ?? null,
                    'terminal' => $terminal,
                    'type' => $session['type'] ?? ($terminal ? 'interactive' : 'commands'),
                    'idle' => $session['idle'] ?? null,
                    'running' => $session['running'] ?? null,
                    'since' => $checkedAt?->copy()->subSeconds((int) ($session['seconds'] ?? 0)),
                    'coolify' => $coolify,
                    'auth' => [
                        'state' => $coolify ? 'coolify' : $state,
                        'label' => match (true) {
                            $coolify => 'Coolify key',
                            $state === 'key' => filled($auth['key']) ? $auth['key'] : 'SSH key',
                            $state === 'unknown-key' => 'Unknown key',
                            $state === 'password' => 'Password',
                            default => 'Not in the log',
                        },
                        // "SHA256:Kp7d…9Qe": enough to compare with `ssh-keygen -lf`.
                        'fingerprint' => $fingerprint === null ? null : 'SHA256:'.substr($print($fingerprint), 0, 4).'…'.substr($print($fingerprint), -3),
                    ],
                ];
            })
            ->sortBy([
                fn (array $a, array $b) => $rank[$a['auth']['state']] <=> $rank[$b['auth']['state']],
                fn (array $a, array $b) => $b['since'] <=> $a['since'],
            ])->values()->all();
    }

    /**
     * How someone can log in over SSH, or null when the check did not read the SSH settings.
     *
     * @return array{keys: bool, password: bool, root: string, ports: list<string>, failed_logins: ?int}|null
     */
    public static function ssh(Server $server): ?array
    {
        $result = $server->settings->exposure_check_result;
        $ssh = is_array($result) ? ($result['ssh'] ?? null) : null;
        if ($ssh === null) {
            return null;
        }

        return [
            'keys' => ($ssh['pubkeyauthentication'] ?? 'yes') !== 'no',
            'password' => ($ssh['passwordauthentication'] ?? 'no') === 'yes' || ($ssh['kbdinteractiveauthentication'] ?? 'no') === 'yes',
            // yes, no, prohibit-password (also printed as without-password) or forced-commands-only.
            'root' => $ssh['permitrootlogin'] ?? 'prohibit-password',
            'ports' => $ssh['port'] ?? ['22'],
            'failed_logins' => $result['failed_logins'] ?? null,
        ];
    }

    /**
     * fail2ban on the server at the last check.
     *
     * @return array{installed: bool, running: bool, jail: bool, total_banned: ?int, jails: list<string>, banned: list<array{ip: string, jail: string, since: ?string, until: ?string, permanent: bool, failures: ?int, count: ?int, match: ?string}>}
     */
    public static function fail2ban(Server $server): array
    {
        $result = $server->settings->exposure_check_result;

        return [
            'installed' => false, 'running' => false, 'jail' => false, 'total_banned' => null, 'jails' => [], 'banned' => [],
            ...(is_array($result) && is_array($result['fail2ban'] ?? null) ? $result['fail2ban'] : []),
        ];
    }

    /**
     * True when the Login Guard of the server covers password guessing: an external firewall (the user said so), or
     * fail2ban that runs with the sshd jail.
     */
    public static function sshGuarded(Server $server): bool
    {
        $guard = $server->settings->login_guard;
        $fail2ban = self::fail2ban($server);

        return $guard === 'external' || ($guard === 'fail2ban' && $fail2ban['running'] && $fail2ban['jail']);
    }

    public static function scope(string $address, ?string $interface): string
    {
        $address = strtolower($address);

        return match (true) {
            $interface === 'lo', str_starts_with($address, '127.'), $address === '::1' => 'local',
            in_array($address, ['*', '0.0.0.0', '::'], true) => 'all',
            (bool) preg_match('/^(10\.|192\.168\.|172\.(1[6-9]|2\d|3[01])\.|169\.254\.|f[cd][0-9a-f]{2}:|fe80:)/', $address) => 'private',
            (bool) preg_match('/^100\.(6[4-9]|[7-9]\d|1[01]\d|12[0-7])\./', $address) => 'vpn',
            default => 'public',
        };
    }

    /**
     * The Coolify resource (or Coolify itself) behind a container: [name, link, public database?].
     *
     * @return array{0: ?string, 1: ?string, 2: bool}
     */
    private static function owner(Server $server, ?string $container): array
    {
        if ($container === null) {
            return [null, null, false];
        }
        if (isset(self::COOLIFY_CONTAINERS[$container])) {
            $href = $container === 'coolify-proxy' ? route('server.proxy', ['server_uuid' => $server->uuid]) : null;

            return [self::COOLIFY_CONTAINERS[$container], $href, false];
        }
        // Coolify names containers after the resource UUID: "<uuid>", "<uuid>-<time>" or "<name>-<service uuid>".
        if (preg_match_all('/(?:^|-)([a-z0-9]{24})(?=-|$)/', $container, $m)) {
            foreach ($m[1] as $uuid) {
                $resource = getResourceByUuid($uuid, $server->team_id);
                if ($resource !== null) {
                    $parent = $resource instanceof ServiceApplication || $resource instanceof ServiceDatabase ? $resource->service : $resource;

                    return [$resource->name, method_exists($parent, 'link') ? $parent->link() : null, (bool) ($resource->is_public ?? false)];
                }
            }
        }

        return [$container, null, false];
    }
}
