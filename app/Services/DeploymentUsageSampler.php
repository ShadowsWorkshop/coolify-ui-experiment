<?php

namespace App\Services;

use App\Models\ApplicationDeploymentQueue;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Redis;

/**
 * UX experiment, not ready for production: measures what a deployment itself uses on its server, two times each
 * second while it runs (Resource usage of the deployment page).
 *
 * One sampler process serves all deployments (daemon(): `php artisan deployment:usage-daemon`). It is already
 * running when a deployment is created, so starting the sampling of a deployment is one push to a Redis list
 * (start()): nothing boots at the moment of a deploy, and the sampler is connected before the work starts. The first
 * deployment after a restart starts the process. A DeploymentUsageSession holds the sampling of one deployment.
 *
 * For each deployment one SSH command stays open and prints the counters of the control groups that do its work:
 * - the helper container of the deployment (git, the Docker client, Nixpacks or Railpack);
 * - the build steps of Docker (BuildKit runs each RUN step in its own control group);
 * - the Docker daemon and containerd (they pull, unpack and export the image layers). Their CPU counts in full;
 *   their memory counts only as far as it grew since the deployment started.
 *
 * Limits: control groups v2 only; build steps of another deployment on the same server at the same time count too;
 * a build server that is selected after the start is not read.
 */
class DeploymentUsageSampler
{
    /** The longest time one deployment is sampled. */
    public const MAX_SECONDS = 3600;

    /** The Redis list of the deployments (ids) that the sampler process must start to sample. */
    private const QUEUE_KEY = 'deployment-usage:queue';

    /** The cache key that says a sampler process is alive (it writes it every few seconds). */
    private const DAEMON_KEY = 'deployment-usage:daemon';

    /** Seconds without a deployment after which the sampler process ends (the next deployment starts a new one). */
    private const IDLE_SECONDS = 6 * 3600;

    /** Seconds between two samples. */
    public const INTERVAL_SECONDS = 0.5;

    /** The cache key of the samples of a running deployment. */
    public static function liveKey(int $deploymentQueueId): string
    {
        return 'deployment-usage:live:'.$deploymentQueueId;
    }

    /**
     * Ask the sampler process to sample a deployment. Called when the deployment is created (so the sampler is
     * connected when the work starts) and again when it starts to run; the process ignores a deployment it already
     * samples. When no sampler process is alive, one is started, at a low priority, so its start does not slow the
     * request. Not in tests.
     */
    public static function start(ApplicationDeploymentQueue $deployment): void
    {
        if (app()->runningUnitTests()) {
            return;
        }

        Redis::connection()->rpush(self::QUEUE_KEY, (string) $deployment->id);
        self::warm();
    }

    /**
     * Start the sampler process when none is alive. The application pages call it, so the process is already
     * running when someone clicks Deploy.
     */
    public static function warm(): void
    {
        if (app()->runningUnitTests() || Cache::has(self::DAEMON_KEY) || ! Cache::add(self::DAEMON_KEY.':starting', true, 10)) {
            return;
        }

        Process::path(base_path())->run('nohup nice -n 10 '.escapeshellarg(PHP_BINDIR.'/php').' artisan deployment:usage-daemon < /dev/null > /dev/null 2>&1 &');
    }

    /** The name of the container that reads the control groups when the SSH user cannot see them. */
    public static function readerName(string $containerName): string
    {
        return 'coolify-usage-'.$containerName;
    }

    /**
     * The remote command: the loop of loop(), on the server itself when the control groups of Docker are visible
     * there. When they are not (the SSH session is in a container that only has the Docker socket, as the dev
     * server), the same loop runs in a helper container that sees the control groups of the host.
     */
    public static function script(string $containerName, string $helperImage): string
    {
        $name = preg_match('/^[A-Za-z0-9_.-]+$/', $containerName) ? $containerName : '';
        $loop = self::loop($name);
        $reader = self::readerName($name === '' ? 'unknown' : $name);
        $image = escapeshellarg($helperImage);

        return <<<SH
        if [ -r /sys/fs/cgroup/system.slice/docker.service/cpu.stat ] || [ -d /sys/fs/cgroup/docker ]; then
        {$loop}
        else
        docker rm -f {$reader} >/dev/null 2>&1
        exec docker run --rm -i --name {$reader} --cgroupns=host -v /sys/fs/cgroup:/sys/fs/cgroup:ro -v /var/run/docker.sock:/var/run/docker.sock {$image} sh -s <<'COOLIFY_USAGE_LOOP'
        {$loop}
        COOLIFY_USAGE_LOOP
        fi
        SH;
    }

