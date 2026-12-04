<?php

namespace App\Support;

use App\Models\Server;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * The output of the proxy container (Traefik) as requests (the access log, Common Log Format or JSON) and as Traefik's
 * own messages (warnings and errors), for Proxy › Requests, Proxy › Errors and Proxy › Overview. Read over SSH with `docker logs`.
 */
final class ProxyLog
{
    public const WITHIN = ['15m' => 'Last 15 minutes', '1h' => 'Last hour', '24h' => 'Last 24 hours', '7d' => 'Last 7 days'];

    /** `docker logs --since` takes Go durations (no days). */
    private const SINCE = ['15m' => ['15m', 900], '1h' => ['1h', 3600], '24h' => ['24h', 86400], '7d' => ['168h', 604800]];

    /** At most this many lines are read (the newest). */
    public const MAX_LINES = 20000;

    private const CLF = '/^(\S+) \S+ (\S+) \[([^\]]+)\] "(\S+) (\S+) ([^"]+)" (\d{3}) (\d+|-) "([^"]*)" "([^"]*)" (\d+) "([^"]*)" "([^"]*)" (\d+)ms$/';

    /**
     * @return array{requests: list<array<string, mixed>>, messages: list<array<string, mixed>>, read_at: string, ok: bool}
     */
    public static function read(Server $server, string $within, bool $reuse = false): array
    {
        $within = array_key_exists($within, self::WITHIN) ? $within : '1h';
        $key = "server:{$server->id}:proxy-log:{$within}";
        // $reuse: the last read of the last 10 minutes (a click on a row needs the rows the page shows, not a new read).
        if ($reuse && ($last = Cache::get($key.':last'))) {
            return $last;
        }

        return Cache::remember($key, 5, function () use ($server, $within, $key) {
            // The access log goes to access.log in the proxy folder when Traffic Analytics is on (JSON), else to the
            // container output with Traefik's own messages. Both are read; the file has no time filter, so the rows are.
            $file = escapeshellarg(rtrim($server->proxyPath(), '/').'/access.log');
            [$since, $seconds] = self::SINCE[$within];
            $script = 'tail -n '.self::MAX_LINES." {$file} 2>/dev/null; docker logs --since {$since} coolify-proxy 2>&1 | grep -v ' DBG ' | tail -n ".self::MAX_LINES;
            try {
                $output = (string) instant_remote_process(['sh -c '.escapeshellarg($script)], $server, false);
                $ok = true;
            } catch (\Throwable) {
                $output = '';
                $ok = false;
            }
            $from = now()->subSeconds($seconds)->toIso8601String();
            $recent = fn (array $rows) => collect($rows)->filter(fn ($row) => $row['at'] === null || $row['at'] >= $from)->sortByDesc('at')->values()->all();
            $log = self::parse($output);
            $requests = $recent($log['requests']);

            // capped: the newest MAX_LINES lines were read, so older requests of the span are not in them.
            $read = ['requests' => $requests, 'messages' => $recent($log['messages']), 'read_at' => now()->toIso8601String(), 'ok' => $ok,
                'capped' => count($log['requests']) >= self::MAX_LINES];
            Cache::put($key.':last', $read, 600);

            return $read;
        });
    }

