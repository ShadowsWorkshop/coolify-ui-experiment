<?php

namespace App\Support;

use App\Actions\Proxy\EnableTraefikMetrics;
use App\Models\Server;
use Illuminate\Support\Facades\Cache;

/**
 * Proxy › Metrics: a sample of the Traefik process every EVERY seconds while the page is open, kept for WINDOW seconds
 * (as the live charts of n4-supervisor's Nginx page), and a sample a minute in the background, kept for HISTORY seconds
 * (the ranges of an hour to a day). One `docker exec` reads the process CPU time and memory
 * (/proc/1), the bytes of the container's networks (/proc/net/dev) and, when they are on, Traefik's Prometheus metrics
 * (Go runtime and open connections). The rates (CPU, network, garbage collections) come from two samples in a row.
 */
final class ProxyMetrics
{
    public const EVERY = 5;

    public const WINDOW = 900;

    /** The history: a sample a minute (SampleProxyMetricsJob), kept for 24 hours. */
    public const HISTORY = 86400;

    /** Ranges of the page: minutes of history (live: the samples of the open page). */
    public const RANGES = ['live' => 15, '1h' => 60, '6h' => 360, '24h' => 1440];

    /** Prometheus name => sample key. */
    private const RUNTIME = [
        'go_goroutines' => 'goroutines',
        'go_threads' => 'threads',
        'go_memstats_heap_inuse_bytes' => 'heap',
        'go_gc_duration_seconds_count' => 'gc',
        'traefik_open_connections' => 'connections',
    ];

    /** The kept samples, with a new one when the newest is older than EVERY seconds (two viewers share them). */
    public static function samples(Server $server): array
    {
        $key = "server:{$server->id}:proxy-metrics";
        $samples = Cache::get($key, []);
        $now = (int) now()->getTimestampMs();
        $last = $samples === [] ? null : $samples[array_key_last($samples)];
        if ($last === null || $now - $last['t'] >= (self::EVERY - 1) * 1000) {
            if ($sample = self::read($server, $now)) {
                $samples[] = $sample;
            }
            $samples = array_values(array_filter($samples, fn ($sample) => $sample['t'] >= $now - self::WINDOW * 1000));
            Cache::put($key, $samples, self::WINDOW);
        }

        return $samples;
    }

    /** Adds a sample to the history (a minute a sample) and drops the ones older than HISTORY. */
    public static function record(Server $server): void
    {
        $now = (int) now()->getTimestampMs();
        $sample = self::read($server, $now);
        if ($sample === null) {
            return;
        }
        $key = "server:{$server->id}:proxy-metrics:history";
        $samples = array_values(array_filter([...Cache::get($key, []), $sample], fn ($kept) => $kept['t'] >= $now - self::HISTORY * 1000));
        Cache::put($key, $samples, self::HISTORY + 3600);
    }

    /** The history samples of the last $minutes. */
    public static function history(Server $server, int $minutes): array
    {
        $from = (int) now()->getTimestampMs() - $minutes * 60000;

        return array_values(array_filter(Cache::get("server:{$server->id}:proxy-metrics:history", []), fn ($sample) => $sample['t'] >= $from));
    }

    public static function read(Server $server, int $at): ?array
    {
        $prometheus = 'wget -qO- -T 2 http://'.EnableTraefikMetrics::ADDRESS.'/metrics 2>/dev/null || wget -qO- -T 2 http://127.0.0.1:8080/metrics 2>/dev/null';
        $names = implode('|', array_keys(self::RUNTIME));
        // 'true' at the end: grep finds nothing while the runtime metrics are off, and that is not a failure.
        $inside = "cat /proc/1/stat; echo __M__; grep VmRSS /proc/1/status; echo __M__; cat /proc/net/dev; echo __M__; ({$prometheus}) | grep -E '^({$names})[ {]'; true";
        try {
            $output = (string) instant_remote_process(['docker exec coolify-proxy sh -c '.escapeshellarg($inside)], $server, false);
        } catch (\Throwable) {
            return null;
        }

        return self::parse($output, $at);
    }

