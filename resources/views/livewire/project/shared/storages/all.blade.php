@php
    $hasSourcePaths = $resource->persistentStorages->contains(fn ($storage) => filled($storage->host_path));
    $storageColumns = implode(' ', array_filter([
        'minmax(11rem,1fr)', $hasSourcePaths ? 'minmax(11rem,1fr)' : null, 'minmax(11rem,1fr)',
        $supportsPreviewSuffix ? '9rem' : null, '5rem', $showActionsColumn ? '5.5rem' : null,
    ]));
@endphp

<div class="flex w-full flex-col">
    @if (data_get($resource, 'build_pack') === 'dockercompose')
        <x-ui.notice tone="warning" class="mb-4">
            Docker Compose volume mounts are read-only here. Edit the compose file and reload it to change volumes.
        </x-ui.notice>
    @endif

    @if ($resource->persistentStorages->isNotEmpty())
        <x-ui.table label="Storages" min-width="44rem" :columns="$storageColumns">
<x-slot:head>
                <x-ui.table.th>Storage name</x-ui.table.th>
                @if ($hasSourcePaths)
                    <x-ui.table.th>Source path</x-ui.table.th>
                @endif
                <x-ui.table.th>Destination path</x-ui.table.th>
                @if ($supportsPreviewSuffix)
                    <x-ui.table.th><span class="flex items-center gap-1.5">
                        <span>PR suffix</span>
                        <x-helper helper="Adds -pr-N to the storage name or path so each preview uses isolated data. Disabling it shares production data with previews." />
                    </span></x-ui.table.th>
                @endif
                <x-ui.table.th align="center">Backup</x-ui.table.th>
                @if ($showActionsColumn)
                    <x-ui.table.th align="right">Actions</x-ui.table.th>
                @endif
            </x-slot:head>

            @foreach ($this->storages as $storage)
                @php
                    $id = $storage->id;
                    $form = $forms[$id] ?? null;
                    if (! $form) {
                        continue;
                    }
                    $backupMeta = $volumeBackupMeta[$id] ?? ['enabled' => false, 's3' => false, 'url' => null];
                    $hasEnabledBackup = $backupMeta['enabled'];
                    $hasS3Backup = $backupMeta['s3'];
                    $backupUrl = $backupMeta['url'];
                    $inputsReadonly = $form['isReadOnly'];
                @endphp

                @if ($inputsReadonly)
                    <x-ui.table.row wire:key="storage-row-{{ $id }}">
                            <x-ui.table.cell label="Storage name"  class="min-w-0">
                                <div class="flex min-w-0 items-center gap-2">
                                    <span
                                        class="min-w-0 truncate text-[13px] font-medium text-neutral-950 dark:text-fg"
                                        title="{{ $form['name'] }}">{{ $form['name'] }}</span>
                                </div>
                                @if ($form['replacedExternalVolume'])
                                    <span class="block text-xs text-amber-800 dark:text-amber-300/90">
                                        Replaces the external volume '{{ $form['replacedExternalVolume'] }}'. Copy the data into the external volume, then delete this entry to use it.
                                    </span>
                                @endif
                                @if ($form['ignoresDriverOptions'])
                                    <span class="block text-xs text-amber-800 dark:text-amber-300/90">
                                        Coolify does not apply the driver options of this volume because it was created before they were supported. To apply them: stop the resource, back up any data you need, delete this entry together with the Docker volume, then redeploy.
                                    </span>
                                @endif
                            </x-ui.table.cell>

                            @if ($hasSourcePaths)
                                <x-ui.table.cell label="Source path"  class="min-w-0">
                                    @if (filled($storage->host_path))
                                        <x-forms.input aria-label="Source Path" :value="$storage->host_path" readonly />
                                    @else
                                        <span class="data-table-cell-dash">-</span>
                                    @endif
                                </x-ui.table.cell>
                            @endif

                            <x-ui.table.cell label="Destination path"  class="min-w-0">
                                <span
                                    class="block min-w-0 truncate text-[13px] text-neutral-950 dark:text-fg"
                                    title="{{ $form['mountPath'] }}">{{ $form['mountPath'] }}</span>
                            </x-ui.table.cell>

                            @if ($supportsPreviewSuffix)
                                <x-ui.table.cell label="PR suffix"  class="min-w-0">
                                    <span>{{ $form['isPreviewSuffixEnabled'] ? 'Add suffix' : 'Share volume' }}</span>
                                </x-ui.table.cell>
                            @endif

                            <x-ui.table.cell label="Backup" align="center"  class="flex items-center justify-center gap-1.5">
                                @if ($hasEnabledBackup)
                                    @if ($backupUrl)
                                        <a href="{{ $backupUrl }}" class="underline-offset-2 hover:underline"
                                            title="Volume backup is enabled"
                                            aria-label="{{ $hasS3Backup ? 'Backups are saved to S3' : 'Backups are stored locally only' }}">
                                            <x-ui.badge variant="tag" :tone="$hasS3Backup ? 'success' : 'neutral'">{{ $hasS3Backup ? 'S3' : 'Local' }}</x-ui.badge>
                                        </a>
                                    @else
                                        <x-ui.badge variant="tag" :tone="$hasS3Backup ? 'success' : 'neutral'"
                                            title="Volume backup is enabled"
                                            aria-label="{{ $hasS3Backup ? 'Backups are saved to S3' : 'Backups are stored locally only' }}">
                                            {{ $hasS3Backup ? 'S3' : 'Local' }}
                                        </x-ui.badge>
                                    @endif
                                @else
                                    <span class="data-table-cell-dash">-</span>
                                @endif
                            </x-ui.table.cell>

                            @if ($showBackupAction)
                                <x-ui.table.actions>
                                    @if ($canUpdate && ! $form['canDeleteStale'] && ! $form['canDeleteToApplyDriverOptions'])
                                        <x-modal-input title="Configure Volume Backup" :wireIgnore="false">
                                            <x-slot:content>
                                                <x-ui.button variant="ghost" size="sm" square class="shrink-0"
                                                    label="Configure backup for {{ $form['name'] }}">
                                                    <x-reicon name="database" class="size-3.5" />
                                                </x-ui.button>
                                            </x-slot:content>
                                            @if ($resource instanceof \App\Models\Application)
                                                <livewire:project.application.backup.create :application="$resource"
                                                    :selected-target-key="'volume:' . $id"
                                                    wire:key="configure-volume-backup-{{ $id }}" />
                                            @else
                                                <livewire:project.service.volume-backup.create :service="$resource->service"
                                                    :selected-target-key="'volume:' . $id"
                                                    wire:key="configure-service-volume-backup-{{ $id }}" />
                                            @endif
                                        </x-modal-input>
                                    @elseif ($canUpdate || $form['canDeleteStale'] || $form['canDeleteToApplyDriverOptions'])
                                        <x-table.row-actions label="Storage actions">
                                            @if ($canUpdate)
                                                <x-modal-input title="Configure Volume Backup" :wireIgnore="false">
                                                    <x-slot:content>
                                                        <x-table.row-action>Backup</x-table.row-action>
                                                    </x-slot:content>
                                                    @if ($resource instanceof \App\Models\Application)
                                                        <livewire:project.application.backup.create :application="$resource"
                                                            :selected-target-key="'volume:' . $id"
                                                            wire:key="configure-volume-backup-{{ $id }}" />
                                                    @else
                                                        <livewire:project.service.volume-backup.create :service="$resource->service"
                                                            :selected-target-key="'volume:' . $id"
                                                            wire:key="configure-service-volume-backup-{{ $id }}" />
                                                    @endif
                                                </x-modal-input>
                                            @endif
                                            @if ($form['canDeleteStale'] || $form['canDeleteToApplyDriverOptions'])
                                                <x-slot:danger>
                                                    @if ($form['canDeleteStale'])
                                                        <x-modal-confirmation title="Remove stale volume entry?" buttonFullWidth
                                                            submitAction="delete({{ $id }})"
                                                            :checkboxes="[[
                                                                'id' => 'deleteDockerVolume',
                                                                'label' => 'Also permanently delete the Docker volume and all its data.',
                                                                'default_warning' => 'The Docker volume and its data will not be deleted.',
                                                            ]]"
                                                            :actions="array_values(array_filter([
                                                                'This removes only the stale volume entry from Coolify.',
                                                                $form['replacedExternalVolume']
                                                                    ? 'The next deployment uses the external volume \''.$form['replacedExternalVolume'].'\' instead of this volume.'
                                                                    : null,
                                                            ]))"
                                                            :warningMessage="$form['usedByContainers'] !== []
                                                                ? e('This volume is still in use by: '.implode(', ', $form['usedByContainers']).'. After you delete this entry, the next deployment starts the resource without the data in this volume. Back up the data first if you need it.')
                                                                : null" confirmationText="{{ $form['name'] }}"
                                                            confirmationLabel="Please confirm by entering the Storage Name below"
                                                            shortConfirmationLabel="Storage Name">
                                                            <x-slot:trigger>
                                                                <x-table.row-action>Delete stale entry</x-table.row-action>
                                                            </x-slot:trigger>
                                                        </x-modal-confirmation>
                                                    @endif
                                                    @if ($form['canDeleteToApplyDriverOptions'])
                                                        <x-modal-confirmation title="Delete volume entry to apply driver options?" buttonFullWidth
                                                            submitAction="delete({{ $id }})"
                                                            :checkboxes="[[
                                                                'id' => 'deleteDockerVolume',
                                                                'label' => 'Permanently delete the Docker volume and all data in it. The next deployment creates the volume again with the driver options.',
                                                                'default_warning' => 'The Docker volume and its data stay on the server. The driver options are not applied, because Docker keeps using the existing volume.',
                                                            ]]"
                                                            :actions="[
                                                                'Remove the storage entry from Coolify.',
                                                            ]"
                                                            warningMessage="Stop the resource first: Docker cannot delete a volume that a running container uses. If the volume contains data you need, use Backup before you delete it." confirmationText="{{ $form['name'] }}"
                                                            confirmationLabel="Please confirm by entering the Storage Name below"
                                                            shortConfirmationLabel="Storage Name">
                                                            <x-slot:trigger>
                                                                <x-table.row-action>Delete</x-table.row-action>
                                                            </x-slot:trigger>
                                                        </x-modal-confirmation>
                                                    @endif
                                                </x-slot:danger>
                                            @endif
                                        </x-table.row-actions>
                                    @else
                                        <span class="text-neutral-400 dark:text-fg-faint">—</span>
                                    @endif
                                </x-ui.table.actions>
                            @endif
                        </x-ui.table.row>
                @else
                    <form wire:submit="submit({{ $id }})" class="env-table-item" wire:key="storage-row-{{ $id }}">
                        <x-ui.table.row>
                            <x-ui.table.cell label="Storage name"  class="min-w-0">
                                <div class="flex min-w-0 items-center gap-2">
                                    <div class="min-w-0 flex-1">
                                        <x-forms.input id="forms.{{ $id }}.name" required :readonly="$form['isShared']" />
                                    </div>
                                </div>
                                @if ($storage->standaloneSqlite)
                                    <a href="{{ $storage->standaloneSqlite->link() }}"
                                        class="block text-xs text-neutral-500 underline underline-offset-2 hover:text-black dark:text-fg-dim dark:hover:text-fg">SQLite
                                        database {{ $storage->standaloneSqlite->name }}</a>
                                @endif
                            </x-ui.table.cell>

                            @if ($hasSourcePaths)
                                <x-ui.table.cell label="Source path"  class="min-w-0">
                                    @if (filled($storage->host_path))
                                        <x-forms.input aria-label="Source Path" :value="$storage->host_path" readonly />
                                    @else
                                        <span class="data-table-cell-dash">-</span>
                                    @endif
                                </x-ui.table.cell>
                            @endif

                            <x-ui.table.cell label="Destination path"  class="min-w-0">
                                <x-forms.input id="forms.{{ $id }}.mountPath" required
                                    placeholder="/path/in/container" />
                            </x-ui.table.cell>

                            @if ($supportsPreviewSuffix)
                                <x-ui.table.cell label="PR suffix"  class="min-w-0">
                                    <x-forms.listbox id="forms.{{ $id }}.isPreviewSuffixEnabled" portal :options="[
                                        ['value' => true, 'label' => 'Add suffix'],
                                        ['value' => false, 'label' => 'Share volume'],
                                    ]" canGate="update" :canResource="$resource" />
                                </x-ui.table.cell>
                            @endif

                            <x-ui.table.cell label="Backup" align="center"  class="flex items-center justify-center gap-1.5">
                                @if ($hasEnabledBackup)
                                    @if ($backupUrl)
                                        <a href="{{ $backupUrl }}" class="underline-offset-2 hover:underline"
                                            title="Volume backup is enabled"
                                            aria-label="{{ $hasS3Backup ? 'Backups are saved to S3' : 'Backups are stored locally only' }}">
                                            <x-ui.badge variant="tag" :tone="$hasS3Backup ? 'success' : 'neutral'">{{ $hasS3Backup ? 'S3' : 'Local' }}</x-ui.badge>
                                        </a>
                                    @else
                                        <x-ui.badge variant="tag" :tone="$hasS3Backup ? 'success' : 'neutral'"
                                            title="Volume backup is enabled"
                                            aria-label="{{ $hasS3Backup ? 'Backups are saved to S3' : 'Backups are stored locally only' }}">
                                            {{ $hasS3Backup ? 'S3' : 'Local' }}
                                        </x-ui.badge>
                                    @endif
                                @else
                                    <span class="data-table-cell-dash">-</span>
                                @endif
                            </x-ui.table.cell>

                            <x-ui.table.actions>
                                <button type="submit" class="sr-only" tabindex="-1" aria-hidden="true">Update</button>
                                @php
                                    $hasBackupAction = auth()->user()?->can('update', $resource)
                                        && (($showBackupAction && ! $form['isShared'])
                                            || (method_exists($resource, 'isBackupSolutionAvailable') && $resource->isBackupSolutionAvailable()));
                                @endphp
                                @if ($form['isShared'] && ! $hasBackupAction)
                                    <x-ui.button variant="ghost" size="sm" square wire:click="submit({{ $id }})" class="shrink-0"
                                        label="Update {{ $form['name'] }}">
                                        <x-reicon name="check" class="size-3.5" />
                                    </x-ui.button>
                                @else
                                    <x-table.row-actions label="Storage actions">
                                        <x-table.row-action wire:click="submit({{ $id }})">Update</x-table.row-action>
                                        @can('update', $resource)
                                            @if ($showBackupAction && ! $form['isShared'])
                                                <x-modal-input title="Configure Volume Backup" :wireIgnore="false">
                                                    <x-slot:content>
                                                        <x-table.row-action>Backup</x-table.row-action>
                                                    </x-slot:content>
                                                    @if ($resource instanceof \App\Models\Application)
                                                        <livewire:project.application.backup.create :application="$resource"
                                                            :selected-target-key="'volume:' . $id"
                                                            wire:key="configure-volume-backup-{{ $id }}" />
                                                    @else
                                                        <livewire:project.service.volume-backup.create :service="$resource->service"
                                                            :selected-target-key="'volume:' . $id"
                                                            wire:key="configure-service-volume-backup-{{ $id }}" />
                                                    @endif
                                                </x-modal-input>
                                            @elseif (method_exists($resource, 'isBackupSolutionAvailable') && $resource->isBackupSolutionAvailable())
                                                <x-modal-input title="New Scheduled Backup" :wireIgnore="false">
                                                    <x-slot:content>
                                                        <x-table.row-action>Backup</x-table.row-action>
                                                    </x-slot:content>
                                                    <livewire:project.database.create-scheduled-backup :database="$resource"
                                                        wire:key="configure-database-backup-{{ $id }}" />
                                                </x-modal-input>
                                            @endif
                                        @endcan
                                        @unless ($form['isShared'])
                                            <x-slot:danger>
                                                <x-modal-confirmation title="Confirm persistent storage deletion?" buttonFullWidth
                                                    submitAction="delete({{ $id }})" :actions="[
                                                        'The selected persistent storage/volume will be permanently deleted.',
                                                        'If the persistent storage/volume is actvily used by a resource data will be lost.',
                                                    ]" confirmationText="{{ $form['name'] }}"
                                                    confirmationLabel="Please confirm the execution of the actions by entering the Storage Name below"
                                                    shortConfirmationLabel="Storage Name">
                                                    <x-slot:trigger>
                                                        <x-table.row-action>Delete</x-table.row-action>
                                                    </x-slot:trigger>
                                                </x-modal-confirmation>
                                            </x-slot:danger>
                                        @endunless
                                    </x-table.row-actions>
                                @endif
                            </x-ui.table.actions>
                        </x-ui.table.row>
                    </form>
                @endif
            @endforeach
        </x-ui.table>
    @endif

    @if ($pendingRename)
        <div x-data="{ modalOpen: true }" wire:key="rename-volume-modal-{{ md5(json_encode($pendingRename)) }}">
            <x-ui.dialog.panel show="modalOpen" title="Change the volume name?" size="lg"
                close="modalOpen = false; $wire.cancelRename({{ $pendingRename['storageId'] }})" :close-on-backdrop="false">
                <x-callout type="warning" title="The data does not move to the new volume">
                    <ul class="mt-2 ml-4 list-disc">
                        <li>Changing the name does not rename or move the Docker volume.</li>
                        <li>After the next restart or deployment, the resource uses the Docker volume <strong>{{ $pendingRename['to'] }}</strong>. If that volume does not exist, Docker creates it empty.</li>
                        <li>Your data stays in <strong>{{ $pendingRename['from'] }}</strong>. Coolify does not copy it, and does not delete it when you delete this resource.</li>
                        <li>To keep your data, stop the resource and copy the data into the new volume before you start it again.</li>
                    </ul>
                </x-callout>
                <x-slot:footer>
                    <x-forms.button
                        @click="modalOpen = false; $wire.cancelRename({{ $pendingRename['storageId'] }})">
                        Cancel
                    </x-forms.button>
                    <x-forms.button wire:click="submit({{ $pendingRename['storageId'] }}, true)"
                        @click="modalOpen = false" isError>
                        Change Volume Name
                    </x-forms.button>
                </x-slot:footer>
            </x-ui.dialog.panel>
        </div>
    @endif

</div>
