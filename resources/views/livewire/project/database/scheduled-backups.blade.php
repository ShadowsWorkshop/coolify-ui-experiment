<div class="flex min-w-0 flex-col gap-3" x-data="{
    search: '',
    backups: @js($database->scheduledBackups->map(fn ($backup) => [
        'name' => strtolower($database->name),
        'frequency' => strtolower($backup->frequency),
        's3_storage' => strtolower(($backup->s3Storages->isNotEmpty() ? $backup->s3Storages : collect([$backup->s3])->filter())->pluck('name')->join(', ')),
    ])->values()),
    hasMatches() {
        const query = this.search.toLowerCase();

        return this.backups.some((backup) =>
            backup.name.includes(query)
            || backup.frequency.includes(query)
            || backup.s3_storage.includes(query)
        );
    },
    matchCount() {
        const query = this.search.toLowerCase();

        return this.backups.filter((backup) =>
            backup.name.includes(query)
            || backup.frequency.includes(query)
            || backup.s3_storage.includes(query)
        ).length;
    },
}">
    @if ($database->is_migrated && blank($database->custom_type))
        <form wire:submit="setCustomType" class="grid gap-4 p-5 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-end">
            <div>
                <x-forms.listbox id="custom_type" label="Database type" :options="[
                    ['value' => 'mysql', 'label' => 'MySQL'],
                    ['value' => 'mariadb', 'label' => 'MariaDB'],
                    ['value' => 'postgresql', 'label' => 'PostgreSQL'],
                    ['value' => 'mongodb', 'label' => 'MongoDB'],
                ]" />
                <p class="mt-2 text-xs text-neutral-500 dark:text-fg-dim">
                    Select the database engine before enabling automated backups.
                </p>
            </div>
            <x-forms.button type="submit">Set database type</x-forms.button>
        </form>
    @else
        @if ($database->scheduledBackups->isNotEmpty())
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div class="max-w-sm">
                    <x-ui.input type="search" icon="search" control-class="input h-(--ui-h-md)! w-full text-[13px]!"
                        x-model="search" aria-label="Search backups" placeholder="Search backups" />
                </div>
            </div>
        @endif

        @if ($database->scheduledBackups->isEmpty())
            <x-empty size="sm" title="No scheduled backups"
                description="Create a schedule to start protecting this database."
                icon-name="storages" />
        @else
            <x-ui.table :collapse="false" label="Scheduled backups" class="overflow-hidden" x-cloak
                x-show="search === '' || hasMatches()">
                <x-slot:head class="scheduled-backups-table-grid">
                    <x-ui.table.th>Schedule</x-ui.table.th>
                    <x-ui.table.th>Latest run</x-ui.table.th>
                    <x-ui.table.th>S3 storage</x-ui.table.th>
                    <x-ui.table.th>Executions</x-ui.table.th>
                    <x-ui.table.th align="right">Actions</x-ui.table.th>
                </x-slot:head>
                @foreach ($database->scheduledBackups as $backup)
                    @php
                        $latestStatus = data_get($backup->latest_log, 'status');
                        $s3StorageNames = ($backup->s3Storages->isNotEmpty() ? $backup->s3Storages : collect([$backup->s3])->filter())->pluck('name')->join(', ');
                        [$statusLabel, $statusType] = match ($latestStatus) {
                            'success' => ['Success', 'success'],
                            'running' => ['In progress', 'warning'],
                            'failed' => ['Failed', 'error'],
                            default => ['Never run', 'neutral'],
                        };
                        $backupRoute = $type === 'database'
                            ? route('project.database.backup.execution', [...$parameters, 'backup_uuid' => $backup->uuid])
                            : route('project.service.database.backup.show', [...$parameters, 'backup_uuid' => $backup->uuid]);
                        $backupExecutionsRoute = $type === 'database'
                            ? route('project.database.backup.executions', [...$parameters, 'backup_uuid' => $backup->uuid])
                            : route('project.service.database.backup.executions', [...$parameters, 'backup_uuid' => $backup->uuid]);
                    @endphp
                    <x-ui.table.row wire:key="scheduled-backup-{{ $backup->id }}" x-show="search === ''
                        || @js(strtolower($database->name)).includes(search.toLowerCase())
                        || @js(strtolower($backup->frequency)).includes(search.toLowerCase())
                        || @js(strtolower($s3StorageNames)).includes(search.toLowerCase())"
                        class="scheduled-backups-table-grid">
                        <x-ui.table.cell class="flex min-w-0 items-center gap-2">
                            <a {{ wireNavigate() }} href="{{ $backupRoute }}"
                                class="block truncate text-[12px] font-semibold text-black hover:underline dark:text-fg">
                                {{ $backup->frequency }}
                            </a>
                            @unless ($backup->enabled)
                                <x-status-badge status="Disabled" />
                            @endunless
                        </x-ui.table.cell>
                        <x-ui.table.cell class="flex items-center gap-2">
                            <x-status-badge :status="$statusLabel" :type="$statusType" />
                            @if ($latestStatus === 'running')
                                <x-loading />
                            @endif
                        </x-ui.table.cell>
                        <x-ui.table.cell class="truncate text-[11px] text-neutral-600 dark:text-fg-dim" title="{{ $backup->save_s3 ? $s3StorageNames : '' }}">
                            {{ $backup->save_s3 ? ($s3StorageNames ?: 'Unavailable') : 'Local only' }}
                        </x-ui.table.cell>
                        <x-ui.table.cell class="text-[11px] text-neutral-600 dark:text-fg-dim">
                            <a {{ wireNavigate() }} href="{{ $backupExecutionsRoute }}"
                                class="font-medium hover:underline hover:text-black dark:hover:text-fg">
                                {{ $backup->executions_count ?? $backup->executions()->count() }}
                            </a>
                        </x-ui.table.cell>
                        <x-ui.table.actions>
                            <x-ui.button variant="ghost" square label="Manage backup schedule" :href="$backupRoute" navigate>
                                <x-reicon name="settings" class="size-3.5" />
                            </x-ui.button>
                        </x-ui.table.actions>
                    </x-ui.table.row>
                @endforeach
                <x-slot:footer>
                    <div class="flex min-h-7 items-center text-[11px] text-neutral-500 dark:text-fg-faint">
                        <span
                            x-text="`${search === '' ? backups.length : matchCount()} ${(search === '' ? backups.length : matchCount()) === 1 ? 'schedule' : 'schedules'}`"></span>
                    </div>
                </x-slot:footer>
            </x-ui.table>
        @endif

        <div x-cloak x-show="search !== '' && backups.length > 0 && !hasMatches()"
            class="border-t border-neutral-200 dark:border-white/[0.06]">
            <x-empty size="sm" title="No matching backup schedules"
                description="Try another database name, frequency, or storage name." />
        </div>
    @endif
</div>
