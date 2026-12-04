<div>
    <x-slot:title>
        {{ data_get_str($server, 'name')->limit(10) }} > Proxy requests | Coolify
    </x-slot>

    <livewire:server.navbar :server="$server" />

    @php
        $canUpdate = auth()->user()?->can('update', $server) ?? false;
        $tone = fn (int $status) => $status >= 500 ? 'error' : ($status >= 400 ? 'warning' : ($status >= 300 ? 'info' : 'success'));
        $bytes = fn (?int $n) => $n === null ? '—' : formatBytes($n);
        $ms = function (?float $value) {
            if ($value === null) {
                return '—';
            }

            return $value < 1000 ? round($value).' ms' : rtrim(rtrim(number_format($value / 1000, 2), '0'), '.').' s';
        };
        $groupLabel = 'block px-2 pt-2 pb-1 text-[11px] font-medium text-neutral-500 dark:text-fg-dim';
        $spanText = ['1h' => 'hour', '24h' => '24 hours', '7d' => '7 days'][$within];
    @endphp

    <div class="server-settings-workspace application-settings-workspace mt-4 grid w-full max-w-none min-w-0 gap-8 lg:mt-0 xl:grid-cols-[210px_minmax(0,1fr)] xl:gap-8">
        <x-server.sidebar :server="$server" activeMenu="proxy" activeSubMenu="requests" />

        <div class="flex w-full min-w-0 flex-col gap-6" @if ($live && $traefik && $shown->currentPage() === 1 && ! $sheet) wire:poll.5s.visible @endif>
            @if (! $traefik)
                <x-ui.section title="Requests">
                    <x-ui.empty size="sm" icon="network" title="Requests need Traefik on a validated server"
                        description="This page reads the access log of the Traefik proxy." />
                </x-ui.section>
            @else
                @if ($accessLogOff)
                    <x-ui.notice variant="row" tone="warning" icon="alert-circle" title="The access log is off"
                        detail="Traefik writes no line for a request, so this page has nothing to show. Turn the access log on (JSON), then restart the proxy."
                        data-proxy-access-log-off>
                        @if ($canUpdate)
                            <x-slot:action>
                                <x-ui.button size="sm" wire:click="turnOnAccessLog" loading-target="turnOnAccessLog">Turn on access log</x-ui.button>
                            </x-slot:action>
                        @endif
                    </x-ui.notice>
                @elseif ($withoutHosts)
                    <x-ui.notice variant="row" tone="warning" icon="alert-circle" title="The requests have no host names"
                        detail="The access log is in the Common Log Format, which has no host and only the total time. In JSON, Traefik writes the host of each request, the app's own time and the received size. Switch to JSON, then restart the proxy."
                        data-proxy-access-log-common>
                        @if ($canUpdate)
                            <x-slot:action>
                                <x-ui.button size="sm" wire:click="turnOnAccessLog" loading-target="turnOnAccessLog">Switch to JSON</x-ui.button>
                            </x-slot:action>
                        @endif
                    </x-ui.notice>
                @elseif ($server->hasPendingProxyConfiguration())
                    <x-ui.notice variant="row" tone="warning" icon="refresh" title="Restart required"
                        detail="The saved proxy configuration differs from the running one. Restart the proxy to apply it." />
                @endif

                {{-- Summary: the requests of the time span by status class, as the tiles of Vulnerabilities › Summary (a click
                     shows only that class in the list; again: all). The other filters (hosts, method, search) apply. --}}
                @if ($ok && $total > 0)
                    @php
                        // "107 · 67 %"; none: "None", as the Vulnerabilities tiles.
                        $part = function (int $n) use ($total) {
                            $percent = $n / $total * 100;

                            return $n === 0 ? 'None' : number_format($n).' · '.($percent < 0.1 ? 'under 0.1' : number_format($percent, $percent < 10 ? 1 : 0)).' %';
                        };
                        // Label, value, x-reicon name, the status class that the tile shows (null: all).
                        $statTiles = [
                            ['All requests', number_format($total).' '.Str::plural('request', $total), 'globe', null],
                            ['2xx · Success', $part($classCounts['2xx']), 'check-circle', '2xx'],
                            ['3xx · Redirect', $part($classCounts['3xx']), 'arrow-right', '3xx'],
                            ['4xx · Client error', $part($classCounts['4xx']), 'alert-circle', '4xx'],
                            ['5xx · Server error', $part($classCounts['5xx']), 'alert-triangle', '5xx'],
                        ];
                    @endphp
                    <x-ui.section id="server-proxy-requests-summary-section" title="Summary"
                        info="The requests of the last {{ $spanText }} by status class{{ $capped ? ', in the newest '.number_format(\App\Support\ProxyLog::MAX_LINES).' lines of the log' : '' }}. The Hosts, Method and search filters apply. Click one to show only those requests in the list; click it again for all.">
                        <div class="@container min-w-0" data-proxy-request-stats>
                            <dl class="grid min-w-0 grid-cols-2 gap-2 @min-[60rem]:grid-cols-5">
                                @foreach ($statTiles as [$tileLabel, $tileValue, $tileIcon, $tileClass])
                                    @php $pressed = $tileClass === null ? $status === [] : $status === [$tileClass]; @endphp
                                    <button type="button" wire:click="showStatus({{ $tileClass === null ? 'null' : "'".$tileClass."'" }})"
                                        aria-pressed="{{ $pressed ? 'true' : 'false' }}" title="{{ $tileClass === null ? 'Show all requests' : 'Show only these in the list' }}"
                                        @class([
                                            'flex min-w-0 cursor-pointer items-center gap-3 rounded-xl border bg-neutral-50 p-3 text-left transition-colors hover:border-neutral-300 dark:bg-white/[0.04] dark:hover:border-white/[0.14]',
                                            'border-coollabs dark:border-brand-light' => $pressed,
                                            'border-neutral-200 dark:border-white/[0.07]' => ! $pressed,
                                        ])
                                        data-proxy-request-stat="{{ $tileClass ?? 'all' }}">
                                        <span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-neutral-500/10 text-neutral-500 dark:text-fg-dim" aria-hidden="true">
                                            <x-reicon :name="$tileIcon" class="size-[18px]" />
                                        </span>
                                        <span class="min-w-0 flex-1">
                                            <dt class="block truncate text-[13px] font-medium text-neutral-950 dark:text-fg">{{ $tileLabel }}</dt>
                                            <dd class="mt-0.5 truncate text-[12px] text-neutral-500 tabular-nums dark:text-fg-dim">{{ $tileValue }}</dd>
                                        </span>
                                    </button>
                                @endforeach
                            </dl>
                        </div>
                    </x-ui.section>
                @endif

                {{-- Requests, as n4-supervisor's: the filters and Live in the header, the log below, a row opens the sheet. --}}
                <x-ui.section id="server-proxy-requests-section" title="Requests"
                    info="Every request Traefik served in the last {{ $spanText }}, newest first. Click a row for its timing and all fields.">
                    <x-slot:actions>
                        <span class="mr-1 text-xs text-neutral-500 max-sm:hidden dark:text-fg-dim">
                            @if ($live && $shown->currentPage() > 1)
                                Live updates on page 1, newest first
                            @else
                                Updated {{ \Illuminate\Support\Carbon::parse($readAt)->diffForHumans() }}
                            @endif
                        </span>
                        <x-table.search pill placeholder="IP, path or hostname" loading-target="search" maxlength="100" wire:model.live.debounce.300ms="search" />
                        <x-table.filter square icon="globe" title="Hosts" width="w-72!" :active-count="count($hosts)" :active-text="count($hosts) === 1 ? $hosts[0] : (count($hosts) ? count($hosts).' hosts' : null)" reset-action="resetHosts" reset-label="Clear filters">
                            {{-- A search over the hosts, as the searchable x-ui.select (in the browser). --}}
                            <div x-data="{ query: '' }">
                                <div class="searchable-listbox-search relative">
                                    <x-reicon name="search" class="pointer-events-none absolute top-1/2 left-3 size-3 -translate-y-1/2 text-neutral-400 dark:text-fg-faint" />
                                    <input type="search" x-model="query" autocomplete="off" placeholder="Search hosts…" class="searchable-listbox-search-input"
                                        x-on:keydown.stop aria-label="Search hosts" data-proxy-host-search />
                                </div>
                                <span class="{{ $groupLabel }}">Hosts</span>
                                @forelse ($hostOptions as $host)
                                    <button type="button" class="listbox-option" role="option" wire:key="host-option-{{ md5($host) }}"
                                        x-show="! query || @js(mb_strtolower($host)).includes(query.toLowerCase())"
                                        aria-selected="{{ in_array($host, $hosts, true) ? 'true' : 'false' }}" wire:click="toggle('hosts', {{ \Illuminate\Support\Js::from($host) }})">
                                        <span class="truncate" title="{{ $host }}">{{ $host }}</span>
                                        <x-ui.option-check />
                                    </button>
                                @empty
                                    <span class="block px-2 py-1.5 text-[12px] text-neutral-500 dark:text-fg-dim">No hosts in this time span</span>
                                @endforelse
                            </div>
                        </x-table.filter>
                        <x-table.filter square :active-count="count($status) + count($method)" :active-text="count($status) + count($method) === 1 ? ($status[0] ?? $method[0]) : (count($status) + count($method) ? (count($status) + count($method)).' filters' : null)" reset-action="resetFilters" reset-label="Clear filters">
                            <span class="{{ $groupLabel }}">Status</span>
                            @foreach (\App\Livewire\Server\Proxy\Requests::CLASSES as $class)
                                <button type="button" class="listbox-option" role="option" wire:key="status-option-{{ $class }}"
                                    aria-selected="{{ in_array($class, $status, true) ? 'true' : 'false' }}" wire:click="toggle('status', '{{ $class }}')">
                                    <span>{{ $class }}</span><x-ui.option-check />
                                </button>
                            @endforeach
                            <span class="{{ $groupLabel }}">Method</span>
                            @foreach (\App\Livewire\Server\Proxy\Requests::METHODS as $name)
                                <button type="button" class="listbox-option" role="option" wire:key="method-option-{{ $name }}"
                                    aria-selected="{{ in_array($name, $method, true) ? 'true' : 'false' }}" wire:click="toggle('method', '{{ $name }}')">
                                    <span>{{ $name }}</span><x-ui.option-check />
                                </button>
                            @endforeach
                        </x-table.filter>
                        <x-ui.select id="within" live size="sm" aria-label="Time span"
                            :options="[['value' => '1h', 'label' => 'Last hour'], ['value' => '24h', 'label' => 'Last 24 hours'], ['value' => '7d', 'label' => 'Last 7 days']]" />
                        <span class="mx-1 h-5 w-px bg-neutral-200 dark:bg-white/[0.08]" aria-hidden="true"></span>
                        <x-ui.button size="sm" wire:click="toggleLive" :pressed="$live" data-proxy-live>
                            @if ($live)
                                <x-ui.badge.dot tone="success" live /> Live
                            @else
                                <x-reicon name="play-circle" class="size-3.5" /> Paused
                            @endif
                        </x-ui.button>
                    </x-slot:actions>

                    @if ($capped)
                        <p class="mb-3 text-xs text-neutral-500 dark:text-fg-dim">Coolify read the newest {{ number_format(\App\Support\ProxyLog::MAX_LINES) }} lines of the log; older requests of this time span are not in them.</p>
                    @endif

                    @if (! $ok)
                        <x-ui.empty size="sm" icon="alert-circle" title="Coolify could not read the proxy log" description="Check the connection to the server." />
                    @elseif ($shown->total() === 0)
                        <x-ui.empty size="sm" icon="file-content" title="No requests"
                            :description="$filtered ? 'Nothing matches the filters in this time span.' : 'No requests in this range yet.'" />
                    @else
                        <x-ui.table label="Requests" columns="6rem 12rem minmax(18rem,1fr) 6rem 6.25rem 6.5rem 7rem 9.5rem 5.5rem" class="transition-opacity"
                            wire:loading.class="opacity-50 pointer-events-none" wire:target="status,method,hosts,within,search,toggle,resetFilters,resetHosts,previousPage,nextPage,perPage">
                            <x-slot:head>
                                <x-ui.table.th>Time</x-ui.table.th>
                                <x-ui.table.th>Host</x-ui.table.th>
                                <x-ui.table.th>Path</x-ui.table.th>
                                <x-ui.table.th>Status</x-ui.table.th>
                                <x-ui.table.th align="right">Duration</x-ui.table.th>
                                <x-ui.table.th align="right">Sent</x-ui.table.th>
                                <x-ui.table.th align="right">Received</x-ui.table.th>
                                <x-ui.table.th>Client IP</x-ui.table.th>
                                <x-ui.table.th>Country</x-ui.table.th>
                            </x-slot:head>
                            @foreach ($shown as $request)
                                @php $at = $request['at'] ? \Illuminate\Support\Carbon::parse($request['at']) : null; @endphp
                                <x-ui.table.row wire:key="proxy-request-{{ $request['key'] }}" class="cursor-pointer" x-on:click="$wire.sheet = true" wire:click="openRequest('{{ $request['key'] }}')" data-proxy-request data-status="{{ $request['status'] }}">
                                    <x-ui.table.cell class="text-[13px] text-neutral-600 tabular-nums dark:text-fg-dim" title="{{ $at?->format('M j, Y H:i:s') }} UTC">{{ $at?->format('H:i:s') ?? '—' }}</x-ui.table.cell>
                                    <x-ui.table.cell label="Host" class="truncate text-[13px] text-neutral-900 dark:text-fg" title="{{ $request['route'] }}">{{ $request['route'] }}</x-ui.table.cell>
                                    <x-ui.table.cell label="Path" class="flex min-w-0 items-center gap-2">
                                        <x-ui.badge variant="code" class="shrink-0">{{ $request['method'] }}</x-ui.badge>
                                        <span class="truncate text-[13px] text-neutral-900 dark:text-fg" title="{{ $request['path'] }}">{{ $request['path'] }}</span>
                                    </x-ui.table.cell>
                                    <x-ui.table.cell label="Status" class="flex items-center"><x-ui.badge variant="tag" dot :tone="$tone($request['status'])">{{ $request['status'] }}</x-ui.badge></x-ui.table.cell>
                                    <x-ui.table.cell label="Duration" class="text-right text-[13px] text-neutral-900 tabular-nums dark:text-fg">{{ $ms($request['ms']) }}</x-ui.table.cell>
                                    <x-ui.table.cell label="Sent" class="text-right text-[13px] text-neutral-900 tabular-nums dark:text-fg">{{ $bytes($request['size']) }}</x-ui.table.cell>
                                    <x-ui.table.cell label="Received" class="text-right text-[13px] text-neutral-900 tabular-nums dark:text-fg">{{ $bytes($request['received']) }}</x-ui.table.cell>
                                    <x-ui.table.cell label="Client IP" class="truncate text-[13px] text-neutral-900 tabular-nums dark:text-fg">{{ $request['client'] }}</x-ui.table.cell>
                                    <x-ui.table.cell label="Country" class="text-[13px] text-neutral-600 dark:text-fg-dim">{{ $request['country'] ?? '—' }}</x-ui.table.cell>
                                </x-ui.table.row>
                            @endforeach
                            <x-slot:footer>
                                <x-table-pagination :from="$shown->firstItem()" :to="$shown->lastItem()" :total="$shown->total()"
                                    :current-page="$shown->currentPage()" :last-page="$shown->lastPage()" wire-target="previousPage,nextPage,perPage"
                                    previous-action="previousPage" next-action="nextPage">
                                    <x-slot:pageSize>
                                        <x-page-size-select model="perPage" livewire :options="[10, 20, 50, 100]" storage-key="coolify.page-size.server-proxy-requests" />
                                    </x-slot:pageSize>
                                </x-table-pagination>
                            </x-slot:footer>
                        </x-ui.table>
                    @endif
                </x-ui.section>

                {{-- The request: its timing and every field of its access log line (RequestSheet). --}}
                <x-ui.dialog placement="right" size="lg" wire-open="sheet"
                    :title="$current ? $current['method'].' '.$current['path'] : 'Request'"
                    :description="$current ? $current['route'].' · '.($current['at'] ? \Illuminate\Support\Carbon::parse($current['at'])->format('M j, Y H:i:s').' UTC' : '') : null">
                    <div class="grid gap-4" wire:loading.grid wire:target="openRequest" aria-hidden="true">
                        <x-ui.skeleton class="h-5 w-48" />
                        <x-ui.skeleton class="h-24 w-full" />
                        <x-ui.skeleton :lines="6" />
                    </div>
                    @if ($current)
                        @php
                            $total = (float) $current['ms'];
                            $spans = [['label' => 'Total', 'duration' => $total, 'color' => 'var(--ui-fg-3)']];
                            if ($current['origin_ms'] !== null) {
                                $spans[] = ['label' => 'App', 'duration' => $current['origin_ms'], 'start' => 0, 'depth' => 1, 'color' => '#3b82f6', 'detail' => $current['backend']];
                                $spans[] = ['label' => 'Traefik', 'duration' => $current['overhead_ms'] ?? max(0, $total - $current['origin_ms']), 'start' => $current['origin_ms'], 'depth' => 1, 'color' => 'var(--ui-fg-3)'];
                            } else {
                                $spans[] = ['label' => $current['backend'] ? 'Traefik and the app' : 'Traefik', 'duration' => $total, 'start' => 0, 'depth' => 1, 'color' => '#3b82f6', 'detail' => $current['backend']];
                            }
                            $outcome = match (true) {
                                $current['router'] === null || str_starts_with((string) $current['router'], 'catchall') => 'None: the error page answered',
                                $current['backend'] === null && $current['status'] >= 300 && $current['status'] < 400 => 'None: Traefik redirected',
                                $current['origin_status'] !== null => 'Answered '.$current['origin_status'],
                                default => \App\Support\ProxyLog::meaning($current['status'], $current['router'], $current['backend']),
                            };
                            $items = [
                                ['Request', $current['method'].' '.$current['path'], true],
                                ['Host', $current['route'], false],
                                ['Resource', $current['resource']['name'] ?? '—', false],
                                ['Client IP', $current['client'], true],
                                ['Country', $current['country'] ?? '—', false],
                                ['Protocol', $current['protocol'], false],
                                ['TLS version', $current['tls'] ?? '—', false],
                                ['Received', $bytes($current['received']), false],
                                ['Sent', $bytes($current['size']), false],
                                ['Router', $current['router'] ?? '—', true],
                                ['Upstream address', $current['backend'] ?? '—', (bool) $current['backend']],
                                ['Upstream result', $outcome, false],
                                ['Upstream status', $current['origin_status'] ?? '—', false],
                                ['App time', $ms($current['origin_ms']), false],
                                ['Traefik time', $ms($current['overhead_ms']), false],
                                ['User agent', $current['agent'] ?? '—', (bool) $current['agent']],
                                ['Referer', $current['referer'] ?? '—', false],
                            ];
                        @endphp
                        <div class="grid gap-6" wire:loading.remove wire:target="openRequest" data-proxy-request-sheet>
                            <div class="flex flex-wrap items-center gap-2 text-[13px] text-neutral-600 dark:text-fg-dim">
                                <x-ui.badge variant="tag" dot :tone="$tone($current['status'])">{{ $current['status'] }}</x-ui.badge>
                                <span class="tabular-nums">{{ $ms($current['ms']) }}</span>
                                <span class="text-neutral-400 dark:text-fg-faint">·</span>
                                <span>{{ $bytes($current['size']) }} sent</span>
                                <span class="text-neutral-400 dark:text-fg-faint">·</span>
                                <span>{{ $bytes($current['received']) }} received</span>
                            </div>
                            <div class="grid gap-2">
                                <h3 class="text-[13px] font-medium text-neutral-950 dark:text-fg">Timing</h3>
                                <x-ui.waterfall :label="'Timing of '.$current['method'].' '.$current['path']" :spans="$spans" />
                                @if ($current['origin_ms'] === null)
                                    <p class="text-xs text-neutral-500 dark:text-fg-dim">The access log in Common Log Format has only the total time. With Traffic Analytics on (JSON log), the app's own time shows apart.</p>
                                @endif
                            </div>
                            <x-ui.rows label-width="9.5rem">
                                @foreach ($items as [$itemLabel, $itemValue, $copy])
                                    <x-ui.rows.row :label="$itemLabel">
                                        <span class="flex min-w-0 items-center gap-1.5">
                                            <span class="min-w-0 break-words">{{ $itemValue }}</span>
                                            @if ($copy)<x-ui.clipboard :value="(string) $itemValue" :label="'Copy '.$itemLabel" />@endif
                                        </span>
                                    </x-ui.rows.row>
                                @endforeach
                            </x-ui.rows>
                        </div>
                    @endif
                </x-ui.dialog>
            @endif
        </div>
    </div>
</div>
