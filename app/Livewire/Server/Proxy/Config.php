<?php

namespace App\Livewire\Server\Proxy;

use App\Actions\Proxy\ApplyTraefikSettings;
use App\Actions\Proxy\GetProxyConfiguration;
use App\Actions\Proxy\SaveProxyConfiguration;
use App\Enums\ProxyTypes;
use App\Models\Server;
use App\Support\ProxyConfigFiles;
use App\Support\ProxyOverview;
use App\Support\TraefikSettings;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Proxy › Config Files: the static configuration of the proxy (docker-compose.yml, read-only: it changes on the
 * Configuration page) and the dynamic configuration in a file browser (add, edit and delete a file: the old Dynamic
 * Configurations page). The versions of the files are on Proxy › Configuration (ConfigVersions).
 * A change on the server that Coolify did not make becomes a version when the page opens.
 */
class Config extends Component
{
    use AuthorizesRequests;

    public Server $server;

    /** The dynamic file in the editor (a name in dynamic/; '' for a new file), and whether the editor is open. */
    public string $editFile = '';

    public bool $editing = false;

    /** The dynamic file that the delete confirmation is for. */
    public string $deleteFile = '';

    /** File management of the static configuration (Traefik): true = Coolify writes it from the Configuration page. */
    public bool $managed = true;

    /** docker-compose.yml in the editor (manual, or Caddy). */
    public ?string $staticFile = null;

    public function mount(string $server_uuid): void
    {
        $this->server = Server::ownedByCurrentTeam()->whereUuid($server_uuid)->firstOrFail();
        $this->authorize('view', $this->server);
        $this->managed = $this->traefik() && TraefikSettings::mode($this->server) === 'managed';
    }

    private function traefik(): bool
    {
        return $this->server->proxyType() === ProxyTypes::TRAEFIK->value;
    }

    /** Opens the editor of a dynamic file ('' for a new one): NewDynamicConfiguration, as the old Dynamic Configurations page. */
    public function editDynamic(string $name = ''): void
    {
        try {
            $this->authorize('update', $this->server);
            if ($name !== '' && in_array('dynamic/'.$name, ProxyConfigFiles::MANAGED, true)) {
                $this->dispatch('error', 'Coolify writes this file itself.');

                return;
            }
            $this->editFile = $name;
            $this->editing = true;
        } catch (\Throwable $e) {
            handleError($e, $this);
        }
    }

    /** The editor saved a file (NewDynamicConfiguration), or a file was deleted: read the files again. */
    #[On('loadDynamicConfigurations')]
    public function filesChanged(): void
    {
        $this->editing = false;
        $this->refresh();
        ProxyOverview::forget($this->server);
    }

    /** The delete confirmation (x-ui.confirm) of the file in $deleteFile. */
    public function deleteDynamicFile(): void
    {
        $this->deleteDynamic($this->deleteFile);
    }

    public function deleteDynamic(string $name): void
    {
        try {
            $this->authorize('update', $this->server);
            validateFilenameSafe($name, 'proxy configuration filename');
            if (in_array('dynamic/'.$name, ProxyConfigFiles::MANAGED, true)) {
                $this->dispatch('error', 'Coolify writes this file itself.');

                return;
            }
            instant_remote_process(['rm -f '.escapeshellarg(rtrim($this->server->proxyPath(), '/').'/dynamic/'.$name)], $this->server);
            if ($this->server->proxyType() === 'CADDY') {
                $this->server->reloadCaddy();
            }
            ProxyConfigFiles::record($this->server, 'Deleted dynamic/'.$name);
            $this->filesChanged();
            $this->dispatch('success', 'File deleted.');
        } catch (\Throwable $e) {
            handleError($e, $this);
        }
    }

    /** File management changed (as Label management of an application): no confirmation; the file before stays in Config versions. */
    public function setManaged(): void
    {
        try {
            $this->authorize('update', $this->server);
            if (! $this->traefik()) {
                return;
            }
            if ($this->managed) {
                ApplyTraefikSettings::run($this->server, TraefikSettings::for($this->server));
                $this->dispatch('success', 'Coolify wrote docker-compose.yml from the Configuration page. Restart the proxy to use it. Your own file is in Config versions.');
            } else {
                TraefikSettings::save($this->server, [...TraefikSettings::for($this->server), 'mode' => 'manual']);
                $this->dispatch('success', 'You can edit docker-compose.yml now. Coolify does not change it.');
            }
            $this->staticFile = null;
            $this->refresh();
            $this->dispatch('refreshServerShow');
        } catch (\Throwable $e) {
            $this->managed = $this->traefik() && TraefikSettings::mode($this->server) === 'managed';
            handleError($e, $this);
        }
    }

    public function saveStatic(): void
    {
        try {
            $this->authorize('update', $this->server);
            if ($this->traefik() && TraefikSettings::mode($this->server) === 'managed') {
                $this->dispatch('error', 'Coolify manages this file. Set File management to Managed manually first.');

                return;
            }
            SaveProxyConfiguration::run($this->server, (string) $this->staticFile);
            auditLog('ui.server.proxy.configuration_saved', ['team_id' => $this->server->team_id, 'server_uuid' => $this->server->uuid, 'server_name' => $this->server->name]);
            $this->refresh();
            $this->dispatch('refreshServerShow');
            $this->dispatch('success', 'docker-compose.yml saved. Restart the proxy to use it.');
        } catch (\Throwable $e) {
            handleError($e, $this);
        }
    }

    public function resetStatic(string $password = ''): void
    {
        try {
            $this->authorize('update', $this->server);
            $this->staticFile = GetProxyConfiguration::run($this->server, forceRegenerate: true);
            auditLog('ui.server.proxy.configuration_reset', ['team_id' => $this->server->team_id, 'server_uuid' => $this->server->uuid, 'server_name' => $this->server->name]);
            $this->refresh();
            $this->dispatch('refreshServerShow');
            $this->dispatch('success', 'docker-compose.yml reset to the default of Coolify.');
        } catch (\Throwable $e) {
            handleError($e, $this);
        }
    }

    public function refresh(): void
    {
        ProxyConfigFiles::forget($this->server);
    }

    public function render(): View
    {
        $canSee = auth()->user()?->can('update', $this->server) ?? false;
        $functional = $this->server->isFunctional() && $this->server->proxySet();
        // Members do not get the files: they can hold passwords and tokens.
        $files = $functional && $canSee ? ProxyConfigFiles::current($this->server) : null;
        $dynamic = collect($files ?? [])->filter(fn ($content, $path) => str_starts_with($path, 'dynamic/'))
            ->mapWithKeys(fn ($content, $path) => [substr($path, 8) => $content])->all();

        // The file is editable here for a manual Traefik, and for Caddy (it has no settings page).
        $editable = $canSee && $functional && (! $this->traefik() || ! $this->managed);
        if ($editable && $this->staticFile === null) {
            $this->staticFile = $files['docker-compose.yml'] ?? '';
        }

        return view('livewire.server.proxy.config', [
            'traefik' => $this->traefik(),
            'editable' => $editable,
            'functional' => $functional,
            'canSee' => $canSee,
            'files' => $files,
            'compose' => $files['docker-compose.yml'] ?? null,
            'dynamic' => $dynamic,
            'editValue' => $this->editFile !== '' ? ($dynamic[$this->editFile] ?? '') : '',
            'root' => rtrim($this->server->proxyPath(), '/'),
        ]);
    }
}
