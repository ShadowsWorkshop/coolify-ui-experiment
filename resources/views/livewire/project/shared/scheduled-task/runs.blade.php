{{-- The runs of the scheduled tasks (Runs), as the Deployments page: a task filter, the shared table, a pager. --}}
@php
    $prefix = $resource->type() === 'service' ? 'project.service' : 'project.application';
    $server = $resource->destination?->server;
    $took = function ($run): ?string {
        if (! $run->finished_at) {
            return null;
        }
        $seconds = max(0, (int) \Carbon\Carbon::parse($run->started_at ?? $run->created_at)->diffInSeconds(\Carbon\Carbon::parse($run->finished_at), true));

        return match (true) {
            $seconds < 60 => $seconds.'s',
            $seconds < 3600 => intdiv($seconds, 60).'m '.str_pad((string) ($seconds % 60), 2, '0', STR_PAD_LEFT).'s',
            default => intdiv($seconds, 3600).'h '.str_pad((string) intdiv($seconds % 3600, 60), 2, '0', STR_PAD_LEFT).'m',
        };
    };
    $from = $total === 0 ? 0 : ($page - 1) * $perPage + 1;
    $to = min($page * $perPage, $total);
@endphp
<div @if ($page === 1) wire:poll.5000ms @endif>
    <x-ui.section title="Run history" info="Every run of the scheduled tasks of this resource, newest first. Open one to see its output. Times are server time.">
        <x-slot:actions>
            <x-forms.listbox id="task" size="sm" aria-label="Task"
                :options="collect([['value' => '', 'label' => 'All tasks']])->merge($tasks->map(fn ($task) => ['value' => $task->uuid, 'label' => $task->name]))->values()->all()" live />
        </x-slot:actions>

        @if ($runs->isEmpty())
            <x-empty size="sm" title="No runs yet" description="A task runs on its schedule, or now with Run now in the menu of its row." icon-name="history" />
        @else
            <x-ui.table label="Run history" columns="minmax(10rem,1.2fr) 7rem minmax(11rem,1fr) 6rem 8rem" min-width="680px">
                <x-slot:head>
                    <x-ui.table.th>Task</x-ui.table.th>
                    <x-ui.table.th>Status</x-ui.table.th>
                    <x-ui.table.th>Started</x-ui.table.th>
                    <x-ui.table.th>Took</x-ui.table.th>
                    <x-ui.table.th align="right">Finished</x-ui.table.th>
                </x-slot:head>
                @foreach ($runs as $run)
                    @php
                        [$statusText, $statusTone] = match ($run->status) {
                            'success' => ['Success', 'success'],
                            'failed' => ['Failed', 'error'],
                            'running' => ['Running', 'warning'],
                            default => [ucfirst((string) $run->status), 'neutral'],
                        };
                    @endphp
                    <x-ui.table.row wire:key="task-run-{{ $run->uuid }}" data-task-run="{{ $run->uuid }}"
                        :link="route($prefix.'.scheduled-tasks.run', [...$parameters, 'run_uuid' => $run->uuid])" link-label="Open the run of {{ $run->scheduledTask?->name }}">
                        <x-ui.table.cell class="min-w-0"><span class="truncate font-medium text-neutral-950 dark:text-fg">{{ $run->scheduledTask?->name ?? 'Deleted task' }}</span></x-ui.table.cell>
                        <x-ui.table.cell label="Status"><x-ui.badge variant="tag" dot :tone="$statusTone">{{ $statusText }}</x-ui.badge></x-ui.table.cell>
                        <x-ui.table.cell label="Started" class="min-w-0"><span class="truncate tabular-nums">{{ formatDateInServerTimezone($run->created_at, $server) }}</span></x-ui.table.cell>
                        <x-ui.table.cell label="Took" class="tabular-nums text-neutral-600 dark:text-fg-dim">{{ $took($run) ?? ($run->status === 'running' ? 'Running' : '—') }}</x-ui.table.cell>
                        <x-ui.table.cell label="Finished" align="right" class="text-neutral-500 dark:text-fg-faint">
                            @if ($run->finished_at)
                                <x-ui.time :datetime="$run->finished_at" format="short" />
                            @endif
                        </x-ui.table.cell>
                    </x-ui.table.row>
                @endforeach
                <x-slot:footer>
                    <x-table-pagination :from="$from" :to="$to" :total="$total" :current-page="$page" :last-page="$lastPage"
                        wire-target="goToPage" first-action="goToPage(1)" previous-action="goToPage({{ $page - 1 }})"
                        next-action="goToPage({{ $page + 1 }})" last-action="goToPage({{ $lastPage }})" />
                </x-slot:footer>
            </x-ui.table>
        @endif
    </x-ui.section>
</div>
