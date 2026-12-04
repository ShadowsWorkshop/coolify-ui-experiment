<?php

namespace App\Support;

use App\Models\Server;
use Illuminate\Support\Facades\Cache;

/**
 * Resource usage of a server's proxy (Proxy › Overview), as the server Overview's: the CPU and memory of the
 * coolify-proxy container over time (Sentinel keeps every container's history), and the dials: CPU, memory, requests per
 * second, the share of server errors, the p95 response time (the access log) and the routes that work.
 */
final class ProxyUsage
{
    /** The Sentinel history of the coolify-proxy container: [timestampMs, percent] pairs, and the memory total. */
    public static function history(Server $server, int $minutes): array
    {
        $minutes = in_array($minutes, [5, 10, 30, 60], true) ? $minutes : 60;
        $empty = ['cpu' => [], 'memory' => [], 'memoryTotal' => null];
        if (! $server->isFunctional() || ! $server->isMetricsEnabled()) {
            return $empty;
        }

        return Cache::remember("server:{$server->id}:proxy-usage:{$minutes}", 8, function () use ($server, $minutes, $empty) {
            $container = new ProxyContainerMetrics($server);
            $read = $minutes + 1;
            try {
                $container->prefetchMetrics(['cpu', 'memory'], $read);
                $cpu = $container->rows('cpu', $read) ?? [];
                $memory = $container->rows('memory', $read) ?? [];
            } catch (\Throwable) {
                return $empty;
            }

            // A container's CPU is as in docker stats (100 % is one core): as a share of all cores, as the server's chart.
            $cores = is_numeric($server->server_metadata['cpus'] ?? null) && $server->server_metadata['cpus'] > 0 ? (int) $server->server_metadata['cpus'] : 1;

            return [
                'cpu' => array_map(fn ($row) => [(int) $row['time'], round((float) ($row['percent'] ?? 0) / $cores, 3)], $cpu),
                'memory' => array_map(fn ($row) => [(int) $row['time'], round((float) ($row['usedPercent'] ?? 0), 2)], $memory),
                'memoryUsed' => isset($memory[count($memory) - 1]['used']) ? (int) $memory[count($memory) - 1]['used'] : null,
                'memoryTotal' => isset($memory[count($memory) - 1]['total']) ? (int) $memory[count($memory) - 1]['total'] : null,
            ];
        });
    }

    /**
     * Facts of the proxy container, read over SSH (kept for 15 seconds): Traefik's open file descriptors and their
     * limit (PID 1), and its established TCP connections (inside the container).
     */
    public static function container(Server $server): ?array
    {
        return Cache::remember("server:{$server->id}:proxy-container-facts", 15, function () use ($server) {
            $inside = implode('; ', [
                'ls /proc/1/fd 2>/dev/null | wc -l',
                'awk \'/Max open files/ {print $4}\' /proc/1/limits 2>/dev/null',
                // State 01 is ESTABLISHED; the first line of each table is its header.
                'cat /proc/net/tcp /proc/net/tcp6 2>/dev/null | awk \'$4 == "01"\' | wc -l',
            ]);
            try {
                $output = (string) instant_remote_process(['docker exec coolify-proxy sh -c '.escapeshellarg($inside)], $server, false);
            } catch (\Throwable) {
                return null;
            }
            $numbers = array_values(array_filter(array_map('trim', explode("\n", $output)), 'is_numeric'));

            return count($numbers) === 3 ? ['open' => (int) $numbers[0], 'limit' => (int) $numbers[1], 'connections' => (int) $numbers[2]] : null;
        });
    }

