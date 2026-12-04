<?php

namespace App\Livewire\Project\Application;

use App\Models\Application;
use App\Models\Server;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Component;

/**
 * Container › Networks of an application: the Docker networks its container is on (the destination network, then the
 * added ones) and the other networks of the server to add. An added network is kept in
 * application_settings.docker_networks (each deployment joins it, see ApplicationDeploymentJob) and the running
 * containers join or leave it at once (`docker network connect` / `disconnect`).
 */
class Networks extends Component
{
    use AuthorizesRequests;

    public Application $application;

    /** @var array<string, array<string, mixed>> Server::dockerNetworks() of the main server. */
    public array $networks = [];

    public bool $loaded = false;

    public function mount(Application $application): void
    {
        $this->authorize('view', $application);
        $this->application = $application;
    }

    public function load(): void
    {
        try {
            $server = $this->application->destination->server;
            if ($server->isFunctional()) {
                $this->networks = $server->dockerNetworks();
            }
        } catch (\Throwable $e) {
            handleError($e, $this);
        } finally {
            $this->loaded = true;
        }
    }

    public function addNetwork(string $name): void
    {
        try {
            $this->authorize('update', $this->application);
            $this->load();
            if (! isset($this->networks[$name]) || $this->networks[$name]['system'] || in_array($name, $this->attachedNames(), true)) {
                $this->dispatch('error', 'This network cannot be added.');

                return;
            }
            $this->saveNetworks([...$this->addedNames(), $name]);
            $joined = $this->apply('connect', $name);
            $this->load();
            $this->dispatch('success', $joined > 0 ? "Added to {$name}. The running container joined it." : "Added to {$name}. The container joins it with the next deployment.");
        } catch (\Throwable $e) {
            handleError($e, $this);
        }
    }

    public function removeNetwork(string $name): void
    {
        try {
            $this->authorize('update', $this->application);
            if (! in_array($name, $this->addedNames(), true)) {
                return;
            }
            $this->saveNetworks(array_values(array_diff($this->addedNames(), [$name])));
            $this->apply('disconnect', $name);
            $this->load();
            $this->dispatch('success', "Removed from {$name}.");
        } catch (\Throwable $e) {
            handleError($e, $this);
        }
    }

    /** @return list<string> */
    private function addedNames(): array
    {
        return array_values(array_filter((array) ($this->application->settings->docker_networks ?? []), 'is_string'));
    }

    /** @return list<string> The destination network first, then the added ones. */
    private function attachedNames(): array
    {
        return array_values(array_unique([(string) $this->application->destination->network, ...$this->addedNames()]));
    }

    /** @param list<string> $names */
    private function saveNetworks(array $names): void
    {
        $this->application->settings->update(['docker_networks' => $names === [] ? null : array_values(array_unique($names))]);
    }

    /**
     * Connects or disconnects the running containers of the application (main and scaling servers) at once.
     *
     * @return int The number of containers changed.
     */
    private function apply(string $action, string $network): int
    {
        $servers = collect([$this->application->destination->server])->concat($this->application->additional_servers)
            ->filter(fn (Server $server) => $server->isFunctional() && ! $server->isSwarm());
        $changed = 0;
        foreach ($servers as $server) {
            foreach (getCurrentApplicationContainerStatus($server, $this->application, 0) as $container) {
                $name = (string) data_get($container, 'Names');
                if ($name === '') {
                    continue;
                }
                $output = instant_remote_process(["docker network {$action} ".escapeshellarg($network).' '.escapeshellarg($name).' && echo done'], $server, false);
                $changed += str_contains((string) $output, 'done') ? 1 : 0;
            }
        }

        return $changed;
    }

    public function render(): View
    {
        $attached = collect($this->attachedNames())->map(fn (string $name, int $index) => [
            'name' => $name,
            'main' => $index === 0,
            'network' => $this->networks[$name] ?? null,
        ]);
        $others = collect($this->networks)->reject(fn (array $network) => $network['system'] || in_array($network['name'], $this->attachedNames(), true))->values();

        return view('livewire.project.application.networks', [
            'attached' => $attached,
            'others' => $others,
            'canUpdate' => auth()->user()?->can('update', $this->application) ?? false,
        ]);
    }
}
