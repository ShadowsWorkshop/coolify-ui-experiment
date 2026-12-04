{{-- One run of a scheduled task (Run), as the deployment page without its timing: "← All runs", the state mark and
     the task name, the facts on the right; then the output. resources/css/ui/deployment.css (.dep-*). --}}
@php
    $prefix = $resource->type() === 'service' ? 'project.service' : 'project.application';
    $server = $resource->destination?->server;
    $task = $run->scheduledTask;
    $running = $run->status === 'running';
    [$stateMark, $stateFill, $stateLabel] = match ($run->status) {
        'success' => ['done', 1, 'Success'],
        'failed' => ['failed', 1, 'Failed'],
        'running' => ['running', 0.5, 'Running'],
        default => ['waiting', 0, ucfirst((string) $run->status)],
    };
    $seconds = (int) \Carbon\Carbon::parse($run->started_at ?? $run->created_at)->diffInSeconds($run->finished_at ? \Carbon\Carbon::parse($run->finished_at) : now(), true);
    $took = match (true) {
        $seconds < 60 => $seconds.'s',
        $seconds < 3600 => intdiv($seconds, 60).'m '.str_pad((string) ($seconds % 60), 2, '0', STR_PAD_LEFT).'s',
        default => intdiv($seconds, 3600).'h '.str_pad((string) intdiv($seconds % 3600, 60), 2, '0', STR_PAD_LEFT).'m',
    };
    $canRead = $this->canReadOutput();
    $output = (string) $run->message;
@endphp
<div class="flex flex-col gap-6" @if ($running) wire:poll.2000ms @endif>
    <section class="application-settings-section ui-section" data-deployment-header data-settings-section-title="{{ $task?->name }}">
        <header class="is-collapsed">
            <a href="{{ route($prefix.'.scheduled-tasks.runs', $parameters) }}" {{ wireNavigate() }} class="dep-back"><x-reicon name="arrow-right" class="size-3.5 rotate-180" />Run history</a>
            <div class="dep-head">
                <div class="dep-head-title">
                    <span class="dep-head-mark dep-pa--{{ $stateMark }}" title="{{ $stateLabel }}"><span class="dep-pa-mark" style="--p: {{ $stateFill }}" aria-hidden="true"></span></span>
                    <h3 title="{{ $task?->name }}">{{ $task?->name ?? 'Deleted task' }}</h3>
                </div>
            </div>
            <dl class="dep-facts">
                <div>
                    <dt>Status</dt>
                    <dd class="dep-status dep-pa--{{ $stateMark }}">{{ $stateLabel }}</dd>
                </div>
                <div>
                    <dt>Started</dt>
                    <dd title="{{ formatDateInServerTimezone($run->created_at, $server) }}">{{ \Carbon\Carbon::parse($run->created_at)->diffForHumans() }}</dd>
                </div>
                <div>
                    <dt>{{ $running ? 'Running for' : 'Took' }}</dt>
                    <dd class="tabular-nums">{{ $took }}</dd>
                </div>
                @if ($task)
                    <div class="min-w-0">
                        <dt>Schedule</dt>
                        <dd class="truncate" title="{{ \App\Support\CronText::expression($task->frequency) }}">{{ \App\Support\CronText::describe($task->frequency) }}</dd>
                    </div>
                    <div class="min-w-0">
                        <dt>Container</dt>
                        <dd class="truncate">{{ filled($task->container) ? $task->container : 'Default' }}</dd>
                    </div>
                @endif
            </dl>
        </header>
    </section>

    <x-ui.section title="Output" info="What the command printed. Only people who can change this resource see it, because a command can print secrets.">
        @if ($canRead && $output !== '')
            <x-slot:actions>
                <x-ui.button size="sm" wire:click="download"><x-reicon name="download" class="size-3.5" />Download</x-ui.button>
            </x-slot:actions>
        @endif
        @if (! $canRead)
            <x-empty size="sm" title="Output hidden" description="Only people who can change this resource can see the output." icon-name="lock" />
        @elseif ($output === '')
            <x-empty size="sm" :title="$running ? 'Waiting for output…' : 'No output'" :description="$running ? 'The output shows here while the command runs.' : 'The command printed nothing.'" icon-name="browser-terminal" />
        @else
            <x-ui.code.block title="{{ $task?->command }}" wrap max-height="36rem" :code="$output" />
        @endif
    </x-ui.section>
</div>
