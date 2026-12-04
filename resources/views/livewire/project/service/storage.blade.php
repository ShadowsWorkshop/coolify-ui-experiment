@php
    $hasVolumes = $this->volumeCount > 0;
    $hasFiles = $this->fileCount > 0;
    $hasDirectories = $this->directoryCount > 0;
@endphp

<div class="flex flex-col gap-6">
    @if (
        $resource->getMorphClass() == 'App\Models\Application' ||
            $resource->getMorphClass() == 'App\Models\StandalonePostgresql' ||
            $resource->getMorphClass() == 'App\Models\StandaloneRedis' ||
            $resource->getMorphClass() == 'App\Models\StandaloneMariadb' ||
            $resource->getMorphClass() == 'App\Models\StandaloneKeydb' ||
            $resource->getMorphClass() == 'App\Models\StandaloneDragonfly' ||
            $resource->getMorphClass() == 'App\Models\StandaloneClickhouse' ||
            $resource->getMorphClass() == 'App\Models\StandaloneMongodb' ||
            $resource->getMorphClass() == 'App\Models\StandaloneMysql' ||
            $resource->getMorphClass() == 'App\Models\StandaloneSqlite')
        <x-application.settings-section id="storage-mounts-section" title="Persistent storage"
            :helper="$resource instanceof \App\Models\Application && $resource->git_based()
                ? 'Preview deployment volumes can use a -pr-#PRNumber suffix so each pull request receives isolated storage.'
                : 'Mount volumes, files, or directories to preserve data between deployments.'">
            <x-slot:actions>
                @if ($resource?->build_pack !== 'dockercompose')
                    @can('update', $resource)
                        <div x-data="{
                            volumeModalOpen: false,
                            fileModalOpen: false,
                            hostFileModalOpen: false,
                            directoryModalOpen: false
                        }"
                            @close-storage-modal.window="
                            if ($event.detail === 'volume') volumeModalOpen = false;
                            if ($event.detail === 'file') fileModalOpen = false;
                            if ($event.detail === 'host-file') hostFileModalOpen = false;
                            if ($event.detail === 'directory') directoryModalOpen = false;
                        ">
                            <x-ui.menu hover label="Add mount" panel-class="w-52! min-w-52!">
                                <x-slot:trigger>
                                    <x-ui.button variant="primary">
                                        <x-reicon name="plus" class="size-3.5" />
                                        Add mount
                                        <x-reicon name="chevron-down" class="size-3 opacity-55" />
                                    </x-ui.button>
                                </x-slot:trigger>
                                <x-ui.menu.item icon="storages" @click="volumeModalOpen = true">Volume mount</x-ui.menu.item>
                                <x-ui.menu.item icon="file" @click="fileModalOpen = true">File mount</x-ui.menu.item>
                                <x-ui.menu.item icon="file-content" @click="hostFileModalOpen = true">Host file mount</x-ui.menu.item>
                                <x-ui.menu.item icon="folder" @click="directoryModalOpen = true">Directory mount</x-ui.menu.item>
                            </x-ui.menu>

                            {{-- Volume Modal --}}
                            <x-ui.dialog.panel show="volumeModalOpen" title="Add volume mount" size="lg">
                                @if ($this->volumeUnavailableReason)
                                    <x-callout type="warning" title="Volume mounts are unavailable" class="w-full">
                                        {{ $this->volumeUnavailableReason }}
                                    </x-callout>
                                @else
                                <form class="flex w-full flex-col gap-4"
                                    wire:submit='submitPersistentVolume'>
                                    <p class="text-[13px] leading-5 text-neutral-500 dark:text-fg-dim">
                                        Mount a Docker volume inside the container. Coolify adds the
                                        prefix <code class="break-all">{{ $resource->uuid }}-</code> to the
                                        name, so that the volume name is unique on the server.
                                    </p>
                                    <div class="flex flex-col gap-4">
                                        <x-forms.input canGate="update" :canResource="$resource" placeholder="pv-name"
                                            id="name" label="Name" required helper="Volume name." />
                                        <x-forms.input canGate="update" :canResource="$resource"
                                            placeholder="/tmp/root" id="mount_path" label="Destination Path"
                                            required helper="Directory inside the container." />
                                        <div class="flex justify-end pt-2">
                                            <x-forms.button canGate="update" :canResource="$resource" type="submit">
                                                Add volume
                                            </x-forms.button>
                                        </div>
                                    </div>
                                </form>
                                @endif
                            </x-ui.dialog.panel>

                            {{-- File Modal --}}
                            <x-ui.dialog.panel show="fileModalOpen" title="Add file mount" size="lg">
                                <form class="flex w-full flex-col gap-4"
                                    x-data="{
                                        hostPath: @js($this->fileStorageHostPath()),
                                        filePath: @entangle('file_storage_path'),
                                        sourcePath: @entangle('file_storage_source'),
                                        previewPath() {
                                            const source = (this.sourcePath || '').trim();
                                            if (source !== '') {
                                                return source.startsWith('/') ? source : `${this.hostPath}/${source.replace(/^\.\//, '')}`;
                                            }
                                            const path = (this.filePath || '').trim();

                                            return this.hostPath + (path === '' ? '/' : (path.startsWith('/') ? path : `/${path}`));
                                        },
                                    }"
                                    wire:submit='submitFileStorage'>
                                    <p class="text-[13px] leading-5 text-neutral-500 dark:text-fg-dim">
                                        Create a managed file on the host and mount it inside the container.
                                    </p>
                                    <div class="flex flex-col gap-4">
                                        <div class="rounded-lg bg-neutral-100 p-3 text-xs ring-1 ring-neutral-200 dark:bg-white/[0.02] dark:ring-white/[0.07]">
                                            <div class="mb-1 font-medium">Host file path</div>
                                            <code class="break-all" x-text="previewPath()">{{ $this->fileStoragePreviewPath() }}</code>
                                        </div>
                                        <x-forms.input canGate="update" :canResource="$resource"
                                            placeholder="/etc/nginx/nginx.conf" id="file_storage_path"
                                            label="Destination Path" required
                                            x-on:input="filePath = $event.target.value"
                                            helper="File location inside the container" />
                                        <x-forms.input canGate="update" :canResource="$resource"
                                            placeholder="/srv/config/app.conf" id="file_storage_source"
                                            label="Source Path"
                                            x-on:input="sourcePath = $event.target.value"
                                            helper="Optional. File location on the host: an absolute path anywhere on the host, or a path relative to the resource directory. Empty: Coolify keeps the file in the resource directory. Coolify never deletes a file outside the resource directory." />
                                        <x-forms.textarea canGate="update" :canResource="$resource" label="Content"
                                            id="file_storage_content"></x-forms.textarea>
                                        <div class="flex justify-end pt-2">
                                            <x-forms.button canGate="update" :canResource="$resource" type="submit">
                                                Add file
                                            </x-forms.button>
                                        </div>
                                    </div>
                                </form>
                            </x-ui.dialog.panel>

                            {{-- Host File Modal --}}
                            <x-ui.dialog.panel show="hostFileModalOpen" title="Add host file mount" size="lg">
                                <form class="flex w-full flex-col gap-4"
                                    wire:submit='submitHostFileStorage'>
                                    <p class="text-[13px] leading-5 text-neutral-500 dark:text-fg-dim">
                                        Bind an existing host file into the container. Coolify will not modify
                                        or delete the source file.
                                    </p>
                                    <div class="flex flex-col gap-4">
                                        <x-forms.input canGate="update" :canResource="$resource"
                                            placeholder="/etc/nginx/nginx.conf"
                                            id="host_file_storage_source" label="Host File Path" required
                                            helper="Existing file on the host system." />
                                        <x-forms.input canGate="update" :canResource="$resource"
                                            placeholder="/etc/nginx/nginx.conf"
                                            id="host_file_storage_destination" label="Destination Path"
                                            required helper="File location inside the container." />
                                        <div class="flex justify-end pt-2">
                                            <x-forms.button canGate="update" :canResource="$resource" type="submit">
                                                Add host file
                                            </x-forms.button>
                                        </div>
                                    </div>
                                </form>
                            </x-ui.dialog.panel>

                            {{-- Directory Modal --}}
                            <x-ui.dialog.panel show="directoryModalOpen" title="Add directory mount" size="lg">
                                <form class="flex w-full flex-col gap-4"
                                    wire:submit='submitFileStorageDirectory'>
                                    <p class="text-[13px] leading-5 text-neutral-500 dark:text-fg-dim">
                                        Bind a directory from the host system into the container.
                                    </p>
                                    <div class="flex flex-col gap-4">
                                        <x-forms.input canGate="update" :canResource="$resource"
                                            placeholder="{{ application_configuration_dir() }}/{{ $resource->uuid }}/etc/nginx"
                                            id="file_storage_directory_source" label="Source Directory"
                                            required helper="Directory on the host: an absolute path anywhere on the host, or a path relative to the resource directory. Coolify creates it when it is missing, and never deletes a directory outside the resource directory." />
                                        <x-forms.input canGate="update" :canResource="$resource"
                                            placeholder="/etc/nginx" id="file_storage_directory_destination"
                                            label="Destination Directory" required
                                            helper="Directory inside the container." />
                                        <div class="flex justify-end pt-2">
                                            <x-forms.button canGate="update" :canResource="$resource" type="submit">
                                                Add directory
                                            </x-forms.button>
                                        </div>
                                    </div>
                                </form>
                            </x-ui.dialog.panel>
                        </div>
                    @endcan
                @endif
                @if ($hasVolumes || $hasFiles || $hasDirectories)
                    <x-ui.tabs model="activeTab" label="Storage type">
                        <x-ui.tabs.tab value="volumes" :active="$activeTab === 'volumes'" :disabled="! $hasVolumes" :count="$this->volumeCount"
                            wire:click="setActiveTab('volumes')">Volumes</x-ui.tabs.tab>
                        <x-ui.tabs.tab value="files" :active="$activeTab === 'files'" :disabled="! $hasFiles" :count="$this->fileCount"
                            wire:click="setActiveTab('files')">Files</x-ui.tabs.tab>
                        <x-ui.tabs.tab value="directories" :active="$activeTab === 'directories'" :disabled="! $hasDirectories" :count="$this->directoryCount"
                            wire:click="setActiveTab('directories')">Directories</x-ui.tabs.tab>
                    </x-ui.tabs>
                @endif
            </x-slot:actions>

        @if (!$hasVolumes && !$hasFiles && !$hasDirectories)
            <x-empty size="sm" title="No persistent storage"
                description="Add a volume, file, or directory mount to preserve data between deployments."
                icon-name="storages" />
        @elseif ($activeTab === 'volumes')
            @if ($hasVolumes)
                <livewire:project.shared.storages.all wire:key="volumes-{{ $resource->id }}"
                    :resource="$resource" />
            @else
                <x-empty size="sm" title="No volumes configured"
                    description="Switch tabs or add a volume mount." icon-name="storages" />
            @endif
        @elseif ($activeTab === 'files')
            <div class="flex flex-col gap-4 p-4">
                @if ($hasFiles)
                    @foreach ($this->files as $fs)
                        <livewire:project.service.file-storage :fileStorage="$fs"
                            wire:key="file-{{ $fs->id }}" />
                    @endforeach
                @else
                    <x-empty size="sm" title="No file mounts configured"
                        description="Switch tabs or add a file mount." icon-name="file" />
                @endif
            </div>
        @else
            <div class="flex flex-col gap-4 p-4">
                @if ($hasDirectories)
                    @foreach ($this->directories as $fs)
                        <livewire:project.service.file-storage :fileStorage="$fs"
                            wire:key="directory-{{ $fs->id }}" />
                    @endforeach
                @else
                    <x-empty size="sm" title="No directory mounts configured"
                        description="Switch tabs or add a directory mount." icon-name="folder" />
                @endif
            </div>
        @endif
        </x-application.settings-section>
    @else
        {{-- Service stack resources: one settings card + table per service --}}
        <x-application.settings-section :id="'storage-service-'.$resource->uuid"
            :title="Str::headline($resource->name)"
            helper="Volume mounts for this compose service. Compose-managed mounts are read-only in the dashboard.">
            <x-slot:actions>
                @if ($hasVolumes || $hasFiles || $hasDirectories)
                    <x-ui.tabs model="activeTab" label="Storage type">
                        <x-ui.tabs.tab value="volumes" :active="$activeTab === 'volumes'" :disabled="! $hasVolumes" :count="$this->volumeCount"
                            wire:click="setActiveTab('volumes')">Volumes</x-ui.tabs.tab>
                        <x-ui.tabs.tab value="files" :active="$activeTab === 'files'" :disabled="! $hasFiles" :count="$this->fileCount"
                            wire:click="setActiveTab('files')">Files</x-ui.tabs.tab>
                        <x-ui.tabs.tab value="directories" :active="$activeTab === 'directories'" :disabled="! $hasDirectories" :count="$this->directoryCount"
                            wire:click="setActiveTab('directories')">Directories</x-ui.tabs.tab>
                    </x-ui.tabs>
                @endif
            </x-slot:actions>

            @if (!$hasVolumes && !$hasFiles && !$hasDirectories)
                <x-empty size="sm" title="No storage found"
                    description="No volumes, files, or directories are defined for this service."
                    icon-name="storages" />
            @elseif ($activeTab === 'volumes')
                @if ($hasVolumes)
                    <livewire:project.shared.storages.all
                        wire:key="svc-volumes-{{ $resource->id }}"
                        :resource="$resource" />
                @else
                    <x-empty size="sm" title="No volumes configured"
                        description="This service has no volume mounts." icon-name="storages" />
                @endif
            @elseif ($activeTab === 'files')
                <div class="flex flex-col gap-4 p-4">
                    @if ($hasFiles)
                        @foreach ($this->files as $fs)
                            <livewire:project.service.file-storage :fileStorage="$fs"
                                wire:key="file-{{ $fs->id }}" />
                        @endforeach
                    @else
                        <x-empty size="sm" title="No file mounts configured"
                            description="This service has no file mounts." icon-name="file" />
                    @endif
                </div>
            @else
                <div class="flex flex-col gap-4 p-4">
                    @if ($hasDirectories)
                        @foreach ($this->directories as $fs)
                            <livewire:project.service.file-storage :fileStorage="$fs"
                                wire:key="directory-{{ $fs->id }}" />
                        @endforeach
                    @else
                        <x-empty size="sm" title="No directory mounts configured"
                            description="This service has no directory mounts." icon-name="folder" />
                    @endif
                </div>
            @endif
        </x-application.settings-section>
    @endif

    @if (count($externalVolumes) > 0)
        {{-- External Compose volumes: read-only, no storage entry, never removed by Coolify --}}
        <x-application.settings-section :id="'external-volumes-'.$resource->uuid" title="External volumes"
            helper="Docker volumes that the Docker Compose file declares with external: true. Coolify mounts them as written.">
            <div class="flex w-full flex-col">
                <div
                    class="text-[13px] leading-5 text-neutral-500 dark:text-fg-dim mb-3">
                    Managed outside Coolify. Coolify never removes these volumes.
                </div>
                <x-ui.table :collapse="false" class="w-full" label="External volumes">
                    <x-slot:head class="external-volumes-table-grid">
                        <x-ui.table.th>Volume</x-ui.table.th>
                        <x-ui.table.th>Docker volume</x-ui.table.th>
                        <x-ui.table.th>Mount path</x-ui.table.th>
                        <x-ui.table.th>Service</x-ui.table.th>
                    </x-slot:head>
                    @foreach ($externalVolumes as $externalVolume)
                        <x-ui.table.row wire:key="external-volume-{{ $externalVolume['service'] }}-{{ $externalVolume['key'] }}"
                            class="external-volumes-table-grid text-neutral-700 dark:text-fg-dim">
                                <x-ui.table.cell>
                                    <span class="volumes-mobile-label volumes-field-label">Volume</span>
                                    <span class="block min-w-0 truncate font-medium text-neutral-950 dark:text-fg"
                                        title="{{ $externalVolume['key'] }}">{{ $externalVolume['key'] }}</span>
                                    <span class="block text-xs text-neutral-500 dark:text-fg-dim">External volume</span>
                                </x-ui.table.cell>
                                <x-ui.table.cell>
                                    <span class="volumes-mobile-label volumes-field-label">Docker volume</span>
                                    <span class="block min-w-0 truncate text-neutral-950 dark:text-fg"
                                        title="{{ $externalVolume['dockerName'] }}">{{ $externalVolume['dockerName'] }}</span>
                                </x-ui.table.cell>
                                <x-ui.table.cell>
                                    <span class="volumes-mobile-label volumes-field-label">Mount path</span>
                                    @foreach ($externalVolume['mountPaths'] as $mountPath)
                                        <span class="block min-w-0 truncate text-neutral-950 dark:text-fg"
                                            title="{{ $mountPath }}">{{ $mountPath }}</span>
                                    @endforeach
                                </x-ui.table.cell>
                                <x-ui.table.cell>
                                    <span class="volumes-mobile-label volumes-field-label">Service</span>
                                    <span class="block min-w-0 truncate"
                                        title="{{ $externalVolume['service'] }}">{{ $externalVolume['service'] }}</span>
                                </x-ui.table.cell>
                        </x-ui.table.row>
                    @endforeach
                </x-ui.table>
            </div>
        </x-application.settings-section>
    @endif
</div>