    /** @return array{requests: list<array<string, mixed>>, messages: list<array<string, mixed>>} */
    public static function parse(string $output): array
    {
        $requests = [];
        $messages = [];
        foreach (preg_split('/\R/', $output) as $line) {
            $line = trim(preg_replace('/\e\[[0-9;]*m/', '', $line));
            if ($line === '') {
                continue;
            }
            if (preg_match(self::CLF, $line, $m)) {
                $requests[] = [
                    'at' => self::time($m[3]), 'client' => $m[1], 'method' => $m[4], 'path' => $m[5], 'protocol' => $m[6],
                    'status' => (int) $m[7], 'size' => $m[8] === '-' ? 0 : (int) $m[8], 'referer' => $m[9] === '-' ? null : $m[9],
                    'agent' => $m[10] === '-' ? null : $m[10], 'number' => (int) $m[11], 'router' => $m[12] === '-' ? null : $m[12],
                    'backend' => $m[13] === '-' ? null : $m[13], 'ms' => (int) $m[14], 'host' => null, 'origin_ms' => null, 'overhead_ms' => null,
                    'received' => null, 'tls' => null, 'country' => null, 'origin_status' => null, 'format' => 'common',
                ];

                continue;
            }
            if ($line[0] === '{') {
                $json = json_decode($line, true);
                if (! is_array($json)) {
                    continue;
                }
                if (isset($json['RequestMethod'])) {
                    $requests[] = [
                        'at' => self::time((string) ($json['StartUTC'] ?? $json['time'] ?? '')), 'client' => (string) ($json['ClientHost'] ?? ''),
                        'method' => (string) $json['RequestMethod'], 'path' => (string) ($json['RequestPath'] ?? '/'), 'protocol' => (string) ($json['RequestProtocol'] ?? ''),
                        'status' => (int) ($json['DownstreamStatus'] ?? 0), 'size' => (int) ($json['DownstreamContentSize'] ?? 0),
                        'referer' => $json['request_Referer'] ?? null, 'agent' => $json['request_User-Agent'] ?? null, 'number' => (int) ($json['RequestCount'] ?? 0),
                        'router' => $json['RouterName'] ?? null, 'backend' => $json['ServiceURL'] ?? ($json['ServiceAddr'] ?? null),
                        'ms' => (int) round(($json['Duration'] ?? 0) / 1e6), 'host' => isset($json['RequestHost']) ? strtolower((string) $json['RequestHost']) : null,
                        'origin_ms' => isset($json['OriginDuration']) ? round($json['OriginDuration'] / 1e6, 2) : null,
                        'overhead_ms' => isset($json['Overhead']) ? round($json['Overhead'] / 1e6, 2) : null,
                        'received' => isset($json['RequestContentSize']) ? (int) $json['RequestContentSize'] : null,
                        'tls' => $json['TLSVersion'] ?? null,
                        'country' => $json['request_Cf-Ipcountry'] ?? null,
                        'origin_status' => isset($json['OriginStatus']) ? (int) $json['OriginStatus'] : null,
                        'format' => 'json',
                    ];
                } elseif (in_array(strtolower((string) ($json['level'] ?? '')), ['error', 'warn', 'warning', 'fatal', 'panic'], true)) {
                    $messages[] = self::message(self::time((string) ($json['time'] ?? '')), strtolower((string) $json['level']), (string) ($json['message'] ?? $json['msg'] ?? ''), $json);
                }

                continue;
            }
            // Traefik's console format: 2026-11-15T14:57:07Z ERR github.com/…/file.go:12 > message key=value …
            if (preg_match('/^(\d{4}-\d\d-\d\dT\S+)\s+(ERR|WRN|FTL|PNC)\s+(?:\S+\s+>\s+)?(.*)$/', $line, $m)) {
                $messages[] = self::message(self::time($m[1]), ['ERR' => 'error', 'WRN' => 'warn', 'FTL' => 'error', 'PNC' => 'error'][$m[2]], $m[3]);
            }
        }

        return ['requests' => array_reverse($requests), 'messages' => array_reverse($messages)];
    }

    /** A message with its key=value fields apart, and its kind. */
    private static function message(?string $at, string $level, string $text, array $fields = []): array
    {
        // Console format: the message, then key=value fields (a key can have a space: "ACME CA=…"); quoted values are unescaped.
        if ($fields === [] && preg_match('/\s(?:[A-Z]+ )?\w[\w.]*=/', ' '.$text, $first, PREG_OFFSET_CAPTURE)) {
            $rest = substr(' '.$text, $first[0][1]);
            $text = trim(substr(' '.$text, 0, $first[0][1]));
            preg_match_all('/\s((?:[A-Z]+ )?\w[\w.]*)=("(?:[^"\\\\]|\\\\.)*"|\S+)/', $rest, $pairs, PREG_SET_ORDER);
            foreach ($pairs as $pair) {
                $fields[$pair[1]] = str_starts_with($pair[2], '"') ? stripcslashes(substr($pair[2], 1, -1)) : $pair[2];
            }
        }
        // Traefik puts the cause in an `error` field ("Unable to obtain ACME certificate for domains error=…").
        $cause = (string) ($fields['error'] ?? '');
        $base = $text;
        $text = $cause === '' ? $text : ($text === '' ? $cause : $text.': '.$cause);
        $level = $level === 'warning' ? 'warn' : ($level === 'warn' ? 'warn' : 'error');
        $all = strtolower($text.' '.implode(' ', array_map('strval', array_filter($fields, 'is_scalar'))));
        [$kind, $note] = self::kind($all);

        // The same message with other names, numbers or IDs: one group.
        $group = preg_replace(['/"[^"]*"|\[[^\]]*\]/', '/\b[0-9a-f]{12,}\b/', '/\d+/'], ['…', '…', '#'], $base !== '' ? $base : $cause);

        return ['at' => $at, 'level' => $level, 'text' => $text, 'group' => $group, 'fields' => array_filter($fields, fn ($value, $key) => is_scalar($value) && $key !== 'error', ARRAY_FILTER_USE_BOTH), 'kind' => $kind, 'note' => $note,
            'router' => $fields['routerName'] ?? null, 'domain' => $fields['domains'] ?? ($fields['domain'] ?? null)];
    }

