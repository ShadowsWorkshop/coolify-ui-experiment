<div wire:init="load">
    <x-slot:title>
        {{ data_get_str($server, 'name')->limit(10) }} > Images | Coolify
    </x-slot>

    <livewire:server.navbar :server="$server" />

    <div
        class="server-settings-workspace application-settings-workspace mt-4 grid w-full max-w-none min-w-0 gap-8 lg:mt-0 xl:grid-cols-[210px_minmax(0,1fr)] xl:gap-8">
        <x-server.sidebar :server="$server" activeMenu="docker-images" />

        <div class="application-settings-form w-full min-w-0">
            @php
                $factLabel = 'text-[11px] font-medium text-neutral-500 dark:text-fg-dim';
                $fact = 'mt-0.5 truncate text-[13px] text-neutral-900 dark:text-fg';
                $cell = 'truncate text-[12px] text-neutral-600 dark:text-fg-dim';
                $stateTone = fn (string $state) => match ($state) { 'running' => 'success', 'exited', 'dead' => 'error', 'restarting', 'paused' => 'warning', default => 'neutral' };
            @endphp
            <x-ui.section id="server-docker-images-section" title="Images"
                info="Docker images stored on this server and the containers that use them. An image that no container uses can be deleted. Open a row for the details.">
                @if ($usage)
                    <x-slot:badges>
                        <x-ui.badge variant="tag">Total {{ $usage['size'] }}</x-ui.badge>
                        <x-ui.badge variant="tag" tone="warning">Reclaimable {{ $usage['reclaimable'] }}</x-ui.badge>
                    </x-slot:badges>
                @endif
                <x-slot:actions>
                    <x-table.search pill duotone placeholder="Search by repository, tag or ID" wire:model.live.debounce.300ms="search" />
                    <x-ui.button size="sm" square label="Refresh" wire:click="refreshImages" wire:loading.attr="disabled" wire:target="refreshImages">
                        <x-reicon name="refresh" variant="duotone" class="size-4" wire:loading.class="animate-spin" wire:target="refreshImages" />
                    </x-ui.button>
                </x-slot:actions>

                @if (! $loaded)
                    <x-ui.empty size="sm" icon="layers" title="Loading images" description="Reading them from Docker on this server." />
                @elseif ($visibleImages->total() === 0)
                    <x-ui.empty size="sm" icon="layers" :title="trim($search) !== '' ? 'No matching images' : 'No images'"
                        :description="trim($search) !== '' ? 'Try another repository, tag or ID, or clear the search.' : 'Images pulled or built on this server show here.'" />
                @else
                    <x-ui.table label="Docker images" class="transition-opacity" min-width="900px"
                        wire:loading.class="opacity-50 pointer-events-none" wire:target="setSort,search,previousPage,nextPage,perPage"
                        columns="minmax(12rem,1.6fr) minmax(6rem,0.8fr) 8rem 7rem 5.5rem minmax(9rem,1fr) 4.5rem">
                        <x-slot:head>
                            <x-ui.table.th class="pl-5"><x-ui.table.sort label="Repository" asc="repository_asc" desc="repository_desc" action="setSort" :current="$sort" /></x-ui.table.th>
                            <x-ui.table.th><x-ui.table.sort label="Tag" asc="tag_asc" desc="tag_desc" action="setSort" :current="$sort" /></x-ui.table.th>
                            <x-ui.table.th><x-ui.table.sort label="Image ID" asc="id_asc" desc="id_desc" action="setSort" :current="$sort" /></x-ui.table.th>
                            <x-ui.table.th><x-ui.table.sort label="Created" asc="created_asc" desc="created_desc" first="desc" action="setSort" :current="$sort" /></x-ui.table.th>
                            <x-ui.table.th align="right"><x-ui.table.sort label="Size" asc="size_asc" desc="size_desc" first="desc" action="setSort" :current="$sort" /></x-ui.table.th>
                            <x-ui.table.th><x-ui.table.sort label="Used by" asc="used_asc" desc="used_desc" action="setSort" :current="$sort" /></x-ui.table.th>
                            <x-ui.table.th align="right">Actions</x-ui.table.th>
                        </x-slot:head>
                        @foreach ($visibleImages as $image)
                            <x-ui.table.row wire:key="image-{{ $image['reference'] }}" data-image="{{ $image['reference'] }}">
                                {{-- The chevron sits in the 20px gutter, as in Recent activity of the server Overview. --}}
                                <x-ui.table.cell class="relative min-w-0 pl-5 text-[12px] font-medium text-neutral-950 dark:text-fg" title="{{ $image['repository'] }}">
                                    <x-reicon name="chevron-down" ::class="open ? 'opacity-70' : '-rotate-90 opacity-30'" class="absolute top-1/2 left-0 size-3 -translate-y-1/2 transition-transform" />
                                    <span class="block truncate">{{ $image['dangling'] ? 'Untagged image' : $image['repository'] }}</span>
                                </x-ui.table.cell>
                                <x-ui.table.cell label="Tag" class="{{ $cell }}">{{ $image['dangling'] ? '–' : $image['tag'] }}</x-ui.table.cell>
                                <x-ui.table.cell label="Image ID" class="{{ $cell }}">{{ $image['short_id'] }}</x-ui.table.cell>
                                <x-ui.table.cell label="Created" class="{{ $cell }}" title="{{ $image['created_full'] ?? '' }}">{{ $image['created'] }}</x-ui.table.cell>
                                <x-ui.table.cell label="Size" class="{{ $cell }} text-right">{{ $image['size'] }}</x-ui.table.cell>
                                <x-ui.table.cell label="Used by" class="{{ $cell }}" title="{{ implode(', ', $image['containers']) }}">
                                    @if ($image['containers'] === [])
                                        <x-ui.badge variant="tag" dot tone="warning">Unused</x-ui.badge>
                                    @else
                                        {{ implode(', ', $image['containers']) }}
                                    @endif
                                </x-ui.table.cell>
                                <x-ui.table.actions>
                                    @if ($image['containers'] === [])
                                        @can('update', $server)
                                            <x-modal-confirmation title="Delete Docker image?"
                                                submitAction="delete('{{ $image['reference'] }}')" :actions="[
                                                    'Delete ' . $image['reference'] . ' from this server.',
                                                    'It has to be pulled or built again before it can be used.',
                                                ]"
                                                confirmationText="{{ $image['reference'] }}"
                                                confirmationLabel="Confirm by entering the image reference"
                                                shortConfirmationLabel="Image" step2ButtonText="Delete image"
                                                isErrorButton :confirmWithPassword="false">
                                                <x-slot:trigger>
                                                    <x-ui.button variant="ghost" square size="sm" danger label="Delete {{ $image['reference'] }}">
                                                        <x-reicon name="trash" variant="duotone" class="size-4" />
                                                    </x-ui.button>
                                                </x-slot:trigger>
                                            </x-modal-confirmation>
                                        @endcan
                                    @endif
                                </x-ui.table.actions>
                                <x-slot:details>
                                    <div class="col-start-1 col-end-[-1] min-w-0 pt-1 pb-4 pl-5" data-image-details>
                                        <div class="overflow-hidden rounded-lg border border-neutral-200 dark:border-white/[0.07]">
                                            <div class="grid grid-cols-2 gap-4 border-b border-neutral-100 px-4 py-3 last:border-b-0 sm:grid-cols-4 dark:border-white/[0.05]">
                                                <div class="min-w-0"><p class="{{ $factLabel }}">Platform</p><p class="{{ $fact }}">{{ ($image['platform'] ?? '') ?: 'Unknown' }}</p></div>
                                                <div class="min-w-0"><p class="{{ $factLabel }}">Size</p><p class="{{ $fact }}">{{ $image['size'] }}</p></div>
                                                <div class="min-w-0"><p class="{{ $factLabel }}">Created</p><p class="{{ $fact }}">{{ $image['created_full'] ?? $image['created'] }}</p></div>
                                                <div class="min-w-0"><p class="{{ $factLabel }}">Labels</p><p class="{{ $fact }}">{{ count($image['labels'] ?? []) }}</p></div>
                                            </div>
                                            <div class="relative border-b border-neutral-100 px-4 py-3 last:border-b-0 dark:border-white/[0.05]">
                                                <p class="{{ $factLabel }}">Image ID</p>
                                                <x-copy-button :value="$image['id']" label="Copy image ID" class="absolute top-2 right-2" />
                                                <p class="{{ $fact }} pr-8">{{ $image['id'] }}</p>
                                            </div>
                                            @foreach ($image['digests'] ?? [] as $digest)
                                                <div class="relative border-b border-neutral-100 px-4 py-3 last:border-b-0 dark:border-white/[0.05]">
                                                    <p class="{{ $factLabel }}">Digest</p>
                                                    <x-copy-button :value="$digest" label="Copy digest" class="absolute top-2 right-2" />
                                                    <p class="{{ $fact }} pr-8">{{ $digest }}</p>
                                                </div>
                                            @endforeach
                                            <div class="border-b border-neutral-100 px-4 py-3 last:border-b-0 dark:border-white/[0.05]" data-row-ignore>
                                                <p class="{{ $factLabel }} mb-1.5">Used by</p>
                                                <x-ui.table label="Containers of {{ $image['reference'] }}" columns="minmax(12rem,1fr) 8rem">
                                                    <x-slot:head>
                                                        <x-ui.table.th>Container</x-ui.table.th>
                                                        <x-ui.table.th>Status</x-ui.table.th>
                                                    </x-slot:head>
                                                    @forelse ($image['container_states'] ?? [] as $containerName => $containerState)
                                                        <x-ui.table.row wire:key="image-{{ $image['reference'] }}-{{ $containerName }}">
                                                            <x-ui.table.cell class="truncate text-[12px] font-medium text-neutral-950 dark:text-fg">{{ $containerName }}</x-ui.table.cell>
                                                            <x-ui.table.cell label="Status"><x-ui.badge variant="tag" dot :tone="$stateTone($containerState)">{{ str($containerState)->headline() }}</x-ui.badge></x-ui.table.cell>
                                                        </x-ui.table.row>
                                                    @empty
                                                        <x-ui.table.empty text="No container uses this image." />
                                                    @endforelse
                                                </x-ui.table>
                                            </div>
                                            @if (($image['labels'] ?? []) !== [])
                                                <div class="border-b border-neutral-100 px-4 py-3 last:border-b-0 dark:border-white/[0.05]">
                                                    <p class="{{ $factLabel }} mb-1.5">Labels</p>
                                                    @foreach ($image['labels'] as $labelKey => $labelValue)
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
                            <x-table-pagination :from="$visibleImages->firstItem()" :to="$visibleImages->lastItem()"
                                :total="$visibleImages->total()" :current-page="$visibleImages->currentPage()"
                                :last-page="$visibleImages->lastPage()" wire-target="previousPage,nextPage,perPage"
                                previous-action="previousPage" next-action="nextPage">
                                <x-slot:pageSize>
                                    <x-page-size-select model="perPage" livewire storage-key="coolify.page-size.server-docker-images" />
                                </x-slot:pageSize>
                            </x-table-pagination>
                        </x-slot:footer>
                    </x-ui.table>
                @endif
            </x-ui.section>
        </div>
    </div>
</div>
