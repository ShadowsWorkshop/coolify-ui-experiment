<?php

namespace App\Livewire\Server\Proxy;

use App\Actions\Proxy\ApplyTraefikRoutes;
use App\Enums\ProxyTypes;
use App\Models\Server;
use App\Support\ProxyOverview;
use App\Support\TraefikRoutes;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Proxy › Routing of a server: the routing behavior (Livewire\Server\Proxy, part "routing"), then every route of the
 * proxy: the ones that Coolify makes for its resources (App\Support\ProxyOverview: container labels and dynamic files,
 * read over SSH and kept for a minute) and the custom routes that you add here (App\Support\TraefikRoutes). "Add
 * route" and "Change" open the form of a route (RouteEditor, a dialog with a sidebar) with the event `route-editor-open`.
 */
class Routing extends Component
{
    use AuthorizesRequests;
    use WithPagination;

    public const SHOW = ['all' => 'All routes', 'problem' => 'Need a check', 'ok' => 'Working', 'http' => 'HTTP only', 'coolify' => 'By Coolify', 'custom' => 'Custom routes', 'stream' => 'TCP and UDP'];

    public Server $server;

    #[Url]
    public string $show = 'all';

    #[Url]
    public string $search = '';

    public int $perPage = 10;

    public function mount(string $server_uuid): void
    {
        $this->server = Server::ownedByCurrentTeam()->whereUuid($server_uuid)->firstOrFail();
        $this->authorize('view', $this->server);
    }

    /** The route editor saved a route: the table shows it. */
    #[On('routes-changed')]
    public function routesChanged(): void {}

