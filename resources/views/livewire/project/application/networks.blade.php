{{-- Container › Networks of an application (App\Livewire\Project\Application\Networks): the tables of Docker › Destinations. --}}
@php
    $cell = 'truncate text-[12px] text-neutral-600 dark:text-fg-dim';
    $chevron = 'absolute top-1/2 left-0 size-3 -translate-y-1/2 transition-transform';
    $server = $application->destination->server;
@endphp
<div class="flex w-full min-w-0 flex-col gap-6" wire:init="load">
    <x-ui.section id="application-networks-section" title="Networks"
        info="The Docker networks of this application's container. Containers on the same network reach each other by name. The first one is the network of its destination; added networks are joined at once and with each deployment.">
        <x-slot:actions>
            <x-ui.button size="sm" square label="Refresh" wire:click="load" wire:loading.attr="disabled" wire:target="load">
                <x-reicon name="refresh" variant="duotone" class="size-4" wire:loading.class="animate-spin" wire:target="load" />
            </x-ui.button>
        </x-slot:actions>
        <x-ui.table label="Networks" columns="minmax(12rem,1.3fr) 7rem 7rem minmax(8rem,1fr) 7rem" min-width="720px">
            <x-slot:head>
                <x-ui.table.th class="pl-5">Network</x-ui.table.th>
                <x-ui.table.th>Driver</x-ui.table.th>
                <x-ui.table.th>Containers</x-ui.table.th>
                <x-ui.table.th>Subnet</x-ui.table.th>
                <x-ui.table.th align="right">Actions</x-ui.table.th>
            </x-slot:head>
            @foreach ($attached as $row)
                @php $network = $row['network']; @endphp
                <x-ui.table.row wire:key="app-network-{{ $row['name'] }}" data-app-network="{{ $row['name'] }}">
                    <x-ui.table.cell class="relative flex min-w-0 items-center gap-2 pl-5">
                        @if ($network)<x-reicon name="chevron-down" ::class="open ? 'opacity-70' : '-rotate-90 opacity-30'" class="{{ $chevron }}" />@endif
                        <span class="truncate text-[12px] font-medium text-neutral-950 dark:text-fg">{{ $row['name'] }}</span>
                        @if ($row['main'])
                            <x-ui.badge variant="tag" title="The network of the destination. Every resource on this destination is on it.">Destination</x-ui.badge>
                        @endif
                        @if ($loaded && $network === null && ! $row['main'])
                            <x-ui.badge variant="tag" dot tone="error" title="Docker on {{ $server->name }} has no network with this name. Deployments skip it.">Missing</x-ui.badge>
                        @endif
                    </x-ui.table.cell>
                    <x-ui.table.cell label="Driver" class="{{ $cell }}">{{ $network['driver'] ?? '–' }}</x-ui.table.cell>
                    <x-ui.table.cell label="Containers" class="{{ $cell }}">{{ $network ? count($network['containers']) : '–' }}</x-ui.table.cell>
                    <x-ui.table.cell label="Subnet" class="{{ $cell }}">{{ ($network['subnet'] ?? '') ?: '–' }}</x-ui.table.cell>
                    <x-ui.table.actions>
                        @if (! $row['main'] && $canUpdate)
                            <x-ui.button size="sm" variant="ghost" data-row-ignore wire:click="removeNetwork('{{ $row['name'] }}')" wire:loading.attr="disabled" wire:target="removeNetwork">Remove</x-ui.button>
                        @endif
                    </x-ui.table.actions>
                    @if ($network)
                        <x-slot:details>@include('livewire.server.partials.network-details', ['network' => $network])</x-slot:details>
                    @endif
                </x-ui.table.row>
            @endforeach
        </x-ui.table>
    </x-ui.section>

    <x-ui.section id="application-other-networks-section" title="Other networks"
        info="The other Docker networks on {{ $server->name }}. Add one to put this application on it too, for example to reach a database of another stack. The networks of Docker itself (bridge, host, none) cannot be added.">
        @if (! $loaded)
            <x-ui.empty size="sm" icon="destinations" title="Loading networks" description="Reading them from Docker on {{ $server->name }}." />
        @elseif ($others->isEmpty())
            <x-ui.empty size="sm" icon="destinations" title="No other networks" description="This application is on every Docker network of {{ $server->name }}." />
        @else
            <x-ui.table label="Other networks" columns="minmax(12rem,1.3fr) 7rem 7rem minmax(8rem,1fr) 7rem" min-width="720px">
                <x-slot:head>
                    <x-ui.table.th class="pl-5">Network</x-ui.table.th>
                    <x-ui.table.th>Driver</x-ui.table.th>
                    <x-ui.table.th>Containers</x-ui.table.th>
                    <x-ui.table.th>Subnet</x-ui.table.th>
                    <x-ui.table.th align="right">Actions</x-ui.table.th>
                </x-slot:head>
                @foreach ($others as $network)
                    <x-ui.table.row wire:key="app-other-network-{{ $network['name'] }}" data-other-network="{{ $network['name'] }}">
                        <x-ui.table.cell class="relative flex min-w-0 items-center gap-2 pl-5">
                            <x-reicon name="chevron-down" ::class="open ? 'opacity-70' : '-rotate-90 opacity-30'" class="{{ $chevron }}" />
                            <span class="truncate text-[12px] font-medium text-neutral-950 dark:text-fg">{{ $network['name'] }}</span>
                        </x-ui.table.cell>
                        <x-ui.table.cell label="Driver" class="{{ $cell }}">{{ $network['driver'] }}</x-ui.table.cell>
                        <x-ui.table.cell label="Containers" class="{{ $cell }}">{{ count($network['containers']) }}</x-ui.table.cell>
                        <x-ui.table.cell label="Subnet" class="{{ $cell }}">{{ $network['subnet'] ?: '–' }}</x-ui.table.cell>
                        <x-ui.table.actions>
                            @if ($canUpdate)
                                <x-ui.button size="sm" data-row-ignore wire:click="addNetwork('{{ $network['name'] }}')" wire:loading.attr="disabled" wire:target="addNetwork">
                                    <x-reicon name="plus" class="size-3.5" /> Add
                                </x-ui.button>
                            @endif
                        </x-ui.table.actions>
                        <x-slot:details>@include('livewire.server.partials.network-details', ['network' => $network])</x-slot:details>
                    </x-ui.table.row>
                @endforeach
            </x-ui.table>
        @endif
    </x-ui.section>
</div>
