<?php

namespace App\Livewire\Server;

use App\Models\Server;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Component;

/**
 * Observability > Alerts (/server/{uuid}/alerts): when Coolify notifies the team about this server. Today the disk
 * usage alerts (SettingsSection, part disk-alerts); CPU and memory alerts can join later.
 */
class Alerts extends Component
{
    use AuthorizesRequests;

    public Server $server;

    public function mount(string $server_uuid)
    {
        try {
            $this->server = Server::ownedByCurrentTeam()->whereUuid($server_uuid)->firstOrFail();
            $this->authorize('view', $this->server);
        } catch (\Throwable) {
            return redirect()->route('server.index');
        }
    }

    public function render()
    {
        return view('livewire.server.alerts');
    }
}
