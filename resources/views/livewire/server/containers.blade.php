<div>
    <x-slot:title>
        {{ data_get_str($server, 'name')->limit(10) }} > Containers | Coolify
    </x-slot>

    <livewire:server.navbar :server="$server" />

    <div class="server-settings-workspace application-settings-workspace mt-4 grid w-full max-w-none min-w-0 gap-8 lg:mt-0 xl:grid-cols-[210px_minmax(0,1fr)] xl:gap-8">
        <x-server.sidebar :server="$server" activeMenu="containers" />
        <div class="application-settings-form min-w-0 w-full" wire:init="loadContainers">
            <x-ui.section id="server-containers-section" title="Containers"
                info="All Docker containers on this server. Coolify controls the managed ones from their resource.">
                <x-slot:actions>
                    <x-table.search pill duotone placeholder="Search by name, ID or image" wire:model.live.debounce.300ms="search" />
                    <x-ui.button size="sm" square label="Refresh" wire:click="refreshContainers" wire:loading.attr="disabled" wire:target="refreshContainers">
                        <x-reicon name="refresh" variant="duotone" class="size-4" wire:loading.class="animate-spin" wire:target="refreshContainers" />
                    </x-ui.button>
                    <x-canvas-view-toggle :views="['list' => ['List view', 'unordered-list']]"
                        :list-url="route('server.containers', ['server_uuid' => $server->uuid])"
                        :canvas-url="route('server.containers.canvas', ['server_uuid' => $server->uuid])" />
                </x-slot:actions>

                @if (! $loaded)
                    <x-ui.empty size="sm" icon="box2" title="Loading containers" description="Reading them from Docker on this server." />
                @elseif ($rows->total() === 0)
                    <x-ui.empty size="sm" icon="box2" :title="trim($search) !== '' ? 'No matching containers' : 'No containers'"
                        :description="trim($search) !== '' ? 'Try another name or clear the search.' : 'Docker has no containers on this server.'" />
                @else
                    <x-ui.table label="Containers" columns="minmax(12rem,1.2fr) 8.5rem minmax(12rem,1.4fr) 10.5rem 7rem 4.5rem" min-width="880px"
                        class="transition-opacity" wire:loading.class="opacity-50 pointer-events-none" wire:target="setSort,search,previousPage,nextPage,perPage">
                        <x-slot:head>
                            <x-ui.table.th><x-ui.table.sort label="Name" asc="name_asc" desc="name_desc" action="setSort" :current="$sort" /></x-ui.table.th>
                            <x-ui.table.th><x-ui.table.sort label="ID" asc="id_asc" desc="id_desc" action="setSort" :current="$sort" /></x-ui.table.th>
                            <x-ui.table.th><x-ui.table.sort label="Image" asc="image_asc" desc="image_desc" action="setSort" :current="$sort" /></x-ui.table.th>
                            <x-ui.table.th><x-ui.table.sort label="Type" asc="type_asc" desc="type_desc" action="setSort" :current="$sort" /></x-ui.table.th>
                            <x-ui.table.th><x-ui.table.sort label="Status" asc="state_asc" desc="state_desc" action="setSort" :current="$sort" /></x-ui.table.th>
                            <x-ui.table.th align="right">Actions</x-ui.table.th>
                        </x-slot:head>
                        @foreach ($rows as $container)
                            @php
                                $state = $container['state'];
                                $stateTone = match ($state) {
                                    'running' => 'success',
                                    'exited', 'dead' => 'error',
                                    'restarting', 'paused', 'removing' => 'warning',
                                    default => 'neutral',
                                };
                            @endphp
                            <x-ui.table.row wire:key="container-{{ $container['id'] }}">
                                <x-ui.table.cell class="truncate text-[12px] font-medium text-neutral-950 dark:text-fg" title="{{ $container['name'] }}">
                                    {{ $container['name'] }}
                                </x-ui.table.cell>
                                <x-ui.table.cell label="ID" class="truncate text-[12px] text-neutral-600 dark:text-fg-dim" title="{{ $container['id'] }}">
                                    {{ $container['id'] }}
                                </x-ui.table.cell>
                                <x-ui.table.cell label="Image" class="truncate text-[12px] text-neutral-600 dark:text-fg-dim" title="{{ $container['image'] }}">
                                    {{ $container['image'] }}
                                </x-ui.table.cell>
                                <x-ui.table.cell label="Type">
                                    <x-ui.badge variant="tag" dot :tone="$container['managed'] ? 'accent' : 'neutral'">{{ $container['type'] }}</x-ui.badge>
                                </x-ui.table.cell>
                                <x-ui.table.cell label="Status">
                                    <x-ui.badge variant="tag" dot :tone="$stateTone">{{ str($state)->headline() }}</x-ui.badge>
                                </x-ui.table.cell>
                                <x-ui.table.actions>
                                    @if (! $container['managed'] && in_array($state, ['running', 'exited', 'restarting'], true))
                                        @can('update', $server)
                                            @if ($state === 'running')
                                                <x-table.row-actions label="Container actions">
                                                    <x-table.row-action wire:click="restartContainer('{{ $container['id'] }}')" wire:key="restart-{{ $container['id'] }}">Restart</x-table.row-action>
                                                    <x-table.row-action wire:click="stopContainer('{{ $container['id'] }}')" wire:key="stop-{{ $container['id'] }}">Stop</x-table.row-action>
                                                </x-table.row-actions>
                                            @elseif ($state === 'exited')
                                                <x-ui.button variant="ghost" square size="sm" label="Start container" wire:click="startContainer('{{ $container['id'] }}')" wire:key="start-{{ $container['id'] }}">
                                                    <x-reicon name="play-circle" variant="duotone" class="size-4" />
                                                </x-ui.button>
                                            @else
                                                <x-ui.button variant="ghost" square size="sm" danger label="Stop container" wire:click="stopContainer('{{ $container['id'] }}')" wire:key="stop-restarting-{{ $container['id'] }}">
                                                    <x-reicon name="stop-circle" variant="duotone" class="size-4" />
                                                </x-ui.button>
                                            @endif
                                        @endcan
                                    @endif
                                </x-ui.table.actions>
                            </x-ui.table.row>
                        @endforeach
                        <x-slot:footer>
                            <x-table-pagination :from="$rows->firstItem()" :to="$rows->lastItem()" :total="$rows->total()"
                                :current-page="$rows->currentPage()" :last-page="$rows->lastPage()"
                                wire-target="previousPage,nextPage,perPage" previous-action="previousPage" next-action="nextPage">
                                <x-slot:pageSize>
                                    <x-page-size-select model="perPage" livewire storage-key="coolify.page-size.server-containers" />
                                </x-slot:pageSize>
                            </x-table-pagination>
                        </x-slot:footer>
                    </x-ui.table>
                @endif
            </x-ui.section>
        </div>
    </div>
</div>
