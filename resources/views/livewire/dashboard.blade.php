<div class="application-settings-form w-full">
    <x-slot:title>
        Dashboard | Coolify
    </x-slot>

    @if (session('error'))
        <span x-data x-init="$wire.dispatch('error', @js(session('error')))" />
    @endif

    @php
        $hasTrafficAnalytics = $servers->contains(fn ($server) => $server->isTrafficAnalyticsEnabled());
        // wire:navigate on x-ui.button links, unless the instance turned it off.
        $nav = wireNavigate() !== '' ?: null;
    @endphp

    <div class="flex min-w-0 flex-col gap-8 lg:gap-(--island-gap)">
        @if ($pendingInvitations->isNotEmpty())
            <div class="flex min-w-0 flex-col gap-2">
                @foreach ($pendingInvitations as $invitation)
                    <x-callout type="info" title="Pending team invitation"
                        wire:key="dashboard-invitation-{{ $invitation->uuid }}">
                        <div class="flex min-w-0 flex-wrap items-center justify-between gap-2">
                            <span class="min-w-0">Team <span class="font-semibold">{{ $invitation->team->name }}</span>
                                invited you as {{ ucfirst($invitation->role) }}.</span>
                            <x-ui.button :href="route('team.invitation.show', $invitation->uuid)" class="shrink-0">
                                Review invitation
                            </x-ui.button>
                        </div>
                    </x-callout>
                @endforeach
            </div>
        @endif

        @php
            $securityCount = count($securityUpdateNow);
            $securityKey = 'coolify.image-scan.dashboard-update-now-dismissed.'.currentTeam()->id;
        @endphp
        {{-- Dismissed until a resource that was not dismissed needs an update now (resources/js/security-callout.js).
             It also renders without resources, so the dismissed set is cleared and the next one shows again. --}}
        <div x-data="{
                resources: @js($securityUpdateNow),
                key: @js($securityKey),
                state: { visible: {{ $securityCount > 0 ? 'true' : 'false' }}, reset: false },
                dismiss() {
                    if (window.dismissSecurityCallout) localStorage.setItem(this.key, window.dismissSecurityCallout(this.resources, localStorage.getItem(this.key)));
                    this.state.visible = false;
                },
            }"
            x-init="state = window.securityCallout?.(resources, localStorage.getItem(key)) ?? state; if (state.reset) localStorage.removeItem(key)"
            x-show="state.visible" x-cloak wire:key="dashboard-security-{{ md5(implode(',', $securityUpdateNow)) }}">
            @if ($securityCount > 0)
                <x-callout type="danger" dismissible :title="\App\Livewire\Dashboard::securityCalloutTitle($securityCount)"
                    on-dismiss="dismiss()">
                    <a href="{{ route('vulnerabilities', ['statuses' => ['update_now']]) }}" {{ wireNavigate() }}
                        class="font-medium underline-offset-2 hover:underline">Review</a>
                </x-callout>
            @endif
        </div>

        {{-- First on every screen size, so starred resources are one tap away on phones too. --}}
        @if ($starredResources->isNotEmpty())
            <section class="section-island @container mb-0! min-w-0">
                <x-section-heading title="Starred resources" />
                {{-- Pointer events, so the same code works for mouse, touch, and pen. The handle has touch-none, so a drag on a phone does not scroll the page. --}}
                <div class="grid min-w-0 grid-cols-1 gap-3 @lg:grid-cols-2 @5xl:grid-cols-3 @7xl:grid-cols-4"
                    x-data="{
                        dragged: null,
                        lifted: ['z-20', 'scale-[1.02]', 'shadow-lg', 'ring-2', 'ring-coollabs/40', 'dark:ring-brand-light/30', 'cursor-grabbing'],
                        start(event) {
                            this.dragged = event.currentTarget.closest('[data-star-id]');
                            this.dragged.classList.add(...this.lifted);
                        },
                        move(event) {
                            if (!this.dragged) return;
                            const target = document.elementsFromPoint(event.clientX, event.clientY)
                                .map((element) => element.closest('[data-star-id]'))
                                .find((card) => card && card !== this.dragged && $el.contains(card));
                            {{-- A card that still slides would move away under the pointer and swap back. --}}
                            if (!target || target.getAnimations().length) return;
                            const rect = target.getBoundingClientRect();
                            const after = (event.clientX - rect.left) / rect.width + (event.clientY - rect.top) / rect.height > 1;
                            const cards = [...$el.querySelectorAll('[data-star-id]')];
                            const oldRects = new Map(cards.map((card) => [card, card.getBoundingClientRect()]));
                            target.parentNode.insertBefore(this.dragged, after ? target.nextSibling : target);
                            if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
                            {{-- FLIP: each card that moved slides from its old place to the new one. --}}
                            cards.forEach((card) => {
                                const oldRect = oldRects.get(card);
                                const newRect = card.getBoundingClientRect();
                                const dx = oldRect.left - newRect.left;
                                const dy = oldRect.top - newRect.top;
                                if (dx || dy) {
                                    card.animate([{ transform: `translate(${dx}px, ${dy}px)` }, { transform: 'none' }], { duration: 200, easing: 'cubic-bezier(0.2, 0, 0, 1)' });
                                }
                            });
                        },
                        end() {
                            if (!this.dragged) return;
                            this.dragged.classList.remove(...this.lifted);
                            this.dragged = null;
                            $wire.reorderStars([...$el.querySelectorAll('[data-star-id]')].map((card) => Number(card.dataset.starId)));
                        },
                    }" x-on:pointermove.window="move($event)" x-on:pointerup.window="end()"
                    x-on:pointercancel.window="end()">
                    @foreach ($starredResources as $starred)
                        <article wire:key="dashboard-star-{{ $starred['star_id'] }}" data-star-id="{{ $starred['star_id'] }}"
                            class="card-tile group relative flex min-h-16 min-w-0 select-none items-center gap-3 [-webkit-touch-callout:none] p-3">
                            <a href="{{ $starred['href'] }}" {{ wireNavigate() }} class="absolute inset-0 rounded-xl"
                                aria-label="Open {{ $starred['name'] }}"></a>
                            <x-ui.button variant="ghost" square size="sm" label="Move {{ $starred['name'] }}"
                                tooltip="Drag to change the order" x-on:pointerdown.prevent="start($event)"
                                class="relative z-10 -mx-1.5 h-8 w-5 shrink-0 cursor-grab touch-none active:cursor-grabbing">
                                <x-reicon name="grip-vertical" class="size-4" />
                            </x-ui.button>
                            <div
                                class="resource-glyph flex size-8 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-neutral-200 bg-neutral-50 text-neutral-500">
                                @if ($starred['resource'] instanceof \App\Models\Server)
                                    <x-reicon name="servers" class="size-4" />
                                @else
                                    <x-resource-logo :resource="$starred['resource']" />
                                @endif
                            </div>
                            <div class="min-w-0 flex-1">
                                <h3 class="truncate text-[13px]! leading-4! font-semibold! text-black dark:text-fg">
                                    {{ $starred['name'] }}
                                </h3>
                                <p class="mt-0.5 truncate text-[11px] text-neutral-500 dark:text-fg-faint">
                                    {{ $starred['context'] }}
                                </p>
                            </div>
                        </article>
                    @endforeach
                </div>
            </section>
        @endif

        {{-- Wide screens: projects and servers fill the left, activity is a fixed-width column on the right.
             It stays one column while the activity side has no section (no deployments, no traffic). --}}
        <div class="grid min-w-0 gap-8 lg:gap-(--island-gap) xl:items-start xl:has-[.dashboard-activity_section]:grid-cols-[minmax(0,1fr)_22rem] 2xl:has-[.dashboard-activity_section]:grid-cols-[minmax(0,1fr)_26rem]">
        <div class="dashboard-activity hidden min-w-0 has-[section]:flex flex-col gap-8 lg:gap-(--island-gap) xl:order-last">
        {{-- Recent activity (dashboard.active-deployments) is hidden on the home page for now. --}}

        @if ($hasTrafficAnalytics)
            <livewire:dashboard.traffic-analytics />
        @endif
        </div>

        <div class="flex min-w-0 flex-col gap-8 lg:gap-(--island-gap)">
        <section class="section-island @container mb-0! min-w-0" x-data="{
            viewMode: @js($this->listView('dashboard_projects', 'table')),
            setViewMode(mode) {
                this.viewMode = mode;
                $wire.saveListView('dashboard_projects', mode);
            }
        }" x-keep-on-back="viewMode">
            <x-section-heading title="Favorites"
                :subtitle="$dashboardProjects->isNotEmpty() ? 'Your pinned projects, always one click away.' : null"
                :href="$projects->isNotEmpty() ? route('project.index') : null" action-label="All projects">
                {{-- Projects has no sidebar entry, so the dashboard is where new projects start. --}}
                @can('createAnyResource')
                    <x-slot:titleAction>
                        <x-modal-input title="New Project">
                            <x-slot:content>
                                <x-ui.button variant="ghost" square size="sm" label="New project" class="size-5">
                                    <x-reicon name="plus" class="size-3" />
                                </x-ui.button>
                            </x-slot:content>
                            <livewire:project.add-empty />
                        </x-modal-input>
                    </x-slot:titleAction>
                @endcan
                {{-- The dashboard canvas link lives here, so it never adds a row above the page. --}}
                <x-slot:actions>
                    <x-canvas-view-toggle :views="$dashboardProjects->isNotEmpty() ? null : []"
                        :list-url="route('dashboard')" :canvas-url="route('dashboard.canvas')" />
                </x-slot:actions>
            </x-section-heading>

            @if ($projects->isEmpty())
                <x-empty title="No projects yet"
                    description="Create your first deployment workspace."
                    icon-name="projects" size="sm" />
            @elseif ($dashboardProjects->isEmpty())
                <x-empty title="No favorites yet" wire:key="dashboard-projects-no-favorites"
                    description="Star a project on the Projects page to pin it here."
                    icon-name="star" size="sm">
                    <x-slot:contents>
                        <x-ui.button :href="route('project.index')" :wire:navigate="$nav">All projects</x-ui.button>
                    </x-slot:contents>
                </x-empty>
            @else
                <div wire:key="dashboard-projects-grid" x-cloak x-show="viewMode === 'grid'"
                    class="grid min-w-0 grid-cols-1 gap-3 @lg:grid-cols-2 @4xl:grid-cols-4">
                    @foreach ($dashboardProjects as $project)
                        @php
                            $firstEnvironment = $project->environments->first();
                            $resourceCount = $projectResourceCounts[$project->id];
                            $environmentCount = $project->environments->count();
                            $projectMeta = new \Illuminate\Support\HtmlString(
                                '<b>'.$environmentCount.'</b> '.($environmentCount === 1 ? 'environment' : 'environments')
                                .' &middot; <b>'.$resourceCount.'</b> '.($resourceCount === 1 ? 'resource' : 'resources'));
                        @endphp

                        <x-ui.card wire:key="dashboard-project-card-{{ $project->uuid }}" :name="$project->name"
                            :href="$project->navigateTo()" :navigate="wireNavigate() !== ''"
                            :description="$project->description" :meta="$projectMeta" icon="projects"
                            class="min-h-28">
                            @if ($project->icon_path)
                                <x-slot:avatar>
                                    <img src="{{ project_icon_url($project) }}" alt="{{ $project->name }} icon"
                                        class="h-full w-full rounded-lg object-cover">
                                </x-slot:avatar>
                            @endif
                            <x-slot:pinned>
                                @if ($firstEnvironment)
                                    @can('createAnyResource')
                                        <x-ui.button variant="ghost" square size="sm" :wire:navigate="$nav"
                                            :href="route('project.resource.create', ['project_uuid' => $project->uuid, 'environment_uuid' => $firstEnvironment->uuid])"
                                            label="Add resource to {{ $project->name }}" tooltip="Add resource">
                                            <x-reicon name="plus" class="size-3" />
                                        </x-ui.button>
                                    @endcan
                                @endif
                                @can('update', $project)
                                    <x-ui.button variant="ghost" square size="sm" :wire:navigate="$nav"
                                        :href="route('project.edit', ['project_uuid' => $project->uuid])"
                                        label="Open settings for {{ $project->name }}" tooltip="Project settings">
                                        <x-reicon name="settings" class="size-3" />
                                    </x-ui.button>
                                @endcan
                            </x-slot:pinned>
                        </x-ui.card>
                    @endforeach
                </div>

                {{-- The columns change with the section width (container queries), so the grid template is a variable. --}}
                <x-ui.table wire:key="dashboard-projects-table" x-show="viewMode === 'table'" label="Favorite projects"
                    columns="var(--dashboard-cols)" :collapse="false" persist="dashboard-projects" sort="name-asc"
                    class="[--dashboard-cols:minmax(0,1fr)_7rem_4.5rem] @2xl:[--dashboard-cols:minmax(0,1.2fr)_7rem_minmax(0,1.5fr)_4.5rem] @2xl:[--ui-table-min:560px]">
                    <x-slot:head>
                        <x-ui.table.th column="name">Project</x-ui.table.th>
                        <x-ui.table.th column="resources" type="number" title="Sort by resource count">Contents</x-ui.table.th>
                        <x-ui.table.th column="description" class="hidden @2xl:block">Description</x-ui.table.th>
                        <x-ui.table.th align="right">Actions</x-ui.table.th>
                    </x-slot:head>
                    @foreach ($dashboardProjects as $project)
                        @php
                            $firstEnvironment = $project->environments->first();
                        @endphp
                        <x-ui.table.row wire:key="dashboard-project-row-{{ $project->uuid }}" :link="$project->navigateTo()"
                            link-label="Open {{ $project->name }}">
                            <x-ui.table.cell class="flex items-center gap-3">
                                <div
                                    class="resource-glyph flex size-8 shrink-0 items-center justify-center rounded-lg border border-neutral-200 bg-neutral-50 text-neutral-500">
                                    @if ($project->icon_path)
                                        <img src="{{ project_icon_url($project) }}" alt="{{ $project->name }} icon"
                                            class="h-full w-full rounded-lg object-cover">
                                    @else
                                        <x-reicon name="projects" class="size-4" />
                                    @endif
                                </div>
                                <p class="truncate font-semibold text-black dark:text-fg">
                                    {{ $project->name }}
                                </p>
                            </x-ui.table.cell>
                            <x-ui.table.cell :sort="$projectResourceCounts[$project->id]" class="flex w-fit items-center gap-3 font-medium text-neutral-600 dark:text-fg-dim">
                                <span class="inline-flex items-center gap-1" data-tooltip="Environments"
                                    aria-label="Environments">
                                    <x-reicon name="layers" class="size-3.5 text-neutral-400 dark:text-fg-faint" />
                                    {{ $project->environments->count() }}
                                </span>
                                <span class="inline-flex items-center gap-1" data-tooltip="Resources"
                                    aria-label="Resources">
                                    <x-reicon name="grid" class="size-3.5 text-neutral-400 dark:text-fg-faint" />
                                    {{ $projectResourceCounts[$project->id] }}
                                </span>
                            </x-ui.table.cell>
                            <x-ui.table.cell class="hidden truncate text-neutral-500 @2xl:block dark:text-fg-dim">
                                {{ filled($project->description) ? $project->description : '-' }}
                            </x-ui.table.cell>
                            <x-ui.table.actions>
                                @if ($firstEnvironment)
                                    @can('createAnyResource')
                                        <x-ui.button variant="ghost" square size="sm" :wire:navigate="$nav"
                                            :href="route('project.resource.create', ['project_uuid' => $project->uuid, 'environment_uuid' => $firstEnvironment->uuid])"
                                            label="Add resource to {{ $project->name }}" tooltip="Add resource">
                                            <x-reicon name="plus" class="size-3" />
                                        </x-ui.button>
                                    @endcan
                                @endif
                                @can('update', $project)
                                    <x-ui.button variant="ghost" square size="sm" :wire:navigate="$nav"
                                        :href="route('project.edit', ['project_uuid' => $project->uuid])"
                                        label="Open settings for {{ $project->name }}" tooltip="Project settings">
                                        <x-reicon name="settings" class="size-3" />
                                    </x-ui.button>
                                @endcan
                            </x-ui.table.actions>
                        </x-ui.table.row>
                    @endforeach
                </x-ui.table>
            @endif
        </section>

        @if ($showsTeamSections)
        <section class="section-island @container mb-0! min-w-0" x-data="{
            viewMode: @js($this->listView('dashboard_servers', 'table')),
            setViewMode(mode) {
                this.viewMode = mode;
                $wire.saveListView('dashboard_servers', mode);
            }
        }" x-keep-on-back="viewMode">
            @php
                $serverSummary = $this->serverStatusSummary($serverFacts->pluck('badge'));
            @endphp
            <x-section-heading title="Servers"
                :subtitle="$dashboardServers->isEmpty() ? null : ($serverSummary === '' ? 'Your pinned servers, all ready.' : 'Your pinned servers: '.$serverSummary.'.')"
                :href="$servers->isNotEmpty() ? route('server.index') : null" action-label="All servers">
                @can('createAnyResource')
                    <x-slot:titleAction>
                        <x-ui.button variant="ghost" square size="sm" :href="route('server.create')" :wire:navigate="$nav"
                            label="New server" class="size-5">
                            <x-reicon name="plus" class="size-3" />
                        </x-ui.button>
                    </x-slot:titleAction>
                @endcan
                @if ($dashboardServers->isNotEmpty())
                    <x-slot:actions>
                        <x-ui.table.columns table="dashboard-servers-table" x-show="viewMode === 'table'" x-cloak />
                        <x-canvas-view-toggle />
                    </x-slot:actions>
                @endif
            </x-section-heading>

            @if ($dashboardServers->isEmpty())
                @if ($servers->isNotEmpty())
                    <x-empty title="No favorite servers yet" wire:key="dashboard-servers-no-favorites"
                        description="Star a server on the Servers page to pin it here."
                        icon-name="star" size="sm">
                        <x-slot:contents>
                            <x-ui.button :href="route('server.index')" :wire:navigate="$nav">All servers</x-ui.button>
                        </x-slot:contents>
                    </x-empty>
                @elseif ($privateKeys->isEmpty())
                    <x-empty title="A private key is required"
                        description="Add an SSH private key before connecting your first server."
                        icon-name="keys" size="sm">
                        @can('create', App\Models\PrivateKey::class)
                            <x-slot:contents>
                                <x-ui.button variant="primary" :href="route('security.private-key.index')" :wire:navigate="$nav">
                                    <x-reicon name="plus" class="size-3.5" />
                                    Add private key
                                </x-ui.button>
                            </x-slot:contents>
                        @endcan
                    </x-empty>
                @else
                    <x-empty title="No servers yet"
                        description="Connect infrastructure for your deployments."
                        icon-name="servers" size="sm">
                        @can('createAnyResource')
                            <x-slot:contents>
                                <x-ui.button variant="primary" :href="route('server.create')" :wire:navigate="$nav">
                                    <x-reicon name="plus" class="size-3.5" />
                                    New server
                                </x-ui.button>
                            </x-slot:contents>
                        @endcan
                    </x-empty>
                @endif
            @else
                <div wire:key="dashboard-servers-grid" x-cloak x-show="viewMode === 'grid'"
                    class="grid min-w-0 grid-cols-1 gap-3 @lg:grid-cols-2 @4xl:grid-cols-4">
                    @foreach ($dashboardServers as $server)
                        @php
                            $cardFacts = $serverFacts[$server->id];
                        @endphp

                        <article wire:key="dashboard-server-card-{{ $server->uuid }}"
                            class="card-tile group relative flex min-h-28 min-w-0 flex-col p-3">
                            <a href="{{ route('server.show', ['server_uuid' => $server->uuid]) }}"
                                {{ wireNavigate() }} class="absolute inset-0 rounded-xl"
                                aria-label="Open {{ $server->name }}" title="{{ $server->name }}"></a>

                            {{-- Head with name line and status line, as in components/server-card. --}}
                            <div class="server-card-head" data-state="{{ $cardFacts['badge']['state'] }}">
                                <div class="flex min-w-0 items-center gap-2">
                                    <x-server-icon :src="$cardFacts['iconUrl']" :size="28" class="resource-glyph" />
                                    <div class="server-name-line">
                                        <h3 class="server-name min-w-0 truncate text-[15px]! leading-5! font-semibold! text-black dark:text-fg">
                                            {{ $server->name }}
                                        </h3>
                                        <x-ui.badge class="server-card-badge shrink-0" :tone="$cardFacts['badge']['tone']"
                                            :data-state="$cardFacts['badge']['state']"><span
                                                class="server-badge-label">{{ $cardFacts['badge']['label'] }}</span></x-ui.badge>
                                    </div>
                                </div>
                                <p class="server-status-line mt-1.5 line-clamp-2 text-[12px] leading-4 text-neutral-500 dark:text-fg-dim"
                                    data-text="{{ filled($cardFacts['badge']['note']) ? 'yes' : 'no' }}"><span
                                        class="server-status-note server-state-label" aria-hidden="true"
                                        data-tone="{{ $cardFacts['badge']['tone'] }}">{{ $cardFacts['badge']['label'] }}</span>@if (filled($cardFacts['badge']['note']))<span
                                        class="server-state-sep" aria-hidden="true"> · </span><span class="server-status-note"
                                        data-tone="{{ $cardFacts['badge']['tone'] }}">{{ $cardFacts['badge']['note'] }}</span>@endif</p>
                            </div>
                            @if (filled($server->description))
                                <p class="mt-2 line-clamp-2 text-[13px] leading-5 text-neutral-500 dark:text-fg-dim">
                                    {{ $server->description }}
                                </p>
                            @endif

                            <x-server-usage-rings uuid="'{{ $server->uuid }}'" class="mt-auto pt-3" />
                        </article>
                    @endforeach
                </div>
                {{-- Table: components/server-table (usage and network load per visible row). --}}
                <x-ui.table wire:key="dashboard-servers-table" x-show="viewMode === 'table'" label="Favorite servers" lines
                    columns="var(--server-table-cols)" class="server-table" persist="dashboard-servers-table" sort="name-asc">
                    <x-slot:head>
                        <x-server-table.head />
                    </x-slot:head>
                    @foreach ($dashboardServers as $server)
                        @php
                            $rowFacts = ['name' => $server->name, ...$serverFacts[$server->id]];
                        @endphp
                        <x-ui.table.row wire:key="dashboard-server-row-{{ $server->uuid }}"
                            :link="route('server.show', ['server_uuid' => $server->uuid])" link-label="Open {{ $server->name }}" :link-title="$server->name"
                            x-data="serverTableRow('{{ $server->uuid }}', { facts: {{ \Illuminate\Support\Js::from($rowFacts) }} })">
                            <x-server-table.cells :href="route('server.show', ['server_uuid' => $server->uuid])">
                            </x-server-table.cells>
                        </x-ui.table.row>
                    @endforeach
                </x-ui.table>
            @endif
        </section>
        @endif
        </div>
        </div>
    </div>
</div>

