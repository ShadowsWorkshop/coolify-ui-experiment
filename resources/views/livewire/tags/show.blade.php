<div class="application-settings-form w-full">
    <x-slot:title>
        Tags | Coolify
    </x-slot>

    <header @class([
        'mb-5 flex items-start justify-between gap-4',
        'lg:hidden' => isset($tag),
    ])>
        <div class="min-w-0">
            <h1 class="truncate text-[24px]! leading-7! font-semibold! tracking-tight!">Tags</h1>
            <p class="mt-1 text-[13px] text-neutral-500 dark:text-fg-dim">
                @if ($tags->isEmpty())
                    Group applications and services for bulk deploys
                @elseif (isset($tag))
                    Manage webhook deploys and resources for this tag
                @else
                    {{ $tags->count() }} {{ Str::plural('tag', $tags->count()) }} for bulk deploys and grouping
                @endif
            </p>
        </div>
        @unless (isset($tag))
            <div class="flex shrink-0 items-center gap-2">
                @can('create', App\Models\Tag::class)
                    <x-modal-input title="New tag">
                        <x-slot:content>
                            <x-ui.button variant="primary" class="whitespace-nowrap">
                                <x-ui.icon name="plus" :size="14" />
                                New tag
                            </x-ui.button>
                        </x-slot:content>
                        @include('livewire.tags.partials.new-tag-form')
                    </x-modal-input>
                @endcan
            </div>
        @endunless
    </header>

    @if ($tags->isEmpty())
        <x-empty title="No tags yet"
            description="Create a tag, then connect it to resources to group related deployments."
            icon-name="tags" />
    @elseif (! isset($tag))
        <div x-data="tagsIndex()" x-keep-on-back="viewMode sortBy page pageSize search" class="w-full">
            <div class="mb-3 flex justify-end">
                <div class="flex flex-wrap items-center justify-end gap-2">
                    <x-table.search pill placeholder="Search tags" x-model.debounce.150ms="search" x-on:input="page = 1" />
                    <div :class="viewMode === 'grid' ? '' : 'min-[641px]:hidden'">
                        <x-table.dropdown panel-class="w-52!">
                            <x-slot:trigger>
                                <x-ui.button square size="sm" tooltip="Sort" aria-label="Sort" aria-haspopup="listbox" x-bind:aria-expanded="open">
                                <svg class="size-3.5 opacity-65" viewBox="0 0 24 24" fill="none"
                                    aria-hidden="true">
                                    <path d="M8 5v14m0 0-3-3m3 3 3-3M16 19V5m0 0-3 3m3-3 3 3"
                                        stroke="currentColor" stroke-width="1.7" stroke-linecap="round"
                                        stroke-linejoin="round" />
                                </svg>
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

                    <x-canvas-view-toggle :list-url="route('tags.show')"
                        :canvas-url="route('tags.canvas')" />
                </div>
            </div>

            <div x-cloak x-show="viewMode === 'grid'">
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <template x-for="tag in paginatedTags" :key="tag.id">
                        <article
                            class="card-tile group relative flex min-h-28 flex-col p-3">
                            <a :href="tag.href" {{ wireNavigate() }} class="absolute inset-0 rounded-xl"
                                :aria-label="`Open ${tag.name}`"></a>

                            <div class="flex items-start gap-3">
                                <div
                                    class="flex size-8 shrink-0 items-center justify-center rounded-lg border border-neutral-200 bg-neutral-50 text-neutral-500 dark:border-white/[0.08] dark:bg-white/[0.02] dark:text-fg-dim">
                                    <x-reicon name="tags" class="size-4" />
                                </div>
                                <div class="min-w-0 flex-1">
                                    <h2 class="truncate text-[13px]! leading-4! font-semibold! text-black dark:text-fg"
                                        x-text="tag.name"></h2>
                                    <p class="mt-0.5 truncate text-[11px] text-neutral-500 dark:text-fg-faint">
                                        Team tag
                                    </p>
                                </div>
                            </div>

                            <div class="mt-auto flex items-center pt-4">
                                <span class="text-[11px] text-neutral-500 dark:text-fg-dim"
                                    x-text="`${tag.resourceCount} ${tag.resourceCount === 1 ? 'resource' : 'resources'}`"></span>
                            </div>
                        </article>
                    </template>
                </div>
                <x-client-pagination total="filteredTags.length" x-show="filteredTags.length > 0" class="mt-3 rounded-xl border border-neutral-200 bg-white shadow-sm dark:border-white/[0.08] dark:bg-white/[0.025]"
                    summary="`${rangeStart}-${rangeEnd} of ${filteredTags.length}`" page-size-model="pageSize"
                    storage-key="coolify.page-size.tags" :options="[12, 24, 48, 96]" />
            </div>

            <x-ui.table label="Tags" x-show="viewMode === 'table'" columns="minmax(14rem,1.7fr) 7rem 7.5rem 6.5rem">
