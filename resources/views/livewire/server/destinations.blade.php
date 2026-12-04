<div>
    <x-slot:title>
        {{ data_get_str($server, 'name')->limit(10) }} > Destinations | Coolify
    </x-slot>

    <livewire:server.navbar :server="$server" />

    @php
        $cell = 'truncate text-[12px] text-neutral-600 dark:text-fg-dim';
        $chevron = 'absolute top-1/2 left-0 size-3 -translate-y-1/2 transition-transform';
    @endphp

    <div
        class="server-settings-workspace application-settings-workspace mt-4 grid w-full max-w-none min-w-0 gap-8 lg:mt-0 xl:grid-cols-[210px_minmax(0,1fr)] xl:gap-8">
        <x-server.sidebar :server="$server" activeMenu="destinations" />

        <div class="flex w-full min-w-0 flex-col gap-6" @if ($server->isFunctional()) wire:init="load" @endif>
            @if ($server->isSwarm())
                <x-ui.notice tone="warning" title="Docker Swarm support is deprecated">
                    {{ config('deprecations.swarm') }}
                </x-ui.notice>
            @endif

            @if (! $server->isFunctional())
                <x-ui.section title="Destinations" info="The Docker networks that Coolify deploys resources to on this server.">
                    <x-ui.empty size="sm" title="Server validation required"
                        description="Validate this server before managing its destinations." icon="destinations" />
                </x-ui.section>
            @else
                <x-ui.section id="server-destinations-section" title="Destinations"
                    info="The Docker networks that Coolify deploys resources to on this server. Resources on the same destination can reach each other by name. Open a row for the details.">
                    <x-slot:actions>
                        <x-ui.button size="sm" square label="Refresh" wire:click="refreshNetworks" wire:loading.attr="disabled" wire:target="refreshNetworks">
                            <x-reicon name="refresh" variant="duotone" class="size-4" wire:loading.class="animate-spin" wire:target="refreshNetworks" />
                        </x-ui.button>
                        @can('update', $server)
                            <x-modal-input buttonTitle="Add destination" title="New destination">
                                <livewire:destination.new.docker :server_id="$server->id" />
                            </x-modal-input>
                        @endcan
                    </x-slot:actions>

                    @if ($destinations->isEmpty())
                        <x-ui.empty size="sm" icon="destinations" title="No destinations"
                            description="Add a destination, or add one of the Docker networks below." />
                    @else
                        <x-ui.table label="Destinations" columns="minmax(12rem,1.3fr) 10rem 6rem 6.5rem 6.5rem minmax(8rem,1fr) 4.5rem" min-width="880px">
                            <x-slot:head>
                                <x-ui.table.th class="pl-5">Network</x-ui.table.th>
                                <x-ui.table.th>Type</x-ui.table.th>
                                <x-ui.table.th>Driver</x-ui.table.th>
                                <x-ui.table.th>Resources</x-ui.table.th>
                                <x-ui.table.th>Containers</x-ui.table.th>
                                <x-ui.table.th>Subnet</x-ui.table.th>
                                <x-ui.table.th align="right">Actions</x-ui.table.th>
                            </x-slot:head>
                            @foreach ($destinations as $row)
                                @php
                                    $destination = $row['model'];
                                    $network = $row['network'];
                                @endphp
                                <x-ui.table.row wire:key="destination-{{ $destination->uuid }}" data-destination="{{ $destination->network }}">
                                    <x-ui.table.cell class="relative flex min-w-0 items-center gap-2 pl-5" title="{{ $destination->name }}">
                                        @if ($network)<x-reicon name="chevron-down" ::class="open ? 'opacity-70' : '-rotate-90 opacity-30'" class="{{ $chevron }}" />@endif
                                        <span class="truncate text-[12px] font-medium text-neutral-950 dark:text-fg">{{ $destination->network }}</span>
                                        {{-- Only when something is wrong: Docker has no network with this name. --}}
                                        @if ($loaded && $network === null)
                                            <x-ui.badge variant="tag" dot tone="error" title="Docker has no network with this name. Coolify creates it with the next deployment to it.">Missing</x-ui.badge>
                                        @endif
                                    </x-ui.table.cell>
                                    <x-ui.table.cell label="Type">
                                        <x-ui.badge variant="tag" dot tone="accent">{{ $row['swarm'] ? 'Docker Swarm' : 'Standalone Docker' }}</x-ui.badge>
                                    </x-ui.table.cell>
                                    <x-ui.table.cell label="Driver" class="{{ $cell }}">{{ $network['driver'] ?? '–' }}</x-ui.table.cell>
                                    <x-ui.table.cell label="Resources" class="{{ $cell }}">{{ $row['resources'] }}</x-ui.table.cell>
                                    <x-ui.table.cell label="Containers" class="{{ $cell }}">{{ $network ? count($network['containers']) : '–' }}</x-ui.table.cell>
                                    <x-ui.table.cell label="Subnet" class="{{ $cell }}">{{ $network['subnet'] ?? '–' }}</x-ui.table.cell>
                                    <x-ui.table.actions>
                                        <x-ui.button variant="ghost" square size="sm" label="Open {{ $destination->network }}" data-row-ignore
                                            :href="route('destination.show', ['destination_uuid' => $destination->uuid])" navigate>
                                            <x-reicon name="settings" variant="duotone" class="size-4" />
                                        </x-ui.button>
                                    </x-ui.table.actions>
                                    @if ($network)
                                        <x-slot:details>@include('livewire.server.partials.network-details', ['network' => $network])</x-slot:details>
                                    @endif
                                </x-ui.table.row>
                            @endforeach
                        </x-ui.table>
                    @endif
                </x-ui.section>

                <x-ui.section id="server-other-networks-section" title="Other destinations"
                    info="Docker networks on this server that are not a destination. Add one to deploy resources to it. The networks of Docker itself (bridge, host, none) cannot be added.">
                    @if (! $loaded)
                        <x-ui.empty size="sm" icon="destinations" title="Loading networks" description="Reading them from Docker on this server." />
                    @elseif ($others->isEmpty())
                        <x-ui.empty size="sm" icon="destinations" title="No other destinations" description="Every Docker network on this server is a destination." />
                    @else
                        <x-ui.table label="Other destinations" columns="minmax(12rem,1.3fr) 7.5rem 7rem minmax(8rem,1fr) 9rem" min-width="760px">
                            <x-slot:head>
                                <x-ui.table.th class="pl-5">Network</x-ui.table.th>
                                <x-ui.table.th>Driver</x-ui.table.th>
                                <x-ui.table.th>Containers</x-ui.table.th>
                                <x-ui.table.th>Subnet</x-ui.table.th>
                                <x-ui.table.th align="right">Actions</x-ui.table.th>
                            </x-slot:head>
                            @foreach ($others as $network)
                                <x-ui.table.row wire:key="network-{{ $network['name'] }}" data-network="{{ $network['name'] }}">
                                    <x-ui.table.cell class="relative flex min-w-0 items-center gap-2 pl-5">
                                        <x-reicon name="chevron-down" ::class="open ? 'opacity-70' : '-rotate-90 opacity-30'" class="{{ $chevron }}" />
                                        <span class="truncate text-[12px] font-medium text-neutral-950 dark:text-fg">{{ $network['name'] }}</span>
                                        @if ($network['system'])<x-ui.badge variant="tag">Docker</x-ui.badge>@endif
                                    </x-ui.table.cell>
                                    <x-ui.table.cell label="Driver" class="{{ $cell }}">{{ $network['driver'] }}</x-ui.table.cell>
                                    <x-ui.table.cell label="Containers" class="{{ $cell }}">{{ count($network['containers']) }}</x-ui.table.cell>
                                    <x-ui.table.cell label="Subnet" class="{{ $cell }}">{{ $network['subnet'] ?: '–' }}</x-ui.table.cell>
                                    <x-ui.table.actions>
                                        @if (! $network['system'])
                                            @can('update', $server)
                                                <x-ui.button size="sm" data-row-ignore wire:click="add('{{ $network['name'] }}')" wire:loading.attr="disabled" wire:target="add">
                                                    <x-reicon name="plus" class="size-3.5" /> Add
                                                </x-ui.button>
                                            @endcan
                                        @endif
                                    </x-ui.table.actions>
                                    <x-slot:details>@include('livewire.server.partials.network-details', ['network' => $network])</x-slot:details>
                                </x-ui.table.row>
                            @endforeach
                        </x-ui.table>
                    @endif
                </x-ui.section>
            @endif
        </div>
    </div>
</div>
