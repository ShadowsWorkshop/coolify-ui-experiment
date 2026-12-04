<div>
    <x-slot:title>Project Variables | Coolify</x-slot>

    <x-shared-variables.layout>
        <div class="w-full" x-data="{
            search: '',
            viewMode: localStorage.getItem('shared-variables-projects-view') || 'grid',
            matches(values) {
                const query = this.search.trim().toLowerCase();
                return !query || values.some(value => String(value || '').toLowerCase().includes(query));
            }
        }">
            @if ($projects->isEmpty())
                <x-empty title="No projects" description="Projects that you can read show here. Create a project to add project-wide variables."
                    icon-name="projects" />
            @else
                <x-shared-variables.view-controls label="projects" storage-key="shared-variables-projects-view" />

                <div x-cloak x-show="viewMode === 'grid'" class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    @foreach ($projects as $project)
                        @php($variableCount = $project->environment_variables()->count())
                        <x-ui.card x-show="matches({{ Js::from([$project->name, $project->description]) }})"
                            :name="$project->name" :description="$project->description"
                            :meta="$variableCount.' '.Str::plural('variable', $variableCount)"
                            :href="route('shared-variables.project.show', ['project_uuid' => $project->uuid])">
                            <x-slot:avatar>
                                @if ($project->icon_path)
                                    <img src="{{ project_icon_url($project) }}" alt="{{ $project->name }} icon"
                                        class="h-full w-full rounded-lg object-cover">
                                @else
                                    <x-reicon name="projects" class="size-4" />
                                @endif
                            </x-slot:avatar>
                        </x-ui.card>
                    @endforeach
                </div>

                <x-ui.table x-show="viewMode === 'list'" columns="1rem minmax(0,1fr) auto" :collapse="false" label="Projects">
                    @foreach ($projects as $project)
                        @php($variableCount = $project->environment_variables()->count())
                        <x-ui.table.row x-show="matches({{ Js::from([$project->name, $project->description]) }})"
                            :href="route('shared-variables.project.show', ['project_uuid' => $project->uuid])">
                            <x-ui.table.cell>
                                @if ($project->icon_path)
                                    <img src="{{ project_icon_url($project) }}"
                                        alt="{{ $project->name }} icon" class="size-4 shrink-0 rounded object-cover">
                                @else
                                    <x-reicon name="projects" class="size-4 text-neutral-500 dark:text-fg-dim" />
                                @endif
                            </x-ui.table.cell>
                            <x-ui.table.cell class="min-w-0"><div class="truncate text-[13px] font-medium">{{ $project->name }}</div><div class="truncate text-[11px] text-neutral-500 dark:text-fg-faint">{{ $project->description }}</div></x-ui.table.cell>
                            <x-ui.table.cell class="text-[11px] text-neutral-500 dark:text-fg-dim">{{ $variableCount }} {{ Str::plural('variable', $variableCount) }}</x-ui.table.cell>
                        </x-ui.table.row>
                    @endforeach
                </x-ui.table>
            @endif
        </div>
    </x-shared-variables.layout>
</div>