<x-slot:head>
                    <x-ui.table.th><x-table.sort-header label="Tag" asc="name-asc" desc="name-desc" then="page = 1" /></x-ui.table.th>
                    <x-ui.table.th><x-table.sort-header label="Resources" asc="resources-asc" desc="resources-desc" first="desc" then="page = 1" /></x-ui.table.th>
                    <x-ui.table.th><x-table.sort-header label="Applications" asc="applications-asc" desc="applications-desc" first="desc"
                        then="page = 1" /></x-ui.table.th>
                    <x-ui.table.th><x-table.sort-header label="Services" asc="services-asc" desc="services-desc" first="desc" then="page = 1" /></x-ui.table.th>
                </x-slot:head>

                <template x-for="tag in paginatedTags" :key="tag.id">
                    <x-ui.table.row x-bind:href="tag.href" x-bind:aria-label="`Open ${tag.name}`" class="group">
                        <x-ui.table.cell label="Tag" class="flex min-w-0 items-center gap-3">
                            <div
                                class="flex size-8 shrink-0 items-center justify-center rounded-lg border border-neutral-200 bg-neutral-50 text-neutral-500 dark:border-white/[0.08] dark:bg-white/[0.0175] dark:text-fg-dim">
                                <x-reicon name="tags" class="size-4" />
                            </div>
                            <span class="truncate text-[13px] font-semibold text-black dark:text-fg"
                                x-text="tag.name"></span>
                        </x-ui.table.cell>

                        <x-ui.table.cell label="Resources" class="text-[12px] text-neutral-600 dark:text-fg-dim" x-text="tag.resourceCount"></x-ui.table.cell>
                        <x-ui.table.cell label="Applications" class="text-[12px] text-neutral-600 dark:text-fg-dim" x-text="tag.applicationsCount"></x-ui.table.cell>
                        <x-ui.table.cell label="Services" class="text-[12px] text-neutral-600 dark:text-fg-dim"
                            x-text="tag.servicesCount"></x-ui.table.cell>
                    </x-ui.table.row>
                </template>
                
            <x-slot:footer><x-client-pagination total="filteredTags.length" x-show="filteredTags.length > 0"
                    summary="`${rangeStart}-${rangeEnd} of ${filteredTags.length}`" page-size-model="pageSize"
                    storage-key="coolify.page-size.tags" :options="[12, 24, 48, 96]" /></x-slot:footer>
