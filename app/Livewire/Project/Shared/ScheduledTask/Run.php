<?php

namespace App\Livewire\Project\Shared\ScheduledTask;

use App\Models\Application;
use App\Models\ScheduledTaskExecution;
use App\Models\Service;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** One run of a scheduled task (as the deployment page, without its timing): the facts and the output. */
class Run extends Component
{
    use AuthorizesRequests;

    #[Locked]
    public Application|Service $resource;

    #[Locked]
    public array $parameters = [];

    #[Locked]
    public string $runUuid;

    public function mount(): void
    {
        $this->authorize('view', $this->resource);
        $this->parameters = collect(get_route_parameters())->except('run_uuid')->all();
        $this->runUuid = (string) request()->route('run_uuid', $this->runUuid ?? '');
        $this->run();
    }

    public function run(): ScheduledTaskExecution
    {
        return ScheduledTaskExecution::query()
            ->with('scheduledTask')
            ->where('uuid', $this->runUuid)
            ->whereIn('scheduled_task_id', $this->resource->scheduled_tasks()->pluck('id'))
            ->firstOrFail();
    }

    /** The output: only for users who may change the resource (a command can print secrets). */
    public function canReadOutput(): bool
    {
        return auth()->user()?->can('update', $this->resource) ?? false;
    }

    public function download()
    {
        $run = $this->run();
        if (! $this->canReadOutput()) {
            return null;
        }

        return response()->streamDownload(function () use ($run) {
            echo $run->message;
        }, 'task-run-'.$run->uuid.'.log');
    }

    public function render(): View
    {
        return view('livewire.project.shared.scheduled-task.run', ['run' => $this->run()]);
    }
}
