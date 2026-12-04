<div class="application-settings-form w-full">
    <x-slot:title>
        Servers | Coolify
    </x-slot>


    @php
        $serverRows = $servers->map(function ($server) use ($starredServerIds) {
            $patchStatus = auth()->user()?->can('viewSecurity', $server) ? $server->settings->patchStatus() : null;
            $patchBadges = [];
            if ($patchStatus !== null) {
                $patchBadges[] = match (true) {
                    $patchStatus['error'] !== null => ['label' => 'Patch check failed', 'type' => 'error'],
                    $patchStatus['security'] > 0 => ['label' => $patchStatus['security'].' security '.str('update')->plural($patchStatus['security']), 'type' => 'error'],
                    $patchStatus['updates'] > 0 => ['label' => $patchStatus['updates'].' '.str('update')->plural($patchStatus['updates']), 'type' => 'warning'],
                    default => ['label' => 'Up to date', 'type' => 'success'],
                };
                if ($patchStatus['error'] === null && $patchStatus['reboot_required']) {
                    $patchBadges[] = ['label' => 'Reboot required', 'type' => 'warning'];
                }
            }

            return [
                'uuid' => $server->uuid,
                'starred' => in_array($server->id, $starredServerIds, true),
                'name' => $server->name,
                'description' => $server->description,
                // Map view (experiment): server_metadata.location = { lat, lng, label }.
                'location' => $server->server_metadata['location'] ?? null,
                'isCoolifyHost' => (bool) $server->is_coolify_host,
                'href' => route('server.show', ['server_uuid' => $server->uuid]),
                'resourceCount' => $server->definedResources()->count(),
                'patchBadges' => $patchBadges,
                // badge (the status: state, label, tone, note), iconUrl, os, arch, patchStatus, patchesHref, patchCheckedAt
                // (the list view's facts, components/server-table).
                ...$this->serverTableFacts($server),
                // Usage and network: loaded per visible table row (serverTableRow).
                'stats' => null,
            ];
        })->values();

    @endphp

    <div x-data="{
        search: '',
        sortBy: 'name-asc',
        page: 1,
        pageSize: 12,
        viewMode: @js($this->listView('servers', 'table')),
        servers: @js($serverRows),
        sortOptions: [
            { value: 'name-asc', label: 'Name A–Z' },
            { value: 'name-desc', label: 'Name Z–A' },
            { value: 'resources-desc', label: 'Most resources' },
            { value: 'status-asc', label: 'Status' },
        ],
        // A table column sort (x-server-table.head) has no menu option: the menu adds it, so the
        // button and a checked item show the active order also in the grid (the cards load the same
        // values into server.stats, see x-server-card).
        columnLabels: { cpu: 'CPU', memory: 'Memory', disk: 'Disk', inbound: 'Inbound', outbound: 'Outbound', updates: 'Updates' },
        get sortMenu() {
            if (this.sortOptions.some(option => option.value === this.sortBy)) return this.sortOptions;
            const [column, direction] = this.sortBy.split('-');
            return [...this.sortOptions, { value: this.sortBy, label: `${this.columnLabels[column] ?? column}: ${direction === 'desc' ? 'high first' : 'low first'}` }];
        },
        get filteredServers() {
            const query = this.search.trim().toLowerCase();
            const servers = !query ? [...this.servers] : this.servers.filter(server =>
                [server.name, server.description, server.badge?.label, server.badge?.note, ...server.patchBadges.map(badge => badge.label)]
                    .some(value => String(value || '').toLowerCase().includes(query))
            );
            const [column, direction] = this.sortBy.split('-');
            // Status: problems first (red and grey badges), then Issue (amber), then Online.
            const rank = { warning: 1, success: 2 };
            const number = value => value === null || value === undefined ? null : Number(value);
            // Table columns (x-server-table.head) sort by the loaded row values; rows without a value are last.
            const value = {
                name: server => server.name,
                resources: server => Number(server.resourceCount),
                status: server => rank[server.badge?.tone] ?? 0,
                cpu: server => number(server.stats?.cpu),
                memory: server => number(server.stats?.memory),
                disk: server => number(server.stats?.disk),
                inbound: server => number(server.stats?.rx),
                outbound: server => number(server.stats?.tx),
                updates: server => server.patchStatus && !server.patchStatus.failed ? server.patchStatus.updates : null,
            }[column] ?? (server => server.name);
            const order = direction === 'desc' ? -1 : 1;
            const byName = (first, second) => first.name.localeCompare(second.name, undefined, { numeric: true, sensitivity: 'base' });
            return servers.sort((first, second) => {
                const a = value(first), b = value(second);
                if (a === null || b === null) return a === b ? byName(first, second) : (a === null ? 1 : -1);
                return order * (typeof a === 'number' ? a - b : String(a).localeCompare(String(b), undefined, { numeric: true, sensitivity: 'base' })) || byName(first, second);
            });
        },
        // Starred servers get their own island; the pager is for the others.
        get favoriteServers() { return this.filteredServers.filter(server => server.starred) },
        get otherServers() { return this.filteredServers.filter(server => !server.starred) },
        get totalPages() { return Math.max(1, Math.ceil(this.otherServers.length / this.pageSize)) },
        get paginatedServers() {
            if (this.page > this.totalPages) this.page = this.totalPages;
            const start = (this.page - 1) * this.pageSize;
            return this.otherServers.slice(start, start + this.pageSize);
        },
        get rangeStart() { return this.otherServers.length === 0 ? 0 : ((this.page - 1) * this.pageSize) + 1 },
        get rangeEnd() { return Math.min(this.page * this.pageSize, this.otherServers.length) },
        get othersSummary() {
            const plural = (count, word) => `${count} ${word}${count === 1 ? '' : 's'}`;
            const resources = this.otherServers.reduce((total, server) => total + Number(server.resourceCount), 0);
            // Each count matches the badges, e.g. 2 unreachable, 1 disabled, 5 with issues. No double quotes in
            // this attribute: one would end x-data (tests/Feature/ServerListMarkupTest.php).
            const states = serverStatusSummary(this.otherServers.map(server => server.badge));
            return `${plural(this.otherServers.length, 'server')} with ${plural(resources, 'resource')}${states ? `: ${states}` : ''}.`;
        },
        openPatches(url) {
            window.Livewire.navigate(url);
        },
        setViewMode(mode) {
            this.viewMode = mode;
            this.page = 1;
            this.$wire.saveListView('servers', mode);
        }
    }" x-keep-on-back="viewMode sortBy page pageSize search" class="flex w-full flex-col gap-5 lg:gap-(--island-gap)">
        <section @class(['flex flex-col gap-4', 'section-island' => $servers->isNotEmpty()])>
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <h1 class="min-w-0 text-[24px]! leading-7! font-semibold! tracking-tight!">Servers</h1>
            <div class="flex flex-wrap items-center gap-2">
                @can('createAnyResource')
                    <x-ui.button variant="primary" :href="route('server.create')" navigate class="w-fit shrink-0 whitespace-nowrap">
                        <x-ui.icon name="plus" :size="14" />
                        New server
                    </x-ui.button>
                @endcan
            </div>
        </div>
                @if ($servers->isNotEmpty())
            <div class="flex justify-end">
                <div class="flex flex-wrap items-center justify-end gap-2">
                    <x-table.search pill placeholder="Search servers" x-model.debounce.150ms="search" x-on:input="page = 1" />
                    <x-ui.table.columns size="sm" table="servers-table" x-show="viewMode === 'table'" x-cloak />
                    <x-ui.menu size="sm" label="Sort servers" panel-class="w-52">
                        <x-slot:trigger>
                            <x-ui.button size="sm">
                                <svg class="size-3.5 opacity-65" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                    <path d="M8 5v14m0 0-3-3m3 3 3-3M16 19V5m0 0-3 3m3-3 3 3" stroke="currentColor"
                                        stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" />
                                </svg>
                                <span class="normal-case" x-text="sortMenu.find(option => option.value === sortBy)?.label ?? 'Sort'"></span>
                            </x-ui.button>
                        </x-slot:trigger>
                        <template x-for="option in sortMenu" :key="option.value">
                            <x-ui.menu.item radio :checked="false" x-bind:aria-checked="sortBy === option.value ? 'true' : 'false'"
                                x-on:click="sortBy = option.value; page = 1">
                                <span x-text="option.label"></span>
                                <x-slot:check>
                                    <x-reicon name="check" class="ui-menu-check" x-show="sortBy === option.value" />
                                </x-slot:check>
                            </x-ui.menu.item>
                        </template>
                    </x-ui.menu>
                    <button type="button" class="view-toggle h-7.5 gap-1.5 px-2.5 text-[12px] font-medium"
                        x-on:click="setViewMode(viewMode === 'map' ? 'grid' : 'map')"
                        x-bind:aria-pressed="viewMode === 'map' ? 'true' : 'false'" title="Map view (experiment)">
                        <x-reicon name="globe" class="size-3.5" /> Map
                    </button>
                    <x-canvas-view-toggle :list-url="route('server.index')"
                        :canvas-url="route('server.canvas.index')" />
                </div>
            </div>
            @endif
        </section>

        @if ($servers->isEmpty())
            <x-ui.empty title="No servers yet"
                description="Add a server to deploy applications, databases, and services."
                icon="servers" />
        @else
            @include('livewire.server.partials.server-map')

            <section class="section-island" x-cloak x-show="viewMode !== 'map' && favoriteServers.length > 0" aria-label="Favorites">
                <x-ui.section.heading title="Favorites"
                    subtitle="Your pinned servers, always one click away. Star any server to add it here." />
                @include('livewire.server.partials.server-items', ['items' => 'favoriteServers'])
            </section>

            <section class="section-island" x-show="viewMode !== 'map' && otherServers.length > 0" aria-label="Servers">
                <div class="section-heading mb-3 min-w-0">
                    <h2 class="min-w-0 truncate text-[length:var(--section-heading-size,14px)]! leading-[var(--section-heading-leading,1.25rem)]! font-semibold! text-black dark:text-fg"
                        x-text="favoriteServers.length ? 'Other servers' : 'All servers'"></h2>
                    <p class="mt-0.5 text-[11px] text-neutral-500 dark:text-fg-faint" x-text="othersSummary"></p>
                </div>
                @include('livewire.server.partials.server-items', ['items' => 'paginatedServers'])
                <x-client-pagination total="otherServers.length" class="mt-3"
                    summary="`${rangeStart}-${rangeEnd} of ${otherServers.length}`" page-size-model="pageSize"
                    storage-key="coolify.page-size.servers" :options="[12, 24, 48, 96]" />
            </section>

            <x-ui.empty x-show="filteredServers.length === 0" title="No matching servers"
                description="Try a different search." icon="search" />
        @endif

        @isset($error)
            <x-ui.notice tone="error" class="mt-4">{{ $error }}</x-ui.notice>
        @endisset
    </div>
</div>