    public function updatedShow(): void
    {
        $this->show = array_key_exists($this->show, self::SHOW) ? $this->show : 'all';
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedPerPage(): void
    {
        $this->perPage = max(1, min(100, $this->perPage));
        $this->resetPage();
    }

    public function refresh(): void
    {
        ProxyOverview::forget($this->server);
    }

    private function traefik(): bool
    {
        return $this->server->proxyType() === ProxyTypes::TRAEFIK->value;
    }

    /** @return ?list<array<string, mixed>> null: the routes could not be read */
    private function rows(): ?array
    {
        $data = ProxyOverview::data($this->server);

        return $data['routes'] === null ? null : ProxyOverview::rows($data['routes'], $data['certificates'], ProxyOverview::resources($this->server));
    }

    /** On / off in the row of a custom route: at once. */
    public function toggleRoute(string $id): void
    {
        try {
            $this->authorize('update', $this->server);
            $routes = collect(TraefikRoutes::for($this->server));
            $route = $routes->firstWhere('id', $id);
            if ($route === null) {
                return;
            }
            $enabled = ! $route['enabled'];
            ApplyTraefikRoutes::run($this->server, $routes->map(fn ($other) => $other['id'] === $id ? [...$other, 'enabled' => $enabled] : $other)->all());
            auditLog($enabled ? 'ui.server.proxy.route_enabled' : 'ui.server.proxy.route_disabled', ['team_id' => $this->server->team_id, 'server_uuid' => $this->server->uuid, 'server_name' => $this->server->name, 'host' => $route['host']]);
            $name = $route['host'] ?: 'port '.$route['port'];
            $this->dispatch('success', $enabled ? 'Route on. Traefik routes '.$name.' at once.' : 'Route off. Traefik stopped routing '.$name.'.');
        } catch (\Throwable $e) {
            handleError($e, $this);
        }
    }

    public function deleteRoute(string $id): void
    {
        try {
            $this->authorize('update', $this->server);
            $routes = collect(TraefikRoutes::for($this->server));
            $route = $routes->firstWhere('id', $id);
            if ($route === null) {
                return;
            }
            ApplyTraefikRoutes::run($this->server, $routes->reject(fn ($other) => $other['id'] === $id)->values()->all());
            auditLog('ui.server.proxy.route_deleted', ['team_id' => $this->server->team_id, 'server_uuid' => $this->server->uuid, 'server_name' => $this->server->name, 'host' => $route['host']]);
            $this->dispatch('success', 'Route deleted.');
        } catch (\Throwable $e) {
            handleError($e, $this);
        }
    }

    /** The row of a TCP or UDP route (the Routes table reads HTTP routes only). */
    private function streamRow(array $route, bool $restart): array
    {
        $tcp = $route['type'] === 'tcp';
        $state = match (true) {
            ! $route['enabled'] => ['tone' => 'neutral', 'text' => 'Disabled', 'filter' => 'off'],
            $restart => ['tone' => 'warning', 'text' => 'Restart required', 'filter' => 'problem'],
            default => ['tone' => 'success', 'text' => 'Ready', 'filter' => 'ok'],
        };

        return [
            'key' => TraefikRoutes::keys($route)[0], 'host' => $route['host'] ?: 'Port '.$route['port'], 'path' => '/', 'url' => '', 'stream' => true,
            'source' => 'Custom route · '.strtoupper($route['type']).' '.$route['port'], 'resource' => null,
            'targets' => array_map(fn ($target) => ['url' => $target, 'up' => true], $route['targets']), 'service' => '', 'routers' => [], 'entryPoints' => array_filter([$route['entry_point']]),
            'middlewares' => [], 'rule' => '', 'errors' => [], 'certificate' => null, 'days' => null, 'resolver' => null,
            'https' => ['tone' => 'neutral', 'text' => $tcp ? TraefikRoutes::TLS_MODES[$route['tls']] ?? 'Plain TCP' : 'UDP'],
            'state' => $state, 'container' => null, 'redirects' => false,
        ];
    }

    /** The row of a custom route that Traefik's files do not show: a disabled one, or one that was just saved. */
    private function offRow(array $route): array
    {
        return [
            'key' => TraefikRoutes::key($route['host'], $route['path']), 'host' => $route['host'], 'path' => TraefikRoutes::path($route['path']), 'url' => TraefikRoutes::address($route),
            'source' => 'Custom route', 'resource' => null, 'targets' => array_map(fn ($target) => ['url' => $target, 'up' => true], $route['targets']), 'service' => '', 'routers' => [],
            'entryPoints' => [], 'middlewares' => [], 'rule' => '', 'errors' => [], 'certificate' => null, 'days' => null, 'resolver' => null,
            'https' => ['tone' => 'neutral', 'text' => $route['protocol'] === 'http' ? 'HTTP only' : 'HTTPS'],
            'state' => $route['enabled'] ? ['tone' => 'neutral', 'text' => 'Not read yet', 'filter' => 'off'] : ['tone' => 'neutral', 'text' => 'Disabled', 'filter' => 'off'],
            'container' => null, 'redirects' => false,
        ];
    }

    public function render(): View
    {
        $traefik = $this->traefik();
        $functional = $this->server->isFunctional();
        $rows = $traefik && $functional ? $this->rows() : null;
        $routes = collect($traefik ? TraefikRoutes::for($this->server) : [])->keyBy('id');
        // A row is custom when one of its routers is a router of a custom route.
        $all = collect($rows ?? [])->map(function ($row) use ($routes) {
            $id = collect($row['routers'])->map(fn ($router) => TraefikRoutes::idOf($router))->filter()->first();

            return [...$row, 'custom' => $id ? $routes->get($id) : null];
        });
        if ($rows !== null) {
            $seen = $all->pluck('custom.id')->filter()->all();
            // A new port opens after a restart of the proxy: the running proxy does not have its entry point yet.
            $running = ProxyOverview::data($this->server)['routes']['entry_points'] ?? null;
            foreach ($routes as $route) {
                if (TraefikRoutes::isStream($route)) {
                    $all->push([...$this->streamRow($route, is_array($running) && ! in_array($route['entry_point'], $running, true)), 'custom' => $route]);
                } elseif (! in_array($route['id'], $seen, true)) {
                    $all->push([...$this->offRow($route), 'custom' => $route]);
                }
            }
        }
        $counts = [
            'all' => $all->count(),
            'problem' => $all->where('state.filter', 'problem')->count(),
            'ok' => $all->where('state.filter', 'ok')->count(),
            'http' => $all->where('https.text', 'HTTP only')->count(),
            'coolify' => $all->whereNull('custom')->count(),
            'custom' => $all->whereNotNull('custom')->count(),
            'stream' => $all->where('stream', true)->count(),
        ];
        $term = mb_strtolower(trim($this->search));
        $shown = $all
            ->filter(fn ($row) => match ($this->show) {
                'problem', 'ok' => $row['state']['filter'] === $this->show,
                'http' => $row['https']['text'] === 'HTTP only',
                'coolify' => $row['custom'] === null,
                'custom' => $row['custom'] !== null,
                'stream' => $row['stream'] ?? false,
                default => true,
            })
            ->filter(fn ($row) => $term === '' || str_contains(mb_strtolower($row['host'].$row['path'].' '.($row['resource']['name'] ?? '').' '.$row['service'].' '.collect($row['targets'])->pluck('url')->implode(' ').' '.($row['custom']['to'] ?? '')), $term))
            ->values();
        $page = max(1, min($this->getPage(), (int) ceil(max(1, $shown->count()) / $this->perPage)));

        return view('livewire.server.proxy.routing', [
            'traefik' => $traefik,
            'functional' => $functional,
            'rows' => $rows === null ? null : $all->all(),
            'counts' => $counts,
            'shown' => new LengthAwarePaginator($shown->forPage($page, $this->perPage)->values(), $shown->count(), $this->perPage, $page),
            'api' => $rows !== null && (bool) (ProxyOverview::data($this->server)['routes']['api'] ?? false),
            'checkedAt' => $rows !== null ? ProxyOverview::data($this->server)['checked_at'] : null,
            'canUpdate' => auth()->user()?->can('update', $this->server) ?? false,
            'resolver' => $this->server->traefikCertificateResolver(),
        ]);
    }
}
