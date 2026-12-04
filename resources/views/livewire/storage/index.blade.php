<div class="application-settings-form w-full">
    <x-slot:title>
        Storages | Coolify
    </x-slot>

    <header class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div class="min-w-0">
            <h1 class="truncate text-[24px]! leading-7! font-semibold! tracking-tight!">Storage</h1>
            <p class="mt-1 text-[13px] text-neutral-500 dark:text-fg-dim">
                {{ $s3->count() }} {{ Str::plural('storage destination', $s3->count()) }} for backups
            </p>
        </div>
        @can('create', App\Models\S3Storage::class)
            <div class="w-fit shrink-0">
                <x-modal-input title="New Storage" :closeOutside="false">
                    <x-slot:content>
                        <x-ui.button variant="primary">
                            <x-ui.icon name="plus" :size="14" />
                            New storage
                        </x-ui.button>
                    </x-slot:content>
                    <livewire:storage.create />
                </x-modal-input>
            </div>
        @endcan
    </header>

    @if ($s3->isEmpty())
        <x-empty title="No storage yet"
            description="Add an S3-compatible, SFTP, FTPS, or WebDAV destination to store backups outside your servers."
            icon-name="storages" />
    @else
        @php
            $items = $s3->map(fn ($storage) => [
                'name' => $storage->name,
                'description' => $storage->description ?: ($storage->isS3() ? 'S3-compatible storage' : $storage->type->label().' storage'),
                'status' => $storage->is_usable ? 'Connected' : 'Not usable',
            ])->values();
        @endphp
        <div x-data="{
            search: '', viewMode: localStorage.getItem('coolify-s3-storages-view') || 'table', items: @js($items),
            get filteredItems() { const query = this.search.trim().toLowerCase(); return query ? this.items.filter(item => Object.values(item).some(value => String(value || '').toLowerCase().includes(query))) : this.items; },
            matches(values) { const query = this.search.trim().toLowerCase(); return !query || values.some(value => String(value || '').toLowerCase().includes(query)); },
            setViewMode(mode) { this.viewMode = mode; localStorage.setItem('coolify-s3-storages-view', mode); }
        }">
        @include('livewire.shared.list-search-controls', ['placeholder' => 'Search storages'])
        <div x-cloak x-show="viewMode === 'grid'" class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ($s3 as $storage)
                @php($storageDescription = $storage->description ?: ($storage->isS3() ? 'S3-compatible storage' : $storage->type->label().' storage'))
                <x-ui.card x-show="matches({{ Js::from([$storage->name, $storageDescription, $storage->is_usable ? 'Connected' : 'Not usable']) }})"
                    :name="$storage->name" :href="'/storages/'.$storage->uuid" :description="$storageDescription" icon="storages">
                    <x-slot:pinned>
                        @if ($storage->is_usable)
                            <x-status-badge label="Connected" type="success" />
                        @else
                            <x-status-badge label="Not usable" type="error" />
                        @endif
                    </x-slot:pinned>
                </x-ui.card>
            @endforeach
        </div>
        <x-ui.table x-show="viewMode === 'table'" columns="minmax(0,1fr) minmax(10rem,.8fr) 9rem" min-width="620px" label="Storages">
            <x-slot:head>
                <x-ui.table.th>Storage</x-ui.table.th>
                <x-ui.table.th>Description</x-ui.table.th>
                <x-ui.table.th>Status</x-ui.table.th>
            </x-slot:head>
            @foreach ($s3 as $storage)
                @php($storageDescription = $storage->description ?: ($storage->isS3() ? 'S3-compatible storage' : $storage->type->label().' storage'))
                <x-ui.table.row x-show="matches({{ Js::from([$storage->name, $storageDescription, $storage->is_usable ? 'Connected' : 'Not usable']) }})" :href="'/storages/'.$storage->uuid">
                    <x-ui.table.cell label="Storage" class="truncate font-semibold text-black dark:text-fg">{{ $storage->name }}</x-ui.table.cell>
                    <x-ui.table.cell label="Description" class="truncate text-neutral-500 dark:text-fg-dim">{{ $storageDescription }}</x-ui.table.cell>
                    <x-ui.table.cell label="Status"><x-status-badge :label="$storage->is_usable ? 'Connected' : 'Not usable'" :type="$storage->is_usable ? 'success' : 'error'" /></x-ui.table.cell>
                </x-ui.table.row>
            @endforeach
        </x-ui.table>
        @include('livewire.shared.list-search-empty', ['label' => 'S3 storages'])
        </div>
    @endif
</div>
