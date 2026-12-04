<div class="application-settings-form w-full">
    <x-slot:title>
        Projects | Coolify
    </x-slot>

    <div x-data="projectsIndex()" x-keep-on-back="viewMode sortBy page pageSize search" class="flex w-full flex-col gap-5 lg:gap-(--island-gap)">
        <section @class(['flex flex-col gap-4', 'section-island' => $projects->isNotEmpty()])>
        <header class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <h1 class="min-w-0 truncate text-[24px]! leading-7! font-semibold! tracking-tight!">Projects</h1>
            @can('createAnyResource')
                <div class="w-fit shrink-0">
                    <x-modal-input title="New Project">
                        <x-slot:content>
                            <x-ui.button variant="primary">
                                <x-reicon name="plus" class="size-3.5" />
                                New project
                            </x-ui.button>
                        </x-slot:content>
                        <livewire:project.add-empty />
                    </x-modal-input>
                </div>
            @endcan
        </header>
            @if ($projects->isNotEmpty())
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div class="relative w-full sm:max-w-sm">
                    <x-ui.input type="search" icon="search" x-model.debounce.150ms="search" x-on:input="page = 1"
                        placeholder="Search projects" aria-label="Search projects" class="pr-7!" />
                    <x-ui.button variant="ghost" square size="sm" label="Clear search" x-cloak x-show="search"
                        x-on:click="search = ''; page = 1" class="absolute! top-1/2 right-1 size-6! -translate-y-1/2">
                        <x-ui.icon name="x" :size="12" />
                    </x-ui.button>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <div :class="viewMode === 'grid' ? '' : 'min-[641px]:hidden'">
                        <x-table.dropdown panel-class="w-52!">
                            <x-slot:trigger>
                                <x-ui.button aria-haspopup="listbox" x-bind:aria-expanded="open">
                                    <svg class="size-3.5 opacity-65" viewBox="0 0 24 24" fill="none"
                                        aria-hidden="true">
                                        <path d="M8 5v14m0 0-3-3m3 3 3-3M16 19V5m0 0-3 3m3-3 3 3"
                                            stroke="currentColor" stroke-width="1.7" stroke-linecap="round"
                                            stroke-linejoin="round" />
                                    </svg>
                                    Sort
                                </x-ui.button>
                            </x-slot:trigger>
                                <template x-for="option in sortOptions" :key="option.value">
                                    <button type="button"
                                        class="listbox-option"
                                        x-on:click="sortBy = option.value; close(); page = 1">
                                        <span class="flex-1" x-text="option.label"></span>
                                        <svg x-show="sortBy === option.value" class="size-3.5 text-black dark:text-fg"
                                            viewBox="0 0 12 12" fill="none" aria-hidden="true">
                                            <path d="m2.5 6.25 2.1 2.1 4.9-5" stroke="currentColor"
                                                stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round" />
                                        </svg>
                                    </button>
                                </template>
                        </x-table.dropdown>
                    </div>

                    <x-canvas-view-toggle :list-url="route('project.index')"
                        :canvas-url="route('project.canvas.index')" />
                </div>
            </div>

            @endif
        </section>

        @if ($projects->isEmpty())
            <x-empty title="No projects yet"
                description="Create a project to organize your environments and resources."
                icon-name="projects">
                <x-slot:contents>
                    <a class="text-[12px] font-medium text-coollabs hover:underline dark:text-brand-light"
                        href="{{ route('onboarding') }}" {{ wireNavigate() }}>
                        Open onboarding
                    </a>
                </x-slot:contents>
            </x-empty>
        @else
            <section class="section-island" x-cloak x-show="favoriteProjects.length > 0" aria-label="Favorites">
                <x-section-heading title="Favorites"
                    subtitle="Your pinned projects, always one click away. Star any project to add it here." />
                @include('livewire.project.partials.project-items', ['items' => 'favoriteProjects'])
            </section>

            <section class="section-island" x-show="otherProjects.length > 0" aria-label="Projects">
                <div class="section-heading mb-3 min-w-0">
                    <h2 class="min-w-0 truncate text-[length:var(--section-heading-size,14px)]! leading-[var(--section-heading-leading,1.25rem)]! font-semibold! text-black dark:text-fg"
                        x-text="favoriteProjects.length ? 'Other projects' : 'All projects'"></h2>
                    <p class="mt-0.5 text-[11px] text-neutral-500 dark:text-fg-faint" x-text="othersSummary"></p>
                </div>
                @include('livewire.project.partials.project-items', ['items' => 'paginatedProjects'])
                <x-client-pagination total="otherProjects.length" x-show="otherProjects.length > pageSize || page > 1" class="mt-3"
                    summary="`${rangeStart}-${rangeEnd} of ${otherProjects.length}`" page-size-model="pageSize"
                    storage-key="coolify.page-size.projects" :options="[12, 24, 48, 96]" />
            </section>

            <x-ui.empty x-show="filteredProjects.length === 0" title="No matching projects" description="Try a different search." icon="search" size="sm" />
        @endif
    </div>
