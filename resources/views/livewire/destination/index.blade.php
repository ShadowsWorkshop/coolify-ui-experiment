<div class="application-settings-form w-full">
    <x-slot:title>
        Destinations | Coolify
    </x-slot>

    <header class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div class="min-w-0">
            <h1 class="truncate text-[24px]! leading-7! font-semibold! tracking-tight!">Destinations</h1>
            <p class="mt-1 text-[13px] text-neutral-500 dark:text-fg-dim">
                {{ $destinations->count() }} {{ Str::plural('network endpoint', $destinations->count()) }}
            </p>
        </div>
        @if ($servers->count() > 0)
            @can('createAnyResource')
                <div class="w-fit shrink-0">
                    <x-modal-input title="New Destination">
                        <x-slot:content>
                            <x-ui.button variant="primary">
                                <x-ui.icon name="plus" :size="14" />
                                New destination
                            </x-ui.button>
                        </x-slot:content>
                        <livewire:destination.new.docker />
                    </x-modal-input>
                </div>
            @endcan
        @endif
    </header>

    @if ($destinations->isEmpty())
        <x-empty title="No destinations yet"
            description="Add a Docker network endpoint to choose where your resources are deployed."
            icon-name="destinations" />
    @else
        @php
            $items = $destinations->map(fn ($destination) => [
                'name' => $destination->name,
                'server' => $destination->server->name,
                'type' => $destination->getMorphClass() === 'App\\Models\\SwarmDocker' ? 'Docker Swarm' : 'Standalone Docker',
            ])->values();
        @endphp
        <div x-data="{
            search: '',
            viewMode: localStorage.getItem('coolify-destinations-view') || 'table',
            items: @js($items),
            get filteredItems() {
                const query = this.search.trim().toLowerCase();
                if (!query) return this.items;
                return this.items.filter(item => Object.values(item).some(value => String(value || '').toLowerCase().includes(query)));
            },
            matches(values) {
                const query = this.search.trim().toLowerCase();
                return !query || values.some(value => String(value || '').toLowerCase().includes(query));
            },
            setViewMode(mode) {
                this.viewMode = mode;
                localStorage.setItem('coolify-destinations-view', mode);
            }
        }">
            @include('livewire.shared.list-search-controls', ['placeholder' => 'Search destinations'])

        <div x-cloak x-show="viewMode === 'grid'" class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ($destinations as $destination)
                @php($isSwarm = $destination->getMorphClass() === 'App\Models\SwarmDocker')
                <x-ui.card x-show="matches({{ Js::from([$destination->name, $destination->server->name, $isSwarm ? 'Docker Swarm' : 'Standalone Docker']) }})"
                    :name="$destination->name" :description="$destination->server->name" icon="destinations"
                    :href="route('destination.show', ['destination_uuid' => data_get($destination, 'uuid')])">
                    <x-slot:pinned>
                        @if ($isSwarm)
                            <x-status-badge label="Docker Swarm" type="warning" />
                        @else
                            <x-status-badge label="Standalone Docker" type="success" />
                        @endif
                    </x-slot:pinned>
                </x-ui.card>
            @endforeach
        </div>
        <x-ui.table x-show="viewMode === 'table'" columns="minmax(0,1fr) minmax(10rem,.7fr) 10rem" min-width="620px" label="Destinations">
            <x-slot:head>
                <x-ui.table.th>Destination</x-ui.table.th>
                <x-ui.table.th>Server</x-ui.table.th>
                <x-ui.table.th>Type</x-ui.table.th>
            </x-slot:head>
            @foreach ($destinations as $destination)
                @php($isSwarm = $destination->getMorphClass() === 'App\Models\SwarmDocker')
                <x-ui.table.row x-show="matches({{ Js::from([$destination->name, $destination->server->name, $isSwarm ? 'Docker Swarm' : 'Standalone Docker']) }})"
                    :href="route('destination.show', ['destination_uuid' => $destination->uuid])">
                    <x-ui.table.cell label="Destination" class="truncate font-semibold text-black dark:text-fg">{{ $destination->name }}</x-ui.table.cell>
                    <x-ui.table.cell label="Server" class="truncate text-neutral-500 dark:text-fg-dim">{{ $destination->server->name }}</x-ui.table.cell>
                    <x-ui.table.cell label="Type"><x-status-badge :label="$isSwarm ? 'Docker Swarm' : 'Standalone Docker'" :type="$isSwarm ? 'warning' : 'success'" /></x-ui.table.cell>
                </x-ui.table.row>
            @endforeach
        </x-ui.table>
        @include('livewire.shared.list-search-empty', ['label' => 'destinations'])
        </div>
    @endif
</div>
