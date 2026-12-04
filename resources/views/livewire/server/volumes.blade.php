<div>
    <x-slot:title>
        {{ data_get_str($server, 'name')->limit(24) }} > Volumes | Coolify
    </x-slot>

    <livewire:server.navbar :server="$server" />

    @php
        $factLabel = 'text-[11px] font-medium text-neutral-500 dark:text-fg-dim';
        $fact = 'mt-0.5 truncate text-[13px] text-neutral-900 dark:text-fg';
        $typeTone = ['Managed by Coolify' => 'accent', 'Anonymous' => 'warning', 'Unmanaged' => 'neutral'];
    @endphp

    <div
        class="server-settings-workspace application-settings-workspace mt-4 grid w-full max-w-none min-w-0 gap-8 lg:mt-0 xl:grid-cols-[210px_minmax(0,1fr)] xl:gap-8">
        <x-server.sidebar :server="$server" activeMenu="volumes" />
        <div class="flex w-full min-w-0 flex-col gap-6" wire:init="load">
            <livewire:server.settings-section :server_uuid="$server->uuid" part="backups"
                :key="'server-backups-'.$server->uuid" />

            <x-ui.section id="server-docker-volumes-section" title="Volumes"
                info="All Docker volumes on this server: the resource that keeps its data there, the containers that mount them and their size. A volume that nothing uses can be deleted. Open a row for the details.">
                @if ($usage)
                    <x-slot:badges>
                        <x-ui.badge variant="tag">Total {{ $usage['size'] }}</x-ui.badge>
                        <x-ui.badge variant="tag" tone="warning">Reclaimable {{ $usage['reclaimable'] }}</x-ui.badge>
                    </x-slot:badges>
                @endif
                <x-slot:actions>
                    <x-table.search pill duotone placeholder="Search by volume, resource or container" wire:model.live.debounce.300ms="search" />
                    <x-ui.button size="sm" square label="Refresh" wire:click="refreshVolumes" wire:loading.attr="disabled" wire:target="refreshVolumes">
                        <x-reicon name="refresh" variant="duotone" class="size-4" wire:loading.class="animate-spin" wire:target="refreshVolumes" />
                    </x-ui.button>
                </x-slot:actions>

                @if (! $loaded)
                    <x-ui.empty size="sm" icon="database" title="Loading volumes" description="Reading them from Docker on this server." />
                @elseif ($rows->total() === 0)
                    <x-ui.empty size="sm" icon="database" :title="trim($search) !== '' ? 'No matching volumes' : 'No volumes'"
                        :description="trim($search) !== '' ? 'Try another name or clear the search.' : 'Docker has no volumes on this server.'" />
                @else
                    <x-ui.table label="Volumes" columns="minmax(14rem,1.5fr) 10.5rem minmax(9rem,1fr) minmax(9rem,1fr) 6rem 4.5rem" min-width="880px"
                        class="transition-opacity" wire:loading.class="opacity-50 pointer-events-none" wire:target="setSort,search,previousPage,nextPage,perPage">
                        <x-slot:head>
                            <x-ui.table.th class="pl-5"><x-ui.table.sort label="Name" asc="name_asc" desc="name_desc" action="setSort" :current="$sort" /></x-ui.table.th>
                            <x-ui.table.th><x-ui.table.sort label="Type" asc="type_asc" desc="type_desc" action="setSort" :current="$sort" /></x-ui.table.th>
                            <x-ui.table.th><x-ui.table.sort label="Resource" asc="resource_asc" desc="resource_desc" action="setSort" :current="$sort" /></x-ui.table.th>
                            <x-ui.table.th><x-ui.table.sort label="Used by" asc="used_asc" desc="used_desc" action="setSort" :current="$sort" /></x-ui.table.th>
                            <x-ui.table.th align="right"><x-ui.table.sort label="Size" asc="size_asc" desc="size_desc" first="desc" action="setSort" :current="$sort" /></x-ui.table.th>
                            <x-ui.table.th align="right">Actions</x-ui.table.th>
                        </x-slot:head>
                        @foreach ($rows as $volume)
                            <x-ui.table.row wire:key="volume-{{ $volume['name'] }}" data-volume="{{ $volume['name'] }}">
                                {{-- The chevron sits in the 20px gutter, as in Recent activity of the server Overview. --}}
                                <x-ui.table.cell class="relative min-w-0 pl-5 text-[12px] font-medium text-neutral-950 dark:text-fg" title="{{ $volume['name'] }}">
                                    <x-reicon name="chevron-down" ::class="open ? 'opacity-70' : '-rotate-90 opacity-30'" class="absolute top-1/2 left-0 size-3 -translate-y-1/2 transition-transform" />
                                    <span class="block truncate">{{ $volume['name'] }}</span>
                                </x-ui.table.cell>
                                <x-ui.table.cell label="Type">
                                    <x-ui.badge variant="tag" dot :tone="$typeTone[$volume['type']]">{{ $volume['type'] }}</x-ui.badge>
                                </x-ui.table.cell>
                                <x-ui.table.cell label="Resource" class="truncate text-[12px] text-neutral-600 dark:text-fg-dim">
                                    @if ($volume['resource'])
                                        @if ($volume['resource']['link'])
                                            <a href="{{ $volume['resource']['link'] }}" {{ wireNavigate() }} data-row-ignore
                                                class="text-neutral-900 hover:underline dark:text-fg">{{ $volume['resource']['name'] }}</a>
                                        @else
                                            {{ $volume['resource']['name'] }}
                                        @endif
                                    @else
                                        <span class="text-neutral-400 dark:text-fg-faint">None</span>
                                    @endif
                                </x-ui.table.cell>
                                <x-ui.table.cell label="Used by" class="truncate text-[12px] text-neutral-600 dark:text-fg-dim" title="{{ $volume['used'] }}">
                                    @if ($volume['containers'] === [])
                                        <x-ui.badge variant="tag" dot tone="warning">Unused</x-ui.badge>
                                    @else
                                        {{ $volume['used'] }}
                                    @endif
                                </x-ui.table.cell>
                                <x-ui.table.cell label="Size" class="text-right text-[12px] text-neutral-600 dark:text-fg-dim">{{ $volume['size'] ?? 'Unknown' }}</x-ui.table.cell>
                                <x-ui.table.actions>
                                    @if ($volume['resource'] === null && $volume['containers'] === [])
                                        @can('update', $server)
                                            <x-modal-confirmation title="Delete Docker volume?"
                                                submitAction="delete('{{ $volume['name'] }}')" :actions="[
                                                    'Delete the volume ' . $volume['name'] . ' from this server.',
                                                    'All data in it is lost. This cannot be undone.',
                                                ]"
                                                confirmationText="{{ $volume['name'] }}"
                                                confirmationLabel="Confirm by entering the volume name"
                                                shortConfirmationLabel="Volume" step2ButtonText="Delete volume"
                                                isErrorButton :confirmWithPassword="false">
                                                <x-slot:trigger>
                                                    <x-ui.button variant="ghost" square size="sm" danger label="Delete {{ $volume['name'] }}">
                                                        <x-reicon name="trash" variant="duotone" class="size-4" />
                                                    </x-ui.button>
                                                </x-slot:trigger>
                                            </x-modal-confirmation>
                                        @endcan
                                    @endif
                                </x-ui.table.actions>
                                <x-slot:details>
                                    <div class="col-start-1 col-end-[-1] min-w-0 pt-1 pb-4 pl-5" data-volume-details>
                                        <div class="overflow-hidden rounded-lg border border-neutral-200 dark:border-white/[0.07]">
                                            <div class="grid grid-cols-2 gap-4 border-b border-neutral-100 px-4 py-3 last:border-b-0 sm:grid-cols-4 dark:border-white/[0.05]">
                                                <div class="min-w-0"><p class="{{ $factLabel }}">Driver</p><p class="{{ $fact }}">{{ $volume['driver'] ?: 'Unknown' }}</p></div>
                                                <div class="min-w-0"><p class="{{ $factLabel }}">Size</p><p class="{{ $fact }}">{{ $volume['size'] ?? 'Unknown' }}</p></div>
                                                <div class="min-w-0"><p class="{{ $factLabel }}">Created</p><p class="{{ $fact }}">
                                                    @if ($volume['created_at'])<x-ui.time :datetime="\Illuminate\Support\Carbon::createFromTimestamp($volume['created_at'])" />@else Unknown @endif
                                                </p></div>
                                                <div class="min-w-0"><p class="{{ $factLabel }}">Path in the resource</p><p class="{{ $fact }}">{{ $volume['resource']['path'] ?? 'None' }}</p></div>
                                            </div>
                                            <div class="relative border-b border-neutral-100 px-4 py-3 last:border-b-0 dark:border-white/[0.05]">
                                                <p class="{{ $factLabel }}">Location on the server</p>
                                                <x-copy-button :value="$volume['mountpoint']" label="Copy location" class="absolute top-2 right-2" />
                                                <p class="{{ $fact }} pr-8">{{ $volume['mountpoint'] }}</p>
                                            </div>
                                            <div class="border-b border-neutral-100 px-4 py-3 last:border-b-0 dark:border-white/[0.05]">
                                                <p class="{{ $factLabel }} mb-1.5">Mounted by</p>
                                                @forelse ($volume['containers'] as $mount)
                                                    <p class="flex min-w-0 gap-2 text-[13px]"><span class="shrink-0 text-neutral-900 dark:text-fg">{{ $mount['container'] }}</span><span class="truncate text-neutral-500 dark:text-fg-dim">at {{ $mount['path'] }}</span></p>
                                                @empty
                                                    <p class="text-[13px] text-neutral-500 dark:text-fg-dim">No container mounts this volume.</p>
                                                @endforelse
                                            </div>
                                            @if ($volume['labels'] !== [])
                                                <div class="border-b border-neutral-100 px-4 py-3 last:border-b-0 dark:border-white/[0.05]">
                                                    <p class="{{ $factLabel }} mb-1.5">Labels</p>
                                                    @foreach ($volume['labels'] as $labelKey => $labelValue)
                                                        <p class="flex min-w-0 gap-2 text-[13px]"><span class="shrink-0 text-neutral-900 dark:text-fg">{{ $labelKey }}</span><span class="truncate text-neutral-500 dark:text-fg-dim" title="{{ $labelValue }}">{{ $labelValue }}</span></p>
                                                    @endforeach
                                                </div>
                                            @endif
                                        </div>
                                    </div>
                                </x-slot:details>
                            </x-ui.table.row>
                        @endforeach
                        <x-slot:footer>
                            <x-table-pagination :from="$rows->firstItem()" :to="$rows->lastItem()" :total="$rows->total()"
                                :current-page="$rows->currentPage()" :last-page="$rows->lastPage()"
                                wire-target="previousPage,nextPage,perPage" previous-action="previousPage" next-action="nextPage">
                                <x-slot:pageSize>
                                    <x-page-size-select model="perPage" livewire storage-key="coolify.page-size.server-volumes" />
                                </x-slot:pageSize>
                            </x-table-pagination>
                        </x-slot:footer>
                    </x-ui.table>
                @endif
            </x-ui.section>

        </div>
    </div>
</div>
