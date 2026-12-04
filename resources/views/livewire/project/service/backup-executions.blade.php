<div x-on:open-backup-download.window="window.location.href = $event.detail.url">
    @if (count($pendingDownloads) > 0)
        <div wire:poll.3s="checkDownloads" class="hidden"></div>
    @endif
    @if ($executions->onFirstPage())
        <div wire:poll.5000ms class="hidden"></div>
    @endif
    @php
        $server = $service->server;
    @endphp
    @if ($selectedExecution)
        <x-modal-input title="Backup execution" wireOpen="executionModalOpen" :wireIgnore="false" isLarge>
            <x-slot:content><span></span></x-slot:content>
            <div class="flex flex-col gap-5">
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div><p class="text-xs text-neutral-500 dark:text-fg-dim">Target</p><p class="mt-1 text-sm font-medium">{{ $selectedExecution['target'] }}</p></div>
                    <div><p class="text-xs text-neutral-500 dark:text-fg-dim">Status</p><p class="mt-1 text-sm font-medium">{{ str($selectedExecution['status'])->headline() }}</p></div>
                    <div><p class="text-xs text-neutral-500 dark:text-fg-dim">Started</p><p class="mt-1 text-sm font-medium" title="{{ $selectedExecution['started_at']->diffForHumans() }}">{{ formatDateInServerTimezone($selectedExecution['started_at'], $server) }}</p></div>
                    <div><p class="text-xs text-neutral-500 dark:text-fg-dim">Size</p><p class="mt-1 text-sm font-medium">{{ $selectedExecution['size'] ? formatBytes($selectedExecution['size']) : '-' }}</p></div>
                </div>
                @if ($selectedExecution['filename'])
                    <div>
                        <p class="text-xs text-neutral-500 dark:text-fg-dim">Backup path</p>
                        <div class="mt-1 flex items-center gap-2 rounded-md bg-neutral-100 p-3 dark:bg-black/20">
                            <code class="min-w-0 flex-1 overflow-x-auto text-xs">{{ $selectedExecution['filename'] }}</code>
                            <x-copy-button :value="$selectedExecution['filename']" label="Copy backup path" />
                        </div>
                    </div>
                @endif
                @if ($selectedExecution['message'])
                    <div><p class="text-xs text-neutral-500 dark:text-fg-dim">Output</p><pre class="mt-1 max-h-80 overflow-auto rounded-md bg-neutral-100 p-3 font-mono text-xs whitespace-pre-wrap dark:bg-black/20">{{ $selectedExecution['message'] }}</pre></div>
                @endif
            </div>
        </x-modal-input>
    @endif

    <x-application.settings-section title="Executions"
        helper="Review backup runs across every database and storage target in this service.">
        @if ($executions->total() > 10)
            <x-slot:actions>
                <x-page-size-select model="perPage" livewire />
            </x-slot:actions>
        @endif
        @if ($executions->isEmpty())
            <x-empty size="sm" title="No backup executions"
                description="Execution history appears here after a backup schedule runs." icon-name="browser-terminal" />
        @else
            <x-ui.table :collapse="false" min-width="64rem" table-class="relative" label="Backup executions">
                <x-slot:head class="service-backup-table-grid">
                    <x-ui.table.th><x-ui.table.sort label="Target" asc="target_asc" desc="target_desc" action="sortExecutions" :current="$sortBy" /></x-ui.table.th>
                    <x-ui.table.th><x-ui.table.sort label="Type" asc="type_asc" desc="type_desc" action="sortExecutions" :current="$sortBy" /></x-ui.table.th>
                    <x-ui.table.th><x-ui.table.sort label="Schedule" asc="schedule_asc" desc="schedule_desc" action="sortExecutions" :current="$sortBy" /></x-ui.table.th>
                    <x-ui.table.th><x-ui.table.sort label="Status" asc="status_asc" desc="status_desc" action="sortExecutions" :current="$sortBy" /></x-ui.table.th>
                    <x-ui.table.th><x-ui.table.sort label="Started" asc="started_asc" desc="started_desc" first="desc" action="sortExecutions" :current="$sortBy" /></x-ui.table.th>
                    <x-ui.table.th><x-ui.table.sort label="Size" asc="size_asc" desc="size_desc" first="desc" action="sortExecutions" :current="$sortBy" /></x-ui.table.th>
                    <x-ui.table.th align="right">Actions</x-ui.table.th>
                </x-slot:head>
                <x-table.loading target="previousPage,nextPage,setPage,perPage,sortExecutions" text="Loading executions..." />
                @foreach ($executions as $execution)
                    @php
                        $statusType = match ($execution['status']) {
                            'success' => 'success',
                            'failed' => 'error',
                            'running' => 'warning',
                            default => 'neutral',
                        };
                    @endphp
                    <x-ui.table.row clickable wire:key="service-backup-execution-{{ $execution['id'] }}"
                        wire:click="openExecution('{{ $execution['uuid'] }}')"
                        class="service-backup-table-grid text-left text-neutral-700 dark:text-fg-dim">
                        <x-ui.table.cell class="flex items-center gap-2 font-medium text-neutral-950 dark:text-fg">
                            <span class="truncate" title="{{ $execution['target'] }}">{{ $execution['target'] }}</span>
                            @if ($execution['s3_tooltip'])
                                <x-ui.badge variant="tag" tabindex="0" data-tooltip="{{ $execution['s3_tooltip'] }}"
                                    aria-label="{{ $execution['s3_tooltip'] }}" class="shrink-0">S3</x-ui.badge>
                            @endif
                        </x-ui.table.cell>
                        <x-ui.table.cell>{{ $execution['type'] }}</x-ui.table.cell>
                        <x-ui.table.cell>{{ $execution['schedule'] }}</x-ui.table.cell>
                        <x-ui.table.cell><x-status-badge :status="str($execution['status'])->headline()" :type="$statusType" /></x-ui.table.cell>
                        <x-ui.table.cell>
                            <span tabindex="0" data-tooltip="{{ formatDateInServerTimezone($execution['started_at'], $server) }}">{{ $execution['started_at']->diffForHumans() }}</span>
                        </x-ui.table.cell>
                        <x-ui.table.cell>{{ $execution['size'] ? formatBytes($execution['size']) : '-' }}</x-ui.table.cell>
                        <x-ui.table.actions>
                            @if ($execution['download_url'] && $s3Downloads)
                                <x-ui.button variant="ghost" square label="Download backup" class="shrink-0"
                                    wire:click.stop="downloadExecution('{{ $execution['uuid'] }}')">
                                    <x-reicon name="upload" class="size-3.5 rotate-180" />
                                </x-ui.button>
                            @elseif ($execution['download_url'])
                                <x-ui.button variant="ghost" square label="Download backup" class="shrink-0"
                                    href="{{ $execution['download_url'] }}" target="_blank" @click.stop>
                                    <x-reicon name="upload" class="size-3.5 rotate-180" />
                                </x-ui.button>
                            @endif
                        </x-ui.table.actions>
                    </x-ui.table.row>
                @endforeach
            <x-slot:footer>
@if ($executions->hasPages())
<x-table-pagination :from="$executions->firstItem()" :to="$executions->lastItem()"
                    :total="$executions->total()" :current-page="$executions->currentPage()" :last-page="$executions->lastPage()"
                    wire-target="previousPage,nextPage,setPage,perPage"
                    previous-action="previousPage('executionsPage')" next-action="nextPage('executionsPage')" />
@endif
</x-slot:footer>
</x-ui.table>
        @endif
    </x-application.settings-section>
</div>
