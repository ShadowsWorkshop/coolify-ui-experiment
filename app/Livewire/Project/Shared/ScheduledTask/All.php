<?php

namespace App\Livewire\Project\Shared\ScheduledTask;

use App\Jobs\ScheduledTaskJob;
use App\Models\ScheduledTask;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

class All extends Component
{
    use AuthorizesRequests;

    #[Locked]
    public $resource;

    #[Locked]
    public array $parameters;

    public Collection $containerNames;

    public ?string $variables = null;

    #[Url(as: 'task_uuid', except: '')]
    public string $taskUuid = '';

    public bool $taskModalOpen = false;

    /** The Add a scheduled task dialog is open. */
    public bool $addTaskOpen = false;

    public function getListeners(): array
    {
        return [
            'modalClosed' => 'closeTask',
        ];
    }

    public function mount()
    {
        $this->parameters = get_route_parameters();
        if ($this->resource->type() === 'service') {
            $this->containerNames = $this->resource->applications()->pluck('name');
            $this->containerNames = $this->containerNames->merge($this->resource->databases()->pluck('name'));
        } elseif ($this->resource->type() === 'application') {
            if ($this->resource->build_pack === 'dockercompose') {
                $this->containerNames = collect($this->resource->composeServicesWithoutParse())->keys();
            } else {
                $this->containerNames = collect([]);
            }
        }

        if ($this->taskUuid !== '') {
            $this->openTask($this->taskUuid);
        }
    }

    public function openTask(string $taskUuid): void
    {
        $this->authorize('view', $this->resource);
        $this->taskUuid = $this->resource->scheduled_tasks()->where('uuid', $taskUuid)->firstOrFail()->uuid;
        $this->taskModalOpen = true;
    }

    public function closeTask(): void
    {
        $this->taskUuid = '';
        $this->taskModalOpen = false;
        $this->resource->refresh();
    }

    #[On('scheduledTaskDeleted')]
    public function taskDeleted(): void
    {
        $this->closeTask();
    }

    /** Add dispatches it after a new task is saved: close its dialog. */
    #[On('refreshTasks')]
    public function refreshTasks()
    {
        $this->addTaskOpen = false;
        $this->resource->refresh();
    }

    /** Show dispatches it after a save: close the task dialog and show the new values in the table. */
    #[On('scheduledTaskSaved')]
    public function taskSaved(): void
    {
        $this->closeTask();
    }

    /** Runs the task now (row menu). */
    public function runTask(string $taskUuid): void
    {
        try {
            $this->authorize('update', $this->resource);
            $task = $this->resource->scheduled_tasks()->where('uuid', $taskUuid)->firstOrFail();
            $this->authorize('update', $task);
            ScheduledTaskJob::dispatch($task);
            auditLog('ui.scheduled_task.executed', $this->taskAuditContext($task));
            $this->dispatch('success', "{$task->name} started.");
        } catch (\Throwable $e) {
            handleError($e, $this);
        }
    }

    /** Turns the task on or off (row menu). */
    public function toggleTask(string $taskUuid): void
    {
        try {
            $this->authorize('update', $this->resource);
            $task = $this->resource->scheduled_tasks()->where('uuid', $taskUuid)->firstOrFail();
            $this->authorize('update', $task);
            $task->enabled = ! $task->enabled;
            $task->save();
            auditLog('ui.scheduled_task.updated', [...$this->taskAuditContext($task), 'changed_fields' => ['enabled']]);
            $this->dispatch('success', $task->enabled ? "{$task->name} is active." : "{$task->name} is disabled.");
            $this->resource->refresh();
        } catch (\Throwable $e) {
            handleError($e, $this);
        }
    }

    /** Deletes the task (row menu, after the confirmation). */
    public function deleteTask(string $taskUuid)
    {
        try {
            $this->authorize('delete', $this->resource);
            $task = $this->resource->scheduled_tasks()->where('uuid', $taskUuid)->firstOrFail();
            $this->authorize('delete', $task);
            $task->delete();
            auditLog('ui.scheduled_task.deleted', $this->taskAuditContext($task));
            $this->dispatch('success', 'Scheduled task deleted.');
            $this->resource->refresh();

            return true;
        } catch (\Throwable $e) {
            return handleError($e, $this);
        }
    }

    private function taskAuditContext(ScheduledTask $task): array
    {
        return [
            'team_id' => $this->resource->team()?->id,
            'scheduled_task_uuid' => $task->uuid,
            'scheduled_task_name' => $task->name,
            'resource_type' => $this->resource->type(),
            'resource_uuid' => $this->resource->uuid,
            'resource_name' => $this->resource->name,
        ];
    }

    public function render(): View
    {
        return view('livewire.project.shared.scheduled-task.all', [
            'selectedTask' => $this->taskUuid === ''
                ? null
                : $this->resource->scheduled_tasks()->where('uuid', $this->taskUuid)->first(),
        ]);
    }
}
