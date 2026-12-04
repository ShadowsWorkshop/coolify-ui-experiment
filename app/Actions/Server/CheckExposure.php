<?php

namespace App\Actions\Server;

use App\Models\Server;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Reads what other machines can reach on a server, and who is logged in: the listening ports (`ss`), the ports
 * Docker publishes, the SSH login settings (`sshd -T`), the open SSH sessions (processes, sockets, the SSH log and
 * authorized_keys), the firewall, fail2ban and the failed SSH logins of the last 24 hours. Only reads; saves the raw result in server_settings.exposure_check_result.
 * App\Support\ServerExposure reads it for Security › Overview and Security › Login Guard.
 */
class CheckExposure
{
    use AsAction;

    /**
     * One script, sections split by "@@name" lines. The script runs with `bash -se`, so each command ends in
     * `|| true`: a tool that is not installed must not stop the check. `echo` lines get no sudo, so
     * $SSH_CONNECTION (the address of Coolify, as the server sees it) is still set.
     */
    public const COMMANDS = [
        'echo @@self',
        'echo "$SSH_CONNECTION"',
        'echo @@ss',
        'command -v ss || true',
        'echo @@listen',
        'ss -tulnpH 2>/dev/null || true',
        'echo @@docker',
        "docker ps --format '{{.Names}}\t{{.Ports}}' 2>/dev/null || true",
        'echo @@sshd',
        'sshd -T 2>/dev/null || true',
        'echo @@ufw',
        'ufw status 2>/dev/null || true',
        'echo @@firewalld',
        'firewall-cmd --state 2>/dev/null || true',
        'echo @@iptables',
        'iptables -S INPUT 2>/dev/null || true',
        'echo @@journal',
        'command -v journalctl || true',
        'echo @@failed',
        "journalctl -t sshd -t sshd-session --since -24h --no-pager -q -o cat 2>/dev/null | grep -cE 'Failed password|Invalid user|authentication failure' || true",
        'echo @@now',
        "date '+%s %Y-%m-%d %H:%M:%S'",
        'echo @@procs',
        'ps -eo pid=,ppid=,tty=,stat=,etimes=,args= 2>/dev/null | cut -c1-220 || true',
        'echo @@sockets',
        "ss -Htanp 2>/dev/null | grep -E '\"sshd(-session)?\"' || true",
        'echo @@pts',
        "stat -c '%n %X' /dev/pts/* 2>/dev/null || true",
        'echo @@accepted',
        "journalctl -t sshd -t sshd-session --since -30d --no-pager -q -o cat 2>/dev/null | grep 'Accepted ' | tail -n 400 || true",
        "sh -c 'grep -h \"Accepted \" /var/log/auth.log /var/log/secure 2>/dev/null | tail -n 400; true'",
        'echo @@keys',
        "sh -c 'for f in /root/.ssh/authorized_keys /home/*/.ssh/authorized_keys; do [ -f \"\$f\" ] && ssh-keygen -lf \"\$f\" 2>/dev/null; done; true'",
        'echo @@fail2ban',
        'command -v fail2ban-client || true',
        'echo @@ping',
        'fail2ban-client ping 2>/dev/null || true',
        'echo @@jail',
        'fail2ban-client status sshd 2>/dev/null || true',
        'echo @@banned',
        self::BAN_LIST_READER,
        'echo @@bandb',
        self::BAN_DATABASE_READER,
        'echo @@end',
    ];

    /** Each jail of fail2ban ("#jail sshd 3600": its name and ban time), then its banned addresses with their times. */
    public const BAN_LIST_READER = "sh -c 'for j in \$(fail2ban-client status 2>/dev/null | sed -n \"s/.*Jail list:[[:space:]]*//p\" | tr -d \",\"); do echo \"#jail \$j \$(fail2ban-client get \"\$j\" bantime 2>/dev/null)\"; fail2ban-client get \"\$j\" banip --with-time 2>/dev/null; done; true'";

