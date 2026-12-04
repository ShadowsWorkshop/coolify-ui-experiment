<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * UX experiment: one sample of what a running deployment uses on its server (App\Services\DeploymentUsageSampler).
 * Sent at once over Reverb on the private channel of the deployment (only users who may view its application,
 * routes/channels.php), so the Resource usage chart of the page moves without a refresh. `at`: ms since the epoch.
 * CPU: share of all cores (0 to 100). Memory: bytes. `host*`: the whole server.
 */
class DeploymentUsageSampled implements ShouldBroadcastNow
{
    use Dispatchable;

    public function __construct(
        public string $deploymentUuid,
        public int $at,
        public ?float $cpu,
        public ?float $memory,
        public ?float $hostCpu,
        public ?float $hostMemory,
    ) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel("deployment.{$this->deploymentUuid}")];
    }

    /**
     * @return array{at: int, cpu: ?float, memory: ?float, hostCpu: ?float, hostMemory: ?float}
     */
    public function broadcastWith(): array
    {
        return ['at' => $this->at, 'cpu' => $this->cpu, 'memory' => $this->memory, 'hostCpu' => $this->hostCpu, 'hostMemory' => $this->hostMemory];
    }
}
