@if ($backup)
    @php
        $executionCount = method_exists($executions, 'total') ? $executions->total() : $executions->count();
        $currentPage = method_exists($executions, 'currentPage') ? $executions->currentPage() : 1;
        $lastPage = method_exists($executions, 'lastPage') ? $executions->lastPage() : 1;
        $server = $backup->server();
    @endphp

    <div wire:poll.5000ms="$refresh">
        <x-application.settings-section title="Executions"
            description="Review generated archives, availability, and cleanup status.">
            <x-slot:actions>
                <x-forms.button wire:click="cleanupFailed">Cleanup failed</x-forms.button>
                <x-modal-confirmation title="Cleanup Deleted Backup Entries?" isErrorButton
                    submitAction="cleanupDeleted()"
                    :actions="['This permanently deletes backup execution entries whose local and S3 files have already been deleted.', 'This only removes database entries, not backup files.']"
                    confirmationText="cleanup deleted backups"
                    confirmationLabel="Please confirm by typing 'cleanup deleted backups' below"
                    shortConfirmationLabel="Confirmation">
                    <x-slot:trigger>
                        <x-forms.button isError>Cleanup deleted</x-forms.button>
                    </x-slot:trigger>
                </x-modal-confirmation>
            </x-slot:actions>

            @if ($executionCount > 0)
                <x-ui.table :collapse="false" label="Volume backup executions">
                    <x-slot:head class="volume-backup-executions-grid">
                        <x-ui.table.th>Status</x-ui.table.th>
                        <x-ui.table.th>Archive</x-ui.table.th>
                        <x-ui.table.th>Time</x-ui.table.th>
                        <x-ui.table.th>Size</x-ui.table.th>
                        <x-ui.table.th>Availability</x-ui.table.th>
                        <x-ui.table.th align="right">Actions</x-ui.table.th>
                    </x-slot:head>

                    @foreach ($executions as $execution)
                        @php
                            $finishedAt = $execution->finished_at ?? $execution->updated_at;
                            $statusLabel = match (true) {
                                $execution->status === 'running' => 'In progress',
                                $execution->status === 'success' && $execution->s3_uploaded === false => 'S3 warning',
                                default => str($execution->status)->headline()->toString(),
                            };
                            $statusType = match ($execution->status) {
                                'running' => 'warning',
                                'success' => $execution->s3_uploaded === false ? 'warning' : 'success',
                                'failed' => 'error',
                                default => 'neutral',
                            };
                            $s3Replicas = $execution->s3Replicas;
                            $hasLiveS3Copies = $s3Replicas->isNotEmpty()
                                ? $s3Replicas->contains(fn ($replica) => $replica->s3_uploaded === true && ! $replica->s3_storage_deleted)
                                : $execution->s3_uploaded === true && ! $execution->s3_storage_deleted;
                            $executionCheckboxes = [];
                            $deleteActions = [];
                            if (! $execution->local_storage_deleted) {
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
                            $recoveryPending = $execution->status !== 'running' && $execution->hasPendingRecovery();
                            $recoveryErrorLabel = match ($execution->recovery_error) {
                                's3_auth' => 'S3 credentials',
                                's3_bucket' => 'S3 bucket missing',
                                'server_unreachable' => 'server unreachable',
                                'remote_command' => 'remote command failed',
                                default => 'unknown error',
                            };
                        @endphp

                        <x-ui.table.row wire:key="volume-backup-execution-{{ $execution->id }}"
                            class="volume-backup-executions-grid min-h-16 items-center gap-x-3 text-[12px]">
                            <x-ui.table.cell>
                                <x-status-badge :status="$statusLabel" :type="$statusType" :pulse="$execution->status === 'running'" />
                            </x-ui.table.cell>

                            <x-ui.table.cell class="min-w-0">
                                <x-forms.copy-input :text="$execution->filename ?? 'No archive name'" />
                            </x-ui.table.cell>

                            <span role="cell" class="ui-table-cell text-[11px] text-neutral-500 dark:text-fg-faint"
                                title="Started: {{ formatDateInServerTimezone($execution->created_at, $server) }}@if ($execution->status !== 'running')&#10;Ended: {{ formatDateInServerTimezone($finishedAt, $server) }}@endif">
                                @if ($execution->status === 'running')
                                    Running for {{ calculateDuration($execution->created_at, now()) }}
                                @else
                                    <span class="block text-black dark:text-fg">{{ formatDateInServerTimezone($finishedAt, $server) }}</span>
                                    {{ $finishedAt->diffForHumans() }} · {{ calculateDuration($execution->created_at, $finishedAt) }}
                                @endif
                            </span>

                            <x-ui.table.cell class="tabular-nums text-neutral-500 dark:text-fg-dim">
                                {{ $execution->size > 0 ? formatBytes($execution->size) : '-' }}
                            </x-ui.table.cell>

                            <x-ui.table.cell class="flex flex-wrap gap-1">
                                <x-status-badge :status="$execution->local_storage_deleted ? 'Local deleted' : 'Local'"
                                    :type="$execution->local_storage_deleted ? 'neutral' : 'success'" />
                                @foreach ($s3Replicas as $replica)
                                    <x-status-badge wire:key="volume-backup-replica-{{ $replica->id }}"
                                        :label="$replica->s3?->name ?? 'Removed S3 storage'"
                                        :status="$replica->s3_storage_deleted
                                            ? 'deleted'
                                            : match ($replica->s3_uploaded) {
                                                true => null,
                                                false => 'failed',
                                                default => $execution->status === 'running' ? 'pending' : 'not uploaded',
                                            }"
                                        :type="$replica->s3_storage_deleted || $replica->s3_uploaded === null
                                            ? 'neutral'
                                            : ($replica->s3_uploaded ? 'success' : 'error')"
                                        :title="$replica->message" />
                                @endforeach
                                @if ($s3Replicas->isEmpty() && $execution->s3_uploaded !== null)
                                    <x-status-badge
                                        :status="$execution->s3_storage_deleted
                                            ? 'S3 deleted'
                                            : ($execution->s3_uploaded ? 'S3' : 'S3 failed')"
                                        :type="$execution->s3_storage_deleted
                                            ? 'neutral'
                                            : ($execution->s3_uploaded ? 'success' : 'error')" />
                                @endif
                                @if ($recoveryPending)
                                    @if ($execution->recovery_needs_attention)
                                        <x-status-badge :status="'Needs attention ('.$recoveryErrorLabel.')'" type="error" />
                                    @else
                                        <x-status-badge status="Recovery pending" type="warning"
                                            :title="$execution->recovery_error ? 'Last attempt: '.$recoveryErrorLabel : null" />
                                    @endif
                                @endif
                            </x-ui.table.cell>

                            <x-ui.table.cell align="right" class="flex items-center justify-end gap-1">
                                @if ($execution->status === 'success' && $execution->isDownloadable())
                                    <x-ui.button variant="ghost" size="sm" square class="shrink-0"
                                        x-on:click="download_volume_backup_file('{{ $execution->id }}')"
                                        label="Download backup">
                                        <x-reicon name="upload" class="size-3.5 rotate-180" />
                                    </x-ui.button>
                                @endif
                                @if ($recoveryPending && $execution->status !== 'running')
                                    <x-table.row-actions label="Backup actions">
                                        <x-table.row-action wire:click="retryRecovery({{ $execution->id }})"
                                            wire:loading.attr="disabled"
                                            wire:target="retryRecovery({{ $execution->id }})">Retry recovery</x-table.row-action>
                                        <x-slot:danger>
                                            <x-modal-confirmation title="Confirm Backup Deletion?" buttonFullWidth
                                                submitAction="deleteBackup({{ $execution->id }})"
                                                :checkboxes="$executionCheckboxes" :actions="$deleteActions"
                                                confirmationText="{{ $execution->filename }}"
                                                confirmationLabel="Please confirm the execution of the actions by entering the Backup Filename below"
                                                shortConfirmationLabel="Backup Filename">
                                                <x-slot:trigger>
                                                    <x-table.row-action>Delete</x-table.row-action>
                                                </x-slot:trigger>
                                            </x-modal-confirmation>
                                        </x-slot:danger>
                                    </x-table.row-actions>
                                @elseif ($recoveryPending)
                                    <x-ui.button variant="ghost" size="sm" square class="shrink-0"
                                        wire:click="retryRecovery({{ $execution->id }})"
                                        wire:loading.attr="disabled" wire:target="retryRecovery({{ $execution->id }})"
                                        label="Retry recovery">
                                        <x-reicon name="refresh" class="size-3.5" />
                                    </x-ui.button>
                                @elseif ($execution->status !== 'running')
                                    <x-modal-confirmation title="Confirm Backup Deletion?" isErrorButton
                                        submitAction="deleteBackup({{ $execution->id }})"
                                        :checkboxes="$executionCheckboxes" :actions="$deleteActions"
                                        confirmationText="{{ $execution->filename }}"
                                        confirmationLabel="Please confirm the execution of the actions by entering the Backup Filename below"
                                        shortConfirmationLabel="Backup Filename">
                                        <x-slot:trigger>
                                            <x-ui.button variant="ghost" size="sm" square danger
                                                class="shrink-0 text-red-500 dark:text-red-400"
                                                label="Delete backup">
                                                <x-reicon name="trash" class="size-3.5" />
                                            </x-ui.button>
                                        </x-slot:trigger>
                                    </x-modal-confirmation>
                                @endif
                            </x-ui.table.cell>

                            @if ($execution->message)
                                <pre
                                    class="volume-backup-execution-message col-span-6 min-w-0 max-w-full max-h-20 overflow-y-auto overflow-x-hidden bg-transparent py-2 text-[11px] break-words whitespace-pre-wrap text-neutral-600 dark:text-fg-dim">{{ $execution->message }}</pre>
                            @endif
                        </x-ui.table.row>
                    @endforeach
                <x-slot:footer>
<x-table-pagination :from="$executions->firstItem() ?? 0" :to="$executions->lastItem() ?? 0"
                    :total="$executionCount" :current-page="$currentPage" :last-page="$lastPage"
                    wire-target="previousPage,nextPage" previous-action="previousPage" next-action="nextPage">
                    <x-slot:pageSize>
                        <x-page-size-select model="perPage" livewire
                            storage-key="coolify.page-size.volume-backup-executions" />
                    </x-slot:pageSize>
                </x-table-pagination>
</x-slot:footer>
</x-ui.table>
                
            @else
                <x-empty size="sm" title="No executions"
                    description="Run the backup schedule to create its first execution."
                    icon-name="storages" />
            @endif
        </x-application.settings-section>
    </div>
@endif
