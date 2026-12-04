<div wire:init="refreshBackupExecutions" x-on:open-backup-download.window="window.location.href = $event.detail.url">
    @if (count($pendingDownloads) > 0)
        <div wire:poll.3s="checkDownloads" class="hidden"></div>
    @endif
    @isset($backup)
        <x-ui.section title="Executions" class="overflow-hidden">
            <x-slot:actions>
                    <x-forms.button wire:click="cleanupFailed">Clean failed backups</x-forms.button>
                    <x-modal-confirmation title="Cleanup Deleted Backup Entries?" isErrorButton
                        submitAction="cleanupDeleted()" :actions="[
                            'Permanently delete execution records already removed from local storage.',
                            'Actual backup files are not changed.',
                        ]"
                        confirmationText="cleanup deleted backups"
                        confirmationLabel="Type cleanup deleted backups to confirm."
                        shortConfirmationLabel="Confirmation">
                        <x-slot:trigger>
                            <x-forms.button isError>Clean deleted entries</x-forms.button>
                        </x-slot:trigger>
                    </x-modal-confirmation>
            </x-slot:actions>

            <div @if (! $skip) wire:poll.5000ms="refreshBackupExecutions" @endif>
                @if ($executions_count === 0)
                    <div>
                        <x-empty size="sm" title="No backup executions"
                            description="Execution history appears here after the schedule runs."
                            icon-name="browser-terminal" />
                    </div>
                @else
                    <x-ui.table :collapse="false" label="Backup executions"
                        table-class="backup-executions-table-scroll">
                        <x-slot:head class="backup-executions-table-grid h-auto rounded-none px-4 py-2.5 text-[11px]">
                            <x-ui.table.th>Status</x-ui.table.th>
                            <x-ui.table.th>Database</x-ui.table.th>
                            <x-ui.table.th>Archive</x-ui.table.th>
                            <x-ui.table.th>Time</x-ui.table.th>
                            <x-ui.table.th>Size</x-ui.table.th>
                            <x-ui.table.th>Availability</x-ui.table.th>
                            <x-ui.table.th align="right">Actions</x-ui.table.th>
                        </x-slot:head>
                        @php
                            $server = $this->server();
                        @endphp
                        @foreach ($executions as $execution)
                            @php
                                $executionStatus = data_get($execution, 'status');
                                [$executionStatusLabel, $executionStatusType] = match ($executionStatus) {
                                    'success' => data_get($execution, 's3_uploaded') === false
                                        ? ['S3 warning', 'warning']
                                        : ['Success', 'success'],
                                    'running' => ['In progress', 'warning'],
                                    'failed' => ['Failed', 'error'],
                                    default => [str($executionStatus)->headline(), 'neutral'],
                                };
                                $finishedAt = \Carbon\Carbon::parse(data_get($execution, 'finished_at') ?? data_get($execution, 'updated_at'));
                                $s3Replicas = $execution->s3Replicas;
                                $hasLiveS3Copies = $s3Replicas->isNotEmpty()
                                    ? $s3Replicas->contains(fn ($replica) => $replica->s3_uploaded === true && ! $replica->s3_storage_deleted)
                                    : data_get($execution, 's3_uploaded') === true && ! data_get($execution, 's3_storage_deleted', false);
                                $executionCheckboxes = [];
                                $deleteActions = [];

                                if (! data_get($execution, 'local_storage_deleted', false)) {
                                    $deleteActions[] = 'This backup will be permanently deleted from local storage.';
                                }

                                if ($hasLiveS3Copies) {
                                    $executionCheckboxes[] = [
                                        'id' => 'delete_backup_s3',
                                        'label' => 'Delete the selected backup permanently from every S3 storage',
                                    ];
                                }

                                if (empty($deleteActions)) {
                                    $deleteActions[] = 'This backup execution record will be deleted.';
                                }
                            @endphp
                            <x-ui.table.row wire:key="{{ data_get($execution, 'id') }}"
                                class="backup-executions-table-grid min-h-14 px-4 py-2.5">
                                    <x-ui.table.cell class="flex items-center gap-2">
                                        <x-status-badge :status="$executionStatusLabel"
                                            :type="$executionStatusType" :pulse="$executionStatus === 'running'" />
                                    </x-ui.table.cell>
                                    <x-ui.table.cell class="truncate text-[12px] font-medium text-black dark:text-fg">
                                        {{ data_get($execution, 'database_name') ?: ($backup->dump_all ? 'All databases' : '-') }}
                                    </x-ui.table.cell>
                                    <x-ui.table.cell class="flex min-w-0 items-center gap-1">
                                        @if (filled(data_get($execution, 'filename')))
                                            <span class="truncate font-mono text-[12px] text-black dark:text-fg"
                                                title="{{ data_get($execution, 'filename') }}">{{ basename(data_get($execution, 'filename')) }}</span>
                                            <x-copy-button :value="data_get($execution, 'filename')" label="Copy archive path" />
                                        @else
                                            <span class="text-neutral-500 dark:text-fg-faint">-</span>
                                        @endif
                                    </x-ui.table.cell>
                                    <x-ui.table.cell class="text-[11px] text-neutral-500 dark:text-fg-faint"
                                        :title="'Started: '.formatDateInServerTimezone(data_get($execution, 'created_at'), $server).($executionStatus !== 'running' ? chr(10).'Ended: '.formatDateInServerTimezone(data_get($execution, 'finished_at'), $server) : '')">
                                        @if ($executionStatus === 'running')
                                            Running for {{ calculateDuration(data_get($execution, 'created_at'), now()) }}
                                        @else
                                            <div class="text-black dark:text-fg">
                                                {{ formatDateInServerTimezone($finishedAt, $server) }}
                                            </div>
                                            <div>{{ $finishedAt->diffForHumans() }} · {{ calculateDuration(data_get($execution, 'created_at'), $finishedAt) }}</div>
                                        @endif
                                    </x-ui.table.cell>
                                    <x-ui.table.cell class="tabular-nums text-neutral-500 dark:text-fg-dim">
                                        {{ data_get($execution, 'size') ? formatBytes(data_get($execution, 'size')) : '-' }}
                                    </x-ui.table.cell>
                                    <x-ui.table.cell class="flex flex-wrap items-center gap-1.5">
                                        <x-status-badge
                                            :status="data_get($execution, 'local_storage_deleted', false) ? 'Local deleted' : 'Local'"
                                            :type="data_get($execution, 'local_storage_deleted', false) ? 'neutral' : 'success'" />
                                        @foreach ($s3Replicas as $replica)
                                            <x-status-badge wire:key="database-backup-replica-{{ $replica->id }}"
                                                :label="$replica->s3?->name ?? 'Removed S3 storage'"
                                                :status="$replica->s3_storage_deleted
                                                    ? 'deleted'
                                                    : match ($replica->s3_uploaded) {
                                                        true => null,
                                                        false => 'failed',
                                                        default => $executionStatus === 'running' ? 'pending' : 'not uploaded',
                                                    }"
                                                :type="$replica->s3_storage_deleted || $replica->s3_uploaded === null
                                                    ? 'neutral'
                                                    : ($replica->s3_uploaded ? 'success' : 'error')"
                                                :title="$replica->message" />
                                        @endforeach
                                        @if ($s3Replicas->isEmpty() && data_get($execution, 's3_uploaded') !== null)
                                            <x-status-badge
                                                :status="data_get($execution, 's3_storage_deleted', false)
                                                    ? 'S3 deleted'
                                                    : (data_get($execution, 's3_uploaded') ? 'S3' : 'S3 failed')"
                                                :type="data_get($execution, 's3_storage_deleted', false)
                                                    ? 'neutral'
                                                    : (data_get($execution, 's3_uploaded') ? 'success' : 'error')" />
                                        @endif
                                    </x-ui.table.cell>
                                    <x-ui.table.actions>
                                        @if ($executionStatus === 'success')
                                            <x-ui.button variant="ghost" square class="shrink-0" label="Download backup"
                                                x-on:click="download_file('{{ data_get($execution, 'id') }}')">
                                                <x-reicon name="upload" class="size-3.5 rotate-180" />
                                            </x-ui.button>
                                        @endif
                                        <x-modal-confirmation title="Confirm Backup Deletion?" isErrorButton
                                            submitAction="deleteBackup({{ data_get($execution, 'id') }})"
                                            :checkboxes="$executionCheckboxes" :actions="$deleteActions"
                                            confirmationText="{{ data_get($execution, 'filename') }}"
                                        confirmationLabel="Enter the backup filename to confirm."
                                        shortConfirmationLabel="Backup Filename">
                                            <x-slot:trigger>
                                                <x-ui.button variant="ghost" square danger label="Delete backup"
                                                    class="shrink-0 text-red-500 dark:text-red-400">
                                                    <x-reicon name="trash" class="size-3.5" />
                                                </x-ui.button>
                                            </x-slot:trigger>
                                        </x-modal-confirmation>
                                    </x-ui.table.actions>
                                @if (data_get($execution, 'message'))
                                    <x-ui.table.cell class="col-span-full">
                                        <pre @class([
                                            'max-h-48 overflow-auto whitespace-pre-wrap break-words font-mono text-[11px] leading-5',
                                            'text-red-600 dark:text-red-400' => $executionStatus === 'failed',
                                            'text-neutral-500 dark:text-fg-faint' => $executionStatus !== 'failed',
                                        ])>{{ data_get($execution, 'message') }}</pre>
                                    </x-ui.table.cell>
                                @endif
                            </x-ui.table.row>
                        @endforeach
                    </x-ui.table>

                    <div
                        class="flex min-h-11 items-center justify-between text-[11px] text-neutral-500 dark:text-fg-faint mt-3">
                        <span>
                            {{ $skip + 1 }}-{{ min($skip + $defaultTake, $executions_count) }} of
                            {{ $executions_count }}
                        </span>
                        <div class="flex items-center gap-1">
                            <x-ui.button variant="ghost" square label="Previous page" :disabled="! $showPrev"
                                wire:click="previousPage('{{ $defaultTake }}')">
                                <x-reicon name="arrow-right" class="size-3.5 rotate-180" />
                            </x-ui.button>
                            <x-ui.button variant="ghost" square label="Next page" :disabled="! $showNext"
                                wire:click="nextPage('{{ $defaultTake }}')">
                                <x-reicon name="arrow-right" class="size-3.5" />
                            </x-ui.button>
                        </div>
                    </div>
                @endif
            </div>
        </x-ui.section>
    @endisset
</div>

@script
    <script>
        window.download_file = function(executionId) {
            @if ($s3Downloads)
                $wire.download_file(executionId);
            @else
                window.open('/download/backup/' + executionId, '_blank');
            @endif
        }
    </script>
@endscript
