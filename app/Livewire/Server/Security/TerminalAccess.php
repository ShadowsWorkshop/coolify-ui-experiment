<?php

namespace App\Livewire\Server\Security;

use App\Models\Server;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Attributes\Validate;
use Livewire\Component;

/**
 * Terminal access of a server (settings.is_terminal_enabled): a field in the Configuration section of its General
 * page. A change asks for the server name and the password first. Only admins change it.
 */
class TerminalAccess extends Component
{
    use AuthorizesRequests;

    public Server $server;

    public array $parameters = [];

    #[Validate(['boolean'])]
    public bool $isTerminalEnabled = false;

    /** The value of the select: on or off. It goes back to the saved value until the change is confirmed. */
    public string $terminalAccess = 'off';

    public function mount(string $server_uuid)
    {
        try {
            $this->server = Server::ownedByCurrentTeam()->whereUuid($server_uuid)->firstOrFail();
            $this->authorize('update', $this->server);
            $this->parameters = get_route_parameters();
            $this->syncData();

        } catch (\Throwable) {
            return redirect()->route('server.index');
        }
    }

    /** The select changed: put it back and ask to confirm the change. */
    public function requestTerminalChange(): void
    {
        $this->authorize('update', $this->server);
        $changed = $this->terminalAccess !== ($this->isTerminalEnabled ? 'on' : 'off');
        $this->terminalAccess = $this->isTerminalEnabled ? 'on' : 'off';
        if ($changed) {
            $this->dispatch('open-terminal-access-confirmation');
        }
    }

    public function toggleTerminal($password, $selectedActions = [])
    {
        try {
            $this->authorize('update', $this->server);

            // Verify password
            if (! verifyPasswordConfirmation($password, $this)) {
                return 'The provided password is incorrect.';
            }

            // Toggle the terminal setting
            $this->server->settings->is_terminal_enabled = ! $this->server->settings->is_terminal_enabled;
            $this->server->settings->save();

            // Update the local property
            $this->syncData();

            $status = $this->isTerminalEnabled ? 'enabled' : 'disabled';
            auditLog("ui.server.terminal_access.{$status}", [
                'team_id' => $this->server->team_id,
                'server_uuid' => $this->server->uuid,
                'server_name' => $this->server->name,
            ]);
            $this->dispatch('success', "Terminal access has been {$status}.");

            return true;
        } catch (\Throwable $e) {
            return handleError($e, $this);
        }
    }

    private function syncData(bool $toModel = false): void
    {
        if ($toModel) {
            $this->validate();
            // No other fields to sync for terminal access
        } else {
            $this->isTerminalEnabled = $this->server->settings->is_terminal_enabled;
            $this->terminalAccess = $this->isTerminalEnabled ? 'on' : 'off';
        }
    }

    public function render()
    {
        return view('livewire.server.security.terminal-access');
    }
}
