<?php

namespace App\Console\Commands;

use App\Services\DeploymentUsageSampler;
use Illuminate\Console\Command;

/**
 * UX experiment: the process that measures running deployments (DeploymentUsageSampler::start() starts it when none
 * is alive).
 */
class DeploymentUsageDaemon extends Command
{
    protected $signature = 'deployment:usage-daemon';

    protected $description = 'Measure the CPU and memory of running deployments (one process for all deployments)';

    public function handle(DeploymentUsageSampler $sampler): int
    {
        $sampler->daemon();

        return self::SUCCESS;
    }
}