</x-ui.table>

            <x-ui.empty x-show="filteredTags.length === 0" title="No matching tags"
                description="Try a different search." icon="search" size="sm" />
        </div>

        <script>
            function tagsIndex() {
                return {
                    search: '',
                    sortBy: 'name-asc',
                    sortOpen: false,
                    viewMode: @js($this->listView('tags', 'grid')),
                    page: 1,
                    pageSize: 12,
                    tags: @js($tagsJs),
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
                    ],
                    get filteredTags() {
                        const query = this.search.trim().toLowerCase();
                        const tags = this.tags.filter((tag) => {
                            return !query || tag.name.toLowerCase().includes(query);
                        });

                        const [column, direction] = this.sortBy.split('-');
                        const sortValues = {
                            name: (tag) => tag.name,
                            resources: (tag) => Number(tag.resourceCount),
                            applications: (tag) => Number(tag.applicationsCount),
                            services: (tag) => Number(tag.servicesCount),
                        };
                        const sortValue = sortValues[column] || sortValues.name;
                        const order = direction === 'desc' ? -1 : 1;
                        const compare = (first, second) => typeof first === 'number' ?
                            first - second :
                            first.localeCompare(second);

                        return tags.sort((first, second) =>
                            order * compare(sortValue(first), sortValue(second)) ||
                            first.name.localeCompare(second.name));
                    },
                    get totalPages() {
                        return Math.max(1, Math.ceil(this.filteredTags.length / this.pageSize));
                    },
                    get paginatedTags() {
                        if (this.page > this.totalPages) {
                            this.page = this.totalPages;
                        }

                        const start = (this.page - 1) * this.pageSize;
                        return this.filteredTags.slice(start, start + this.pageSize);
                    },
                    get rangeStart() {
                        return this.filteredTags.length === 0 ? 0 : ((this.page - 1) * this.pageSize) + 1;
                    },
                    get rangeEnd() {
                        return Math.min(this.page * this.pageSize, this.filteredTags.length);
                    },
                    setViewMode(mode) {
                        this.viewMode = mode;
                        this.page = 1;
                        this.$wire.saveListView('tags', mode);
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
    @else
        @php
            $resourceCount = ($applications?->count() ?? 0) + ($services?->count() ?? 0);
        @endphp

        <div class="flex flex-col gap-6">
            <x-ui.stat.group>
                <x-ui.stat label="Resources" :value="$resourceCount" hint="Applications & services" />
                <x-ui.stat label="Applications" :value="$applications?->count() ?? 0" hint="Using this tag" />
                <x-ui.stat label="Active deployments" :value="collect($deploymentsPerTagPerServer ?? [])->flatten(1)->count()"
                    hint="Queued or running" />
            </x-ui.stat.group>

            <x-application.settings-section :title="$tag->name"
                description="Use this webhook to deploy every resource with this tag.">
                <x-slot:actions>
                    {{-- Two ways to connect: a list in a modal, or the canvas (wide screens only). --}}
                    <x-modal-input title="Connect to resources" subtitle="Add this tag to resources, or remove it."
                        wireOpen="connectResourcesOpen" :wireIgnore="false" :contentClicks="false">
                        <x-slot:content>
                            <x-ui.button class="whitespace-nowrap" wire:click="openConnectResources">
                                <x-ui.icon name="link" :size="14" />
                                Connect to resources
                            </x-ui.button>
                        </x-slot:content>
                        @forelse ($connectableResources as $context => $resources)
                            <div wire:key="connect-group-{{ $context }}" class="mb-4 last:mb-0">
                                <p class="mb-1.5 truncate text-[11px] font-medium text-neutral-500 dark:text-fg-faint">{{ $context }}</p>
                                <div class="flex flex-col gap-1">
                                    @foreach ($resources as $resource)
                                        <div wire:key="connect-resource-{{ $resource['uuid'] }}" @class([
                                            'rounded-md border border-neutral-200 px-3 py-2 text-[13px] dark:border-white/[0.08]',
                                            'opacity-60' => ! $resource['can_update'],
                                        ])>
                                            <x-ui.checkbox :label="$resource['name']" :checked="$resource['tagged']"
                                                :disabled="! $resource['can_update']"
                                                wire:click="toggleResource({{ Js::from($resource['uuid']) }})" wire:loading.attr="disabled" />
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @empty
                            <div wire:loading.remove wire:target="openConnectResources">
                                <x-empty title="No resources yet" description="Create a resource in a project first." icon-name="tags" size="sm" />
                            </div>
                        @endforelse
                    </x-modal-input>
                    <x-ui.button :href="app(App\Services\TagCanvas::class)->connectLink($tag)"
                        class="hidden whitespace-nowrap md:inline-flex"
                        tooltip="Add this tag to resources on the canvas, and see which resources have it">
                        <x-ui.icon name="deploy-canvas" :size="14" />
                        Connect in canvas
                    </x-ui.button>
                    @can('delete', $tag)
                        <x-modal-confirmation title="Delete this tag?" isErrorButton buttonTitle="Delete"
                            submitAction="deleteTag" :actions="[
                                'The tag will be removed from every resource.',
                                'The deploy webhook of this tag will stop working.',
                            ]"
                            confirmationText="{{ $tag->name }}"
                            confirmationLabel="Please confirm the execution of the actions by entering the Tag Name below"
                            shortConfirmationLabel="Tag Name" :confirmWithPassword="false"
                            step2ButtonText="Delete tag" />
                    @endcan
                    <x-modal-confirmation title="Redeploy all resources with this tag?"
                        buttonTitle="Redeploy all" submitAction="redeployAll" :actions="[
                            'All resources with this tag will be redeployed.',
                            'During redeploy resources will be temporarily unavailable.',
                        ]"
                        confirmationText="{{ $tag->name }}"
                        confirmationLabel="Please confirm the execution of the actions by entering the Tag Name below"
                        shortConfirmationLabel="Tag Name" :confirmWithPassword="false"
                        step2ButtonText="Redeploy All" />
                </x-slot:actions>

                <x-forms.input readonly label="Deploy webhook URL" id="webhook" />
            </x-application.settings-section>

            <x-application.settings-section title="Resources"
                description="{{ $resourceCount }} {{ Str::plural('resource', $resourceCount) }} use this tag.">
                @if ($resourceCount === 0)
                    <x-empty title="No resources use this tag"
                        description="Connect this tag to resources to see them here."
                        icon-name="tags" size="sm" />
                @else
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        @foreach ($applications ?? [] as $application)
                            <x-ui.card :name="$application->name" :href="$application->link()"
                                :description="$application->project()->name.'/'.$application->environment->name"
                                :meta="$application->description ?: 'Application'">
                                <x-slot:avatar><x-resource-logo :resource="$application" icon-class="size-3.5" /></x-slot:avatar>
                            </x-ui.card>
                        @endforeach

                        @foreach ($services ?? [] as $service)
                            <x-ui.card :name="$service->name" :href="$service->link()"
                                :description="$service->project()->name.'/'.$service->environment->name"
                                :meta="$service->description ?: 'Service'">
                                <x-slot:avatar><x-resource-logo :resource="$service" icon-class="size-3.5" /></x-slot:avatar>
                            </x-ui.card>
                        @endforeach
                    </div>
                @endif
            </x-application.settings-section>

            <x-application.settings-section title="Active deployments"
                description="Queued and running deployments for applications using this tag.">
                <x-slot:actions>
                    @if (count($deploymentsPerTagPerServer ?? []) > 0)
                        <x-loading />
                    @endif
                </x-slot:actions>

                <div wire:poll="getDeployments" class="overflow-x-auto transition-opacity" wire:loading.class="opacity-50 pointer-events-none"
                    wire:target="setDeploymentSort">
                    @if (count($deploymentsPerTagPerServer ?? []) === 0)
                        <div class="p-3">
                            <x-empty title="No active deployments"
                                description="Deployments will appear here while they are queued or running."
                                icon-name="play-circle" size="sm" />
                        </div>
                    @else
                        <x-ui.table columns="minmax(0,1fr) minmax(10rem,.55fr) 7rem" min-width="620px" label="Active deployments">
                            <x-slot:head>
                                <x-ui.table.th><x-table.sort-header label="Resource" asc="resource-asc" desc="resource-desc"
                                    action="setDeploymentSort" :current="$deploymentSort" /></x-ui.table.th>
                                <x-ui.table.th><x-table.sort-header label="Server" asc="server-asc" desc="server-desc"
                                    action="setDeploymentSort" :current="$deploymentSort" /></x-ui.table.th>
                                <x-ui.table.th><x-table.sort-header label="Status" asc="status-asc" desc="status-desc"
                                    action="setDeploymentSort" :current="$deploymentSort" /></x-ui.table.th>
                            </x-slot:head>
                            @foreach ($activeDeployments as $deployment)
                                <x-ui.table.row :href="data_get($deployment, 'deployment_url')">
                                    <x-ui.table.cell label="Resource" class="truncate font-medium text-black dark:text-fg">
                                        {{ data_get($deployment, 'application_name') }}
                                    </x-ui.table.cell>
                                    <x-ui.table.cell label="Server" class="truncate text-neutral-500 dark:text-fg-dim">{{ data_get($deployment, 'server_name') }}</x-ui.table.cell>
                                    <x-ui.table.cell label="Status">
                                        <x-status-badge :status="str(data_get($deployment, 'status'))->headline()"
                                            :type="data_get($deployment, 'status') === 'in_progress' ? 'warning' : 'neutral'" />
                                    </x-ui.table.cell>
                                </x-ui.table.row>
                            @endforeach
                        </x-ui.table>
                    @endif
                </div>
            </x-application.settings-section>
        </div>
    @endif
</div>
