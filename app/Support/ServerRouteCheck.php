<?php

namespace App\Support;

use App\Helpers\SshMultiplexingHelper;
use App\Models\Server;
use App\Models\ServerConnectionFailure;
use App\Models\ServerSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * The Route check of the server Connection page: the connection check, reported step by step, so that the page can
 * show where a connection stops. The page runs three parts in order (Server\Connection::routeCheckStep()):
 *  - resolve: the address resolves (no connection);
 *  - reach: one TCP connection: the port answers, then the SSH server sends its banner;
 *  - login: Server::validateConnection(), the check that Coolify always ran (host key, sign in, `ls /`). ssh gives
 *    one error for all of it; classify() says to which step that error belongs.
 * A check is a run: a part runs once, and only after the part before it, so that the login of the last part cannot
 * be repeated without a new run. A new run counts for the validation rate limit of Coolify Cloud.
 *
 * A row is ['key' => step, 'state' => 'ok'|'warn'|'skip'|'fail'] with 'ms', 'value' (a word instead of a time),
 * 'detail' (what the step found), and for a failed step 'kind' (the cause) and 'message' (the error text).
 * 'warn': the step passed, but it was slow, or the server sent another host key and this server only warns.
 */
class ServerRouteCheck
{
    public const STEPS = ['resolve', 'port', 'ssh', 'hostkey', 'auth', 'run'];

    /** The parts in order, each with its first step (a failure before the part ran belongs to that step). */
    private const PARTS = ['resolve' => 'resolve', 'reach' => 'port', 'login' => 'hostkey'];

    /** A passed step that took at least this long (ms) is slow. */
    private const SLOW = ['resolve' => 500, 'port' => 1000, 'ssh' => 1000, 'run' => 4000];

    private const RUN_SECONDS = 300;

    private const LAST_DAYS = 30;

    public function __construct(private Server $server) {}

    /**
     * The result of the last check of this server: ['at' => timestamp, 'host' => address, 'rows' => rows], or null.
     * A result for another address (the address changed, for example when a Cloudflare Tunnel was set up) says
     * nothing about the route now, so it is null too.
     */
    public static function last(Server $server): ?array
    {
        $last = Cache::get(self::lastKey($server));

        return is_array($last) && ($last['host'] ?? null) === (string) $server->ip ? $last : null;
    }

    public static function firstStepOf(string $part): string
    {
        return self::PARTS[$part] ?? 'resolve';
    }

    /**
     * Runs one part and returns its rows.
     *
     * @return list<array<string, mixed>>
     */
    public function part(string $part): array
    {
        if (! isset(self::PARTS[$part])) {
            throw new \InvalidArgumentException('Unknown part of the route check.');
        }

        if ($part === 'resolve') {
            Server::throttleValidation($this->server->team_id, (string) $this->server->ip);
            $run = ['next' => 'resolve', 'ip' => null, 'rows' => []];
        } else {
            // Taken out of the cache, so that the same part cannot run twice.
            $run = Cache::pull(self::runKey($this->server));
            if (! is_array($run) || $run['next'] !== $part) {
                throw new \RuntimeException('The check is out of step. Start it again.');
            }
        }

        $rows = match ($part) {
            'resolve' => $this->resolve($run),
            'reach' => $this->reach($run),
            'login' => $this->login(),
        };

        $run['rows'] = [...$run['rows'], ...$rows];
        $parts = array_keys(self::PARTS);
        $next = $parts[array_search($part, $parts, true) + 1] ?? null;
        $failed = collect($rows)->contains(fn (array $row) => $row['state'] === 'fail');

        if ($failed || $next === null) {
            Cache::forget(self::runKey($this->server));
            if ($failed) {
                $failure = collect($rows)->firstWhere('state', 'fail');
                ServerConnectionFailure::record($this->server, 'route_check', $failure['message'] ?? null, self::latestPerStep($run['rows']), $failure['kind'], $failure['key']);
            }
            Cache::put(self::lastKey($this->server), ['at' => now()->timestamp, 'host' => (string) $this->server->ip, 'rows' => self::latestPerStep($run['rows'])], now()->addDays(self::LAST_DAYS));
        } else {
            Cache::put(self::runKey($this->server), ['next' => $next] + $run, self::RUN_SECONDS);
        }

        return $rows;
    }

