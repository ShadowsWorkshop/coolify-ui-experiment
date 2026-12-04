<div>
    <x-slot:title>{{ data_get_str($application, 'name')->limit(10) }} > Deployments | Coolify</x-slot>
    <livewire:project.shared.configuration-checker :resource="$application" />
    <livewire:project.application.heading :application="$application" wire:key="application-heading-deployment-index" />

    @php
        $lastPage = max(1, (int) ceil($deployments_count / $defaultTake));
        $firstVisibleRow = $deployments_count === 0 ? 0 : $skip + 1;
        $lastVisibleRow = min($skip + $deployments->count(), $deployments_count);
        $hasActiveFilter = count($deploymentFilters) > 0 || filled($pull_request_id);
        $hasActiveQuery = trim($search) !== '' || $hasActiveFilter;
        $isImage = $application->build_pack === 'dockerimage';
        $server = data_get($application, 'destination.server');
        // "45s", "2m 05s", "1h 02m": as the steps of the deployment page.
        $short = function ($from, $to): ?string {
            if (! $from || ! $to) {
                return null;
            }
            $seconds = max(0, (int) \Carbon\Carbon::parse($from)->diffInSeconds(\Carbon\Carbon::parse($to), true));

            return match (true) {
                $seconds < 60 => $seconds.'s',
                $seconds < 3600 => intdiv($seconds, 60).'m '.str_pad((string) ($seconds % 60), 2, '0', STR_PAD_LEFT).'s',
                default => intdiv($seconds, 3600).'h '.str_pad((string) intdiv($seconds % 3600, 60), 2, '0', STR_PAD_LEFT).'m',
            };
        };
    @endphp

    <section class="application-settings-workspace mt-4 w-full max-w-none lg:mt-0">
        <div class="grid min-w-0 gap-8 xl:grid-cols-[210px_minmax(0,1fr)] xl:gap-8">
            <x-application.configuration-sidebar :application="$application"
                current-route="project.application.deployment.index" />

            <div class="application-settings-form min-w-0" @if (! $skip) wire:poll.5000ms="reloadDeployments" @endif>
                <x-ui.section title="Deployments" info="Every deployment of this application, newest first. Open one to see its steps, timing and logs.">
                    <x-slot:actions>
                        <x-table.search pill placeholder="Search deployments" loading-target="search"
                            wire:model.live.debounce.300ms="search" />
                        <x-table.filter square :active-count="count($deploymentFilters) + (filled($pull_request_id) ? 1 : 0)"
                            :active-text="filled($pull_request_id) ? 'Pull request #'.$pull_request_id : null"
                            reset-action="clearFilter">
                            @foreach ([
                                'Status' => $statusFilterOptions,
                                'Trigger' => $sourceFilterOptions,
                                'Server' => $serverFilterOptions,
                            ] as $groupLabel => $groupOptions)
                                @if (count($groupOptions) > 0)
                                    <span class="px-2 pb-1 pt-2 text-[10px] font-medium uppercase tracking-wider text-neutral-400 dark:text-fg-faint">{{ $groupLabel }}</span>
                                    @foreach ($groupOptions as $option)
                                        <button type="button" class="listbox-option" role="option"
                                            aria-selected="{{ in_array($option['value'], $deploymentFilters, true) ? 'true' : 'false' }}"
                                            wire:click="toggleDeploymentFilter('{{ $option['value'] }}')">
                                            <span class="truncate">{{ $option['label'] }}</span>
                                            <x-ui.option-check />
                                        </button>
                                    @endforeach
                                @endif
                            @endforeach
                            @if (count($pullRequestOptions) > 1)
                                <span class="px-2 pb-1 pt-2 text-[10px] font-medium uppercase tracking-wider text-neutral-400 dark:text-fg-faint">Pull request</span>
                                @foreach (array_slice($pullRequestOptions, 1) as $option)
                                    <button type="button" class="listbox-option" role="option"
                                        aria-selected="{{ $pull_request_id === $option['value'] ? 'true' : 'false' }}"
                                        wire:click="setPullRequestFilter('{{ $option['value'] }}')" @click="open = false">
                                        <span>{{ $option['label'] }}</span>
                                        <x-ui.option-check />
                                    </button>
                                @endforeach
                            @endif
                        </x-table.filter>
                    </x-slot:actions>

                    @if ($deployments->isNotEmpty())
                        <div class="relative">
                            <x-table.loading id="deployment-table-filter-loading"
                                target="toggleDeploymentFilter,clearFilter,setPullRequestFilter"
                                text="Filtering deployments..." class="rounded-lg" />
                            <x-ui.table columns="minmax(14rem,1fr) 7rem 6.5rem 8rem 8rem 5rem 8rem" min-width="760px"
                                label="Deployments" class="transition-opacity" wire:loading.class="opacity-50 pointer-events-none"
                                wire:target="goToPage,previousPage,nextPage,toggleDeploymentFilter,clearFilter,setPullRequestFilter,setDeploymentSort">
                                <x-slot:head>
                                    <x-ui.table.th>Deployment</x-ui.table.th>
                                    <x-ui.table.th>Status</x-ui.table.th>
                                    <x-ui.table.th>{{ $isImage ? 'Image tag' : 'Commit' }}</x-ui.table.th>
                                    <x-ui.table.th>Trigger</x-ui.table.th>
                                    <x-ui.table.th>Server</x-ui.table.th>
                                    <x-ui.table.th align="right">Took</x-ui.table.th>
                                    <x-ui.table.th align="right"><x-table.sort-header label="Started" asc="oldest" desc="newest" first="desc"
                                        action="setDeploymentSort" :current="$deploymentSort" class="justify-self-end" /></x-ui.table.th>
                                </x-slot:head>

                                @foreach ($deployments as $deployment)
                                    @php
                                        $deploymentStatus = (string) data_get($deployment, 'status');
                                        $blocked = $deployment->isImageScanBlocked();
                                        [$statusLabel, $statusTone] = match (true) {
                                            $blocked => ['Blocked', 'error'],
                                            $deploymentStatus === 'finished' => ['Success', 'success'],
                                            $deploymentStatus === 'failed' => ['Failed', 'error'],
                                            $deploymentStatus === 'in_progress' => ['In progress', 'warning'],
                                            $deploymentStatus === 'queued' => ['Queued', 'neutral'],
                                            $deploymentStatus === 'cancelled-by-user' => ['Cancelled', 'neutral'],
                                            default => [Str::headline($deploymentStatus), 'neutral'],
                                        };
                                        $pullRequestId = (int) data_get($deployment, 'pull_request_id', 0);
                                        $sourceLabel = match (true) {
                                            (bool) data_get($deployment, 'is_webhook') && $pullRequestId > 0 => 'Webhook · PR #'.$pullRequestId,
                                            (bool) data_get($deployment, 'is_webhook') => 'Webhook',
                                            $pullRequestId > 0 => 'Pull request #'.$pullRequestId,
                                            (bool) data_get($deployment, 'rollback') => 'Rollback',
                                            (bool) data_get($deployment, 'is_mcp') => 'MCP',
                                            (bool) data_get($deployment, 'is_api') => 'API',
                                            default => 'Manual',
                                        };
                                        $sourceKey = match (true) {
                                            $pullRequestId > 0 => 'pull-request',
                                            (bool) data_get($deployment, 'is_webhook') => 'webhook',
                                            (bool) data_get($deployment, 'rollback') => 'rollback',
                                            (bool) data_get($deployment, 'is_mcp') => 'mcp',
                                            (bool) data_get($deployment, 'is_api') => 'api',
                                            default => 'manual',
                                        };
                                        $serverId = data_get($deployment, 'server_id');
                                        $serverName = data_get($deployment, 'server_name') ?: data_get($server, 'name', '-');
                                        $took = match ($deploymentStatus) {
                                            'queued' => 'Waiting',
                                            'in_progress' => $short(data_get($deployment, 'created_at'), now()),
                                            default => $short(data_get($deployment, 'created_at'), data_get($deployment, 'finished_at')) ?? '-',
                                        };
                                        $commit = (string) data_get($deployment, 'commit');
                                        $isSha = (bool) preg_match('/^[0-9a-f]{7,40}$/i', $commit);
                                        $commitMessage = $deployment->commitMessage() ? Str::before($deployment->commitMessage(), "\n") : null;
                                        $commitUrl = $isSha ? $application->gitCommitLink($commit) : null;
                                        $number = $numbers[$deployment->id] ?? null;
                                        $deploymentUrl = $current_url.'/'.data_get($deployment, 'deployment_uuid');
                                    @endphp
                                    <x-ui.table.row :link="$deploymentUrl" link-label="Open deployment #{{ $number }}"
                                        wire:key="deployment-{{ data_get($deployment, 'deployment_uuid') }}">
                                        <x-ui.table.cell label="Deployment" class="min-w-0">
                                            <span class="flex min-w-0 items-center gap-2">
                                                <span class="shrink-0 font-medium text-neutral-950 tabular-nums dark:text-fg">#{{ $number }}</span>
                                                <span class="truncate text-neutral-700 dark:text-fg-dim" title="{{ $commitMessage }}">
                                                    {{ $commitMessage ?: ($isImage ? 'Deploy '.$application->docker_registry_image_name : 'Deployment') }}
                                                </span>
                                                @if ($liveId && (int) $liveId === (int) $deployment->id)
                                                    <x-ui.badge variant="tag" dot tone="success" class="shrink-0" title="This deployment runs now">Live</x-ui.badge>
                                                @endif
                                            </span>
                                        </x-ui.table.cell>
                                        <x-ui.table.cell label="Status" class="min-w-0">
                                            <button type="button" class="table-filter-value" title="Filter by {{ $statusLabel }}"
                                                wire:click="toggleDeploymentFilter('status:{{ $deploymentStatus }}')">
                                                <x-ui.badge variant="tag" dot :tone="$statusTone">{{ $statusLabel }}</x-ui.badge>
                                            </button>
                                        </x-ui.table.cell>
                                        <x-ui.table.cell label="{{ $isImage ? 'Image tag' : 'Commit' }}" class="min-w-0">
                                            @if ($isImage)
                                                <span class="truncate" title="{{ $application->docker_registry_image_name }}:{{ data_get($deployment, 'docker_registry_image_tag') ?: ($application->docker_registry_image_tag ?: 'latest') }}">{{ data_get($deployment, 'docker_registry_image_tag') ?: ($application->docker_registry_image_tag ?: 'latest') }}</span>
                                            @elseif ($isSha && $commitUrl)
                                                <a href="{{ $commitUrl }}" target="_blank" rel="noopener noreferrer" class="dep-link tabular-nums">{{ substr($commit, 0, 7) }}</a>
                                            @elseif ($isSha)
                                                <span class="tabular-nums">{{ substr($commit, 0, 7) }}</span>
                                            @else
                                                <span class="truncate">{{ $commit ?: '-' }}</span>
                                            @endif
                                        </x-ui.table.cell>
                                        <x-ui.table.cell label="Trigger" class="min-w-0">
                                            <button type="button" class="table-filter-value truncate" title="Filter by {{ $sourceLabel }}"
                                                wire:click="toggleDeploymentFilter('source:{{ $sourceKey }}')">{{ $sourceLabel }}</button>
                                        </x-ui.table.cell>
                                        <x-ui.table.cell label="Server" class="min-w-0">
                                            @if ($serverId)
                                                <button type="button" class="table-filter-value truncate" title="Filter by {{ $serverName }}"
                                                    wire:click="toggleDeploymentFilter('server:{{ (int) $serverId }}')">{{ $serverName }}</button>
                                            @else
                                                <span class="truncate">{{ $serverName }}</span>
                                            @endif
                                        </x-ui.table.cell>
                                        <x-ui.table.cell label="Took" align="right" class="tabular-nums">{{ $took }}</x-ui.table.cell>
                                        <x-ui.table.cell label="Started" align="right" class="text-neutral-500 dark:text-fg-faint"
                                            title="{{ formatDateInServerTimezone(data_get($deployment, 'created_at'), $server) }}">
                                            {{ \Carbon\Carbon::parse(data_get($deployment, 'created_at'))->diffForHumans() }}
                                        </x-ui.table.cell>
                                    </x-ui.table.row>
                                @endforeach
                                <x-slot:footer>
                                <x-table-pagination :from="$firstVisibleRow" :to="$lastVisibleRow" :total="$deployments_count"
                                    :current-page="$currentPage" :last-page="$lastPage"
                                    wire-target="goToPage,previousPage,nextPage" first-action="goToPage(1)"
                                    previous-action="previousPage" next-action="nextPage"
                                    last-action="goToPage({{ $lastPage }})">
                                    <x-slot:pageSize>
                                        <x-page-size-select model="defaultTake" livewire storage-key="coolify.page-size.deployments" />
                                    </x-slot:pageSize>
                                </x-table-pagination>
                                </x-slot:footer>
                            </x-ui.table>
                        </div>
                    @else
                        <x-empty size="sm" title="No deployments found"
                            :description="$hasActiveQuery
                                ? 'No deployments match the current search and filters.'
                                : 'Deploy the application to create its first deployment record.'"
                            icon-name="layers" />
                    @endif
                </x-ui.section>
            </div>
        </div>
    </section>
</div>