</div>

<script>
    function projectsIndex() {
        return {
            search: '',
            sortBy: 'name-asc',
            sortOpen: false,
            viewMode: @js($this->listView('projects', 'grid')),
            page: 1,
            pageSize: 12,
            projects: @js($projectsJs),
            sortOptions: [{
                    value: 'name-asc',
                    label: 'Name A–Z'
                },
                {
                    value: 'name-desc',
                    label: 'Name Z–A'
                },
                {
                    value: 'resources-desc',
                    label: 'Most resources'
                },
                {
                    value: 'environments-desc',
                    label: 'Most environments'
                },
            ],
            get filteredProjects() {
                const query = this.search.trim().toLowerCase();
                const projects = this.projects.filter((project) => {
                    const searchable = [project.name, project.description]
                        .filter(Boolean)
                        .join(' ')
                        .toLowerCase();

                    return !query || searchable.includes(query);
                });

                const [column, direction] = this.sortBy.split('-');
                const sortValues = {
                    name: (project) => project.name,
                    resources: (project) => Number(project.resourceCount),
                    environments: (project) => Number(project.environmentCount),
                    created: (project) => Date.parse(project.createdAt) || 0,
                    description: (project) => project.description || '',
                };
                const sortValue = sortValues[column] || sortValues.name;
                const order = direction === 'desc' ? -1 : 1;
                const compare = (first, second) => typeof first === 'number' ?
                    first - second :
                    first.localeCompare(second, undefined, { numeric: true, sensitivity: 'base' });

                return projects.sort((first, second) =>
                    order * compare(sortValue(first), sortValue(second)) ||
                    first.name.localeCompare(second.name, undefined, { numeric: true, sensitivity: 'base' }));
            },
            // Starred projects get their own island; the pager is for the others.
            get favoriteProjects() {
                return this.filteredProjects.filter((project) => project.starred);
            },
            get otherProjects() {
                return this.filteredProjects.filter((project) => !project.starred);
            },
            get othersSummary() {
                const plural = (count, word) => `${count} ${word}${count === 1 ? '' : 's'}`;
                const sum = (key) => this.otherProjects.reduce((total, project) => total + Number(project[key]), 0);
                return `${this.favoriteProjects.length ? 'Everything else in your workspace' : 'Everything in your workspace'}: ${plural(this.otherProjects.length, 'project')}, ${plural(sum('environmentCount'), 'environment')} and ${plural(sum('resourceCount'), 'resource')}.`;
            },
            get totalPages() {
                return Math.max(1, Math.ceil(this.otherProjects.length / this.pageSize));
            },
            get paginatedProjects() {
                if (this.page > this.totalPages) {
                    this.page = this.totalPages;
                }

                const start = (this.page - 1) * this.pageSize;
                return this.otherProjects.slice(start, start + this.pageSize);
            },
            get rangeStart() {
                return this.otherProjects.length === 0 ? 0 : ((this.page - 1) * this.pageSize) + 1;
            },
            get rangeEnd() {
                return Math.min(this.page * this.pageSize, this.otherProjects.length);
            },
            setViewMode(mode) {
                this.viewMode = mode;
                this.page = 1;
                this.$wire.saveListView('projects', mode);
            },
            previousPage() {
                this.page = Math.max(1, this.page - 1);
            },
            nextPage() {
                this.page = Math.min(this.totalPages, this.page + 1);
            },
        };
    }
</script>