    /** One sample: t (ms), cpu (seconds of CPU time), rss and rx / tx (bytes), and the runtime values that were there. */
    public static function parse(string $output, int $at): ?array
    {
        $parts = explode('__M__', $output);
        if (count($parts) < 4) {
            return null;
        }
        // /proc/1/stat: the fields after "(name) "; utime and stime are fields 14 and 15, in ticks of 1/100 s.
        $stat = trim($parts[0]);
        $fields = preg_split('/\s+/', substr($stat, (int) strrpos($stat, ')') + 2));
        $cpu = isset($fields[11], $fields[12]) && is_numeric($fields[11]) ? ((int) $fields[11] + (int) $fields[12]) / 100 : null;
        $rss = preg_match('/VmRSS:\s+(\d+)\s*kB/i', $parts[1], $match) ? (int) $match[1] * 1024 : null;
        $rx = $tx = null;
        foreach (preg_split('/\R/', $parts[2]) as $line) {
            if (preg_match('/^\s*([^:\s]+):\s*(.+)$/', $line, $match) && $match[1] !== 'lo') {
                $columns = preg_split('/\s+/', trim($match[2]));
                $rx = ($rx ?? 0) + (int) $columns[0];
                $tx = ($tx ?? 0) + (int) ($columns[8] ?? 0);
            }
        }
        $runtime = [];
        foreach (preg_split('/\R/', $parts[3]) as $line) {
            if (! preg_match('/^([a-z_]+)(\{[^}]*\})?\s+(\S+)/', trim($line), $match) || ! isset(self::RUNTIME[$match[1]]) || ! is_numeric($match[3])) {
                continue;
            }
            // The read itself is a connection on the metrics entry point: not counted.
            if (str_contains($match[2], 'entrypoint="metrics"')) {
                continue;
            }
            $name = self::RUNTIME[$match[1]];
            $runtime[$name] = ($runtime[$name] ?? 0) + (float) $match[3];
        }

        return ['t' => $at, 'cpu' => $cpu, 'rss' => $rss, 'rx' => $rx, 'tx' => $tx, ...$runtime];
    }

    /**
     * The chart lines: [[t, value], …] each. cpu: % of all cores; memory, heap: bytes; in, out: bytes a second; gc:
     * collections a minute; goroutines, threads, connections: counts. No rate across a gap longer than $gap seconds (a
     * minute for the live samples, more for the history: a sample a minute).
     */
    public static function series(array $samples, int $cores, int $gap = 60): array
    {
        $lines = array_fill_keys(['cpu', 'memory', 'in', 'out', 'goroutines', 'threads', 'heap', 'gc', 'connections'], []);
        $previous = null;
        foreach ($samples as $sample) {
            $t = $sample['t'];
            if ($sample['rss'] !== null) {
                $lines['memory'][] = [$t, $sample['rss']];
            }
            foreach (['goroutines', 'threads', 'heap', 'connections'] as $key) {
                if (isset($sample[$key])) {
                    $lines[$key][] = [$t, $sample[$key]];
                }
            }
            $seconds = $previous ? ($t - $previous['t']) / 1000 : 0;
            if ($seconds > 0 && $seconds <= $gap) {
                // A counter that went back (a restart) gives no rate.
                $rate = fn (string $key) => isset($sample[$key], $previous[$key]) && $sample[$key] >= $previous[$key] ? ($sample[$key] - $previous[$key]) / $seconds : null;
                foreach (['cpu' => fn ($v) => round($v * 100 / max(1, $cores), 3), 'rx' => null, 'tx' => null, 'gc' => fn ($v) => round($v * 60, 2)] as $key => $scale) {
                    if (($value = $rate($key)) !== null) {
                        $lines[['rx' => 'in', 'tx' => 'out'][$key] ?? $key][] = [$t, $scale ? $scale($value) : round($value)];
                    }
                }
            }
            $previous = $sample;
        }

        return $lines;
    }
}