    /**
     * The loop. First the CPU count, then for each sample: the uptime (the clock of the sample), the first line of
     * /proc/stat, the counters of each control group (U: CPU time in µs, M: memory, I: the part of it that is file
     * cache not in use) and the memory of the server (H), then E. It ends when the helper container of the
     * deployment is gone for a few seconds, or after the longest time.
     */
    public static function loop(string $name): string
    {
        $limit = (int) (self::MAX_SECONDS / self::INTERVAL_SECONDS);
        $interval = self::INTERVAL_SECONDS;

        return <<<SH
        cg=/sys/fs/cgroup
        name='{$name}'
        hid=''
        gone=0
        echo "N \$(nproc 2>/dev/null || grep -c ^processor /proc/cpuinfo)"
        i=0
        while [ \$i -lt {$limit} ] && [ \$gone -lt 8 ]; do
            if [ -z "\$hid" ] && [ -n "\$name" ] && [ \$((i % 2)) -eq 0 ]; then
                hid=\$(docker ps -aq --no-trunc --filter "name=^\${name}\$" 2>/dev/null | head -n1)
            fi
            if [ -n "\$hid" ] && [ ! -d "\$cg/system.slice/docker-\$hid.scope" ] && [ ! -d "\$cg/docker/\$hid" ]; then gone=\$((gone+1)); fi
            set --
            for d in "\$cg/system.slice/docker.service" "\$cg/system.slice/containerd.service" "\$cg"/system.slice/system.slice:docker:* "\$cg"/docker/buildkit/* \${hid:+"\$cg/system.slice/docker-\$hid.scope" "\$cg/docker/\$hid"}; do
                [ -r "\$d/cpu.stat" ] && set -- "\$@" "\$d/cpu.stat" "\$d/memory.current" "\$d/memory.stat"
            done
            read -r up rest < /proc/uptime
            read -r c < /proc/stat
            echo "T \$up" || exit 0
            echo "\$c"
            awk 'FILENAME ~ /cpu\\.stat\$/ && \$1 == "usage_usec" { print "U", FILENAME, \$2 }
                FILENAME ~ /memory\\.current\$/ { print "M", FILENAME, \$1 }
                FILENAME ~ /memory\\.stat\$/ && \$1 == "inactive_file" { print "I", FILENAME, \$2 }
                \$1 == "MemTotal:" { t = \$2 } \$1 == "MemAvailable:" { a = \$2 }
                END { print "H", t, a }' "\$@" /proc/meminfo 2>/dev/null
            echo E
            i=\$((i+1))
            if [ \$i -eq 1 ]; then sleep 0.2; else sleep {$interval}; fi
        done
        SH;
    }

    /**
     * The lines of one sample as counters.
     *
     * @param  list<string>  $lines  from "T …" to the line before "E"
     * @return array{up: float, host: ?array{busy: int, total: int}, memory_total: int, memory_used: int, groups: array<string, array{daemon: bool, usage: int, memory: int}>}|null
     */
    public static function parseTick(array $lines): ?array
    {
        $up = null;
        $host = null;
        $memoryTotal = 0;
        $memoryUsed = 0;
        $groups = [];
        foreach ($lines as $line) {
            $parts = preg_split('/\s+/', trim($line));
            switch ($parts[0] ?? '') {
                case 'T':
                    $up = (float) ($parts[1] ?? 0);
                    break;
                case 'cpu':
                    // user nice system idle iowait irq softirq steal (guest times are part of user and nice).
                    $fields = array_map('intval', array_slice($parts, 1, 8));
                    $host = count($fields) < 4 ? null : ['busy' => array_sum($fields) - $fields[3] - ($fields[4] ?? 0), 'total' => array_sum($fields)];
                    break;
                case 'H':
                    $memoryTotal = (int) ($parts[1] ?? 0) * 1024;
                    $memoryUsed = max(0, ((int) ($parts[1] ?? 0) - (int) ($parts[2] ?? 0)) * 1024);
                    break;
                case 'U':
                case 'M':
                case 'I':
                    $group = dirname((string) ($parts[1] ?? ''));
                    $groups[$group] ??= ['daemon' => (bool) preg_match('#/(docker|containerd)\.service$#', $group), 'usage' => 0, 'memory' => 0];
                    $value = (int) ($parts[2] ?? 0);
                    if ($parts[0] === 'U') {
                        $groups[$group]['usage'] = $value;
                    } else {
                        // Memory as `docker stats` shows it: without the file cache that is not in use.
                        $groups[$group]['memory'] += $parts[0] === 'M' ? $value : -$value;
                    }
                    break;
            }
        }

        return $up === null ? null : ['up' => $up, 'host' => $host, 'memory_total' => $memoryTotal, 'memory_used' => $memoryUsed, 'groups' => $groups];
    }

    /**
     * What the deployment used between two samples.
     *
     * @param  array<string, mixed>  $tick  from parseTick()
     * @param  array<string, mixed>|null  $previous  the sample before it
     * @param  array<string, int>  $baseline  the memory of each daemon when it was first seen (filled here)
     * @return array{cpu: ?float, memory: float, host_cpu: ?float, host_memory: float}
     */
    public static function measure(array $tick, ?array $previous, int $cpus, array &$baseline): array
    {
        $memory = 0;
        foreach ($tick['groups'] as $path => $group) {
            if ($group['daemon']) {
                $baseline[$path] ??= $group['memory'];
                $memory += max(0, $group['memory'] - $baseline[$path]);
            } else {
                $memory += max(0, $group['memory']);
            }
        }

        $cpu = null;
        $hostCpu = null;
        $elapsed = $previous === null ? 0.0 : ($tick['up'] - $previous['up']) * 1_000_000;
        if ($elapsed > 0) {
            $used = 0;
            foreach ($tick['groups'] as $path => $group) {
                $before = $previous['groups'][$path]['usage'] ?? null;
                // A control group that is new (a build step, the helper container) did all its work since the
                // last sample; a daemon that is new to this sampler did not.
                $used += $before === null ? ($group['daemon'] ? 0 : $group['usage']) : max(0, $group['usage'] - $before);
            }
            $cpu = round(min(100, $used / ($elapsed * max(1, $cpus)) * 100), 2);
            if ($tick['host'] !== null && ($previous['host'] ?? null) !== null && $tick['host']['total'] > $previous['host']['total']) {
                $hostCpu = round(($tick['host']['busy'] - $previous['host']['busy']) / ($tick['host']['total'] - $previous['host']['total']) * 100, 2);
            }
        }

        return ['cpu' => $cpu, 'memory' => (float) $memory, 'host_cpu' => $hostCpu, 'host_memory' => (float) $tick['memory_used']];
    }

    /**
     * The sampler process: it waits for deployments on the Redis list and pumps the session of each one until it
     * ends. Only one runs. It ends by itself after a long time without a deployment, or when it is idle and its code
     * changed (so a development instance picks up changes).
     */
    public function daemon(): void
    {
        if (! Cache::add(self::DAEMON_KEY, getmypid(), 15)) {
            return;
        }

        $redis = Redis::connection();
        /** @var array<int, DeploymentUsageSession> $sessions */
        $sessions = [];
        // Deployments that are not in the database yet (their transaction is still open): id => since when.
        $pending = [];
        $beatAt = microtime(true);
        $idleSince = $beatAt;
        $code = self::codeTime();

        try {
            while (true) {
                $now = microtime(true);
                $busy = $sessions !== [] || $pending !== [];
                if ($now - $beatAt >= 5) {
                    Cache::put(self::DAEMON_KEY, getmypid(), 15);
                    $beatAt = $now;
                    if (! $busy && ($now - $idleSince >= self::IDLE_SECONDS || self::codeTime() !== $code)) {
                        break;
                    }
                }

                // Idle: wait on the list (no CPU, and a new deployment starts at once). Busy: only look.
                $id = $busy ? $redis->lpop(self::QUEUE_KEY) : ($redis->blpop(self::QUEUE_KEY, 1)[1] ?? null);
                while ($id) {
                    $pending[(int) $id] ??= $now;
                    $id = $redis->lpop(self::QUEUE_KEY);
                }
                foreach ($pending as $id => $since) {
                    $session = isset($sessions[$id]) ? false : DeploymentUsageSession::open($id);
                    if ($session instanceof DeploymentUsageSession) {
                        $sessions[$id] = $session;
                    }
                    if ($session !== null || $now - $since > 5) {
                        unset($pending[$id]);
                    }
                }
                foreach ($sessions as $id => $session) {
                    try {
                        if ($session->pump()) {
                            continue;
                        }
                        $session->close();
                    } catch (\Throwable $e) {
                        Log::warning('The usage sampling of a deployment stopped.', ['deployment_id' => $id, 'error' => $e->getMessage()]);
                        try {
                            $session->close();
                        } catch (\Throwable) {
                            // Its remote loop ends by itself.
                        }
                    }
                    unset($sessions[$id]);
                }
                if ($sessions !== [] || $pending !== []) {
                    $idleSince = $now;
                    usleep(100_000);
                }
            }
        } finally {
            foreach ($sessions as $session) {
                try {
                    $session->close();
                } catch (\Throwable) {
                    // The process ends.
                }
            }
            Cache::forget(self::DAEMON_KEY);
        }
    }

    /** When the code of the sampler last changed. */
    private static function codeTime(): int
    {
        clearstatcache();

        return max((int) filemtime(__FILE__), (int) filemtime(__DIR__.'/DeploymentUsageSession.php'));
    }
}
