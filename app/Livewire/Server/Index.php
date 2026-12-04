<?php

namespace App\Livewire\Server;

use App\Actions\Star\ToggleStar;
use App\Livewire\Concerns\ReadsServerUsage;
use App\Livewire\Concerns\RemembersCanvasView;
use App\Models\Server;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Component;

class Index extends Component
{
    use ReadsServerUsage, RemembersCanvasView;

    public ?Collection $servers = null;

    public function mount(): void
    {
        if ($this->prefersCanvasView('servers')) {
            $this->redirectRoute('server.canvas.index', navigate: true);

            return;
        }

        $this->servers = Server::ownedByCurrentTeamCached();
    }

    /**
     * Stars or unstars a server of the current team. Returns the new state.
     */
    public function toggleStar(string $uuid): bool
    {
        $server = Server::ownedByCurrentTeam()->where('uuid', $uuid)->firstOrFail();

        return app(ToggleStar::class)->handle(auth()->user(), $server);
    }

    public function render()
    {
        return view('livewire.server.index', [
            'starredServerIds' => ToggleStar::starredIds(auth()->user(), Server::class),
        ]);
    }
}
