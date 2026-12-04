<?php

namespace App\Livewire\Server;

use App\Models\Server;
use App\Models\ServerConnectionFailure;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Component;
use Livewire\WithPagination;

/** "Failure history" of the Connection page: the failed checks and validations of the server, newest first. */
class ConnectionFailures extends Component
{
    use AuthorizesRequests;
    use WithPagination;

    private const PER_PAGE = 10;

    public Server $server;

    protected $listeners = ['connectionFailuresChanged' => '$refresh', 'refreshServerShow' => '$refresh'];

    public function mount(string $server_uuid)
    {
        try {
            $this->server = Server::ownedByCurrentTeam()->whereUuid($server_uuid)->firstOrFail();
            $this->authorize('view', $this->server);
        } catch (\Throwable) {
            return redirect()->route('server.index');
        }
    }

    public function render(): View
    {
        return view('livewire.server.connection-failures', [
            'failures' => ServerConnectionFailure::where('server_id', $this->server->id)->orderByDesc('last_seen_at')->orderByDesc('id')->paginate(self::PER_PAGE),
        ]);
    }
}
