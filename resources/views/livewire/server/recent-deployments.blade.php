{{-- "Recent deployments" of the Deployments page of a server, or of the Overview of an application ($application). --}}
<x-ui.section :id="$application ? 'application-recent-deployments-section' : 'server-recent-deployments-section'" title="Recent deployments"
    :info="$application ? 'The deployments of this application, newest first. Open one for its steps and logs.' : 'The deployments on this server, newest first. Open one for its steps and logs.'" data-server-recent-deployments>
    @if ($application)
        <x-slot:actions>
            <x-ui.button size="sm" :href="route('project.application.deployment.index', ['project_uuid' => $application->environment->project->uuid, 'environment_uuid' => $application->environment->uuid, 'application_uuid' => $application->uuid])" navigate>View all <x-reicon name="arrow-right" class="size-3.5" /></x-ui.button>
        </x-slot:actions>
    @endif
    @if ($active)
        <span wire:poll.5s hidden></span>
    @endif
    @php
        $took = function ($from, $to): ?string {
            if (! $from || ! $to) {
                return null;
            }
            $seconds = max(0, (int) \Illuminate\Support\Carbon::parse($from)->diffInSeconds(\Illuminate\Support\Carbon::parse($to), true));

            return match (true) {
                $seconds < 60 => $seconds.'s',
                $seconds < 3600 => intdiv($seconds, 60).'m '.str_pad((string) ($seconds % 60), 2, '0', STR_PAD_LEFT).'s',
                default => intdiv($seconds, 3600).'h '.str_pad((string) intdiv($seconds % 3600, 60), 2, '0', STR_PAD_LEFT).'m',
            };
        };
        $cell = 'min-w-0 truncate text-[12px] text-neutral-600 dark:text-fg-dim';
    @endphp
    @if ($deployments->total() === 0)
        <x-ui.empty size="sm" icon="deploy-canvas" title="No deployments yet" :description="$application ? 'Deployments of this application show here.' : 'Deployments on this server show here.'" />
    @else
        <x-ui.table label="Recent deployments" columns="minmax(16rem,1fr) 8rem 8rem 6rem 8.5rem" min-width="720px" class="transition-opacity"
            wire:loading.class="opacity-50 pointer-events-none" wire:target="previousPage,nextPage,perPage">
            <x-slot:head>
                <x-ui.table.th>Deployment</x-ui.table.th>
                <x-ui.table.th>Status</x-ui.table.th>
                <x-ui.table.th>Trigger</x-ui.table.th>
                <x-ui.table.th align="right">Took</x-ui.table.th>
                <x-ui.table.th align="right">Started</x-ui.table.th>
            </x-slot:head>
            @foreach ($deployments as $deployment)
                @php
                    $application = $applications[(string) $deployment->application_id] ?? null;
                    $status = (string) $deployment->status;
                    [$statusLabel, $statusTone] = match (true) {
                        $deployment->isImageScanBlocked() => ['Blocked', 'error'],
                        $status === 'finished' => ['Success', 'success'],
                        $status === 'failed' => ['Failed', 'error'],
                        $status === 'in_progress' => ['In progress', 'warning'],
                        $status === 'queued' => ['Queued', 'neutral'],
                        $status === 'cancelled-by-user' => ['Cancelled', 'neutral'],
                        default => [\Illuminate\Support\Str::headline($status), 'neutral'],
                    };
                    $pullRequest = (int) $deployment->pull_request_id;
                    $trigger = match (true) {
                        (bool) $deployment->is_webhook && $pullRequest > 0 => 'Webhook · PR #'.$pullRequest,
                        (bool) $deployment->is_webhook => 'Webhook',
                        $pullRequest > 0 => 'Pull request #'.$pullRequest,
                        (bool) $deployment->rollback => 'Rollback',
                        (bool) $deployment->is_mcp => 'MCP',
                        (bool) $deployment->is_api => 'API',
                        default => 'Manual',
                    };
                    $duration = match ($status) {
                        'queued' => 'Waiting',
                        'in_progress' => $took($deployment->created_at, now()),
                        default => $took($deployment->created_at, $deployment->finished_at) ?? '-',
                    };
                    $environment = $application?->environment;
                    $link = $application && ! $application->trashed() && $environment?->project
                        ? route('project.application.deployment.show', ['project_uuid' => $environment->project->uuid, 'environment_uuid' => $environment->uuid,
                            'application_uuid' => $application->uuid, 'deployment_uuid' => $deployment->deployment_uuid])
                        : null;
                    $name = $application?->name ?? $deployment->application_name ?? 'Deleted application';
                    $commit = $deployment->commitMessage() ? \Illuminate\Support\Str::before($deployment->commitMessage(), "\n") : null;
                @endphp
                <x-ui.table.row wire:key="server-deployment-{{ $deployment->id }}" :link="$link" :link-label="'Open deployment of '.$name" data-server-deployment="{{ $deployment->deployment_uuid }}">
                    <x-ui.table.cell label="Deployment" class="flex min-w-0 items-center gap-2.5">
                        <span class="flex size-5 shrink-0 items-center justify-center overflow-hidden rounded">
                            @if ($application)
                                <x-resource-logo :resource="$application" icon-class="size-4" />
                            @else
                                <x-reicon name="browser-code" variant="duotone" class="size-4 opacity-60" />
                            @endif
                        </span>
                        <span class="flex min-w-0 flex-col">
                            <span class="truncate font-medium text-neutral-950 dark:text-fg">{{ $name }}</span>
                            @if ($commit)
                                <span class="mt-0.5 truncate text-[11.5px] text-neutral-500 dark:text-fg-faint" title="{{ $commit }}">{{ $commit }}</span>
                            @endif
                        </span>
                    </x-ui.table.cell>
                    <x-ui.table.cell label="Status" class="flex items-center"><x-ui.badge variant="tag" dot :tone="$statusTone">{{ $statusLabel }}</x-ui.badge></x-ui.table.cell>
                    <x-ui.table.cell label="Trigger" class="{{ $cell }}">{{ $trigger }}</x-ui.table.cell>
                    <x-ui.table.cell label="Took" align="right" class="{{ $cell }} tabular-nums">{{ $duration }}</x-ui.table.cell>
                    <x-ui.table.cell label="Started" align="right" class="{{ $cell }}" title="{{ $deployment->created_at?->toDayDateTimeString() }}">{{ $deployment->created_at?->diffForHumans() }}</x-ui.table.cell>
                </x-ui.table.row>
            @endforeach
            <x-slot:footer>
                <x-table-pagination :from="$deployments->firstItem()" :to="$deployments->lastItem()" :total="$deployments->total()"
                    :current-page="$deployments->currentPage()" :last-page="$deployments->lastPage()" wire-target="previousPage,nextPage,perPage"
                    previous-action="previousPage" next-action="nextPage">
                    <x-slot:pageSize>
                        <x-page-size-select model="perPage" livewire storage-key="coolify.page-size.server-recent-deployments" />
                    </x-slot:pageSize>
                </x-table-pagination>
            </x-slot:footer>
        </x-ui.table>
    @endif
</x-ui.section>
