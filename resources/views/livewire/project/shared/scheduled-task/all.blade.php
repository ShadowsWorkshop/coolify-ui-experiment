<div>
    {{-- Scheduled tasks: the shared table (task, state, schedule in words, container, command, next and last run, a
         menu). A row opens the task dialog (Show: the fields and its runs); Add task opens the same fields (Add).
         App\Support\CronText. --}}
    @php
        $server = $resource->destination?->server;
        $timezone = getServerTimezone($server);
        $canUpdate = auth()->user()->can('update', $resource);
        $canDelete = auth()->user()->can('delete', $resource);
        $isRunning = $resource->isRunning();
        $tasks = $resource->scheduled_tasks;
        $runsRoute = ($resource->type() === 'service' ? 'project.service' : 'project.application').'.scheduled-tasks';
    @endphp

    <x-ui.dialog size="lg" wire-open="taskModalOpen" close-event="modalClosed"
        :title="$selectedTask?->name ?? 'Scheduled task'"
        :description="$selectedTask ? \App\Support\CronText::describe($selectedTask->frequency).' · server time ('.$timezone.')' : null">
        @if ($selectedTask)
            <livewire:project.shared.scheduled-task.show :resource="$resource" :task="$selectedTask"
                wire:key="scheduled-task-modal-{{ $selectedTask->uuid }}" />
        @endif
        <x-slot:footer>
            <x-ui.button x-on:click="open = false">{{ $canUpdate ? 'Cancel' : 'Close' }}</x-ui.button>
            @if ($selectedTask && $canUpdate)
                <x-ui.button variant="primary" type="submit" form="task-form-{{ $selectedTask->uuid }}">Save</x-ui.button>
            @endif
        </x-slot:footer>
    </x-ui.dialog>

    @can('update', $resource)
        <x-ui.dialog size="lg" wire-open="addTaskOpen" title="Add a scheduled task"
            description="A command that runs inside this resource on a schedule.">
            <livewire:project.shared.scheduled-task.add :type="$resource->type()" :id="$resource->id"
                :containerNames="$containerNames" />
            <x-slot:footer>
                <x-ui.button x-on:click="open = false">Cancel</x-ui.button>
                <x-ui.button variant="primary" type="submit" form="task-add-form">Add task</x-ui.button>
            </x-slot:footer>
        </x-ui.dialog>
    @endcan

    <x-ui.section id="scheduled-tasks-section" title="Scheduled tasks"
        info="Commands that run inside this resource on a schedule, such as a cleanup or a queue worker. Times are in the server timezone ({{ $timezone }}). A click on a row opens the task; Run history lists every run and its output.">
        <x-slot:actions>
            @can('update', $resource)
                <x-ui.button size="sm" x-on:click="$wire.addTaskOpen = true"><x-reicon name="plus" class="size-3.5" />Add task</x-ui.button>
            @endcan
        </x-slot:actions>

        @if ($tasks->isEmpty())
            <x-empty size="sm" title="No scheduled tasks"
                description="Add a task to run a command on a schedule, for example a cleanup every night."
                icon-name="time-back" />
        @else
            <x-ui.table label="Scheduled tasks"
                columns="minmax(6.5rem,1fr) 5.25rem minmax(9.5rem,0.8fr) minmax(4.5rem,0.5fr) minmax(7rem,1.6fr) 5.75rem 9.75rem 2rem" min-width="900px">
                <x-slot:head>
                    <x-ui.table.th>Task</x-ui.table.th>
                    <x-ui.table.th>State</x-ui.table.th>
                    <x-ui.table.th>Schedule</x-ui.table.th>
                    <x-ui.table.th>Container</x-ui.table.th>
                    <x-ui.table.th>Command</x-ui.table.th>
                    <x-ui.table.th>Next run</x-ui.table.th>
                    <x-ui.table.th>Last run</x-ui.table.th>
                    <x-ui.table.th align="right"><span class="sr-only">Actions</span></x-ui.table.th>
                </x-slot:head>
                @foreach ($tasks as $task)
                    @php
                        $last = $task->latest_log;
                        [$lastLabel, $lastTone] = match (data_get($last, 'status')) {
                            'success' => ['Success', 'success'],
                            'failed' => ['Failed', 'error'],
                            'running' => ['Running', 'warning'],
                            default => [null, 'neutral'],
                        };
                        $next = $task->enabled ? \App\Support\CronText::nextRun($task->frequency, $timezone) : null;
                    @endphp
                    <x-ui.table.row wire:key="scheduled-task-{{ $task->uuid }}" data-task="{{ $task->uuid }}"
                        class="cursor-pointer" wire:click="openTask('{{ $task->uuid }}')">
                        <x-ui.table.cell class="min-w-0">
                            <span class="truncate font-medium text-neutral-950 dark:text-fg">{{ $task->name }}</span>
                        </x-ui.table.cell>
                        <x-ui.table.cell label="State">
                            <x-ui.badge variant="tag" dot :tone="$task->enabled ? 'success' : 'neutral'"
                                title="{{ $task->enabled ? 'Runs on its schedule.' : ($task->disabled_reason ?: 'Does not run on its schedule.') }}">{{ $task->enabled ? 'Active' : 'Disabled' }}</x-ui.badge>
                        </x-ui.table.cell>
                        <x-ui.table.cell label="Schedule" class="min-w-0">
                            <span class="block min-w-0 truncate" title="{{ \App\Support\CronText::expression($task->frequency) }}">{{ \App\Support\CronText::describe($task->frequency) }}</span>
                        </x-ui.table.cell>
                        <x-ui.table.cell label="Container" class="min-w-0">
                            @if (filled($task->container))
                                <span class="block min-w-0 truncate">{{ $task->container }}</span>
                            @else
                                <span class="text-neutral-400 dark:text-fg-faint" title="The only container of the resource">Default</span>
                            @endif
                        </x-ui.table.cell>
                        <x-ui.table.cell label="Command" class="min-w-0">
                            @if ($canUpdate)
                                <span class="block min-w-0 truncate text-neutral-600 dark:text-fg-dim" title="{{ $task->command }}">{{ $task->command }}</span>
                            @else
                                <span class="text-neutral-400 dark:text-fg-faint">Hidden</span>
                            @endif
                        </x-ui.table.cell>
                        <x-ui.table.cell label="Next run" class="text-[12.5px] text-neutral-600 dark:text-fg-dim">
                            @if ($next)
                                <span title="{{ $next->format('Y-m-d H:i') }} {{ $timezone }}">{{ \App\Support\CronText::until($next) }}</span>
                            @else
                                <span class="text-neutral-400 dark:text-fg-faint">—</span>
                            @endif
                        </x-ui.table.cell>
                        <x-ui.table.cell label="Last run" class="text-[12.5px]">
                            @if ($lastLabel)
                                <a href="{{ route($runsRoute.'.run', [...$parameters, 'run_uuid' => $last->uuid]) }}" {{ wireNavigate() }} class="flex items-center gap-2" x-on:click.stop title="Open this run">
                                    <x-ui.badge variant="tag" dot :tone="$lastTone">{{ $lastLabel }}</x-ui.badge>
                                    <span class="text-neutral-500 dark:text-fg-dim"><x-ui.time :datetime="$last->created_at" format="short" /></span>
                                </a>
                            @else
                                <span class="text-neutral-400 dark:text-fg-faint">Never</span>
                            @endif
                        </x-ui.table.cell>
                        <x-ui.table.actions class="justify-end" x-on:click.stop>
                            <x-ui.menu hover label="Task actions" panel-class="w-48! min-w-48!">
                                <x-slot:trigger>
                                    <x-ui.button variant="ghost" square size="sm" label="Actions of {{ $task->name }}"><x-reicon name="dots-horizontal" class="size-4" /></x-ui.button>
                                </x-slot:trigger>
                                @if ($canUpdate && $isRunning)
                                    <x-ui.menu.item icon="play-circle" wire:click="runTask('{{ $task->uuid }}')">Run now</x-ui.menu.item>
                                @endif
                                <x-ui.menu.item icon="time-back" :href="route($runsRoute.'.runs', [...$parameters, 'task' => $task->uuid])">Run history</x-ui.menu.item>
                                <x-ui.menu.item icon="edit" wire:click="openTask('{{ $task->uuid }}')">{{ $canUpdate ? 'Edit' : 'Open' }}</x-ui.menu.item>
                                @if ($canUpdate)
                                    <x-ui.menu.item :icon="$task->enabled ? 'pause' : 'play-circle'" wire:click="toggleTask('{{ $task->uuid }}')">{{ $task->enabled ? 'Disable' : 'Activate' }}</x-ui.menu.item>
                                @endif
                                @if ($canDelete)
                                    <x-slot:danger>
                                        <x-ui.menu.item icon="trash" danger @click="document.getElementById('task-delete-{{ $task->uuid }}')?.click()">Delete</x-ui.menu.item>
                                    </x-slot:danger>
                                @endif
                            </x-ui.menu>
                            @if ($canDelete)
                                <span class="hidden" aria-hidden="true">
                                    <x-modal-confirmation title="Delete {{ $task->name }}?" isErrorButton buttonTitle="Delete"
                                        submitAction="deleteTask('{{ $task->uuid }}')"
                                        :actions="['The task stops running.', 'Its run history is deleted.']"
                                        confirmationText="{{ $task->name }}" confirmationLabel="Enter the task name to confirm"
                                        shortConfirmationLabel="Task name" :confirmWithPassword="false" step2ButtonText="Delete the task">
                                        <x-slot:trigger><button id="task-delete-{{ $task->uuid }}" type="button"></button></x-slot:trigger>
                                    </x-modal-confirmation>
                                </span>
                            @endif
                        </x-ui.table.actions>
                    </x-ui.table.row>
                @endforeach
            </x-ui.table>
        @endif
    </x-ui.section>
</div>
