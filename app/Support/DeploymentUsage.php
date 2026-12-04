<?php

namespace App\Support;

/**
 * UX experiment: the CPU and memory that a deployment itself used on its server (its helper container, the build
 * steps of Docker and the work of the Docker daemon), with the usage of the whole server next to it.
 * App\Services\DeploymentUsageSampler reads two samples each second while the deployment runs. The page draws them
 * in the browser (resources/js/deployment-usage.js) on the time axis of the Timing chart.
 */
final class DeploymentUsage
{
    /** The series of a snapshot: [time (ms), value]. CPU: share of all cores (0 to 100). Memory: bytes. */
    public const SERIES = ['cpu', 'memory', 'host_cpu', 'host_memory'];

    /** The most samples of one series in a snapshot; a longer deployment keeps averages. */
    public const MAX_SAMPLES = 600;

    /** From this share of its memory on, the server had almost nothing left. */
    public const HIGH_PERCENT = 90.0;

    /**
     * The samples of a deployment as they are kept on it (`resource_usage`) and, while it runs, in the cache.
     *
     * @param  array<string, list<array{0: int, 1: float}>>  $series  by name of SERIES
     * @param  array{name: string, cpus: ?int}  $server
     * @param  bool  $complete  the deployment ended, so no later sample comes
     * @return array<string, mixed>
     */
    public static function snapshot(array $series, ?int $memoryTotal, array $server, bool $complete): array
    {
        $snapshot = [
            'version' => 2,
            'server' => ['name' => (string) $server['name'], 'cpus' => $server['cpus'] ?: null],
            'complete' => $complete,
            'captured_at' => (int) now()->getTimestampMs(),
            'memory_total' => $memoryTotal > 0 ? $memoryTotal : null,
        ];
        foreach (self::SERIES as $name) {
            $snapshot[$name] = self::thin($series[$name] ?? []);
        }

        return $snapshot;
    }

    /** True when the snapshot has a sample of the deployment itself. */
    public static function hasSamples(?array $snapshot): bool
    {
        return is_array($snapshot) && (($snapshot['cpu'] ?? []) !== [] || ($snapshot['memory'] ?? []) !== []);
    }

    /**
     * What the page draws: each series as [ms since the start of the deployment, value], and the steps.
     *
     * @param  array<string, mixed>|null  $snapshot  from snapshot()
     * @param  list<array<string, mixed>>  $steps  the steps of DeploymentSteps::of()
     * @return array<string, mixed>
     */
    public static function payload(?array $snapshot, int $originMs, int $endMs, array $steps, bool $live): array
    {
        $offsets = fn (array $samples): array => array_map(
            fn (array $sample): array => [(int) $sample[0] - $originMs, round((float) $sample[1], 2)],
            array_values($samples),
        );

        return [
            'origin' => $originMs,
            // The clock of the server: while it runs, the page draws the line up to now.
            'now' => (int) now()->getTimestampMs(),
            'live' => $live,
            'w' => max(1, $endMs - $originMs),
            'cpu' => $offsets($snapshot['cpu'] ?? []),
            'memory' => $offsets($snapshot['memory'] ?? []),
            'hostCpu' => $offsets($snapshot['host_cpu'] ?? []),
            'hostMemory' => $offsets($snapshot['host_memory'] ?? []),
            'total' => $snapshot['memory_total'] ?? null,
            'cpus' => data_get($snapshot, 'server.cpus'),
            'steps' => collect($steps)->filter(fn ($step) => ($step['offset_ms'] ?? null) !== null)
                ->map(fn ($step) => [$step['key'], $step['label'], (int) $step['offset_ms'], (int) ($step['ms'] ?? 0)])
                ->values()->all(),
        ];
    }

    /**
     * The highest share of the memory of the whole server during the deployment, when the server had almost
     * nothing left (a build that needs more memory then fails, or the server gets slow).
     *
     * @param  array<string, mixed>|null  $snapshot
     */
    public static function memoryPressure(?array $snapshot): ?float
    {
        $total = (int) ($snapshot['memory_total'] ?? 0);
        $used = array_column($snapshot['host_memory'] ?? [], 1);
        if ($total <= 0 || $used === []) {
            return null;
        }
        $share = round(max($used) / $total * 100, 1);

        return $share >= self::HIGH_PERCENT ? $share : null;
    }

    /**
     * At most MAX_SAMPLES samples: more are averaged into equal parts of the time.
     *
     * @param  list<array{0: int, 1: float}>  $samples
     * @return list<array{0: int, 1: float}>
     */
    public static function thin(array $samples): array
    {
        if (count($samples) <= self::MAX_SAMPLES) {
            return $samples;
        }
        $first = $samples[0][0];
        $width = (int) ceil(($samples[count($samples) - 1][0] - $first + 1) / self::MAX_SAMPLES);
        $buckets = [];
        foreach ($samples as [$time, $value]) {
            $bucket = intdiv($time - $first, $width);
            $buckets[$bucket]['time'] = ($buckets[$bucket]['time'] ?? 0) + $time;
            $buckets[$bucket]['value'] = ($buckets[$bucket]['value'] ?? 0) + $value;
            $buckets[$bucket]['count'] = ($buckets[$bucket]['count'] ?? 0) + 1;
        }

        return array_values(array_map(
            fn (array $bucket): array => [(int) round($bucket['time'] / $bucket['count']), round($bucket['value'] / $bucket['count'], 2)],
            $buckets,
        ));
    }
}
