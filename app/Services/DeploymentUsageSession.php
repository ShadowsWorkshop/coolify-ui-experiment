<?php

namespace App\Services;

use App\Enums\ApplicationDeploymentStatus;
use App\Events\DeploymentUsageSampled;
use App\Helpers\SshMultiplexingHelper;
use App\Models\ApplicationDeploymentQueue;
use App\Models\Server;
use App\Support\DeploymentUsage;
use Illuminate\Contracts\Process\InvokedProcess;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;

/**
 * UX experiment: the sampling of one deployment in the sampler process (DeploymentUsageSampler::daemon()). It holds
 * the open SSH command that prints the counters, and each pump() reads what came in: a sample goes to the browser at
 * once (DeploymentUsageSampled over Reverb), to the cache, and to the deployment (`resource_usage`) every few seconds
 * and at the end. While the deployment waits in the queue, the session only keeps its connection ready: what runs
 * on the server then is not the work of this deployment.
 */
class DeploymentUsageSession
{
    /** Seconds a session stays ready for a deployment that waits in the queue. */
    private const QUEUE_SECONDS = 120;

    /** Seconds the samples of a running deployment stay in the cache after the last one. */
    private const LIVE_SECONDS = 120;

    /** Seconds between two writes of the samples to the deployment while it runs. */
    private const STORE_SECONDS = 5;

    /** Seconds the sampling goes on after the deployment ended, for its last moments. */
    private const TAIL_SECONDS = 1.5;

    /** @var array<string, list<array{0: int, 1: float}>> */
    private array $series;

    private ?int $memoryTotal = null;

    private ?int $cpus = null;

    /** @var array<string, mixed>|null */
    private ?array $previous = null;

    /** @var array<string, int> */
    private array $baseline = [];

    /** @var array{at: int, up: float}|null */
    private ?array $clock = null;

    /** @var list<string> */
    private array $lines = [];

    private string $buffer = '';

    private float $startedAt;

    private float $checkedAt = 0.0;

    private float $storedAt;

    private ?float $endedAt = null;

    private bool $queued;

    private function __construct(
        private ApplicationDeploymentQueue $deployment,
        private Server $server,
        private InvokedProcess $process,
    ) {
        $this->series = array_fill_keys(DeploymentUsage::SERIES, []);
        $this->startedAt = microtime(true);
        $this->storedAt = $this->startedAt;
        $this->queued = $deployment->status === ApplicationDeploymentStatus::QUEUED->value;
    }

    /**
     * Open the session of a deployment: connect to its server and start the remote loop.
     *
     * @return self|false|null null when the deployment is not in the database yet (its transaction is still open),
     *                         false when there is nothing to sample
     */
    public static function open(int $deploymentQueueId): self|false|null
    {
        $deployment = ApplicationDeploymentQueue::query()->find($deploymentQueueId);
        if ($deployment === null) {
            return null;
        }
        if (self::ended($deployment)) {
            return false;
        }
        $server = Server::query()->find($deployment->build_server_id ?? $deployment->server_id);
        if ($server === null || $server->isTransferredAway()) {
            return false;
        }

        $limit = DeploymentUsageSampler::MAX_SECONDS + 60;
        $process = Process::timeout($limit)->start(
            SshMultiplexingHelper::generateSshCommand(
                $server,
                DeploymentUsageSampler::script((string) $deployment->deployment_uuid, config('constants.coolify.helper_image').':'.getHelperVersion()),
                commandTimeout: $limit,
            )
        );

        return new self($deployment, $server, $process);
    }