    /**
     * The bans in the database of fail2ban (table bips: one row per banned address and jail), one JSON object per
     * line: when and for how long (a manual ban can have another time than the jail), the failures before the ban,
     * the number of bans of the address that fail2ban remembers, and the last log line that matched. fail2ban needs
     * python3, so it is there.
     */
    public const BAN_DATABASE_READER = 'python3 -c \'import sqlite3,json;c=sqlite3.connect("file:/var/lib/fail2ban/fail2ban.sqlite3?mode=ro",uri=True);f=lambda r,d:print(json.dumps({"ip":r[0],"jail":r[1],"at":r[2],"time":r[3],"count":max(r[4],r[6]),"failures":d.get("failures"),"match":(lambda m:("".join(m[-1]) if isinstance(m[-1],list) else m[-1]) if m else None)(d.get("matches") or [])}));[f(r,json.loads(r[5] or "{}")) for r in c.execute("select b.ip,b.jail,b.timeofban,b.bantime,b.bancount,b.data,(select count(*) from bans h where h.ip=b.ip and h.jail=b.jail) from bips b")]\' 2>/dev/null || true';

    public function handle(Server $server): void
    {
        $settings = $server->settings;
        try {
            $output = (string) instant_remote_process(self::COMMANDS, $server, timeout: 30);
            $settings->forceFill([
                'exposure_check_result' => self::parse($output),
                'exposure_check_error' => null,
                'exposure_checked_at' => now(),
            ])->save();
        } catch (\Throwable $e) {
            $settings->forceFill(['exposure_check_error' => str($e->getMessage())->limit(500)->value(), 'exposure_checked_at' => now()])->save();
        }
    }

    /**
     * @return array{self: ?string, has_ss: bool, listeners: list<array{proto: string, address: string, interface: ?string, port: int, process: ?string}>, published: list<array{proto: string, address: string, port: int, container: string}>, ssh: ?array<string, string|list<string>>, firewall: ?string, failed_logins: ?int, sessions: list<array{pid: int, user: string, tty: ?string, seconds: int, from: ?string, port: ?int, type: string, idle: ?int, running: ?string, auth: ?array{method: string, fingerprint: ?string, key: ?string}}>, fail2ban: array{installed: bool, running: bool, jail: bool, total_banned: ?int, jails: list<string>, banned: list<array{ip: string, jail: string, since: ?string, until: ?string, permanent: bool, failures: ?int, count: ?int, match: ?string}>}}
     */
    public static function parse(string $output): array
    {
        $sections = [];
        $current = null;
        foreach (preg_split('/\R/', $output) as $line) {
            if (preg_match('/^@@(\w+)$/', trim($line), $m)) {
                $current = $m[1];
                $sections[$current] = [];

                continue;
            }
            if ($current !== null && trim($line) !== '') {
                $sections[$current][] = rtrim($line);
            }
        }

        return [
            'self' => explode(' ', trim($sections['self'][0] ?? ''))[0] ?: null,
            'has_ss' => filled($sections['ss'] ?? []),
            'listeners' => self::listeners($sections['listen'] ?? []),
            'published' => self::published($sections['docker'] ?? []),
            'ssh' => self::ssh($sections['sshd'] ?? []),
            'firewall' => self::firewall($sections),
            'failed_logins' => filled($sections['journal'] ?? []) && is_numeric($sections['failed'][0] ?? null) ? (int) $sections['failed'][0] : null,
            'sessions' => self::sessions($sections, array_map('intval', self::ssh($sections['sshd'] ?? [])['port'] ?? [22])),
            'fail2ban' => self::fail2ban($sections),
        ];
    }

    /** `ss -tulnpH`: "tcp LISTEN 0 4096 0.0.0.0:5432 0.0.0.0:* users:(("docker-proxy",pid=1,fd=8))". */
    private static function listeners(array $lines): array
    {
        $listeners = [];
        foreach ($lines as $line) {
            $columns = preg_split('/\s+/', trim($line));
            if (count($columns) < 5 || ! preg_match('/^(.*):(\d+)$/', $columns[4], $m)) {
                continue;
            }
            [$address, $interface] = array_pad(explode('%', trim($m[1], '[]'), 2), 2, null);
            preg_match('/users:\(\("([^"]+)"/', $line, $process);
            $listeners[] = [
                'proto' => str_starts_with($columns[0], 'udp') ? 'udp' : 'tcp',
                'address' => $address === '' ? '*' : $address,
                'interface' => $interface,
                'port' => (int) $m[2],
                'process' => $process[1] ?? null,
            ];
        }

        return $listeners;
    }

