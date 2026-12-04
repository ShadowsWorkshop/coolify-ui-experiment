<?php

namespace App\Livewire\Server\Security;

use App\Models\Server;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Component;

/**
 * Security › Vulnerabilities of a server: the findings of the scans (App\Livewire\Server\Security\HostVulnerabilities).
 * The scanner itself (on or off, its limits and rules) is on Security › Scanner (App\Livewire\ImageScan\ServerImageScanning).
 */
class Vulnerabilities extends Component
{
    use AuthorizesRequests;

    public Server $server;

    public function mount(string $server_uuid)
    {
        $this->server = Server::ownedByCurrentTeam()->whereUuid($server_uuid)->firstOrFail();
        $this->authorize('viewSecurity', $this->server);
    }

    public function render()
    {
        return view('livewire.server.security.vulnerabilities');
    }
}
