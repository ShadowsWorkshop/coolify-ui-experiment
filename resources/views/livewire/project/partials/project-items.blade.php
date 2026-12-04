{{-- The projects of one island (Favorites or the others) as a grid or a table. $items is the Alpine list. --}}
<div x-cloak x-show="viewMode === 'grid'">
    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <template x-for="project in {{ $items }}" :key="project.uuid">
                        <article
                            class="card-tile group relative flex min-h-28 flex-col p-3">
                            <a :href="project.href" {{ wireNavigate() }} class="absolute inset-0 rounded-xl"
                                :aria-label="`Open ${project.name}`"></a>
                            <div class="flex items-start gap-3">
                                <div
                                    class="resource-glyph flex size-8 shrink-0 items-center justify-center rounded-lg border border-neutral-200 bg-neutral-50 text-neutral-500">
                                    <template x-if="project.iconUrl">
                                        <img :src="project.iconUrl" :alt="`${project.name} icon`" class="h-full w-full rounded-lg object-cover">
                                    </template>
                                    <template x-if="!project.iconUrl">
                                        <x-reicon name="projects" class="size-4" />
                                    </template>
                                </div>
                                <div class="min-w-0 flex-1 self-center">
                                    <h2
                                        class="truncate text-[13px]! leading-4! font-semibold! text-black dark:text-fg"
                                        x-text="project.name"></h2>
                                    <p class="mt-0.5 truncate text-[11px] text-neutral-500 dark:text-fg-faint"
                                        x-show="project.description?.trim()"
                                        x-text="project.description"></p>
                                </div>
                            </div>

                            <div class="mt-auto flex items-center justify-between gap-3 border-t border-neutral-100 pt-2.5 dark:border-white/[0.06]">
                                <p class="project-card-stats relative z-10 min-w-0">
                                    <b x-text="project.environmentCount"></b>
                                    <span x-text="Number(project.environmentCount) === 1 ? 'environment' : 'environments'"></span>
                                    <span class="project-card-stats-dot" aria-hidden="true">&middot;</span>
                                    <b x-text="project.resourceCount"></b>
                                    <span x-text="Number(project.resourceCount) === 1 ? 'resource' : 'resources'"></span>
                                </p>

                                <div class="relative z-10 flex shrink-0 items-center gap-0.5">
                                    <x-star-button item="project" />
                                    <x-ui.button variant="ghost" square size="sm" navigate href="#" x-show="project.addResourceHref"
                                        x-bind:href="project.addResourceHref" tooltip="Add resource"
                                        x-bind:aria-label="`Add resource to ${project.name}`">
                                        <x-reicon name="plus" class="size-3" />
                                    </x-ui.button>
                                    <x-ui.button variant="ghost" square size="sm" navigate href="#" x-show="project.settingsHref"
                                        x-bind:href="project.settingsHref" tooltip="Project settings"
                                        x-bind:aria-label="`Open settings for ${project.name}`">
                                        <x-reicon name="settings" class="size-3" />
                                    </x-ui.button>
                                </div>
                            </div>
                        </article>
                    </template>
    </div>
</div>

<x-ui.table x-show="viewMode === 'table'" :collapse="false" label="Projects" persist="projects" model="sortBy"
    x-on:ui-table-sort="page = 1">
    <x-slot:head class="projects-table-grid">
        <x-ui.table.th column="name">Project</x-ui.table.th>
        <x-ui.table.th column="resources" type="number">Contents</x-ui.table.th>
        <x-ui.table.th column="created" type="date">Created</x-ui.table.th>
        <x-ui.table.th column="description" class="project-description">Description</x-ui.table.th>
        <x-ui.table.th align="right">Actions</x-ui.table.th>
    </x-slot:head>

    <template x-for="project in {{ $items }}" :key="project.uuid">
        <x-ui.table.row class="projects-table-grid group">
            <x-ui.table.cell class="flex items-center gap-3">
                <div
                    class="resource-glyph flex size-8 shrink-0 items-center justify-center rounded-lg border border-neutral-200 bg-neutral-50 text-neutral-500">
                    <template x-if="project.iconUrl">
                        <img :src="project.iconUrl" :alt="`${project.name} icon`" class="h-full w-full rounded-lg object-cover">
                    </template>
                    <template x-if="!project.iconUrl">
                        <x-reicon name="projects" class="size-4" />
                    </template>
                </div>
                <a :href="project.href" {{ wireNavigate() }}
                    class="truncate text-[13px] font-semibold text-black hover:underline dark:text-fg"
                    x-text="project.name"></a>
            </x-ui.table.cell>

            <x-ui.table.cell class="flex items-center gap-3 text-[12px] font-medium text-neutral-600 dark:text-fg-dim">
                <span class="inline-flex items-center gap-1" data-tooltip="Environments"
                    aria-label="Environments">
                    <x-reicon name="layers" class="size-3.5 text-neutral-400 dark:text-fg-faint" />
                    <span x-text="project.environmentCount"></span>
                </span>
                <span class="inline-flex items-center gap-1" data-tooltip="Resources" aria-label="Resources">
                    <x-reicon name="grid" class="size-3.5 text-neutral-400 dark:text-fg-faint" />
                    <span x-text="project.resourceCount"></span>
                </span>
            </x-ui.table.cell>
            <x-ui.table.cell class="truncate text-[12px] text-neutral-500 dark:text-fg-dim"
                x-text="project.createdAt"></x-ui.table.cell>
            <x-ui.table.cell class="project-description truncate text-[12px] text-neutral-500 dark:text-fg-dim"
                x-text="project.description || '-'"></x-ui.table.cell>

            <x-ui.table.actions>
                <x-star-button item="project" class="is-row" />
                <x-ui.button variant="ghost" square size="sm" navigate href="#" x-show="project.addResourceHref"
                    x-bind:href="project.addResourceHref" tooltip="Add resource"
                    x-bind:aria-label="`Add resource to ${project.name}`">
                    <x-reicon name="plus" class="size-3.5" />
                </x-ui.button>
                <x-ui.button variant="ghost" square size="sm" navigate href="#" x-show="project.settingsHref"
                    x-bind:href="project.settingsHref" tooltip="Project settings"
                    x-bind:aria-label="`Open settings for ${project.name}`">
                    <x-reicon name="settings" class="size-3.5" />
                </x-ui.button>
            </x-ui.table.actions>
        </x-ui.table.row>
    </template>
</x-ui.table>