    private function resolve(array &$run): array
    {
        if ($this->server->hasPlaceholderIp()) {
            return [self::fail('resolve', 'address')];
        }

        $host = (string) $this->server->ip;
        $started = hrtime(true);
        $ip = $this->resolveHost($host);
        $ms = self::elapsed($started);
        if ($ip === null) {
            return [self::fail('resolve', 'resolve')];
        }
        $run['ip'] = $ip;

        return [self::passed('resolve', $ms, $ip === $host ? 'An IP address: no lookup needed.' : "Resolves to {$ip}.")];
    }

    private function reach(array $run): array
    {
        $port = (int) $this->server->port;
        if (data_get($this->server, 'settings.is_cloudflare_tunnel')) {
            $detail = 'Coolify connects through the Cloudflare tunnel, not to this port.';

            return [
                ['key' => 'port', 'state' => 'skip', 'value' => 'Via tunnel', 'detail' => $detail],
                ['key' => 'ssh', 'state' => 'skip', 'value' => 'Via tunnel', 'detail' => $detail],
            ];
        }

        $probe = $this->probe((string) $run['ip'], $port, SshMultiplexingHelper::getConnectionTimeout($this->server));
        if ($probe['connectMs'] === null) {
            return [self::fail('port', 'port', $probe['error'])];
        }
        $rows = [self::passed('port', $probe['connectMs'], "TCP port {$port} accepts the connection.")];

        $software = self::software($probe['banner']);
        if ($software === null) {
            $rows[] = self::fail('ssh', 'ssh', $probe['banner'] === null ? 'The server sent nothing after the connection opened.' : 'The answer is not from an SSH server.');

            return $rows;
        }
        $rows[] = self::passed('ssh', $probe['bannerMs'], "{$software} answers.");

        return $rows;
    }

    private function login(): array
    {
        $started = hrtime(true);
        ['uptime' => $connected, 'error' => $error] = $this->server->validateConnection(recordFailure: false);
        $ms = self::elapsed($started);

        $settings = $this->server->settings->refresh();
        $user = (string) $this->server->user;
        $hostKey = self::hostKeyRow($this->server, $settings);
        $signIn = ['key' => 'auth', 'state' => 'ok', 'value' => 'Accepted', 'detail' => "Signed in as {$user}".(filled($this->server->privateKey?->name) ? " with {$this->server->privateKey->name}." : '.')];

        if ($connected) {
            $command = $this->server->isNonRoot() ? 'sudo ls /' : 'ls /';

            return [$hostKey, $signIn, self::passed('run', $ms, "The command \"{$command}\" ran. The time includes the sign-in.")];
        }

        [$step, $kind] = self::classify((string) $error);
        $failure = self::fail($step, $kind, $kind === 'hostkey' ? null : self::clean((string) $error));

        return match ($step) {
            'auth' => [$hostKey, $failure],
            'run' => [$hostKey, $signIn, $failure],
            default => [$failure],
        };
    }

    /**
     * The step that an error of the SSH connection belongs to, and its cause.
     *
     * @return array{0: string, 1: string} [step, kind]
     */
    public static function classify(string $error): array
    {
        $text = strtolower($error);
        $has = fn (string ...$needles) => Str::contains($text, $needles);

        return match (true) {
            $error === SshMultiplexingHelper::HOST_KEY_CHANGED_MESSAGE, $has('host key verification failed', 'host key of this server changed') => ['hostkey', 'hostkey'],
            $text === 'server skipped.' => ['resolve', 'disabled'],
            $has('could not resolve hostname', 'name or service not known') => ['resolve', 'resolve'],
            $has('connection timed out', 'operation timed out', 'connection refused', 'no route to host', 'network is unreachable') => ['port', 'port'],
            $has('kex_exchange_identification', 'banner exchange', 'invalid ssh identification', 'connection closed by', 'connection reset', 'broken pipe') => ['ssh', 'ssh'],
            // "user@host: Permission denied (publickey)." A command that may not read a folder has no "(".
            $has('permission denied (', 'too many authentication failures', 'no supported authentication methods') => ['auth', 'auth'],
            $has('load key', 'invalid format', 'bad permissions', 'private key') => ['auth', 'key'],
            $has('sudo') => ['run', 'sudo'],
            default => ['run', 'command'],
        };
    }

    /**
     * The SSH software of a banner: "SSH-2.0-OpenSSH_9.2p1 Debian-2+deb12u3" => "OpenSSH 9.2p1". Null: not an SSH banner.
     */
    public static function software(?string $banner): ?string
    {
        if (! is_string($banner) || preg_match('/^SSH-[0-9.]+-(\S+)/', trim($banner), $match) !== 1) {
            return null;
        }

        // The banner comes from the remote host: keep only plain characters.
        return Str::limit(str_replace('_', ' ', preg_replace('/[^A-Za-z0-9._+-]/', '', $match[1])), 40, '');
    }

