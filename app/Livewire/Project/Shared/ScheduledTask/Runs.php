<?php

namespace App\Livewire\Project\Shared\ScheduledTask;

use App\Models\Application;
use App\Models\ScheduledTaskExecution;
use App\Models\Service;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The runs of the scheduled tasks of a resource, newest first (as the Deployments page): a table with a task filter
 * and a pager; a row opens the run page (Run).
 */
class Runs extends Component
{
    use AuthorizesRequests;

    #[Locked]
    public Application|Service $resource;

    #[Locked]
    public array $parameters = [];

    /** The uuid of the task to show, or '' for every task. */
    #[Url(as: 'task', except: '')]
    public string $task = '';

    public int $perPage = 20;

    public int $page = 1;

    public function mount(): void
    {
        $this->authorize('view', $this->resource);
        $this->parameters = collect(get_route_parameters())->except('run_uuid')->all();
    }

    public function updatedTask(): void
    {
        $this->page = 1;
    }

    public function goToPage(int $page): void
    {
        $this->page = max(1, $page);
    }

    public function render(): View
    {
        $taskIds = $this->resource->scheduled_tasks()
            ->when($this->task !== '', fn ($query) => $query->where('uuid', $this->task))
            ->pluck('id');
        $query = ScheduledTaskExecution::query()->whereIn('scheduled_task_id', $taskIds);
        $total = (clone $query)->count();
        $lastPage = max(1, (int) ceil($total / $this->perPage));
        $this->page = min($this->page, $lastPage);

        return view('livewire.project.shared.scheduled-task.runs', [
            'runs' => $query->with('scheduledTask')->orderByDesc('created_at')->orderByDesc('id')->skip(($this->page - 1) * $this->perPage)->take($this->perPage)->get(),
            'total' => $total,
            'lastPage' => $lastPage,
            'tasks' => $this->resource->scheduled_tasks,
        ]);
    }
}