    /**
     * Read what the remote loop printed since the last call. Returns false when the sampling is over.
     */
    public function pump(): bool
    {
        if (! $this->process->running()) {
            return false;
        }

        $this->buffer .= $this->process->latestOutput();
        $added = false;
        while (($end = strpos($this->buffer, "\n")) !== false) {
            $line = substr($this->buffer, 0, $end);
            $this->buffer = substr($this->buffer, $end + 1);
            if (preg_match('/^N (\d+)/', $line, $match)) {
                $this->cpus = (int) $match[1] ?: null;

                continue;
            }
            if (trim($line) !== 'E') {
                $this->lines[] = $line;

                continue;
            }
            $tick = DeploymentUsageSampler::parseTick($this->lines);
            $this->lines = [];
            if ($tick === null) {
                continue;
            }
            // The clock of a sample is the uptime of the server, from the time the first sample came in.
            $this->clock ??= ['at' => (int) now()->getTimestampMs(), 'up' => $tick['up']];
            $at = $this->clock['at'] + (int) round(($tick['up'] - $this->clock['up']) * 1000);
            $values = DeploymentUsageSampler::measure($tick, $this->previous, $this->cpus ?? 1, $this->baseline);
            $this->previous = $tick;
            $this->memoryTotal = $tick['memory_total'];
            // The CPU is the work between two samples: the first sample has none. In the queue nothing is kept.
            if ($values['cpu'] === null || $this->queued) {
                continue;
            }
            foreach ($values as $name => $value) {
                if ($value !== null) {
                    $this->series[$name][] = [$at, $value];
                }
            }
            $added = true;
            $this->push($at, $values);
        }

        $now = microtime(true);
        if ($added) {
            if (count($this->series['cpu']) > DeploymentUsage::MAX_SAMPLES * 2) {
                $this->series = array_map(DeploymentUsage::thin(...), $this->series);
            }
            Cache::put(DeploymentUsageSampler::liveKey($this->deployment->id), $this->snapshot(false), self::LIVE_SECONDS);
        }
        if ($now - $this->storedAt >= self::STORE_SECONDS && $this->series['cpu'] !== []) {
            $this->store($this->snapshot(false));
            $this->storedAt = $now;
        }
        // In the queue the status is read often: the first sample after the start must not be late.
        if ($this->endedAt === null && $now - $this->checkedAt >= ($this->queued ? 0.15 : 0.5)) {
            $this->checkedAt = $now;
            $this->deployment->refresh();
            $this->queued = $this->deployment->status === ApplicationDeploymentStatus::QUEUED->value;
            $this->endedAt = self::ended($this->deployment) ? $now : null;
        }

        // A deployment that waits long gets a new session when it starts.
        return ! (($this->endedAt !== null && $now - $this->endedAt >= self::TAIL_SECONDS)
            || $now - $this->startedAt >= DeploymentUsageSampler::MAX_SECONDS
            || ($this->queued && $now - $this->startedAt >= self::QUEUE_SECONDS));
    }

    /**
     * End the session: stop the remote loop and keep the samples on the deployment.
     */
    public function close(): void
    {
        if ($this->process->running()) {
            $this->process->signal(15);
        }
        if ($this->series['cpu'] !== []) {
            $this->store($this->snapshot(true));
        } elseif (! $this->queued) {
            Log::warning('The usage sampler of a deployment read no sample.', [
                'deployment_uuid' => $this->deployment->deployment_uuid,
                'error' => trim($this->process->errorOutput()),
            ]);
        }
        Cache::forget(DeploymentUsageSampler::liveKey($this->deployment->id));
        // The helper container that read the control groups (when one was needed) ends with the SSH command; make sure.
        try {
            instant_remote_process(['docker rm -f '.DeploymentUsageSampler::readerName((string) $this->deployment->deployment_uuid).' >/dev/null 2>&1 || true'], $this->server, false);
        } catch (\Throwable) {
            // It also ends by itself.
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(bool $complete): array
    {
        return DeploymentUsage::snapshot($this->series, $this->memoryTotal, ['name' => (string) $this->server->name, 'cpus' => $this->cpus], $complete);
    }

    /**
     * Send a sample to the open deployment pages. A failed push must not stop the sampling.
     *
     * @param  array{cpu: ?float, memory: float, host_cpu: ?float, host_memory: float}  $values
     */
    private function push(int $at, array $values): void
    {
        try {
            DeploymentUsageSampled::dispatch((string) $this->deployment->deployment_uuid, $at, $values['cpu'], $values['memory'], $values['host_cpu'], $values['host_memory']);
        } catch (\Throwable) {
            // The page also gets the samples with its next refresh.
        }
    }

    private static function ended(ApplicationDeploymentQueue $deployment): bool
    {
        return in_array($deployment->status, [
            ApplicationDeploymentStatus::FINISHED->value,
            ApplicationDeploymentStatus::FAILED->value,
            ApplicationDeploymentStatus::CANCELLED_BY_USER->value,
        ], true);
    }

    /**
     * Not through the model: the deployment itself did not change, so `updated_at` and the model events stay as
     * they are.
     *
     * @param  array<string, mixed>  $snapshot
     */
    private function store(array $snapshot): void
    {
        ApplicationDeploymentQueue::query()->whereKey($this->deployment->getKey())->toBase()
            ->update(['resource_usage' => json_encode($snapshot, JSON_THROW_ON_ERROR)]);
    }
}
