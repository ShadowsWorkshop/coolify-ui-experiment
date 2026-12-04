<div>
    <x-slot:title>
        {{ $destination->name }} Resources | Coolify
    </x-slot>

    <x-dashboard.navbar section="destination" :parameters="['destination_uuid' => $destination->uuid]"
        :title="$destination->name" subtitle="Applications, databases, and services on this network"
        :mobileTitleOnly="true" />

    <section class="application-settings-workspace mt-4 w-full max-w-none lg:mt-0">
        <div class="grid min-w-0 gap-8 xl:grid-cols-[210px_minmax(0,1fr)] xl:gap-8">
            @include('livewire.destination.sidebar', ['destination' => $destination])

            <div class="min-w-0">
                <div x-data="{ search: '' }" class="application-settings-form">
                    <x-application.settings-section title="Resources"
                        description="Applications, databases, and services connected to this Docker network.">
                        @if (count($resources) > 0)
                            <x-slot:actions>
                                <x-table.search pill placeholder="Search resources" x-model.debounce.150ms="search" />
                            </x-slot:actions>
                        @endif
                        @if (count($resources) === 0)
                            <x-empty title="No resources use this destination"
                                description="Resources will appear here after they are deployed to this network."
                                icon-name="destinations" size="sm" />
                        @else
                            <x-ui.table columns="minmax(10rem,.8fr) minmax(10rem,.8fr) minmax(12rem,1fr) 8rem" min-width="680px" label="Resources">
                                <x-slot:head>
                                    <x-ui.table.th>Project</x-ui.table.th>
                                    <x-ui.table.th>Environment</x-ui.table.th>
                                    <x-ui.table.th>Resource</x-ui.table.th>
                                    <x-ui.table.th>Type</x-ui.table.th>
                                </x-slot:head>
                                @foreach ($resources as $row)
                                    <x-ui.table.row :href="$row['url'] ?: null"
                                        wire:key="destination-resource-{{ $row['type'] }}-{{ $row['uuid'] }}"
                                        x-show="search === '' || '{{ addslashes($row['search']) }}'.includes(search.toLowerCase())">
                                        <x-ui.table.cell label="Project" class="truncate text-neutral-500 dark:text-fg-dim">{{ $row['project'] }}</x-ui.table.cell>
                                        <x-ui.table.cell label="Environment" class="truncate text-neutral-500 dark:text-fg-dim">{{ $row['environment'] }}</x-ui.table.cell>
                                        <x-ui.table.cell label="Resource" class="truncate font-medium text-black dark:text-fg">{{ $row['name'] }}</x-ui.table.cell>
                                        <x-ui.table.cell label="Type" class="text-neutral-500 dark:text-fg-dim">{{ ucfirst($row['type']) }}</x-ui.table.cell>
                                    </x-ui.table.row>
                                @endforeach
                            </x-ui.table>
                        @endif
                    </x-application.settings-section>
                </div>
            </div>
        </div>
    </section>
</div>
