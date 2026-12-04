<?php

namespace App\Jobs;

use App\Enums\ProxyTypes;
use App\Models\Server;
use App\Support\ProxyMetrics;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Laravel\Horizon\Contracts\Silenced;

/**
 * The history of Proxy › Metrics: one sample of the Traefik process a minute (ServerManagerJob dispatches it), kept for
 * 24 hours (App\Support\ProxyMetrics::record). One `docker exec` on the server.
 */
class SampleProxyMetricsJob implements ShouldBeEncrypted, ShouldQueue, Silenced
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 1;

    public $timeout = 30;

    public function __construct(public Server $server) {}

    /** @return array<int, object> */
    public function middleware(): array
    {
        return [(new WithoutOverlapping('proxy-metrics:'.$this->server->id))->dontRelease()->expireAfter(60)];
    }

    public function handle(): void
    {
        if ($this->server->proxyType() !== ProxyTypes::TRAEFIK->value || ! $this->server->isFunctional()) {
            return;
        }
        ProxyMetrics::record($this->server);
    }
}
