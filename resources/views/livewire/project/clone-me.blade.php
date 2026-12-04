<div>
    <x-slot:title>{{ data_get_str($project, 'name')->limit(10) }} > Clone | Coolify</x-slot>
    <div class="w-full max-w-none">
        <header class="mb-5">
            <h1 class="truncate text-[24px]! leading-7! font-semibold! tracking-tight!">{{ $environment->name }}</h1>
            <p class="mt-1 text-[13px] text-neutral-500 dark:text-fg-dim">
                Clone this environment inside {{ $project->name }}
            </p>
        </header>

        <div class="flex flex-col gap-6">
        <x-ui.section title="Clone environment"
            :description="'Copy every resource from '.e($environment->name).' to a new project or environment.'">
            <div class="max-w-md">
                <x-forms.input required id="newName" label="New name" />
            </div>
            <div class="mt-4 max-w-md">
                <x-forms.checkbox id="cloneVolumeData" live label="Clone volume data"
                    helper="Copies the data of the persistent volumes to the clones. Running source resources are stopped while the data is copied and started again afterwards." />
            </div>
        </x-ui.section>

        @php
            $destinationCount = $servers->sum(
                fn ($server) => $server->destinations()->count()
            );
            $resourceCount = $environment->applications->count()
                + $environment->databases()->count()
                + $environment->services->count();
        @endphp
        <x-ui.section title="Destination"
            description="Choose the server and Docker network that will receive the cloned resources.">
            <x-ui.table :collapse="false" label="Destinations">
                <x-slot:head class="clone-destinations-table-grid">
                    <x-ui.table.th><span class="sr-only">Selected</span></x-ui.table.th>
                    <x-ui.table.th>Server</x-ui.table.th>
                    <x-ui.table.th>Network</x-ui.table.th>
                </x-slot:head>
                @foreach ($servers->sortBy('id') as $server)
                    @foreach ($server->destinations() as $destination)
                        <x-ui.table.row clickable :active="$selectedDestination === $destination->uuid"
                            wire:click="selectServer('{{ $server->id }}', '{{ $destination->uuid }}')"
                            class="clone-destinations-table-grid">
                            <x-ui.table.cell>
                                <span @class([
                                    'flex size-4 items-center justify-center rounded-full border',
                                    'border-coollabs bg-coollabs text-white dark:border-brand dark:bg-brand dark:text-white' => $selectedDestination === $destination->uuid,
                                    'border-neutral-300 dark:border-white/[0.15]' => $selectedDestination !== $destination->uuid,
                                ])>
                                    @if ($selectedDestination === $destination->uuid)
                                        <span class="size-1.5 rounded-full bg-current"></span>
                                    @endif
                                </span>
                            </x-ui.table.cell>
                            <x-ui.table.cell class="truncate text-[12px] font-semibold text-black dark:text-fg">
                                {{ $server->name }}
                            </x-ui.table.cell>
                            <x-ui.table.cell class="truncate font-mono text-[11px] text-neutral-600 dark:text-fg-dim">
                                {{ $destination->name }}
                            </x-ui.table.cell>
                        </x-ui.table.row>
                    @endforeach
                @endforeach
                <x-slot:footer>
                    <span class="text-[11px] text-neutral-500 dark:text-fg-faint">
                        {{ $destinationCount }} {{ Str::plural('destination', $destinationCount) }}
                    </span>
                </x-slot:footer>
            </x-ui.table>
        </x-ui.section>

        <x-ui.section title="Resources"
            :description="$resourceCount.' '.Str::plural('resource', $resourceCount).' will be cloned.'">
            <x-ui.table :collapse="false" label="Resources">
                <x-slot:head class="clone-resources-table-grid">
                    <x-ui.table.th>Name</x-ui.table.th>
                    <x-ui.table.th>Type</x-ui.table.th>
                    <x-ui.table.th>Description</x-ui.table.th>
                </x-slot:head>
                @foreach ([
                    ['Application', $environment->applications->sortBy('name')],
                    ['Database', $environment->databases()->sortBy('name')],
                    ['Service', $environment->services->sortBy('name')],
                ] as [$typeLabel, $items])
                    @foreach ($items as $item)
                        <x-ui.table.row class="clone-resources-table-grid">
                            <x-ui.table.cell class="truncate text-[12px] font-semibold text-black dark:text-fg">
                                {{ $item->name }}
                            </x-ui.table.cell>
                            <x-ui.table.cell><x-status-badge :status="$typeLabel" type="neutral" /></x-ui.table.cell>
                            <x-ui.table.cell class="truncate text-[11px] text-neutral-600 dark:text-fg-dim">
                                {{ $item->description ?: '-' }}
                            </x-ui.table.cell>
                        </x-ui.table.row>
                    @endforeach
                @endforeach
                <x-slot:footer>
                    <span class="text-[11px] text-neutral-500 dark:text-fg-faint">
                        {{ $resourceCount }} {{ Str::plural('resource', $resourceCount) }}
                    </span>
                </x-slot:footer>
            </x-ui.table>
            <div
                class="flex flex-col gap-2 sm:flex-row sm:justify-end mt-3">
                @if ($cloneVolumeData)
                    @foreach (['environment' => 'Clone to environment', 'project' => 'Clone to project'] as $cloneType => $cloneLabel)
                        <div wire:key="clone-with-volume-data-{{ $cloneType }}">
                            <x-modal-confirmation title="Clone with volume data?" submitAction="clone('{{ $cloneType }}')"
                                :ignoreWire="false" :confirmWithText="false" :confirmWithPassword="false"
                                :step2ButtonText="$cloneLabel"
                                warningMessage="Running source resources are unavailable while their volume data is copied."
                                :actions="[
                                    'Running source resources are stopped while their volume data is copied.',
                                    'They are started again after the copy, also when the copy fails.',
                                ]">
                                <x-slot:trigger>
                                    <x-forms.button isHighlighted :disabled="! filled($selectedDestination)">
                                        {{ $cloneLabel }}
                                    </x-forms.button>
                                </x-slot:trigger>
                            </x-modal-confirmation>
                        </div>
                    @endforeach
                @else
                    <x-forms.button isHighlighted wire:click="clone('environment')"
                        :disabled="! filled($selectedDestination)">
                        Clone to environment
                    </x-forms.button>
                    <x-forms.button isHighlighted wire:click="clone('project')"
                        :disabled="! filled($selectedDestination)">
                        Clone to project
                    </x-forms.button>
                @endif
            </div>
        </x-ui.section>
        </div>
    </div>
</div>
