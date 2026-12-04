<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A deployment wrote a log line or changed its status. Sent at once over Reverb on the private channel of the
 * deployment (only users who may view its application, routes/channels.php). `step`: the step a line starts
 * (App\Support\DeploymentSteps), `at`: when (ms since the epoch), `status`: the new status. The page moves its
 * Timing chart at once and asks the server for the full state.
 */
class DeploymentProgressed implements ShouldBroadcastNow
{
    use Dispatchable;

    public function __construct(
        public string $deploymentUuid,
        public ?string $step = null,
        public ?int $at = null,
        public ?string $status = null,
    ) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel("deployment.{$this->deploymentUuid}")];
    }

    /**
     * @return array{step: ?string, at: ?int, status: ?string}
     */
    public function broadcastWith(): array
    {
        return ['step' => $this->step, 'at' => $this->at, 'status' => $this->status];
    }
}
