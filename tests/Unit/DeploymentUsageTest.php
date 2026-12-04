<?php

use App\Services\DeploymentUsageSampler;
use App\Support\DeploymentUsage;

/** The lines of one sample of the remote loop. */
function usageTick(float $up, int $helperUsage, int $daemonUsage, int $daemonMemory = 100_000_000): array
{
    $cg = '/sys/fs/cgroup/system.slice';

    return [
        "T {$up}",
        'cpu  100 0 50 800 50 0 0 0 0 0',
        "U {$cg}/docker.service/cpu.stat {$daemonUsage}",
        "M {$cg}/docker.service/memory.current {$daemonMemory}",
        "I {$cg}/docker.service/memory.stat 20000000",
        "U {$cg}/docker-abc.scope/cpu.stat {$helperUsage}",
        "M {$cg}/docker-abc.scope/memory.current 50000000",
        "I {$cg}/docker-abc.scope/memory.stat 10000000",
        'H 2000000 500000',
    ];
}

it('reads the counters of a sample', function () {
    $tick = DeploymentUsageSampler::parseTick(usageTick(100.5, 400_000, 900_000));

    expect($tick['up'])->toBe(100.5)
        ->and($tick['host'])->toBe(['busy' => 150, 'total' => 1000])
        ->and($tick['memory_total'])->toBe(2_048_000_000)
        ->and($tick['memory_used'])->toBe(1_536_000_000)
        ->and($tick['groups']['/sys/fs/cgroup/system.slice/docker.service'])->toBe(['daemon' => true, 'usage' => 900_000, 'memory' => 80_000_000])
        ->and($tick['groups']['/sys/fs/cgroup/system.slice/docker-abc.scope'])->toBe(['daemon' => false, 'usage' => 400_000, 'memory' => 40_000_000]);
});

it('measures what the deployment used between two samples', function () {
    $baseline = [];
    $first = DeploymentUsageSampler::parseTick(usageTick(100.0, 0, 1_000_000));
    $second = DeploymentUsageSampler::parseTick(usageTick(100.5, 200_000, 1_050_000, 130_000_000));

    expect(DeploymentUsageSampler::measure($first, null, 2, $baseline)['cpu'])->toBeNull();
    $values = DeploymentUsageSampler::measure($second, $first, 2, $baseline);

    // 250 ms of CPU time in 500 ms on 2 cores; the helper (40 MB) and what the daemon grew (30 MB).
    expect($values['cpu'])->toBe(25.0)
        ->and($values['memory'])->toBe(70_000_000.0)
        ->and($values['host_memory'])->toBe(1_536_000_000.0);
});

it('counts all the work of a build step that is new', function () {
    $baseline = [];
    $first = DeploymentUsageSampler::parseTick(usageTick(100.0, 0, 1_000_000));
    $lines = usageTick(100.5, 0, 1_000_000);
    $lines[] = 'U /sys/fs/cgroup/system.slice/system.slice:docker:step1/cpu.stat 300000';
    $lines[] = 'M /sys/fs/cgroup/system.slice/system.slice:docker:step1/memory.current 5000000';

    expect(DeploymentUsageSampler::measure(DeploymentUsageSampler::parseTick($lines), $first, 1, $baseline)['cpu'])->toBe(60.0);
});

it('gives the page the samples as time since the start of the deployment', function () {
    $snapshot = DeploymentUsage::snapshot(
        ['cpu' => [[1_000_500, 40.0], [1_001_000, 60.0]], 'memory' => [[1_000_500, 5e7]], 'host_memory' => [[1_000_500, 1.9e9]]],
        2_000_000_000,
        ['name' => 'localhost', 'cpus' => 2],
        true,
    );
    $payload = DeploymentUsage::payload($snapshot, 1_000_000, 1_004_000, [['key' => 'build', 'label' => 'Build image', 'offset_ms' => 500, 'ms' => 900], ['key' => 'post', 'label' => 'Not run', 'offset_ms' => null]], false);

    expect($payload['cpu'])->toBe([[500, 40.0], [1000, 60.0]])
        ->and($payload['w'])->toBe(4000)
        ->and($payload['cpus'])->toBe(2)
        ->and($payload['steps'])->toBe([['build', 'Build image', 500, 900]])
        ->and(DeploymentUsage::hasSamples($snapshot))->toBeTrue()
        ->and(DeploymentUsage::hasSamples(null))->toBeFalse()
        ->and(DeploymentUsage::memoryPressure($snapshot))->toBe(95.0);
});

it('keeps at most the maximum number of samples', function () {
    $samples = array_map(fn (int $second): array => [$second * 1000, (float) ($second % 100)], range(0, 2999));

    expect(count(DeploymentUsage::thin($samples)))->toBeLessThanOrEqual(DeploymentUsage::MAX_SAMPLES)
        ->and(DeploymentUsage::thin(array_slice($samples, 0, 10)))->toHaveCount(10);
});
