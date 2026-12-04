<div>
    <x-slot:title>
        {{ data_get_str($server, 'name')->limit(10) }} > Routing | Coolify
    </x-slot>

    <livewire:server.navbar :server="$server" />

    @php
        $cell = 'min-w-0 truncate text-[12px] text-neutral-600 dark:text-fg-dim';
        $types = ['forward' => 'external-link', 'redirect' => 'arrow-right'];
    @endphp

    <div
        class="server-settings-workspace application-settings-workspace mt-4 grid w-full max-w-none min-w-0 gap-8 lg:mt-0 xl:grid-cols-[210px_minmax(0,1fr)] xl:gap-8">
        <x-server.sidebar :server="$server" activeMenu="proxy" activeSubMenu="routing" />

        <div class="flex w-full min-w-0 flex-col gap-6">
            @if (! $functional)
                <x-ui.section title="Routing">
                    <x-ui.empty size="sm" title="Server validation required" description="Validate this server before checking its routes." icon="servers" />
                </x-ui.section>
            @else
                {{-- a. Routing behavior: what holds for every route that Coolify makes, and what a request without a route gets. --}}
                <livewire:server.proxy :server="$server" part="routing" wire:key="proxy-routing-behavior-{{ $server->id }}" />

                {{-- b. Routes: one row for each hostname (and path): the ones of Coolify's resources and the custom ones.
                     A row opens its details; a custom route has its own page (Change) and Delete. --}}
                <x-ui.section id="server-proxy-routes-section" title="Routes"
                    info="Every route of the proxy: the ones that Coolify makes for the domains of your resources, and the custom routes that you add here for anything that Coolify does not deploy. Add route and Change open the form of a custom route with every option. {{ $api ? 'The Traefik API adds the routes that Traefik refused and the health of each target.' : 'Routes that Traefik refuses show only in the proxy logs: the Traefik API is not on.' }} Click a row for its details.">
                    @if ($traefik && $rows !== null)
                        <x-slot:actions>
                            <span class="text-xs text-neutral-500 dark:text-fg-dim" title="{{ \Illuminate\Support\Carbon::parse($checkedAt)->toDayDateTimeString() }}">Checked {{ \Illuminate\Support\Carbon::parse($checkedAt)->diffForHumans() }}</span>
                            @if ($rows !== [])
                                <x-table.search pill placeholder="Search by domain, resource or address" loading-target="search" maxlength="100"
                                    wire:model.live.debounce.300ms="search" />
                                <x-table.filter square title="Show" :active-count="$show === 'all' ? 0 : 1"
                                    :active-text="$show === 'all' ? null : \App\Livewire\Server\Proxy\Routing::SHOW[$show].' ('.$counts[$show].')'"
                                    reset-action="$set('show', 'all')" reset-label="Show all" width="w-52!">
                                    <span class="block px-2 pt-2 pb-1 text-[11px] font-medium text-neutral-500 dark:text-fg-dim">Show</span>
                                    @foreach (collect(\App\Livewire\Server\Proxy\Routing::SHOW)->except('all') as $optionValue => $optionLabel)
                                        <button type="button" class="listbox-option" role="option" wire:key="proxy-route-show-{{ $optionValue }}"
                                            aria-selected="{{ $show === $optionValue ? 'true' : 'false' }}" wire:click="$set('show', '{{ $optionValue }}')" @click="close()"
                                            data-proxy-route-show="{{ $optionValue }}">
                                            <span>{{ $optionLabel }} <span class="text-neutral-500 tabular-nums dark:text-fg-dim">({{ $counts[$optionValue] }})</span></span>
                                            <x-ui.option-check />
                                        </button>
                                    @endforeach
                                </x-table.filter>
                            @endif
                            <x-ui.menu hover size="sm" label="Route actions" panel-class="min-w-40" data-proxy-route-actions>
                                <x-slot:trigger>
                                    <x-ui.button size="sm">Actions <x-reicon name="chevron-down" class="size-3.5" /></x-ui.button>
                                </x-slot:trigger>
                                <x-ui.menu.item icon="refresh" wire:click="refresh">Refresh</x-ui.menu.item>
                                <x-ui.menu.item icon="globe" :href="route('server.proxy.requests', ['server_uuid' => $server->uuid])">View requests</x-ui.menu.item>
                                <x-ui.menu.item icon="file" :href="route('server.proxy.config', ['server_uuid' => $server->uuid])">Open config files</x-ui.menu.item>
                            </x-ui.menu>
                            @if ($canUpdate)
                                {{-- Add route: the kind first (a web route, a redirect, a TCP or a UDP port). --}}
                                <x-ui.menu size="sm" label="Add route" panel-class="min-w-48" data-proxy-route-add-menu>
                                    <x-slot:trigger>
                                        <x-ui.button size="sm" variant="primary" data-proxy-route-add><x-reicon name="plus" class="size-3.5" /> Add route <x-reicon name="chevron-down" class="size-3.5" /></x-ui.button>
                                    </x-slot:trigger>
                                    <x-ui.menu.item icon="external-link" wire:click="$dispatch('route-editor-open', { type: 'forward' })" data-proxy-route-add-kind="forward">Send to a service</x-ui.menu.item>
                                    <x-ui.menu.item icon="arrow-right" wire:click="$dispatch('route-editor-open', { type: 'redirect' })" data-proxy-route-add-kind="redirect">Redirect</x-ui.menu.item>
                                    <x-ui.menu.item icon="network" wire:click="$dispatch('route-editor-open', { type: 'tcp' })" data-proxy-route-add-kind="tcp">TCP port</x-ui.menu.item>
                                    <x-ui.menu.item icon="network" wire:click="$dispatch('route-editor-open', { type: 'udp' })" data-proxy-route-add-kind="udp">UDP port</x-ui.menu.item>
                                </x-ui.menu>
                            @endif
                        </x-slot:actions>
                    @endif
                    @if (! $traefik)
                        <x-ui.empty size="sm" icon="network" title="The routes are read from Traefik only"
                            description="This server uses {{ $server->proxyType() ? Str::title($server->proxyType()) : 'no proxy' }}." />
                    @elseif ($rows === null)
                        <x-ui.empty size="sm" icon="alert-circle" title="Coolify could not read the routes"
                            description="Check the connection to the server, then open this page again." />
                    @elseif ($rows === [])
                        <x-ui.empty size="sm" icon="globe" title="No routes yet"
                            description="A domain of an application or a service on this server shows here after you deploy it. Add route sends a hostname to something that Coolify does not deploy." />
                    @else
                        @if ($shown->total() === 0)
                            <x-ui.empty size="sm" title="No matching routes" icon="search"
                                :description="trim($search) !== '' ? 'Try another domain or resource, or clear the search.' : 'No route of this kind.'" />
                        @else
                            <x-ui.table label="Routes" columns="minmax(12rem,1.4fr) minmax(9rem,1fr) 6.5rem minmax(9rem,1fr) 9.5rem 7.5rem{{ $canUpdate ? ' 5.75rem' : '' }}" class="transition-opacity"
                                wire:loading.class="opacity-50 pointer-events-none" wire:target="show,search,previousPage,nextPage,perPage,refresh,deleteRoute,toggleRoute">
                                <x-slot:head>
                                    <x-ui.table.th class="pl-5">Domain</x-ui.table.th>
                                    <x-ui.table.th>Resource</x-ui.table.th>
                                    <x-ui.table.th>Type</x-ui.table.th>
                                    <x-ui.table.th>Target</x-ui.table.th>
                                    <x-ui.table.th>HTTPS</x-ui.table.th>
                                    <x-ui.table.th>Status</x-ui.table.th>
                                    @if ($canUpdate)
                                        <x-ui.table.th align="right">Actions</x-ui.table.th>
                                    @endif
                                </x-slot:head>
                                @foreach ($shown as $row)
                                    @php
                                        $custom = $row['custom'];
                                        $redirect = ($custom['type'] ?? null) === 'redirect';
                                        $source = $custom ? 'Custom route' : $row['source'];
                                        $isStream = $row['stream'] ?? false;
                                        $isPathRule = $custom && ! $isStream && ! in_array($row['path'], [\App\Support\TraefikRoutes::path($custom['path'])], true);
                                        $isWww = $custom && $row['host'] === 'www.'.$custom['host'];
                                        $targetsUp = collect($row['targets'])->where('up', true)->count();
                                        $facts = array_filter([
                                            ['Address', $row['url']],
                                            $redirect ? ['Redirects to', $custom['to'].' ('.($custom['permanent'] ? 'permanent' : 'temporary').')'] : null,
                                            $isStream ? ['Port', $custom['port'].'/'.$custom['type'].($custom['entry_point'] ? ' · entry point '.$custom['entry_point'] : '')] : null,
                                            $isStream && $custom['type'] === 'tcp' ? ['Encryption', \App\Support\TraefikRoutes::TLS_MODES[$custom['tls']] ?? 'Plain TCP'] : null,
                                            $isStream && $custom['allow_ips'] ? ['Allowed addresses', implode(', ', $custom['allow_ips'])] : null,
                                            $row['rule'] ? ['Rule', $row['rule']] : null,
                                            $row['routers'] ? ['Routers', implode(', ', $row['routers'])] : null,
                                            $row['entryPoints'] ? ['Entry points', implode(', ', $row['entryPoints']).($row['redirects'] || collect($row['middlewares'])->contains('custom-redirect-to-https') ? ' (HTTP redirects to HTTPS)' : '')] : null,
                                            $row['middlewares'] ? ['Middlewares', implode(', ', $row['middlewares'])] : null,
                                            $redirect || ($custom && $row['service'] === '') ? null : ['Service', $row['service'] ?: 'None'],
                                            $isPathRule ? ['Path rule of', $custom['host'].($custom['path'] ?: '')] : null,
                                            $custom && $custom['health_path'] ? ['Health check', $custom['health_path'].' every '.$custom['health_interval'].' s'] : null,
                                            $custom && $custom['allow_ips'] ? ['Allowed addresses', implode(', ', $custom['allow_ips'])] : null,
                                            $custom && $custom['users'] ? ['Users', collect($custom['users'])->pluck('name')->implode(', ')] : null,
                                            $row['targets'] ? ['Targets', collect($row['targets'])->map(fn ($t) => $t['url'].($t['up'] ? '' : ' (down)'))->implode(', ')] : null,
                                            ($custom['insecure'] ?? false) ? ['Certificate of the address', 'Any certificate is accepted'] : null,
                                            $row['container'] ? ['Container', $row['container']['name'].' · '.$row['container']['status'].($row['container']['health'] ? ' · '.$row['container']['health'] : '')] : null,
                                            $row['certificate'] ? ['Certificate', collect([$row['certificate']['main_domain'], ...($row['certificate']['sans'] ?? [])])->implode(', ').($row['certificate']['expires_at'] ? ' · until '.\Illuminate\Support\Carbon::parse($row['certificate']['expires_at'])->toFormattedDateString() : '')] : null,
                                            $row['resolver'] ? ['Certificate resolver', $row['resolver']] : null,
                                            $row['errors'] ? ['Error', implode(' ', $row['errors'])] : null,
                                        ]);
                                    @endphp
                                    <x-ui.table.row wire:key="proxy-route-{{ md5($row['key']) }}" data-proxy-route="{{ $row['host'] }}" data-state="{{ $row['state']['filter'] }}" :data-proxy-route-custom="$custom['id'] ?? null">
                                        <x-ui.table.cell class="relative flex min-w-0 flex-col justify-center pl-5">
                                            <x-reicon name="chevron-down" ::class="open ? 'opacity-70' : '-rotate-90 opacity-30'" class="absolute top-1/2 left-0 size-3 -translate-y-1/2 transition" />
                                            <span class="truncate font-medium text-neutral-950 dark:text-fg" title="{{ $row['host'].($row['path'] === '/' ? '' : $row['path']) }}">{{ $row['host'] }}@if ($row['path'] !== '/')<span class="text-neutral-500 dark:text-fg-dim">{{ $row['path'] }}</span>@endif</span>
                                        </x-ui.table.cell>
                                        <x-ui.table.cell label="Resource" class="flex min-w-0 items-center gap-2">
                                            @if ($row['resource'])
                                                <span class="flex size-5 shrink-0 items-center justify-center overflow-hidden rounded"><x-resource-logo :resource="$row['resource']['resource']" icon-class="size-4" /></span>
                                                <span class="truncate text-[12.5px] text-neutral-800 dark:text-fg">{{ $row['resource']['name'] }}</span>
                                            @elseif ($custom)
                                                <x-reicon :name="$isStream ? 'network' : ($types[$custom['type']] ?? 'external-link')" class="size-4 shrink-0 opacity-60" />
                                                <span class="{{ $cell }}">{{ $isStream ? strtoupper($custom['type']).' port' : ($redirect || $isWww ? 'Redirect' : ($isPathRule ? 'Path rule' : 'Outside Coolify')) }}</span>
                                            @else
                                                <x-reicon name="file-content" class="size-4 shrink-0 opacity-60" />
                                                <span class="{{ $cell }}">{{ $row['source'] === 'Docker labels' ? 'Other container' : 'Configuration file' }}</span>
                                            @endif
                                        </x-ui.table.cell>
                                        <x-ui.table.cell label="Type" class="flex min-w-0 items-center">
                                            <x-ui.badge variant="tag" :tone="$custom ? 'accent' : 'neutral'">{{ $custom ? 'Custom' : ($row['source'] === 'Docker labels' ? 'Docker label' : 'Config file') }}</x-ui.badge>
                                        </x-ui.table.cell>
                                        <x-ui.table.cell label="Target" class="flex min-w-0 flex-col justify-center">
                                            @if ($redirect)
                                                <span class="{{ $cell }}" title="{{ $custom['to'] }}">{{ $custom['to'] }}</span>
                                            @else
                                                <span class="{{ $cell }}" title="{{ collect($row['targets'])->pluck('url')->implode(', ') }}">{{ $row['targets'][0]['url'] ?? ($custom && ! $isPathRule ? ($custom['targets'][0] ?? $row['service']) : $row['service']) }}</span>
                                                @if (count($row['targets']) > 1)
                                                    <span class="mt-0.5 truncate text-[11.5px] text-neutral-500 dark:text-fg-faint">{{ $targetsUp }} of {{ count($row['targets']) }} up</span>
                                                @endif
                                            @endif
                                        </x-ui.table.cell>
                                        <x-ui.table.cell label="HTTPS" class="flex min-w-0 items-center gap-2 text-[12px] text-neutral-600 dark:text-fg-dim">
                                            <x-reicon :name="$isStream ? 'network' : ($row['https']['text'] === 'HTTP only' ? 'link' : 'shield-star')" @class(['size-4 shrink-0', 'text-warning' => $row['https']['tone'] === 'warning', 'text-error' => $row['https']['tone'] === 'error', 'opacity-60' => in_array($row['https']['tone'], ['success', 'neutral'], true)]) />
                                            <span class="truncate">{{ $row['https']['text'] }}</span>
                                        </x-ui.table.cell>
                                        <x-ui.table.cell label="Status" class="flex items-center">
                                            <x-ui.badge variant="tag" dot :tone="$row['state']['tone']">{{ $row['state']['text'] }}</x-ui.badge>
                                        </x-ui.table.cell>
                                        @if ($canUpdate)
                                            <x-ui.table.actions class="justify-end">
                                                @if ($custom)
                                                    <span class="flex items-center justify-end gap-0.5">
                                                        <x-ui.button variant="ghost" square size="sm" :label="($custom['enabled'] ? 'Turn off the route of ' : 'Turn on the route of ').$row['host']" :tooltip="$custom['enabled'] ? 'Turn off' : 'Turn on'"
                                                            wire:click="toggleRoute('{{ $custom['id'] }}')" data-proxy-route-toggle><x-reicon :name="$custom['enabled'] ? 'stop-circle' : 'play-circle'" class="size-4" /></x-ui.button>
                                                        <x-ui.button variant="ghost" square size="sm" :label="'Change the route of '.$row['host']" tooltip="Change"
                                                            wire:click="$dispatch('route-editor-open', { id: '{{ $custom['id'] }}' })" data-proxy-route-edit><x-reicon name="edit" class="size-4" /></x-ui.button>
                                                        <x-modal-confirmation title="Delete the route?"
                                                            submitAction="deleteRoute('{{ $custom['id'] }}')"
                                                            :actions="['Traefik stops routing '.$row['host'].($row['path'] === '/' ? '' : $row['path']).' at once.', 'The address behind it is not changed.']"
                                                            step2ButtonText="Delete route" :confirmWithPassword="false" :confirmWithText="false">
                                                            <x-slot:trigger>
                                                                <x-ui.button variant="ghost" square size="sm" danger :label="'Delete the route of '.$row['host']" tooltip="Delete" data-proxy-route-delete><x-reicon name="trash" class="size-4" /></x-ui.button>
                                                            </x-slot:trigger>
                                                        </x-modal-confirmation>
                                                    </span>
                                                @endif
                                            </x-ui.table.actions>
                                        @endif
                                        <x-slot:details>
                                            <div class="col-start-1 col-end-[-1] min-w-0 pt-1 pb-4 pl-5" data-proxy-route-details>
                                                <div class="w-fit max-w-full min-w-[28rem] overflow-hidden rounded-lg border border-neutral-200 dark:border-white/[0.07]">
                                                    <dl class="grid gap-x-4 gap-y-1.5 border-b border-neutral-100 px-4 py-3 text-[12px] last:border-b-0 dark:border-white/[0.05]" style="grid-template-columns: 9rem minmax(0, 1fr)">
                                                        @foreach ($facts as [$factLabel, $factValue])
                                                            <dt class="text-neutral-500 dark:text-fg-dim">{{ $factLabel }}</dt>
                                                            <dd @class(['break-words', 'text-error' => $factLabel === 'Error', 'text-neutral-800 dark:text-fg' => $factLabel !== 'Error', 'font-mono text-[11.5px]' => in_array($factLabel, ['Rule', 'Routers', 'Targets', 'Middlewares', 'Service'], true)])>{{ $factValue }}</dd>
                                                        @endforeach
                                                    </dl>
                                                    <div class="flex flex-wrap items-center gap-x-4 gap-y-1 bg-neutral-50 px-4 py-2 text-[11px] text-neutral-500 dark:bg-white/[0.02] dark:text-fg-dim">
                                                        <span class="inline-flex items-center gap-1.5"><x-reicon name="network" class="size-4" />{{ $source }}</span>
                                                        @unless ($isStream)
                                                            <a href="{{ $row['url'] }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1 font-medium text-neutral-800 hover:underline dark:text-fg">Open {{ $row['host'] }} ↗</a>
                                                        @endunless
                                                        @if ($custom && $canUpdate)
                                                            <button type="button" wire:click="$dispatch('route-editor-open', { id: '{{ $custom['id'] }}' })" class="ml-auto font-medium text-neutral-800 hover:underline dark:text-fg" data-proxy-route-open>Change route →</button>
                                                        @elseif ($row['resource']['href'] ?? null)
                                                            <a href="{{ $row['resource']['href'] }}" {{ wireNavigate() }} class="ml-auto font-medium text-neutral-800 hover:underline dark:text-fg">Open resource →</a>
                                                        @elseif (! $custom && $row['source'] === 'Dynamic configuration')
                                                            <a href="{{ route('server.proxy.config', ['server_uuid' => $server->uuid]) }}#server-proxy-dynamic-section" {{ wireNavigate() }} class="ml-auto font-medium text-neutral-800 hover:underline dark:text-fg">Open dynamic configuration →</a>
                                                        @endif
                                                    </div>
                                                </div>
                                            </div>
                                        </x-slot:details>
                                    </x-ui.table.row>
                                @endforeach
                                <x-slot:footer>
                                    <x-table-pagination :from="$shown->firstItem()" :to="$shown->lastItem()" :total="$shown->total()"
                                        :current-page="$shown->currentPage()" :last-page="$shown->lastPage()" wire-target="previousPage,nextPage,perPage"
                                        previous-action="previousPage" next-action="nextPage">
                                        <x-slot:pageSize>
                                            <x-page-size-select model="perPage" livewire storage-key="coolify.page-size.server-proxy-routes" />
                                        </x-slot:pageSize>
                                    </x-table-pagination>
                                </x-slot:footer>
                            </x-ui.table>
                        @endif
                    @endif
                </x-ui.section>

                {{-- c. The form of a custom route: a dialog with a sidebar (opens on the event route-editor-open). --}}
                @if ($traefik && $canUpdate)
                    <livewire:server.proxy.route-editor :server="$server" wire:key="proxy-route-editor-{{ $server->id }}" />
                @endif
            @endif
        </div>
    </div>
</div>
