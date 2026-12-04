<div x-data="{ search: '' }" class="application-settings-form">
    <x-application.settings-section title="Backup schedules"
        description="Schedules currently writing backup data to this storage.">
        @if ($groupedBackups->count() > 0 || $volumeBackups->count() > 0)
            <x-slot:actions>
                <x-table.search pill placeholder="Search backup schedules" x-model.debounce.150ms="search" />
            </x-slot:actions>
        @endif
        @if ($groupedBackups->count() === 0 && $volumeBackups->count() === 0)
            <x-empty title="No backup schedules use this storage"
                description="Select this storage from a database or volume backup schedule to see it here."
                icon-name="storages" size="sm" />
        @else
            <x-ui.table columns="minmax(12rem,1fr) 9rem 7rem minmax(12rem,1.2fr) 4.5rem" min-width="780px" label="Backup schedules">
                <x-slot:head>
                    <x-ui.table.th>Backup target</x-ui.table.th>
                    <x-ui.table.th>Frequency</x-ui.table.th>
                    <x-ui.table.th>Status</x-ui.table.th>
                    <x-ui.table.th>Storage</x-ui.table.th>
                    <x-ui.table.th align="right">Actions</x-ui.table.th>
                </x-slot:head>
                @foreach ($groupedBackups as $backups)
                    @php
                        $firstBackup = $backups->first();
                        $database = $firstBackup->database;
                        $databaseName = $database?->name ?? 'Deleted database';
                        $resourceLink = null;
                        $backupParams = null;
                        if ($database && $database instanceof \App\Models\ServiceDatabase) {
                            $service = $database->service;
                            if ($service) {
                                $environment = $service->environment;
                                $project = $environment?->project;
                                if ($project && $environment) {
                                    $resourceLink = route('project.service.configuration', [
                                        'project_uuid' => $project->uuid,
                                        'environment_uuid' => $environment->uuid,
                                        'service_uuid' => $service->uuid,
                                    ]);
                                }
                            }
                        } elseif ($database instanceof \App\Models\StandalonePostgresql && $database->id === 0) {
                            $resourceLink = route('settings.backup');
                        } elseif ($database) {
                            $environment = $database->environment;
                            $project = $environment?->project;
                            if ($project && $environment) {
                                $resourceLink = route('project.database.backup.index', [
                                    'project_uuid' => $project->uuid,
                                    'environment_uuid' => $environment->uuid,
                                    'database_uuid' => $database->uuid,
                                ]);
                                $backupParams = [
                                    'project_uuid' => $project->uuid,
                                    'environment_uuid' => $environment->uuid,
                                    'database_uuid' => $database->uuid,
                                ];
                            }
                        }
                    @endphp
                    @foreach ($backups as $backup)
                        @php
                            $backupLink = $backupParams
                                ? route('project.database.backup.execution', [
                                    ...$backupParams,
                                    'backup_uuid' => $backup->uuid,
                                ])
                                : null;
                            $storageOptions = $allStorages->map(fn ($s3) => [
                                'value' => $s3->id,
                                'label' => $s3->name.($s3->is_usable ? '' : ' (unusable)'),
                                'disabled' => ! $s3->is_usable,
                            ])->values()->all();
                        @endphp
                        <x-ui.table.row
                            x-show="search === '' || '{{ strtolower(addslashes($databaseName)) }}'.includes(search.toLowerCase()) || '{{ strtolower(addslashes($backup->frequency)) }}'.includes(search.toLowerCase())">
                            <x-ui.table.cell label="Backup target" class="min-w-0">
                                @if ($resourceLink)
                                    <a class="truncate font-medium text-black hover:underline dark:text-fg"
                                        {{ wireNavigate() }} href="{{ $resourceLink }}">{{ $databaseName }}</a>
                                @else
                                    <span class="truncate font-medium text-black dark:text-fg">{{ $databaseName }}</span>
                                @endif
                            </x-ui.table.cell>
                            <x-ui.table.cell label="Frequency">
                                @if ($backupLink)
                                    <a class="text-neutral-500 hover:underline dark:text-fg-dim" {{ wireNavigate() }}
                                        href="{{ $backupLink }}">{{ $backup->frequency }}</a>
                                @else
                                    <span class="text-neutral-500 dark:text-fg-dim">{{ $backup->frequency }}</span>
                                @endif
                            </x-ui.table.cell>
                            <x-ui.table.cell label="Status" class="flex items-center">
                                <x-status-badge :status="$backup->enabled ? 'Enabled' : 'Disabled'"
                                    :type="$backup->enabled ? 'success' : 'warning'" />
                            </x-ui.table.cell>
                            <x-ui.table.cell label="Storage" class="flex items-end gap-2">
                                <x-forms.listbox id="selectedStorages.{{ $backup->id }}" :options="$storageOptions"
                                    portal />
                                <x-ui.button class="shrink-0"
                                    wire:click="moveBackup({{ $backup->id }})">Move</x-ui.button>
                            </x-ui.table.cell>
                            <x-ui.table.actions wire:key="disableS3-{{ $backup->id }}">
                                <x-modal-confirmation title="Remove this storage from the backup schedule?"
                                    submitAction="disableS3({{ $backup->id }})" :confirmWithText="false"
                                    :confirmWithPassword="false" step2ButtonText="Remove storage"
                                    :actions="['Backups from this schedule will no longer be uploaded to this storage. S3 backup turns off when no other storage remains.']">
                                    <x-slot:trigger>
                                        <x-ui.button variant="ghost" square danger class="shrink-0"
                                            label="Remove this storage from the backup schedule">
                                            <x-ui.icon name="trash" :size="14" />
                                        </x-ui.button>
                                    </x-slot:trigger>
                                </x-modal-confirmation>
                            </x-ui.table.actions>
                        </x-ui.table.row>
                    @endforeach
                @endforeach
                @foreach ($volumeBackups as $backup)
                    @php
                        $targetName = $backup->targetName();
                        $targetType = $backup->targetType();
                        $resource = $backup->targetResource();
                        $resourceName = $resource?->human_name ?? $resource?->name;
                        $storageOptions = $allStorages->map(fn ($s3) => [
                            'value' => $s3->id,
                            'label' => $s3->name.($s3->is_usable ? '' : ' (unusable)'),
                            'disabled' => ! $s3->is_usable,
                        ])->values()->all();
                    @endphp
                    <x-ui.table.row
                        x-show="search === '' || '{{ strtolower(addslashes($targetName)) }}'.includes(search.toLowerCase()) || '{{ strtolower(addslashes($targetType)) }}'.includes(search.toLowerCase()) || '{{ strtolower(addslashes($resourceName ?? '')) }}'.includes(search.toLowerCase()) || '{{ strtolower(addslashes($backup->frequency)) }}'.includes(search.toLowerCase())">
                        <x-ui.table.cell label="Backup target" class="min-w-0">
                            <div class="truncate font-medium text-black dark:text-fg">{{ $targetName }}</div>
                            <div class="truncate text-neutral-500 dark:text-fg-dim">
                                {{ $targetType }}@if ($resourceName) · {{ $resourceName }} @endif
                            </div>
                        </x-ui.table.cell>
                        <x-ui.table.cell label="Frequency" class="text-neutral-500 dark:text-fg-dim">{{ $backup->frequency }}</x-ui.table.cell>
                        <x-ui.table.cell label="Status" class="flex items-center">
                            <x-status-badge :status="$backup->enabled ? 'Enabled' : 'Disabled'"
                                :type="$backup->enabled ? 'success' : 'warning'" />
                        </x-ui.table.cell>
                        <x-ui.table.cell label="Storage" class="flex items-end gap-2">
                            <x-forms.listbox id="selectedVolumeStorages.{{ $backup->id }}" :options="$storageOptions"
                                portal />
                            <x-ui.button class="shrink-0"
                                wire:click="moveVolumeBackup({{ $backup->id }})">Move</x-ui.button>
                        </x-ui.table.cell>
                        <x-ui.table.actions wire:key="disableVolumeS3-{{ $backup->id }}">
                            <x-modal-confirmation title="Remove this storage from the backup schedule?"
                                submitAction="disableVolumeS3({{ $backup->id }})" :confirmWithText="false"
                                :confirmWithPassword="false" step2ButtonText="Remove storage"
                                :actions="['Backups from this schedule will no longer be uploaded to this storage. S3 backup turns off when no other storage remains.']">
                                <x-slot:trigger>
                                    <x-ui.button variant="ghost" square danger class="shrink-0"
                                        label="Remove this storage from the backup schedule">
                                        <x-ui.icon name="trash" :size="14" />
                                    </x-ui.button>
                                </x-slot:trigger>
                            </x-modal-confirmation>
                        </x-ui.table.actions>
                    </x-ui.table.row>
                @endforeach
            </x-ui.table>
        @endif
    </x-application.settings-section>
</div>
