{{-- Recent executions of Docker > Cleanup: the shared table of Recent activity; a row opens its summary and the output of each step. --}}
<div @if ($executions->contains('status', 'running')) wire:poll.3s="refreshExecutions" @endif>
    @php
        $factLabel = 'text-[11px] font-medium text-neutral-500 dark:text-fg-dim';
        $fact = 'mt-0.5 truncate text-[13px] text-neutral-900 dark:text-fg';
        $cell = 'truncate text-[12px] text-neutral-600 dark:text-fg-dim';
    @endphp
    <x-ui.table label="Recent executions" columns="11rem 8rem 7rem minmax(9rem,1fr) 6rem" min-width="640px">
        <x-slot:head>
            <x-ui.table.th class="pl-5">When</x-ui.table.th>
            <x-ui.table.th>Status</x-ui.table.th>
            <x-ui.table.th>Trigger</x-ui.table.th>
            <x-ui.table.th>Disk usage</x-ui.table.th>
            <x-ui.table.th align="right">Took</x-ui.table.th>
        </x-slot:head>
        @forelse ($executions as $execution)
            @php
                $status = (string) $execution->status;
                [$statusLabel, $statusTone] = match ($status) {
                    'success' => ['Success', 'success'],
                    'running' => ['In progress', 'warning'],
                    'failed' => ['Failed', 'error'],
                    default => [str($status)->headline(), 'neutral'],
                };
                $message = (string) $execution->message;
                $trigger = str_starts_with($message, 'Manual') ? 'Manual' : ($status === 'running' || $message === '' ? '–' : 'Scheduled');
                preg_match('/before: (\d+)%, Disk usage after: (\d+)%/', $message, $disk);
                $steps = json_decode((string) $execution->cleanup_log, true) ?: [];
                $took = $execution->finished_at ? calculateDuration($execution->created_at, $execution->finished_at) : null;
            @endphp
            <x-ui.table.row wire:key="cleanup-execution-{{ $execution->id }}" data-cleanup-execution="{{ $status }}">
                <x-ui.table.cell class="relative min-w-0 pl-5 text-[12px] text-neutral-600 dark:text-fg-dim"
                    title="{{ formatDateInServerTimezone($execution->created_at, $server) }}">
                    <x-reicon name="chevron-down" ::class="open ? 'opacity-70' : '-rotate-90 opacity-30'" class="absolute top-1/2 left-0 size-3 -translate-y-1/2 transition-transform" />
                    <span class="block truncate"><x-ui.time :datetime="$execution->created_at" /></span>
                </x-ui.table.cell>
                <x-ui.table.cell label="Status"><x-ui.badge variant="tag" dot :tone="$statusTone">{{ $statusLabel }}</x-ui.badge></x-ui.table.cell>
                <x-ui.table.cell label="Trigger" class="{{ $cell }}">{{ $trigger }}</x-ui.table.cell>
                <x-ui.table.cell label="Disk usage" class="{{ $cell }}">
                    @if ($disk)
                        {{ $disk[1] }}% → {{ $disk[2] }}%
                        @if ((int) $disk[1] > (int) $disk[2])<span class="text-success">({{ (int) $disk[1] - (int) $disk[2] }}% freed)</span>@endif
                    @else
                        –
                    @endif
                </x-ui.table.cell>
                <x-ui.table.cell label="Took" class="{{ $cell }} text-right">{{ $took ?? '–' }}</x-ui.table.cell>
                <x-slot:details>
                    <div class="col-start-1 col-end-[-1] min-w-0 pt-1 pb-4 pl-5" data-cleanup-execution-details>
                        <div class="overflow-hidden rounded-lg border border-neutral-200 dark:border-white/[0.07]">
                            <div class="grid grid-cols-2 gap-4 border-b border-neutral-100 px-4 py-3 last:border-b-0 sm:grid-cols-4 dark:border-white/[0.05]">
                                <div class="min-w-0"><p class="{{ $factLabel }}">Started</p><p class="{{ $fact }}">{{ formatDateInServerTimezone($execution->created_at, $server) }}</p></div>
                                <div class="min-w-0"><p class="{{ $factLabel }}">Finished</p><p class="{{ $fact }}">{{ $execution->finished_at ? formatDateInServerTimezone($execution->finished_at, $server) : 'Still running' }}</p></div>
                                <div class="min-w-0"><p class="{{ $factLabel }}">Took</p><p class="{{ $fact }}">{{ $took ?? '–' }}</p></div>
                                <div class="min-w-0"><p class="{{ $factLabel }}">Steps</p><p class="{{ $fact }}">{{ count($steps) }}</p></div>
                            </div>
                            <div class="border-b border-neutral-100 px-4 py-3 last:border-b-0 dark:border-white/[0.05]">
                                <p class="{{ $factLabel }}">Result</p>
                                <p class="mt-0.5 text-[13px] text-neutral-800 dark:text-fg">{{ $message !== '' ? $message : ($status === 'running' ? 'Cleanup is running.' : 'No result was recorded.') }}</p>
                            </div>
                            @if ($steps !== [])
                                <div class="border-b border-neutral-100 px-4 py-3 last:border-b-0 dark:border-white/[0.05]">
                                    <p class="{{ $factLabel }} mb-1.5">Steps</p>
                                    <x-ui.table label="Steps of the cleanup" columns="minmax(14rem,1fr) 12rem">
                                        <x-slot:head>
                                            <x-ui.table.th class="pl-5">Step</x-ui.table.th>
                                            <x-ui.table.th>Result</x-ui.table.th>
                                        </x-slot:head>
                                        @foreach ($steps as $stepIndex => $step)
                                            @php
                                                $command = (string) data_get($step, 'command', '');
                                                $output = trim((string) data_get($step, 'output', ''));
                                            @endphp
                                            <x-ui.table.row wire:key="cleanup-execution-{{ $execution->id }}-step-{{ $stepIndex }}" data-cleanup-step>
                                                <x-ui.table.cell class="relative min-w-0 pl-5 text-[12px] font-medium text-neutral-950 dark:text-fg">
                                                    <x-reicon name="chevron-down" ::class="open ? 'opacity-70' : '-rotate-90 opacity-30'" class="absolute top-1/2 left-0 size-3 -translate-y-1/2 transition-transform" />
                                                    <span class="block truncate">{{ \App\Livewire\Server\DockerCleanupExecutions::stepName($command) }}</span>
                                                </x-ui.table.cell>
                                                <x-ui.table.cell label="Result" class="{{ $cell }}">{{ \App\Livewire\Server\DockerCleanupExecutions::stepResult($output) }}</x-ui.table.cell>
                                                <x-slot:details>
                                                    <div class="col-start-1 col-end-[-1] grid min-w-0 gap-3 pt-1 pb-3 pl-5">
                                                        <x-ui.code.block title="Command" language="shell" wrap :code="$command" />
                                                        <x-ui.code.block title="Output" :copy="$output !== ''" max-height="16rem" :code="$output !== '' ? $output : 'No output.'" />
                                                    </div>
                                                </x-slot:details>
                                            </x-ui.table.row>
                                        @endforeach
                                    </x-ui.table>
                                </div>
                            @endif
                        </div>
                    </div>
                </x-slot:details>
            </x-ui.table.row>
        @empty
            <x-ui.table.empty text="No cleanup ran yet. Run one now or wait for the schedule." />
        @endforelse
    </x-ui.table>
</div>