    /**
     * The IP address of a hostname (the address itself when it is an IP address), or null.
     */
    protected function resolveHost(string $host): ?string
    {
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return $host;
        }
        $addresses = @gethostbynamel($host);
        if (is_array($addresses) && $addresses !== []) {
            return $addresses[0];
        }

        return data_get(@dns_get_record($host, DNS_AAAA), '0.ipv6');
    }

    /**
     * One TCP connection: the time until it opens, then the first line that the server sends (an SSH server sends
     * its banner at once) and the time until it comes.
     *
     * @return array{connectMs: ?int, bannerMs: ?int, banner: ?string, error: ?string}
     */
    protected function probe(string $ip, int $port, int $timeout): array
    {
        $target = str_contains($ip, ':') ? "[{$ip}]" : $ip;
        $started = hrtime(true);
        $socket = @stream_socket_client("tcp://{$target}:{$port}", $code, $error, $timeout);
        if ($socket === false) {
            return ['connectMs' => null, 'bannerMs' => null, 'banner' => null, 'error' => self::clean((string) $error) ?: 'The connection did not open.'];
        }
        $connectMs = self::elapsed($started);

        stream_set_timeout($socket, $timeout);
        $started = hrtime(true);
        $banner = null;
        // RFC 4253 lets a server send other lines before its banner.
        for ($line = 0; $line < 5; $line++) {
            $read = fgets($socket, 256);
            if ($read === false) {
                break;
            }
            $banner = $read;
            if (str_starts_with($read, 'SSH-')) {
                break;
            }
        }
        $bannerMs = self::elapsed($started);
        fclose($socket);

        return ['connectMs' => $connectMs, 'bannerMs' => $bannerMs, 'banner' => $banner, 'error' => null];
    }

    private static function hostKeyRow(Server $server, ServerSetting $settings): array
    {
        if (SshMultiplexingHelper::hostKeyCheckingMode($server) === 'off') {
            return ['key' => 'hostkey', 'state' => 'skip', 'value' => 'Not checked', 'detail' => 'The host key check is off for this server.'];
        }
        if (filled($settings->ssh_host_key_pending)) {
            return ['key' => 'hostkey', 'state' => 'warn', 'value' => 'Changed', 'detail' => 'The server sent another key than the saved one. Coolify connected, because this server only warns. Check the key in the Security section.'];
        }
        $fingerprint = ServerSetting::sshHostKeyFingerprints($settings->ssh_host_key)[0] ?? null;
        if ($fingerprint === null) {
            return ['key' => 'hostkey', 'state' => 'ok', 'value' => 'No key yet', 'detail' => 'Coolify has no saved key of this server yet.'];
        }
        $type = Str::of($fingerprint)->between('(', ')')->replace(['ssh-', 'ecdsa-sha2-'], '')->upper();

        return ['key' => 'hostkey', 'state' => 'ok', 'value' => 'Matches', 'detail' => "The server sends the saved {$type} key."];
    }

    private static function passed(string $key, int $ms, string $detail): array
    {
        $slow = $ms >= (self::SLOW[$key] ?? PHP_INT_MAX);

        return ['key' => $key, 'state' => $slow ? 'warn' : 'ok', 'ms' => $ms, 'detail' => $detail.($slow ? ' Slower than usual.' : '')];
    }

    private static function fail(string $key, string $kind, ?string $message = null): array
    {
        return ['key' => $key, 'state' => 'fail', 'kind' => $kind, 'message' => $message];
    }

    /**
     * Rows of a later part replace rows of the same step (the SSH handshake can pass in "reach" and fail in "login").
     */
    private static function latestPerStep(array $rows): array
    {
        return array_values(collect($rows)->keyBy('key')->all());
    }

    private static function elapsed(int $started): int
    {
        return (int) round((hrtime(true) - $started) / 1_000_000);
    }

    /**
     * An error text for the page: one line, without control characters, not too long.
     */
    private static function clean(string $error): string
    {
        return Str::limit(trim(preg_replace('/\s+/', ' ', preg_replace('/[[:cntrl:]]/', ' ', $error))), 300);
    }

    private static function runKey(Server $server): string
    {
        return "server-route-check-run:{$server->id}";
    }

    private static function lastKey(Server $server): string
    {
        return "server-route-check:{$server->id}";
    }
}
