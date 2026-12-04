<?php

namespace App\Livewire\Server;

use App\Models\Server;
use App\Services\ServerIconStorageService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Icon field of the server General page: upload (the browser crops it to a 256px JPEG) and remove.
 * The icon shows in the server tables and on the server cards (server_icon_url()).
 */
class Icon extends Component
{
    use AuthorizesRequests;
    use WithFileUploads;

    public Server $server;

    public $icon;

    public function mount(Server $server): void
    {
        $this->authorize('view', $server);
        $this->server = $server;
    }

    public function uploadIcon(ServerIconStorageService $iconStorage): bool
    {
        try {
            $this->authorize('update', $this->server);
            $this->validate([
                'icon' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120', 'dimensions:max_width=6000,max_height=6000'],
            ]);
            $iconStorage->storeServer($this->server, $this->icon);
            $this->reset('icon');
            $this->server->refresh();
            $this->dispatch('success', 'Server icon updated.');

            return true;
        } catch (\Throwable $e) {
            handleError($e, $this);

            return false;
        }
    }

    public function removeIcon(ServerIconStorageService $iconStorage): void
    {
        try {
            $this->authorize('update', $this->server);
            $iconStorage->deleteServer($this->server);
            $this->server->refresh();
            $this->dispatch('success', 'Server icon removed.');
        } catch (\Throwable $e) {
            handleError($e, $this);
        }
    }

    public function render()
    {
        return view('livewire.server.icon');
    }
}