    /** `docker ps`: "coolify-db\t0.0.0.0:5432->5432/tcp, [::]:6001-6002->6001-6002/tcp, 9000/tcp". */
    private static function published(array $lines): array
    {
        $published = [];
        foreach ($lines as $line) {
            [$container, $ports] = array_pad(explode("\t", $line, 2), 2, '');
            preg_match_all('/(\[[^\]]*\]|[\d.:a-f*]*):(\d+)(?:-(\d+))?->[\d-]+\/(tcp|udp)/i', $ports, $matches, PREG_SET_ORDER);
            foreach ($matches as $m) {
                $last = min((int) ($m[3] ?: $m[2]), (int) $m[2] + 100);
                for ($port = (int) $m[2]; $port <= $last; $port++) {
                    $published[] = ['proto' => strtolower($m[4]), 'address' => trim($m[1], '[]') ?: '*', 'port' => $port, 'container' => trim($container)];
                }
            }
        }

        return $published;
    }

    /** `sshd -T`: "key value" lines; only the login settings. */
    private static function ssh(array $lines): ?array
    {
        $ssh = [];
        foreach ($lines as $line) {
            [$key, $value] = array_pad(explode(' ', trim($line), 2), 2, '');
            if ($key === 'port') {
                $ssh['port'][] = $value;
            } elseif (in_array($key, ['permitrootlogin', 'passwordauthentication', 'kbdinteractiveauthentication', 'pubkeyauthentication'], true)) {
                $ssh[$key] = $value;
            }
        }

        return $ssh === [] ? null : $ssh;
    }

    /** The first firewall that filters incoming traffic: ufw, firewalld, or iptables INPUT rules that drop or reject. */
    private static function firewall(array $sections): ?string
    {
        return match (true) {
            str_contains(implode("\n", $sections['ufw'] ?? []), 'Status: active') => 'ufw',
            trim($sections['firewalld'][0] ?? '') === 'running' => 'firewalld',
            (bool) preg_grep('/^-P INPUT (DROP|REJECT)|-j (DROP|REJECT)\b/', $sections['iptables'] ?? []) => 'iptables',
            default => null,
        };
    }

