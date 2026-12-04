<div>
    <x-slot:title>Environment Variables | Coolify</x-slot>

    <x-shared-variables.layout>
        <div class="w-full" x-data="{
            search: '',
            viewMode: localStorage.getItem('shared-variables-environments-view') || 'grid',
            matches(values) {
                const query = this.search.trim().toLowerCase();
                return !query || values.some(value => String(value || '').toLowerCase().includes(query));
            }
        }">
            @if ($projects->isEmpty())
                <x-empty title="No environments" description="Environments that you can read show here. Create an environment to add environment-wide variables." icon-name="layers" />
            @else
                <x-shared-variables.view-controls label="environments" storage-key="shared-variables-environments-view" />

                <div x-cloak x-show="viewMode === 'grid'" class="flex flex-col gap-6">
                    @foreach ($projects as $project)
                        <section x-show="matches(@js([
                            $project->name,
                            $project->description,
                            ...$project->environments->flatMap(fn ($environment) => [$environment->name, $environment->description])->all(),
                        ]))">
                            <x-section-heading :title="$project->name" :subtitle="$project->description ?: 'Project environments'" />
                            @if ($project->environments->isEmpty())
                                <x-empty title="No environments in this project." size="sm" />
                            @else
                                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                                    @foreach ($project->environments as $environment)
                                        <x-ui.card x-show="matches({{ Js::from([$environment->name, $environment->description, $project->name]) }})"
                                            :name="$environment->name" :description="$environment->description" icon="layers"
                                            :href="route('shared-variables.environment.show', ['project_uuid' => $project->uuid, 'environment_uuid' => $environment->uuid])" />
                                    @endforeach
                                </div>
                            @endif
                        </section>
                    @endforeach
                </div>

                <x-ui.table x-show="viewMode === 'list'" columns="1rem minmax(0,1fr) auto" :collapse="false" label="Environments">
                    @foreach ($projects as $project)
                        @foreach ($project->environments as $environment)
                            <x-ui.table.row x-show="matches({{ Js::from([$environment->name, $environment->description, $project->name]) }})"
                                :href="route('shared-variables.environment.show', ['project_uuid' => $project->uuid, 'environment_uuid' => $environment->uuid])">
                                <x-ui.table.cell><x-reicon name="layers" class="size-4 text-neutral-500 dark:text-fg-dim" /></x-ui.table.cell>
                                <x-ui.table.cell class="min-w-0"><div class="truncate text-[13px] font-medium">{{ $environment->name }}</div><div class="truncate text-[11px] text-neutral-500 dark:text-fg-faint">{{ $environment->description }}</div></x-ui.table.cell>
                                <x-ui.table.cell class="text-[11px] text-neutral-500 dark:text-fg-dim">{{ $project->name }}</x-ui.table.cell>
                            </x-ui.table.row>
                        @endforeach
                    @endforeach
                </x-ui.table>
            @endif
        </div>
    </x-shared-variables.layout>
</div>
