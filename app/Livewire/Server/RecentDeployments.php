<?php

namespace App\Livewire\Server;

use App\Models\Application;
use App\Models\ApplicationDeploymentQueue;
use App\Models\Server;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * "Recent deployments": the deployments on a server (its Deployments page), or of one application on any server (the
 * application Overview), newest first.
 */
class RecentDeployments extends Component
{
    use AuthorizesRequests;
    use WithPagination;

    public Server $server;

    public ?Application $application = null;

    public int $perPage = 10;

    public function mount(Server $server, ?Application $application = null): void
    {
        $this->authorize('view', $application ?? $server);
        $this->server = $server;
        $this->application = $application;
    }

    public function updatedPerPage(): void
    {
        $this->perPage = max(1, min(100, $this->perPage));
        $this->resetPage();
    }

    public function render(): View
    {
        $deployments = ApplicationDeploymentQueue::query()
            ->when($this->application,
                fn ($query) => $query->where('application_id', (string) $this->application->id),
                fn ($query) => $query->where('server_id', $this->server->id))
            ->ownedByTeam($this->server->team_id)
            ->visibleToCurrentActor()
            ->select(['id', 'application_id', 'application_name', 'deployment_uuid', 'pull_request_id', 'status', 'commit', 'commit_message',
                'is_webhook', 'is_api', 'is_mcp', 'rollback', 'created_at', 'updated_at', 'finished_at'])
            ->latest('id')
            ->paginate($this->perPage);

        // application_id is text, so the applications are read apart (a relation would compare text with a number).
        $applications = Application::withTrashed()
            ->with('environment.project')
            ->whereIn('id', $deployments->getCollection()->pluck('application_id')->filter(fn ($id) => is_numeric($id))->map(fn ($id) => (int) $id)->unique())
            ->get()
            ->keyBy(fn (Application $application) => (string) $application->id);

        return view('livewire.server.recent-deployments', [
            'deployments' => $deployments,
            'applications' => $applications,
            'active' => $deployments->getCollection()->contains(fn ($deployment) => in_array((string) $deployment->status, ['queued', 'in_progress'], true)),
        ]);
    }
}