    /**
     * The open SSH sessions, from the process list: "9813 611 ? Ss 4200 sshd: root@notty" or, with OpenSSH 9.8 and
     * later, "258413 258360 ? S 61 sshd-session: deploy@pts/0". For each session:
     * - the address and port of the other side: the `ss` line with its process ID
     *   ("ESTAB 0 0 192.168.1.99:22 203.0.113.77:40022 users:(("sshd-session",pid=258413,fd=7),…)");
     * - how it logged in: the "Accepted publickey for deploy from 203.0.113.77 port 40022 ssh2: ED25519 SHA256:…"
     *   line of the SSH log with the same user, address and port, and the comment of that key in authorized_keys
     *   (`ssh-keygen -lf`: "256 SHA256:… deploy@laptop (ED25519)");
     * - its type: interactive (a terminal), sftp, tunnel (no command, but more sockets than the SSH connection) or
     *   commands; what it runs; and how long the terminal had no input (the access time of /dev/pts/N).
     *
     * @param  list<int>  $sshPorts
     */
    private static function sessions(array $sections, array $sshPorts): array
    {
        $processes = [];
        $children = [];
        foreach ($sections['procs'] ?? [] as $line) {
            if (preg_match('/^\s*(\d+)\s+(\d+)\s+(\S+)\s+(\S+)\s+(\d+)\s+(.*)$/', $line, $m)) {
                $processes[(int) $m[1]] = ['pid' => (int) $m[1], 'tty' => $m[3], 'stat' => $m[4], 'seconds' => (int) $m[5], 'args' => trim($m[6])];
                $children[(int) $m[2]][] = (int) $m[1];
            }
        }
        $descendants = function (int $pid) use (&$descendants, $children, $processes): array {
            $all = [];
            foreach ($children[$pid] ?? [] as $child) {
                $all = [...$all, $processes[$child], ...$descendants($child)];
            }

            return $all;
        };

        // The sockets of each sshd process: the SSH connection itself (client) and any other (a tunnel).
        $client = [];
        $extra = [];
        foreach ($sections['sockets'] ?? [] as $line) {
            if (! preg_match('/^(\S+)\s+\d+\s+\d+\s+(\S+):(\S+)\s+(\S+):(\S+)\s+users:(.*)$/', trim($line), $m) || ! preg_match_all('/pid=(\d+)/', $m[6], $pids)) {
                continue;
            }
            foreach ($pids[1] as $pid) {
                if ($m[1] === 'ESTAB' && in_array((int) $m[3], $sshPorts, true) && ! isset($client[(int) $pid])) {
                    $client[(int) $pid] = ['from' => trim($m[4], '[]'), 'port' => (int) $m[5]];
                } else {
                    $extra[(int) $pid] = true;
                }
            }
        }

        $accepted = [];
        foreach ($sections['accepted'] ?? [] as $line) {
            if (preg_match('/Accepted (\S+) for (\S+) from (\S+) port (\d+)(?:\s+ssh2)?(?::\s+(\S+)\s+(SHA256:\S+))?/', $line, $m)) {
                $accepted["{$m[2]}|{$m[3]}|{$m[4]}"] = ['method' => $m[1], 'fingerprint' => $m[6] ?? null];
            }
        }
        $keys = [];
        foreach ($sections['keys'] ?? [] as $line) {
            if (preg_match('/^\d+\s+(SHA256:\S+)\s+(.*?)\s*\([^)]*\)\s*$/', trim($line), $m)) {
                $keys[$m[1]] = $m[2] === 'no comment' ? '' : $m[2];
            }
        }
        $now = (int) explode(' ', trim($sections['now'][0] ?? ''))[0];
        $input = [];
        foreach ($sections['pts'] ?? [] as $line) {
            if (preg_match('#^/dev/(pts/\d+)\s+(\d+)$#', trim($line), $m)) {
                $input[$m[1]] = (int) $m[2];
            }
        }

        $sessions = [];
        foreach ($processes as $process) {
            if (! preg_match('/^sshd(?:-session)?: (\S+)@(\S+)/', $process['args'], $m)) {
                continue;
            }
            [$user, $tty] = [$m[1], $m[2]];
            $pid = $process['pid'];
            $running = $descendants($pid);
            $sftp = $tty === 'internal-sftp' || (bool) array_filter($running, fn (array $child) => str_contains($child['args'], 'sftp-server'));
            $terminal = str_starts_with($tty, 'pts/');
            // In a terminal: the process in the foreground, the newest first. Else the first command.
            $foreground = collect($running)->filter(fn (array $child) => $terminal && $child['tty'] === $tty && str_contains($child['stat'], '+'))->sortBy('seconds')->first();
            $auth = $accepted[$user.'|'.($client[$pid]['from'] ?? '').'|'.($client[$pid]['port'] ?? '')] ?? null;

            $sessions[] = [
                'pid' => $pid,
                'user' => $user,
                'tty' => $terminal ? $tty : null,
                'seconds' => $process['seconds'],
                'from' => $client[$pid]['from'] ?? null,
                'port' => $client[$pid]['port'] ?? null,
                'type' => match (true) {
                    $sftp => 'sftp',
                    $terminal => 'interactive',
                    $running === [] && isset($extra[$pid]) => 'tunnel',
                    default => 'commands',
                },
                // Seconds without activity: 0 while something runs; null when it is not known.
                'idle' => match (true) {
                    $terminal && isset($input[$tty]) && $now > 0 => max(0, $now - $input[$tty]),
                    $running !== [] => 0,
                    default => null,
                },
                'running' => str(($foreground ?? $running[0] ?? null)['args'] ?? '')->limit(80)->value() ?: null,
                'auth' => $auth === null ? null : [
                    'method' => $auth['method'],
                    'fingerprint' => $auth['fingerprint'],
                    // The comment of the key in authorized_keys; null when the key is not there (any more).
                    'key' => $auth['fingerprint'] !== null ? ($keys[$auth['fingerprint']] ?? null) : null,
                ],
            ];
        }

        return $sessions;
    }

