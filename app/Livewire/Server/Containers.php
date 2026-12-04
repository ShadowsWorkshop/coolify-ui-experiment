<?php

namespace App\Livewire\Server;

use App\Livewire\Concerns\RemembersCanvasView;
use App\Models\Server;
use App\Support\ValidationPatterns;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Docker > Containers (/server/{uuid}/containers): all Docker containers of the server, managed by Coolify or not.
 * Reading them runs a command on the server, so the list loads after the page renders.
 */
class Containers extends Component
{
    use AuthorizesRequests;
    use RemembersCanvasView;
    use WithPagination;

    private const SORT_COLUMNS = ['name', 'id', 'image', 'type', 'state'];

    public Server $server;

    public int $perPage = 10;

    public string $search = '';

    public string $sort = 'name_asc';

    public bool $loaded = false;

    /** @var list<array{id: string, name: string, image: string, state: string, type: string, managed: bool}> */
    public array $containers = [];

    public function mount(string $server_uuid)
    {
        try {
            $this->server = Server::ownedByCurrentTeam()->whereUuid($server_uuid)->firstOrFail();
            $this->authorize('view', $this->server);
        } catch (\Throwable) {
            return redirect()->route('server.index');
        }
        if ($this->prefersCanvasView('server_containers')) {
            return $this->redirectRoute('server.containers.canvas', ['server_uuid' => $this->server->uuid], navigate: true);
        }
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

    public function setSort(string $sort): void
    {
        if (preg_match('/^(\w+)_(asc|desc)$/', $sort, $matches) && in_array($matches[1], self::SORT_COLUMNS, true)) {
            $this->sort = $sort;
            $this->resetPage();
        }
    }

    public function loadContainers(): void
    {
        try {
            $this->authorize('view', $this->server);
            // Only the fields of the page: labels and other details stay on the server side.
            $this->containers = $this->server->loadAllContainers()
                ->filter(fn ($container) => filled(data_get($container, 'ID')))
                ->map(function ($container) {
                    $managed = Server::containerIsManaged($container);

                    return [
                        'id' => (string) data_get($container, 'ID'),
                        'name' => (string) data_get($container, 'Names'),
                        'image' => (string) data_get($container, 'Image'),
                        'state' => (string) data_get($container, 'State', 'unknown'),
                        'type' => $managed ? 'Managed by Coolify' : 'Unmanaged',
                        'managed' => $managed,
                    ];
                })
                ->values()
                ->all();
        } catch (\Throwable $e) {
            handleError($e, $this);
        } finally {
            $this->loaded = true;
        }
    }

    public function refreshContainers(): void
    {
        $this->loadContainers();
        $this->dispatch('success', 'Containers refreshed.');
    }

    public function startContainer(string $id): void
    {
        $this->runOnUnmanaged($id, fn () => $this->server->startUnmanaged($id), 'Container started.');
    }

    public function restartContainer(string $id): void
    {
        $this->runOnUnmanaged($id, fn () => $this->server->restartUnmanaged($id), 'Container restarted.');
    }

    public function stopContainer(string $id): void
    {
        $this->runOnUnmanaged($id, fn () => $this->server->stopUnmanaged($id), 'Container stopped.');
    }

    /** Coolify controls its own containers from their resource, so only unmanaged ones have actions here. */
    private function runOnUnmanaged(string $id, callable $action, string $done): void
    {
        try {
            $this->authorize('update', $this->server);
            $container = collect($this->containers)->firstWhere('id', $id);
            if (! ValidationPatterns::isValidContainerName($id) || $container === null || $container['managed']) {
                $this->dispatch('error', 'Invalid container identifier.');

                return;
            }
            $action();
            $this->dispatch('success', $done);
            $this->loadContainers();
        } catch (\Throwable $e) {
            handleError($e, $this);
        }
    }

    public function render()
    {
        [$column, $direction] = explode('_', $this->sort, 2) + [1 => 'asc'];
        $column = in_array($column, self::SORT_COLUMNS, true) ? $column : 'name';
        $search = trim($this->search);
        $containers = collect($this->containers)
            ->when($search !== '', fn ($list) => $list->filter(fn (array $container) => str($container['name'].' '.$container['id'].' '.$container['image'])->contains($search, ignoreCase: true)))
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->sortBy($column, SORT_NATURAL | SORT_FLAG_CASE, $direction === 'desc');
        $this->perPage = max(1, min(100, $this->perPage));
        $page = max(1, min((int) $this->getPage(), max(1, (int) ceil($containers->count() / $this->perPage))));

        return view('livewire.server.containers', [
            'rows' => new LengthAwarePaginator($containers->forPage($page, $this->perPage)->values(), $containers->count(), $this->perPage, $page),
        ]);
    }
}
