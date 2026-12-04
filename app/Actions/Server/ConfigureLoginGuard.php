<?php

namespace App\Actions\Server;

use App\Models\Server;
use InvalidArgumentException;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Sets the Login Guard of a server (Security › Login Guard): what stops SSH password guessing.
 *
 * fail2ban: installs it when it is missing (apt and dnf; on other systems install it yourself first) and writes the
 * jails of Coolify to a drop-in file. Options as jail.conf(5) and the comments of jail.conf
 * (https://github.com/fail2ban/fail2ban/blob/master/man/jail.conf.5,
 * https://github.com/fail2ban/fail2ban/blob/master/config/jail.conf):
 * - `[sshd]`: enabled, port, backend, maxretry, findtime, bantime, ignoreip (entries split by spaces, CIDR allowed).
 *   The backend is `systemd` when the server has no auth log file (Debian 12 and later, Ubuntu 24.04 and later); on
 *   apt systems that needs the python3-systemd package.
 * - Repeat offenders: `bantime.increment` with `bantime.multipliers` (1, f, f², …: the ban time of the 1st, 2nd, 3rd …
 *   ban of an address; the last one is used after that) and `bantime.maxtime`. "Ban forever after N bans" is the
 *   `[recidive]` jail: it reads the log of fail2ban and bans an address on all ports, without an end (`bantime = -1`),
 *   after N bans in the time that fail2ban keeps its history.
 * - How to block: `banaction`. nftables (`nftables[type=multiport|allports]`) or iptables (`iptables-multiport`,
 *   `iptables-allports`); "auto" takes nftables when the server has `nft`, else iptables. The name is set here and
 *   not left to the default of the system: Debian has iptables as default and does not install it with fail2ban, so
 *   a ban would never reach the firewall. A ban is in the input chain: it blocks the ports of the server itself, not
 *   the ports that Docker publishes (that traffic is forwarded).
 * - History: `dbpurgeage` in /etc/fail2ban/fail2ban.d, 30 days (how long fail2ban remembers the bans of an address;
 *   the default of one day would forget repeat bans after a day).
 * `fail2ban-client reload --restart` applies a changed file and starts the jails again (fail2ban-client(1)); the
 * bans stay.
 *
 * none, external: removes the files of Coolify. fail2ban stays installed, with the defaults of the server.
 *
 * Commands are written for non-root SSH users: each step is one `sh -c` script, so `parseCommandsByLineForSudo()`
 * only puts sudo in front.
 */
class ConfigureLoginGuard
{
    use AsAction;

    public const GUARDS = ['none', 'fail2ban', 'external'];

    public const JAIL_FILE = '/etc/fail2ban/jail.d/coolify-sshd.local';

    public const SERVER_FILE = '/etc/fail2ban/fail2ban.d/coolify.local';

    public const REPEAT_FACTORS = [2, 3, 5, 10];

    /** The longest ban of a repeat offender, in minutes. */
    public const REPEAT_MAX = [1440 => '1 day', 10080 => '1 week', 43200 => '30 days', 525600 => '1 year'];

    /** Ban forever after this number of bans; 0: never. */
    public const FOREVER_AFTER = [0, 3, 5, 10];

    public const FIREWALLS = ['auto', 'nftables', 'iptables'];

    public const BLOCK = ['ports', 'all'];

    /** How long fail2ban keeps the bans of an address, in days: repeat bans count inside this time. */
    public const HISTORY_DAYS = 30;

    public const DEFAULTS = [
        'max_retry' => 5, 'find_minutes' => 10, 'ban_minutes' => 60,
        'repeat' => true, 'repeat_factor' => 2, 'repeat_max_minutes' => 10080, 'forever_after' => 0,
        'firewall' => 'auto', 'block' => 'ports',
        'ignore' => [],
    ];

    public function handle(Server $server, string $guard, array $settings = []): void
    {
        if (! in_array($guard, self::GUARDS, true)) {
            throw new InvalidArgumentException("Unknown Login Guard: {$guard}.");
        }
        $current = $server->settings->login_guard;

        if ($guard === 'fail2ban') {
            $settings = self::normalize($settings);
            $result = $server->settings->exposure_check_result;
            // Never ban Coolify: its address, as the server saw it at the last check.
            $coolify = is_array($result) ? ($result['self'] ?? null) : null;
            $ports = is_array($result) ? ($result['ssh']['port'] ?? []) : [];
            instant_remote_process(self::enableCommands($settings, $ports ?: [(string) $server->port], $coolify), $server, timeout: 300);
        } elseif ($current === 'fail2ban') {
            instant_remote_process(self::disableCommands(), $server, timeout: 60);
        }

        $server->settings->forceFill([
            'login_guard' => $guard,
            'login_guard_settings' => $guard === 'fail2ban' ? $settings : $server->settings->login_guard_settings,
        ])->save();
    }

    /**
     * The settings with every key, each value in its limits. A wrong address or choice throws.
     *
     * @return array{max_retry: int, find_minutes: int, ban_minutes: int, repeat: bool, repeat_factor: int, repeat_max_minutes: int, forever_after: int, firewall: string, block: string, ignore: list<string>}
     */
    public static function normalize(array $settings): array
    {
        $settings = [...self::DEFAULTS, ...$settings];
        $ignore = [];
        foreach ((array) $settings['ignore'] as $entry) {
            $entry = trim((string) $entry);
            if ($entry === '') {
                continue;
            }
            if (! self::validAddress($entry)) {
                throw new InvalidArgumentException("\"{$entry}\" is not an IP address or a network (for example 203.0.113.5 or 10.0.0.0/8).");
            }
            $ignore[] = $entry;
        }
        $choice = function (string $key, array $allowed) use ($settings) {
            $value = is_numeric($settings[$key]) ? (int) $settings[$key] : $settings[$key];
            if (! in_array($value, $allowed, true)) {
                throw new InvalidArgumentException("Unknown value for {$key}.");
            }

            return $value;
        };

        return [
            'max_retry' => max(1, min(20, (int) $settings['max_retry'])),
            'find_minutes' => max(1, min(1440, (int) $settings['find_minutes'])),
            'ban_minutes' => max(1, min(43200, (int) $settings['ban_minutes'])),
            'repeat' => (bool) $settings['repeat'],
            'repeat_factor' => $choice('repeat_factor', self::REPEAT_FACTORS),
            'repeat_max_minutes' => $choice('repeat_max_minutes', array_keys(self::REPEAT_MAX)),
            'forever_after' => $choice('forever_after', self::FOREVER_AFTER),
            'firewall' => $choice('firewall', self::FIREWALLS),
            'block' => $choice('block', self::BLOCK),
            'ignore' => array_values(array_unique($ignore)),
        ];
    }

    /** An IPv4 or IPv6 address, with an optional prefix length (CIDR). */
    public static function validAddress(string $entry): bool
    {
        [$address, $prefix] = array_pad(explode('/', $entry, 2), 2, null);
        if (filter_var($address, FILTER_VALIDATE_IP) === false) {
            return false;
        }
        $max = str_contains($address, ':') ? 128 : 32;

        return $prefix === null || (ctype_digit($prefix) && (int) $prefix <= $max);
    }

    /**
     * The jail file. The server replaces `__BACKEND__` (auto with an auth log file, else systemd) and
     * `__BANACTION__` / `__BANACTION_ALL__` (the ban action of the firewall: for the ports of the jail, for all ports).
     *
     * @param  list<string>  $ports
     */
    public static function jail(array $settings, array $ports, ?string $coolify): string
    {
        $ports = implode(',', array_filter($ports, fn ($port) => ctype_digit((string) $port))) ?: 'ssh';
        $ignore = implode(' ', array_unique(array_filter(['127.0.0.1/8', '::1', $coolify !== null && self::validAddress($coolify) ? $coolify : null, ...$settings['ignore']])));
        $lines = [
            '# Managed by Coolify (Security > Login Guard). Coolify overwrites changes to this file.',
            '[sshd]',
            'enabled = true',
            "port = {$ports}",
            'backend = __BACKEND__',
            "maxretry = {$settings['max_retry']}",
            "findtime = {$settings['find_minutes']}m",
            "bantime = {$settings['ban_minutes']}m",
        ];
        if ($settings['repeat']) {
            // The ban time of the 1st, 2nd, 3rd … ban, as a multiple of bantime; never more than maxtime.
            $multipliers = implode(' ', array_map(fn (int $power) => $settings['repeat_factor'] ** $power, range(0, 11)));
            array_push($lines, 'bantime.increment = true', "bantime.multipliers = {$multipliers}", "bantime.maxtime = {$settings['repeat_max_minutes']}m");
        } else {
            $lines[] = 'bantime.increment = false';
        }
        array_push($lines, 'banaction = '.($settings['block'] === 'all' ? '__BANACTION_ALL__' : '__BANACTION__'), "ignoreip = {$ignore}");

        // "Ban forever after N bans" does not depend on the growth of the ban time.
        if ($settings['forever_after'] > 0) {
            array_push($lines,
                '',
                '# Repeat offenders: the bans in the log of fail2ban. After this number of bans, a ban without an end.',
                '[recidive]',
                'enabled = true',
                'backend = auto',
                'filter = recidive',
                'logpath = /var/log/fail2ban.log',
                "maxretry = {$settings['forever_after']}",
                'findtime = '.self::HISTORY_DAYS.'d',
                'bantime = -1',
                'bantime.increment = false',
                'banaction = __BANACTION_ALL__',
                "ignoreip = {$ignore}",
            );
        }

        return implode("\n", $lines)."\n";
    }

    /**
     * @param  list<string>  $ports
     * @return list<string>
     */
    public static function enableCommands(array $settings, array $ports, ?string $coolify): array
    {
        $file = self::JAIL_FILE;
        $serverFile = self::SERVER_FILE;
        $jail = base64_encode(self::jail($settings, $ports, $coolify));
        $history = base64_encode("# Managed by Coolify (Security > Login Guard).\n[DEFAULT]\ndbpurgeage = ".self::HISTORY_DAYS."d\n");
        $historySeconds = self::HISTORY_DAYS * 86400;
        $firewall = $settings['firewall'];

        $commands = [
            // apt: fail2ban, the journal reader, and nftables when the server has no firewall tool. dnf: fail2ban, from EPEL on the RHEL family.
            "sh -c 'if command -v apt-get >/dev/null 2>&1; then { command -v fail2ban-client >/dev/null 2>&1 && python3 -c \"import systemd.journal\" 2>/dev/null; } || { apt-get update -qq && DEBIAN_FRONTEND=noninteractive apt-get install -y fail2ban python3-systemd; }; "
                .'command -v nft >/dev/null 2>&1 || command -v iptables >/dev/null 2>&1 || DEBIAN_FRONTEND=noninteractive apt-get install -y nftables; '
                .'elif command -v fail2ban-client >/dev/null 2>&1; then true; '
                .'elif command -v dnf >/dev/null 2>&1; then dnf install -y fail2ban || { dnf install -y epel-release && dnf install -y fail2ban; }; '
                ."else echo \"fail2ban is not installed. Install it on the server, then try again.\" >&2; exit 1; fi'",
            'mkdir -p '.dirname($file).' '.dirname($serverFile),
            // The jail file, with the log backend and the ban action of the firewall of this server.
            "sh -c 'b=systemd; if [ -f /var/log/auth.log ] || [ -f /var/log/secure ]; then b=auto; fi; "
                ."fw={$firewall}; if [ \"\$fw\" = auto ]; then if command -v nft >/dev/null 2>&1; then fw=nftables; else fw=iptables; fi; fi; "
                .'if [ "$fw" = nftables ]; then command -v nft >/dev/null 2>&1 || { echo "nftables (the nft command) is not on the server. Choose another firewall." >&2; exit 1; }; p="nftables[type=multiport]"; a="nftables[type=allports]"; '
                .'else command -v iptables >/dev/null 2>&1 || { echo "iptables is not on the server. Choose another firewall." >&2; exit 1; }; p=iptables-multiport; a=iptables-allports; fi; '
                ."echo {$jail} | base64 -d | sed -e \"s/__BACKEND__/\$b/\" -e \"s/__BANACTION_ALL__/\$a/\" -e \"s/__BANACTION__/\$p/\" | tee {$file} > /dev/null'",
            "sh -c 'echo {$history} | base64 -d | tee {$serverFile} > /dev/null'",
            "chmod 644 {$file} {$serverFile}",
            // Starts at boot (systemd), and starts now when it does not run yet: a start of a running server is an error.
            "sh -c 'systemctl enable fail2ban >/dev/null 2>&1; fail2ban-client ping >/dev/null 2>&1 || systemctl start fail2ban >/dev/null 2>&1 || service fail2ban start >/dev/null 2>&1 || { mkdir -p /var/run/fail2ban && fail2ban-client start >/dev/null; }'",
            // The jails start again with the new settings and get their bans back from the database. A reload without
            // a restart leaves a jail without a ban action when the firewall changed (seen with fail2ban 1.0.2).
            "sh -c 'fail2ban-client reload --restart >/dev/null || systemctl restart fail2ban'",
            // The history time applies at once (the file applies it after a restart).
            "sh -c 'fail2ban-client set dbpurgeage {$historySeconds} >/dev/null'",
            // Fails with the error of fail2ban when the jail did not start.
            'fail2ban-client status sshd',
        ];
        if ($settings['forever_after'] > 0) {
            // The recidive jail reads the log file of fail2ban: it cannot work when fail2ban logs elsewhere.
            $commands[] = "sh -c 'case \"\$(fail2ban-client get logtarget)\" in */var/log/fail2ban.log*) ;; *) echo \"fail2ban does not write to /var/log/fail2ban.log on this server, so it cannot count the bans of an address. Set Ban forever after to Never.\" >&2; exit 1;; esac'";
            $commands[] = 'fail2ban-client status recidive';
        }

        return $commands;
    }

    /**
     * @return list<string>
     */
    public static function disableCommands(): array
    {
        return [
            'rm -f '.self::JAIL_FILE.' '.self::SERVER_FILE,
            "sh -c 'command -v fail2ban-client >/dev/null 2>&1 && fail2ban-client reload >/dev/null 2>&1; true'",
        ];
    }
}
