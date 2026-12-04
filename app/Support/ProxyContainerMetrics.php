<?php

namespace App\Support;

use App\Models\Server;
use App\Traits\HasMetrics;

/**
 * The coolify-proxy container for HasMetrics: Sentinel's container history (/api/container/coolify-proxy/<type>/history).
 */
final class ProxyContainerMetrics
{
    use HasMetrics;

    public string $uuid = 'coolify-proxy';

    public object $destination;

    public function __construct(Server $server)
    {
        $this->destination = (object) ['server' => $server];
    }

    /** @return ?array<int, array<string, mixed>> */
    public function rows(string $type, int $minutes): ?array
    {
        return $this->fetchMetricRows($type, $minutes);
    }
}
