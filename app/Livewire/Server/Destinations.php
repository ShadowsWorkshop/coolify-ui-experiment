<?php

namespace App\Livewire\Server;

use App\Models\Server;
use App\Models\StandaloneDocker;
use App\Models\SwarmDocker;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Docker > Destinations (/server/{uuid}/destinations): the Docker networks that Coolify deploys to, and the other
 * Docker networks of the server, which can be added as a destination. Reading the networks runs a command on the
 * server, so they load after the page renders.
 */
class Destinations extends Component
{
    use AuthorizesRequests;

    /** Docker networks that cannot be a destination. */
    public Server $server;

    /** @var array<string, array<string, mixed>> Docker networks of the server by name. */
    #[Locked]
    public array $networks = [];

    public bool $loaded = false;

    public function mount(string $server_uuid)
    {
        try {
            $this->server = Server::ownedByCurrentTeam()->whereUuid($server_uuid)->firstOrFail();
            $this->authorize('view', $this->server);
        } catch (\Throwable $e) {
            return handleError($e, $this);
        }
    }

    public function load(): void
    {
        try {
            $this->authorize('view', $this->server);
            if (! $this->server->isFunctional()) {
                return;
            }
            $this->networks = $this->server->dockerNetworks();
        } catch (\Throwable $e) {
            handleError($e, $this);
        } finally {
            $this->loaded = true;
        }
    }

    public function refreshNetworks(): void
    {
        $this->load();
        $this->dispatch('success', 'Networks refreshed.');
    }

    public function add(string $name): void
    {
        $this->authorize('update', $this->server);
        if (! isset($this->networks[$name]) || $this->networks[$name]['system']) {
            $this->dispatch('error', 'This network cannot be a destination.');

            return;
        }
        if ($this->server->isSwarm()) {
            $found = $this->server->swarmDockers()->where('network', $name)->first();
            if ($found) {
                $this->dispatch('error', 'Network already added to this server.');

                return;
            } else {
                $destination = SwarmDocker::create([
                    'name' => $this->server->name.'-'.$name,
                    'network' => $name,
                    'server_id' => $this->server->id,
                ]);
                $this->auditDestinationCreated($destination, 'swarm');
            }
        } else {
            $found = $this->server->standaloneDockers()->where('network', $name)->first();
            if ($found) {
                $this->dispatch('error', 'Network already added to this server.');

                return;
            } else {
                $destination = StandaloneDocker::create([
                    'name' => $this->server->name.'-'.$name,
                    'network' => $name,
                    'server_id' => $this->server->id,
                ]);
                $this->auditDestinationCreated($destination, 'standalone');
            }
        }
        $this->server->refresh();
        $this->dispatch('success', "Added {$name} as a destination.");
    }

    private function auditDestinationCreated(StandaloneDocker|SwarmDocker $destination, string $type): void
    {
        auditLog('ui.destination.created', [
            'team_id' => $this->server->team_id,
            'destination_uuid' => $destination->uuid,
            'destination_name' => $destination->name,
            'destination_type' => $type,
            'server_uuid' => $this->server->uuid,
        ]);
    }

    public function render()
    {
        $swarm = $this->server->swarmDockers;
        $destinations = $this->server->standaloneDockers->concat($swarm)->map(fn (StandaloneDocker|SwarmDocker $destination) => [
            'model' => $destination,
            'swarm' => $destination instanceof SwarmDocker,
            'resources' => $destination->applications()->count() + $destination->databases()->count() + $destination->services()->count(),
            'network' => $this->networks[$destination->network] ?? null,
        ])->sortBy(fn (array $row) => $row['model']->network, SORT_NATURAL)->values();
        $added = $destinations->map(fn (array $row) => $row['model']->network)->all();

        return view('livewire.server.destinations', [
            'destinations' => $destinations,
            'others' => collect($this->networks)->reject(fn (array $network) => in_array($network['name'], $added, true))->values(),
        ]);
    }
}
