<?php

namespace App\Livewire\Server\Proxy;

use App\Actions\Proxy\EnableTraefikMetrics;
use App\Enums\ProxyTypes;
use App\Models\Server;
use App\Support\ProxyMetrics;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Attributes\Renderless;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Proxy › Metrics: charts of the Traefik process (CPU, memory, network, open connections, Go runtime). Live: a value every
 * 5 seconds while the page is open, the last 15 minutes; the other ranges show the history, a value a minute for up to
 * 24 hours (App\Support\ProxyMetrics, SampleProxyMetricsJob).
 */
class Metrics extends Component
{
    use AuthorizesRequests;

    public const RANGES = ['live' => 'Last 15 minutes', '1h' => 'Last hour', '6h' => 'Last 6 hours', '24h' => 'Last 24 hours'];

    public Server $server;

    /** live: a value every 5 s while the page is open; else the history (a value a minute). */
    #[Url]
    public string $range = 'live';

    public function updatedRange(): void
    {
        $this->range = array_key_exists($this->range, self::RANGES) ? $this->range : 'live';
    }

    public function mount(string $server_uuid): void
    {
        $this->server = Server::ownedByCurrentTeam()->whereUuid($server_uuid)->firstOrFail();
        $this->authorize('view', $this->server);
    }

    private function traefik(): bool
    {
        return $this->server->proxyType() === ProxyTypes::TRAEFIK->value && $this->server->isFunctional();
    }

    private function cores(): int
    {
        $cpus = $this->server->server_metadata['cpus'] ?? null;

        return is_numeric($cpus) && $cpus > 0 ? (int) $cpus : 1;
    }

    /** The chart lines (a new sample when the newest is old enough). */
    #[Renderless]
    public function series(): array
    {
        if (! $this->traefik()) {
            return ['ok' => false];
        }
        $live = ! array_key_exists($this->range, ProxyMetrics::RANGES) || $this->range === 'live';
        $samples = $live ? ProxyMetrics::samples($this->server) : ProxyMetrics::history($this->server, ProxyMetrics::RANGES[$this->range]);
        $lines = ProxyMetrics::series($samples, $this->cores(), $live ? 60 : 150);

        return [...$lines, 'ok' => $samples !== [], 'live' => $live, 'window' => ProxyMetrics::RANGES[$live ? 'live' : $this->range] * 60000,
            'runtime' => $samples !== [] && isset($samples[array_key_last($samples)]['goroutines'])];
    }

    public function turnOnMetrics(): void
    {
        try {
            $this->authorize('update', $this->server);
            if (EnableTraefikMetrics::run($this->server)) {
                auditLog('ui.server.proxy.configuration_saved', ['team_id' => $this->server->team_id, 'server_uuid' => $this->server->uuid, 'server_name' => $this->server->name, 'change' => 'runtime metrics on']);
                $this->dispatch('refreshServerShow');
                $this->dispatch('success', 'Runtime metrics turned on. Restart the proxy to use them.');
            } else {
                $this->dispatch('info', 'The metrics are on already, or Coolify could not find the Traefik command list in the configuration.');
            }
        } catch (\Throwable $e) {
            handleError($e, $this);
        }
    }

    public function render(): View
    {
        return view('livewire.server.proxy.metrics', [
            'traefik' => $this->traefik(),
            'runtimeOn' => EnableTraefikMetrics::isOn((string) $this->server->proxy->get('last_saved_proxy_configuration')),
            'canUpdate' => auth()->user()?->can('update', $this->server) ?? false,
            'cores' => $this->cores(),
            // What 100 % is, for the amounts in the hover: the server's cores and memory.
            'totals' => ['cpu' => $this->cores(), 'memory' => is_numeric($this->server->server_metadata['memory_bytes'] ?? null) ? (int) $this->server->server_metadata['memory_bytes'] : null],
        ]);
    }
}
