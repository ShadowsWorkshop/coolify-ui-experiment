<?php

namespace App\Livewire\Server\Proxy;

use App\Actions\Proxy\RollbackProxyConfiguration;
use App\Models\ProxyConfigVersion;
use App\Models\Server;
use App\Support\ProxyConfigFiles;
use App\Support\ProxyOverview;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * "Config versions" of Proxy › Configuration (as n4-supervisor's Config versions): every version of the proxy files; a
 * row opens a dialog with what it changed and the rollback. A change on the server that Coolify did not make shows as
 * its own version: the files are read after the page has loaded, so a slow server does not hold the page.
 */
class ConfigVersions extends Component
{
    use AuthorizesRequests;
    use WithPagination;

    public Server $server;

    public int $perPage = 10;

    /** The version in the dialog (its id), and whether the dialog is open. */
    public ?int $openId = null;

    public bool $dialog = false;

    public function mount(Server $server): void
    {
        $this->server = $server;
        $this->authorize('view', $server);
    }

    public function updatedPerPage(): void
    {
        $this->perPage = max(1, min(100, $this->perPage));
        $this->resetPage();
    }

    private function canSee(): bool
    {
        return auth()->user()?->can('update', $this->server) ?? false;
    }

    /** wire:init: a difference between the files now and the newest version becomes a version. Members do not read the files. */
    public function detectChanges(): void
    {
        if ($this->canSee() && $this->server->isFunctional() && $this->server->proxySet()) {
            ProxyConfigFiles::current($this->server);
        }
    }

    /** A save on this page (Traefik settings) wrote a version: show it. */
    #[On('refreshServerShow')]
    public function refreshVersions(): void {}

    public function openVersion(int $id): void
    {
        $this->openId = $id;
        $this->dialog = true;
    }

    public function rollback(int $versionId): void
    {
        try {
            $this->authorize('update', $this->server);
            $version = ProxyConfigVersion::query()->where('server_id', $this->server->id)->findOrFail($versionId);
            $composeBefore = ProxyConfigFiles::current($this->server)['docker-compose.yml'] ?? null;
            RollbackProxyConfiguration::run($this->server, $version);
            auditLog('ui.server.proxy.configuration_rolled_back', ['team_id' => $this->server->team_id, 'server_uuid' => $this->server->uuid, 'server_name' => $this->server->name, 'version' => $version->number]);
            ProxyConfigFiles::forget($this->server);
            ProxyOverview::forget($this->server);
            $this->resetPage();
            $this->dialog = false;
            $this->openId = null;
            $this->dispatch('refreshServerShow');
            $this->dispatch('success', ($version->files['docker-compose.yml'] ?? null) !== $composeBefore
                ? 'Rolled back to v'.$version->number.'. Restart the proxy to apply docker-compose.yml.'
                : 'Rolled back to v'.$version->number.'. The proxy uses the dynamic files now.');
        } catch (\Throwable $e) {
            handleError($e, $this);
        }
    }

    public function render(): View
    {
        $canSee = $this->canSee();
        $versions = ProxyConfigVersion::query()->where('server_id', $this->server->id)->orderByDesc('number')->paginate($this->perPage);
        $newest = $versions->currentPage() === 1 ? $versions->first()?->number : ProxyConfigVersion::query()->where('server_id', $this->server->id)->max('number');
        // The opened version and its patch against the version before it (none for v1: every file is new). Editors only:
        // the files can hold secrets.
        $opened = $this->openId ? ProxyConfigVersion::query()->where('server_id', $this->server->id)->find($this->openId) : null;
        $patch = null;
        if ($opened && $canSee) {
            $before = ProxyConfigVersion::query()->where('server_id', $this->server->id)->where('number', $opened->number - 1)->first();
            $patch = ProxyConfigFiles::patch($before?->files ?? [], $opened->files);
        }

        return view('livewire.server.proxy.config-versions', [
            'canSee' => $canSee,
            'versions' => $versions,
            'newest' => $newest,
            'opened' => $opened,
            'patch' => $patch,
        ]);
    }
}