    /**
     * fail2ban: installed, running ("Server replied: pong"), the sshd jail ("|- Total banned: 3"), the jails and the
     * addresses banned now in each jail. The list comes from fail2ban-client ("#jail sshd 3600", then
     * "203.0.113.5 \t2026-11-14 09:00:00 + 3600 = 2026-11-14 10:00:00" in the time of the server; `date` gives its
     * offset to UTC). The database row of a ban (BAN_DATABASE_READER) has the real times and the details: fail2ban-client
     * prints the ban time of the jail, also for a manual ban with another time.
     */
    private static function fail2ban(array $sections): array
    {
        $jail = implode("\n", $sections['jail'] ?? []);
        // "1794647868 2026-11-14 09:17:48": the same moment as a timestamp and in the time of the server.
        $offset = preg_match('/^(\d+)\s+(\d{4}-\d\d-\d\d \d\d:\d\d:\d\d)$/', trim($sections['now'][0] ?? ''), $now)
            ? strtotime($now[2].' UTC') - (int) $now[1]
            : 0;
        $iso = fn (int $timestamp) => gmdate('Y-m-d\TH:i:s\Z', $timestamp);

        $details = [];
        foreach ($sections['bandb'] ?? [] as $line) {
            $row = json_decode($line, true);
            if (is_array($row) && isset($row['ip'], $row['jail'])) {
                $details[$row['jail'].'|'.$row['ip']] = $row;
            }
        }

        $jails = [];
        $banned = [];
        $current = 'sshd';
        foreach ($sections['banned'] ?? [] as $line) {
            if (preg_match('/^#jail\s+(\S+)(?:\s+(-?\d+))?/', trim($line), $m)) {
                $current = $m[1];
                $jails[] = $current;

                continue;
            }
            if (! preg_match('/^\s*([0-9a-f.:\/]+)(?:\s+(\d{4}-\d\d-\d\d \d\d:\d\d:\d\d)\s*\+\s*(-?\d+)\s*=)?/i', $line, $m) || ! ConfigureLoginGuard::validAddress($m[1])) {
                continue;
            }
            $detail = $details[$current.'|'.$m[1]] ?? null;
            $since = $detail !== null ? (int) $detail['at'] : (isset($m[2]) ? strtotime($m[2].' UTC') - $offset : null);
            $seconds = $detail !== null ? (int) $detail['time'] : (isset($m[3]) ? (int) $m[3] : null);
            $banned[] = [
                'ip' => $m[1],
                'jail' => $current,
                'since' => $since !== null ? $iso($since) : null,
                // null with `permanent`: the ban does not end.
                'until' => $since !== null && $seconds !== null && $seconds >= 0 ? $iso($since + $seconds) : null,
                'permanent' => $seconds !== null && $seconds < 0,
                'failures' => isset($detail['failures']) ? (int) $detail['failures'] : null,
                'count' => isset($detail['count']) ? (int) $detail['count'] : null,
                'match' => filled($detail['match'] ?? null) ? str($detail['match'])->limit(300)->value() : null,
            ];
        }

        return [
            'installed' => filled($sections['fail2ban'] ?? []),
            'running' => str_contains(implode("\n", $sections['ping'] ?? []), 'pong'),
            'jail' => str_contains($jail, 'Currently banned'),
            'total_banned' => preg_match('/Total banned:\s*(\d+)/', $jail, $m) ? (int) $m[1] : null,
            'jails' => $jails,
            'banned' => $banned,
        ];
    }
}
