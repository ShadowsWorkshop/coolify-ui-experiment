<?php

namespace App\Livewire\Server\Proxy;

use App\Enums\ProxyTypes;
use App\Models\Server;
use App\Support\ProxyOverview;
use App\Support\ProxyUsage;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Attributes\Renderless;
use Livewire\Component;

/**
 * Proxy › Overview of a server: what to fix (Action required), the resource usage of the proxy and its messages
 * (Messages, a component of its own that reads the log after the page has loaded). The routes behind
 * both (App\Support\ProxyOverview) are read over SSH and kept for a minute; their table is on Proxy › Routing.
 */
class Overview extends Component
{
    use AuthorizesRequests;

    public Server $server;

    public function mount(string $server_uuid): void
    {
        $this->server = Server::ownedByCurrentTeam()->whereUuid($server_uuid)->firstOrFail();
        $this->authorize('view', $this->server);
    }

    /** The CPU and memory of the proxy container over the last minutes (the Usage chart). */
    #[Renderless]
    public function usageHistory(int $minutes = 60): array
    {
        $this->authorize('view', $this->server);

        return ProxyUsage::history($this->server, $minutes);
    }

    /** The dials again (the section polls this). */
    public function refreshDials(): void {}

    /** Moves an attention item to the Ignored list (the same list as the server Overview). */
    public function ignoreAttention(string $key): void
    {
        $this->authorize('update', $this->server);
        if (! collect($this->attention()['items'])->contains('key', $key)) {
            return;
        }
        $ignored = (array) ($this->server->settings->ignored_attention ?? []);
        $ignored[$key] = ['at' => now()->toIso8601String(), 'by' => auth()->user()?->name];
        $this->server->settings->update(['ignored_attention' => $ignored]);
    }

    public function restoreAttention(string $key): void
    {
        $this->authorize('update', $this->server);
        $ignored = (array) ($this->server->settings->ignored_attention ?? []);
        unset($ignored[$key]);
        $this->server->settings->update(['ignored_attention' => $ignored ?: null]);
    }

    private function data(): array
    {
        return ProxyOverview::data($this->server);
    }

    private function rows(): ?array
    {
        $data = $this->data();

        return $data['routes'] === null ? null : ProxyOverview::rows($data['routes'], $data['certificates'], ProxyOverview::resources($this->server));
    }

    private function attention(?array $rows = null): array
    {
        $rows ??= $this->rows();

        return ProxyOverview::attention($this->server, $rows, $this->data()['certificates'], ($this->server->proxy->status ?? null) === 'running');
    }

    public function render(): View
    {
        $traefik = $this->server->proxyType() === ProxyTypes::TRAEFIK->value;
        $rows = $traefik && $this->server->isFunctional() ? $this->rows() : null;

        return view('livewire.server.proxy.overview', [
            'traefik' => $traefik,
            'attention' => $traefik && $this->server->isFunctional() ? $this->attention($rows) : ['items' => [], 'ignored' => []],
            'dials' => $traefik && $this->server->isFunctional() ? ProxyUsage::dials($this->server, $rows) : [],
            'usageTotals' => ['cpu' => is_numeric($this->server->server_metadata['cpus'] ?? null) ? (int) $this->server->server_metadata['cpus'] : null],
        ]);
    }
}
