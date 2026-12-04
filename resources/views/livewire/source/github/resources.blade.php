            <div x-data="{ search: '' }" class="application-settings-form">
                <x-application.settings-section title="Resources"
                    description="Applications currently using this GitHub App.">
                    @if ($applications->isEmpty())
                        <x-empty title="No resources use this source"
                            description="Applications will appear here after this GitHub App is selected as their source."
                            icon-name="sources" size="sm" />
                    @else
                        <div class="mb-3">
                            <div class="w-full max-w-sm">
                                <x-ui.input type="search" icon="search" x-model.debounce.150ms="search"
                                    placeholder="Search resources" aria-label="Search resources" />
                            </div>
                        </div>
                        <x-ui.table columns="minmax(10rem,.8fr) minmax(10rem,.8fr) minmax(12rem,1fr) 8rem"
                            label="Resources" min-width="680px">
                            <x-slot:head>
                                <x-ui.table.th>Project</x-ui.table.th>
                                <x-ui.table.th>Environment</x-ui.table.th>
                                <x-ui.table.th>Resource</x-ui.table.th>
                                <x-ui.table.th>Type</x-ui.table.th>
                            </x-slot:head>
                            @foreach ($applications->sortBy('name', SORT_NATURAL) as $resource)
                                @php
                                    $projectName = (string) data_get($resource->project(), 'name');
                                    $environmentName = (string) data_get($resource, 'environment.name');
                                    $resourceName = (string) $resource->name;
                                    $resourceType = (string) str($resource->type())->headline();
                                    $searchValue = strtolower(
                                        $projectName.' '.$environmentName.' '.$resourceName.' '.$resourceType,
                                    );
                                @endphp
                                <x-ui.table.row :href="$resource->link()"
                                    x-show="search === '' || '{{ addslashes($searchValue) }}'.includes(search.toLowerCase())">
                                    <x-ui.table.cell label="Project" class="truncate text-neutral-500 dark:text-fg-dim">{{ $projectName }}</x-ui.table.cell>
                                    <x-ui.table.cell label="Environment" class="truncate text-neutral-500 dark:text-fg-dim">{{ $environmentName }}</x-ui.table.cell>
                                    <x-ui.table.cell label="Resource" class="truncate font-medium text-black dark:text-fg">{{ $resourceName }}</x-ui.table.cell>
                                    <x-ui.table.cell label="Type" class="text-neutral-500 dark:text-fg-dim">{{ $resourceType }}</x-ui.table.cell>
                                </x-ui.table.row>
                            @endforeach
                        </x-ui.table>
                    @endif
                </x-application.settings-section>
            </div>