    /** What a message is about, and what it means for the user (first match). */
    public static function kind(string $text): array
    {
        $rules = [
            ['acme', ['acme', 'certificate', 'challenge'], 'Certificate', 'Let\'s Encrypt could not issue a certificate. Check that the domain points to this server and that port 80 is open, then wait for the next try.'],
            ['config', ['does not exist', 'middleware', 'error while building', 'field not found', 'invalid', 'unable to parse', 'cannot decode'], 'Configuration', 'A route or a dynamic configuration file has an error, so Traefik does not use it. Check the labels of the resource or the file.'],
            ['refused', ['connection refused', 'no route to host'], 'Refused', 'Nothing listens on the target port: the app is down or restarting.'],
            ['timeout', ['timeout', 'deadline exceeded', 'i/o timeout'], 'Timed out', 'The app took too long to answer: a stuck request, or the app is overloaded.'],
            ['resolve', ['no such host', 'lookup '], 'Does not resolve', 'Traefik cannot find the container by its name: it is stopped or on another network.'],
            ['tls', ['tls:', 'handshake'], 'TLS', 'A client failed the TLS handshake (scanners, old clients). Not an error of an app.'],
            ['docker', ['docker', 'provider'], 'Docker', 'Traefik lost the connection to Docker, so it cannot see new containers until it reconnects.'],
        ];
        foreach ($rules as [$kind, $needles, $label, $note]) {
            foreach ($needles as $needle) {
                if (str_contains($text, $needle)) {
                    return [['key' => $kind, 'label' => $label], $note];
                }
            }
        }

        return [['key' => 'other', 'label' => 'Other'], 'A message that fits no kind above. The lines below say more.'];
    }

    /** What a status of a request means, with the router and backend that answered. */
    public static function meaning(int $status, ?string $router, ?string $backend): string
    {
        $errorPage = $router === null || str_starts_with($router, 'catchall');

        return match (true) {
            $errorPage && $status === 503 => 'No route has this domain, or its app has no running container: Coolify\'s error page answered.',
            $errorPage && $status === 404 => 'No route has this domain: Traefik answered 404.',
            $status === 502 => 'Traefik could not reach the app: it does not run, or it does not listen on the port that its labels name.',
            $status === 503 => 'The service has no healthy server to send the request to.',
            $status === 504 => 'The app did not answer in time.',
            $status === 500 => 'The app failed while it handled the request. Its logs show why.',
            $status >= 500 => 'The app answered with a server error.',
            $status === 404 => 'The app answered 404: the page does not exist.',
            in_array($status, [401, 403], true) => 'Access denied, by the app or by a basic-auth middleware.',
            $status === 429 => 'Too many requests: a rate limit refused it.',
            $status >= 400 => 'The app refused the request.',
            $status >= 300 && $backend === null => 'Traefik redirected it (for example HTTP to HTTPS).',
            $status >= 300 => 'The app redirected it.',
            default => 'The app answered.',
        };
    }

    private static function time(string $value): ?string
    {
        if ($value === '') {
            return null;
        }
        try {
            $time = str_contains($value, '/') ? Carbon::createFromFormat('d/M/Y:H:i:s O', $value) : Carbon::parse($value);

            return $time->utc()->toIso8601String();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Router name → the domain and the resource of its route (Proxy › Overview), to name a request of the access log.
     *
     * @param  ?list<array<string, mixed>>  $rows
     * @return array<string, array{host: string, resource: ?array}>
     */
    public static function routers(?array $rows): array
    {
        $map = [];
        foreach ($rows ?? [] as $row) {
            foreach ($row['routers'] as $router) {
                $map[$router] ??= ['host' => $row['host'].($row['path'] === '/' ? '' : $row['path']), 'resource' => $row['resource']];
            }
        }

        return $map;
    }
}