    /**
     * The rows, as the server Overview's (a value against its limit): [key, label, info, value, limit text, ring
     * percent (null: none), tone].
     *
     * @param  ?list<array<string, mixed>>  $routes  the route rows of the Overview
     */
    public static function dials(Server $server, ?array $routes): array
    {
        $container = self::container($server);
        $backends = collect($routes ?? [])->flatMap(fn ($row) => $row['targets'])->unique('url');
        $healthy = $backends->where('up', true)->count();
        $since = now()->subMinutes(15)->toIso8601String();
        $recent = collect(ProxyLog::read($server, '1h')['requests'])->filter(fn ($r) => $r['at'] !== null && $r['at'] >= $since);
        $usage = fn (?float $percent) => $percent === null ? 'none' : ($percent >= 90 ? 'bad' : ($percent >= 70 ? 'warn' : ''));
        $number = fn (int $n) => number_format($n);
        $shareOf = function (int $class) use ($recent) {
            return $recent->isEmpty() ? null : $recent->filter(fn ($r) => intdiv($r['status'], 100) === $class)->count() / $recent->count() * 100;
        };
        $percent = fn (?float $value) => match (true) {
            $value === null => '—',
            $value == 0 => '0',
            $value < 0.1 => 'under 0.1',
            default => number_format($value, $value < 10 ? 1 : 0),
        };
        // The share of each kind of answer. Its color follows what it means, not its size: 2xx is green while the
        // failures are low (amber or red only when 4xx or 5xx are), 3xx is blue (redirects are neither good nor bad),
        // 4xx and 5xx are grey while quiet and amber, then red above their thresholds.
        $shares = [2 => $shareOf(2), 3 => $shareOf(3), 4 => $shareOf(4), 5 => $shareOf(5)];
        $level = fn (?float $value, float $warn, float $bad) => $value === null ? 0 : ($value >= $bad ? 2 : ($value >= $warn ? 1 : 0));
        $failure = max($level($shares[4], 25, 50), $level($shares[5], 1, 5));
        $tones = [
            2 => ['', 'warn', 'bad'][$failure],
            3 => 'info',
            4 => ['neutral', 'warn', 'bad'][$level($shares[4], 25, 50)],
            5 => ['neutral', 'warn', 'bad'][$level($shares[5], 1, 5)],
        ];
        $classRow = function (string $key, int $class, string $info) use ($shares, $tones, $percent) {
            $value = $shares[$class];

            return [$key, $class.'xx responses', $info, $percent($value), $value === null ? null : ' %', $value, $value === null ? 'none' : $tones[$class]];
        };

        return [
            ['connections', 'Connections', 'Open TCP connections of Traefik now, against its file descriptor limit: each connection takes one descriptor, and Traefik has no connection limit of its own.', $container ? $number($container['connections']) : '—', $container ? ' / '.$number($container['limit']) : null, $container ? $container['connections'] / max(1, $container['limit']) * 100 : null, $usage($container ? $container['connections'] / max(1, $container['limit']) * 100 : null)],
            ['backends', 'Backend health', 'The containers and addresses that the routes send requests to, and how many of them run and pass the health check.', $backends->isEmpty() ? '—' : (string) $healthy, $backends->isEmpty() ? null : ' / '.$backends->count().' healthy', $backends->isEmpty() ? null : $healthy / $backends->count() * 100, $backends->isEmpty() ? 'none' : ($healthy < $backends->count() ? 'warn' : '')],
            $classRow('2xx', 2, 'Successful answers, as a share of all requests in the last 15 minutes. Green while 4xx and 5xx are low; amber or red when they are not.'),
            $classRow('3xx', 3, 'Redirects (for example HTTP to HTTPS), as a share of all requests in the last 15 minutes. Neither good nor bad.'),
            $classRow('4xx', 4, 'Client errors (404 not found, 401 not allowed), as a share of all requests in the last 15 minutes. Some are normal: bots ask for pages that do not exist. Amber from 25 %, red from 50 %.'),
            $classRow('5xx', 5, 'Server errors (the app failed, did not answer, or no route), as a share of all requests in the last 15 minutes. Amber from 1 %, red from 5 %.'),
        ];
    }
}
