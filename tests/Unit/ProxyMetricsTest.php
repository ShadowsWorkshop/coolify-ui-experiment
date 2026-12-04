<?php

use App\Support\ProxyMetrics;

$output = function (int $ticks, int $rssKb, int $rx, int $tx, string $prometheus = ''): string {
    return "1 (traefik) S 0 1 1 0 -1 4194560 100 0 0 0 {$ticks} 0 0 0 20 0 9 0\n__M__\nVmRSS:\t   {$rssKb} kB\n__M__\n"
        ."Inter-|   Receive\n face |bytes packets\n    lo:  999 1 0 0 0 0 0 0  999 1 0 0 0 0 0 0\n  eth0: {$rx} 10 0 0 0 0 0 0 {$tx} 9 0 0 0 0 0 0\n__M__\n".$prometheus;
};

it('reads the CPU time, the memory, the network bytes and the runtime values of a sample', function () use ($output) {
    $sample = ProxyMetrics::parse($output(250, 40960, 5000, 7000, implode("\n", [
        'go_goroutines 42',
        'go_threads 9',
        'go_memstats_heap_inuse_bytes 1.2e+07',
        'go_gc_duration_seconds_count 30',
        'traefik_open_connections{entrypoint="https",protocol="TCP"} 5',
        'traefik_open_connections{entrypoint="http",protocol="TCP"} 1',
        'traefik_open_connections{entrypoint="metrics",protocol="TCP"} 1',
    ])), 1000);

    expect($sample)->toBe(['t' => 1000, 'cpu' => 2.5, 'rss' => 40960 * 1024, 'rx' => 5000, 'tx' => 7000,
        'goroutines' => 42.0, 'threads' => 9.0, 'heap' => 12000000.0, 'gc' => 30.0, 'connections' => 6.0])
        ->and(ProxyMetrics::parse('no proxy', 1000))->toBeNull();
});

it('turns two samples into rates: CPU of all cores, bytes a second and collections a minute', function () use ($output) {
    $first = ProxyMetrics::parse($output(100, 1024, 1000, 2000, "go_gc_duration_seconds_count 10\ngo_goroutines 40"), 0);
    $second = ProxyMetrics::parse($output(150, 2048, 6000, 4000, "go_gc_duration_seconds_count 11\ngo_goroutines 41"), 5000);
    // After a gap of more than a minute: values, but no rates.
    $late = ProxyMetrics::parse($output(160, 2048, 7000, 5000), 125000);

    $lines = ProxyMetrics::series([$first, $second, $late], 2);

    expect($lines['cpu'])->toBe([[5000, 5.0]])
        ->and($lines['in'])->toBe([[5000, 1000.0]])
        ->and($lines['out'])->toBe([[5000, 400.0]])
        ->and($lines['gc'])->toBe([[5000, 12.0]])
        ->and($lines['memory'])->toBe([[0, 1048576], [5000, 2097152], [125000, 2097152]])
        ->and($lines['goroutines'])->toBe([[0, 40.0], [5000, 41.0]]);
});

it('keeps the rates of the history, a sample a minute, with a longer gap', function () use ($output) {
    $first = ProxyMetrics::parse($output(100, 1024, 0, 0), 0);
    $second = ProxyMetrics::parse($output(160, 1024, 60000, 0), 61000);

    expect(ProxyMetrics::series([$first, $second], 1)['in'])->toBe([])
        ->and(ProxyMetrics::series([$first, $second], 1, 150)['in'])->toBe([[61000, round(60000 / 61)]])
        ->and(ProxyMetrics::series([$first, $second], 1, 150)['cpu'])->toBe([[61000, round(0.6 / 61 * 100, 3)]]);
});
