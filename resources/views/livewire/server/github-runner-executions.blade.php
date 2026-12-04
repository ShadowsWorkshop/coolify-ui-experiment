<div wire:poll.10s>
    @if ($this->executions->isNotEmpty())
        <x-ui.rows variant="list" padded>
            @foreach ($this->executions as $execution)
                <x-ui.rows.row wire:key="github-runner-execution-{{ $execution->uuid }}">
                    <x-slot:leading>
                        <x-status-badge :status="$execution->status->label()" :type="match ($execution->status) {
                            \App\Enums\GithubRunnerStatus::Completed => $execution->conclusion === 'success' ? 'success' : 'neutral',
                            \App\Enums\GithubRunnerStatus::Failed, \App\Enums\GithubRunnerStatus::TimedOut => 'error',
                            \App\Enums\GithubRunnerStatus::Cancelled => 'neutral',
                            default => 'warning',
                        }" />
                    </x-slot:leading>
                    <p class="ui-row-title">
                        {{ $execution->repository_full_name ?? 'Unknown repository' }}
                        @if ($execution->workflow_name || $execution->job_name)
                            <span class="font-normal text-neutral-500 dark:text-fg-dim">
                                · {{ collect([$execution->workflow_name, $execution->job_name])->filter()->implode(' / ') }}
                            </span>
                        @endif
                    </p>
                    <p class="ui-row-description mt-0.5 truncate">
                        {{ $execution->created_at->diffForHumans() }}
                        @if ($execution->duration())
                            · ran {{ $execution->duration() }}
                        @endif
                        @if ($execution->conclusion)
                            · {{ $execution->conclusion }}
                        @endif
                        @if ($execution->error_message)
                            · {{ $execution->error_message }}
                        @endif
                    </p>
                    <x-slot:actions>
                        @if ($execution->workflowJobUrl())
                            <x-ui.button :href="$execution->workflowJobUrl()" target="_blank">
                                Open
                                <x-external-link />
                            </x-ui.button>
                        @endif
                        @if ($execution->isActive())
                            @can('update', $server)
                                <x-modal-confirmation title="Cancel this runner?" buttonTitle="Cancel"
                                    submitAction="cancel({{ $execution->id }})" :actions="[
                                        'The runner will be stopped and removed.',
                                        'A running workflow job fails.',
                                    ]"
                                    :confirmWithText="false" :confirmWithPassword="false"
                                    step2ButtonText="Cancel Runner" isErrorButton />
                            @endcan
                        @endif
                    </x-slot:actions>
                </x-ui.rows.row>
            @endforeach
        </x-ui.rows>
    @else
        <x-ui.empty size="sm" title="No runners yet"
            description="Workflow jobs that ask for this server's labels appear here." icon="servers" />
    @endif
</div>
