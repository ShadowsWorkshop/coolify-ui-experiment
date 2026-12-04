<?php
$rangeListboxOptions = [
    ['value' => '24h', 'label' => 'Last 24 hours'],
    ['value' => '7d', 'label' => 'Last 7 days'],
    ['value' => '30d', 'label' => 'Last 30 days'],
];

$dimensionLabels = [
    'referer' => 'Referrers',
    'browser' => 'Browsers',
    'os' => 'Operating systems',
];

$serverListboxOptions = array_merge(
    [['value' => '', 'label' => 'All servers']],
    collect($serverOptions)->map(fn ($name, $uuid) => ['value' => $uuid, 'label' => $name])->values()->all(),
);
$appListboxOptions = array_merge(
    [['value' => '', 'label' => 'All resources']],
    $appGroupedOptions,
);
?>
<div class="flex w-full min-w-0 flex-col gap-6">
    @if ($scopedServerUuid === null)
        <x-slot:title>
            Analytics | Coolify
        </x-slot>
    @endif

    {{-- Header --}}
    <div class="flex flex-col gap-4">
        @if ($scopedServerUuid === null)
            <div class="min-w-0">
                <h1 class="min-w-0 text-[24px]! leading-7! font-semibold! tracking-tight!">Analytics</h1>
                <p class="mt-1 text-[13px] text-neutral-500 dark:text-fg-dim">
                    Request traffic across every application and server, reported by Sentinel.
                </p>
            </div>
        @endif

    </div>

    {{-- Nudge: enabled-eligible servers that haven't turned traffic analytics on yet. --}}
    @if ($scopedServerUuid === null && ! empty($eligibleDisabledServers))
        <x-ui.notice variant="row" tone="accent" wire:key="analytics-traffic-nudge"
            x-data="{ dismissed: localStorage.getItem('traffic-nudge-{{ $nudgeKey }}') === '1' }" x-show="!dismissed" x-cloak
            :title="count($eligibleDisabledServers) === 1 ? '1 server can start collecting traffic analytics' : count($eligibleDisabledServers).' servers can start collecting traffic analytics'"
            detail="Enabling regenerates the proxy config and restarts the proxy + Sentinel (a brief blip). Works with Traefik & Caddy.">
            <x-slot:action>
                <div class="flex shrink-0 items-center gap-2">
                    @if (count($eligibleDisabledServers) === 1)
                        <x-ui.button :href="route('server.analytics', ['server_uuid' => $eligibleDisabledServers[0]['uuid']])" :wire:navigate="wireNavigate() !== ''">
                            Set up on {{ \Illuminate\Support\Str::limit($eligibleDisabledServers[0]['name'], 16) }}
                        </x-ui.button>
                    @else
                        <x-ui.button :href="route('server.index')" :wire:navigate="wireNavigate() !== ''">
                            View servers
                        </x-ui.button>
                    @endif
                    <x-ui.button variant="ghost" size="sm" square label="Dismiss"
                        x-on:click="dismissed = true; localStorage.setItem('traffic-nudge-{{ $nudgeKey }}', '1')">
                        <x-ui.icon name="x" :size="14" />
                    </x-ui.button>
                </div>
            </x-slot:action>
        </x-ui.notice>
    @endif

    @if ($servers->isEmpty())
        @if ($scopedServerUuid === null)
            <x-empty size="sm" title="Traffic analytics is not enabled"
                description="Enable traffic analytics on a server to see request analytics here."
                icon-name="analytics">
                <x-slot:contents>
                    <x-ui.button :href="route('server.index')" :wire:navigate="wireNavigate() !== ''">
                        View servers
                    </x-ui.button>
                </x-slot:contents>
            </x-empty>
        @endif
    @else
        @if ($live)
            <div wire:poll.60s="loadData" class="hidden"></div>
        @endif

        {{-- Traffic: the filters in the header, then the numbers and requests over time. --}}
        <x-ui.section id="analytics-overview-section" title="Traffic"
            info="Requests through the proxy, reported by Sentinel, for the chosen resource and time range.">
            <x-slot:actions>
                @if ($scopedServerUuid === null)
                    <span class="contents" wire:key="analytics-server-filter"><x-ui.select id="serverUuid" live size="sm" aria-label="Server" :options="$serverListboxOptions" /></span>
                @endif
                {{-- Re-keyed on the server filter, so its options follow the server. --}}
                <span class="contents" wire:key="app-filter-{{ $serverUuid }}"><x-ui.select id="appUuid" live size="sm" aria-label="Resource" :options="$appListboxOptions" /></span>
                <x-ui.select id="range" size="sm" onChange="setRange" :onChangeArgs="[]" aria-label="Time range" :options="$rangeListboxOptions" />
                <span class="mx-1 h-5 w-px bg-neutral-200 dark:bg-white/[0.08]" aria-hidden="true"></span>
                <x-live-toggle :active="$live" storageKey="traffic-live" title="Turn live refresh on or off (updates every 60 seconds)" />
            </x-slot:actions>

            @if (! $overview)
                <x-ui.empty size="sm" icon="analytics" title="No requests in this range"
                    description="Numbers show here once the proxy has served requests. Choose a longer range or another resource." />
            @else
                @php
                    $kpis = [
                        ['Requests', 'analytics', compactNumber($overview['requests'] ?? 0), number_format($overview['requests'] ?? 0).' requests', 'requests', '--chart-status-3xx', 'requestsSpark', $this->requestsSpark(), null],
                        ['Unique visitors', 'teams', compactNumber($overview['uniqueVisitors'] ?? 0), number_format($overview['uniqueVisitors'] ?? 0).' unique visitors', 'visitors', '--chart-status-2xx', 'uniquesSpark', $this->uniquesSpark(), $uniquesApproximate ? 'Summed across servers or services: a visitor seen on more than one can count twice.' : null],
                        ['Bandwidth', 'download', formatBytes($this->bandwidthBytes()), null, 'bandwidth', '--chart-spark-bandwidth', 'bandwidthSpark', $this->bandwidthSpark(), null],
                        ['Error rate', 'alert-triangle', $this->errorRate().'%', '4xx and 5xx answers', 'errors', '--chart-status-5xx', 'errorsSpark', $this->errorsSpark(), null],
                        ['p95 latency', 'time-back', formatLatency($overview['latencyP95'] ?? 0), '95% of requests were faster', 'latency', '--chart-status-4xx', 'latencySpark', $this->latencySpark(), $latencyApproximate ? 'The highest p95 across servers or services, not a merged percentile.' : null],
                    ];
                @endphp
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5" data-analytics-kpis>
                    @foreach ($kpis as [$kpiLabel, $kpiIcon, $kpiValue, $kpiTitle, $kpiKey, $kpiColor, $kpiSparkKey, $kpiSpark, $kpiApprox])
                        <div class="flex min-w-0 flex-col rounded-lg border border-neutral-200 px-4 pt-3 pb-2 dark:border-white/[0.07]" data-kpi="{{ $kpiKey }}">
                            <span class="flex items-center gap-1.5 text-[12px] text-neutral-500 dark:text-fg-dim">
                                <x-reicon :name="$kpiIcon" variant="duotone" class="size-4" />
                                {{ $kpiLabel }}
                                @if ($kpiApprox)<x-helper :helper="$kpiApprox" :label="'About '.$kpiLabel" />@endif
                            </span>
                            <span class="mt-1 text-xl font-semibold text-neutral-950 tabular-nums dark:text-fg" @if ($kpiTitle) title="{{ $kpiTitle }}" @endif>{{ $kpiValue }}</span>
                            <div class="mt-auto pt-2">
                                @include('livewire.traffic._sparkline', [
                                    'id' => $chartId.'-spark-'.$kpiKey,
                                    'initial' => $kpiSpark,
                                    'colorVar' => $kpiColor,
                                    'event' => 'refreshChartData-'.$chartId.'-status',
                                    'key' => $kpiSparkKey,
                                ])
                            </div>
                        </div>
                    @endforeach
                </div>
                <div class="mt-4">
                    @include('livewire.traffic._requests-chart')
                </div>
            @endif
        </x-ui.section>

        @if ($overview)
            @php
                $ipModeEnum = \App\Enums\TrafficIpMode::tryFrom($ipMode) ?? \App\Enums\TrafficIpMode::Full;
                $rowsOf = fn (string $dimension) => data_get($breakdowns, $dimension, []);
                $countries = data_get($breakdowns, 'country', []);
                // Fold raw values into one row per label (several device values read as Desktop; status codes by class).
                $foldRows = function (iterable $rows, callable $labelOf) {
                    $folded = [];
                    foreach ($rows as $row) {
                        $raw = (string) ($row['value'] ?? '');
                        $key = $raw === '__other__' ? '__other__' : $labelOf($raw);
                        $folded[$key]['value'] = $key;
                        $folded[$key]['requests'] = ($folded[$key]['requests'] ?? 0) + (int) ($row['requests'] ?? 0);
                        $folded[$key]['bytesOut'] = ($folded[$key]['bytesOut'] ?? 0) + (int) ($row['bytesOut'] ?? 0);
                    }

                    return collect($folded)->sortByDesc('requests')->values()->all();
                };
                $deviceRows = $foldRows($rowsOf('device'), fn ($raw) => deviceLabel($raw));
                $statusClassRows = $foldRows($rowsOf('status'), fn ($raw) => match ($raw[0] ?? '') {
                    '1' => '1xx informational', '2' => '2xx success', '3' => '3xx redirect', '4' => '4xx client error', '5' => '5xx server error',
                    default => 'No response status',
                });
                // A tab shows only what has data; a tab without any data shows one empty state.
                $tabs = [
                    'pages' => ['Pages', ! empty($topHosts) || ! empty($topApps) || ! empty($topPaths)],
                    'visitors' => ['Visitors', ! empty($countries) || ! empty($deviceRows) || collect(['browser', 'os', 'referer', 'ip'])->contains(fn ($d) => ! empty($rowsOf($d)))],
                    'responses' => ['Responses', collect(['status', 'protocol', 'cache'])->contains(fn ($d) => ! empty($rowsOf($d)))],
                    'bots' => ['Bots', collect(['agent', 'useragent'])->contains(fn ($d) => ! empty($rowsOf($d)))],
                ];
            @endphp
            <div x-data="{ tab: localStorage.getItem('analytics-tab') || 'pages' }" x-init="$watch('tab', (value) => localStorage.setItem('analytics-tab', value))">
            <x-ui.section id="analytics-details-section" title="Details"
                info="Where the requests go, who sends them, how the proxy answers, and which bots come by.">
                <x-slot:actions>
                    <x-ui.segmented size="sm" aria-label="Details" x-model="tab" :value="'pages'"
                        :options="collect($tabs)->map(fn ($tab, $key) => ['value' => $key, 'label' => $tab[0]])->values()->all()" />
                </x-slot:actions>

                @foreach ($tabs as $tabKey => [$tabLabel, $tabHasData])
                    <div x-show="tab === '{{ $tabKey }}'" @if ($tabKey !== 'pages') x-cloak @endif data-analytics-tab="{{ $tabKey }}">
                        @unless ($tabHasData)
                            <x-ui.empty size="sm" icon="analytics" :title="'No '.strtolower($tabLabel).' data in this range'" description="Choose a longer range or another resource." />
                        @endunless
                    </div>
                @endforeach

                <div x-show="tab === 'pages'" class="grid gap-6" data-analytics-pages>
                    @if ($appUuid === '' && (! empty($topHosts) || ! empty($topApps)))
                        <div class="grid gap-6 lg:grid-cols-2">
                            @if (! empty($topHosts))
                                <div class="min-w-0">
                                    <div class="mb-2 flex items-center gap-1.5"><h3 class="text-[13px]! leading-5! font-semibold! text-neutral-950 dark:text-fg">Hosts</h3><x-helper helper="Served hostnames ranked by requests." label="About hosts" /></div>
                                    @include('livewire.traffic._hosts-list', ['hosts' => $topHosts])
                                </div>
                            @endif
                            @if (! empty($topApps))
                                <div class="min-w-0">
                                    <div class="mb-2 flex items-center gap-1.5"><h3 class="text-[13px]! leading-5! font-semibold! text-neutral-950 dark:text-fg">Resources</h3><x-helper helper="Applications and services ranked by requests. Open one for its own analytics." label="About resources" /></div>
                    @if (empty($topApps))
                                        <x-empty size="sm" title="No application data"
                                            description="No per-application requests were recorded for the selected range."
                                            icon-name="unordered-list" />
                                    @else
                                        @php $maxAppRequests = max(1, (int) collect($topApps)->max('requests')); @endphp
                                        {{-- Keyed so the lazy-load morph does not reuse the placeholder skeleton nodes. --}}
                                        <x-ui.table label="Top applications" columns="minmax(9rem,1fr) 8rem 5.5rem" wire:key="analytics-apps-table" x-data="trafficTable()">
<x-slot:head>
<x-ui.table.th>@include('livewire.traffic._sort-header', ['column' => 'name', 'label' => 'Application / service', 'text' => true])</x-ui.table.th>
<x-ui.table.th align="right">@include('livewire.traffic._sort-header', ['column' => 'requests', 'label' => 'Requests'])</x-ui.table.th>
<x-ui.table.th align="right">@include('livewire.traffic._sort-header', ['column' => 'bytesOut', 'label' => 'Bandwidth', 'title' => 'Total response data sent'])</x-ui.table.th>
</x-slot:head>
@foreach ($topApps as $row)
                                                @php
                                                    $appHref = $row['link'] ?? null;
                                                    $appWidth = min(100, round(($row['requests'] / $maxAppRequests) * 100, 1));
                                                @endphp
                                                <x-ui.table.row wire:key="analytics-app-{{ $row['uuid'] }}"
                                                    :link="$appHref" link-label="Open {{ $row['name'] }}"
                                                    data-row="{{ json_encode(['name' => (string) $row['name'], 'requests' => (int) $row['requests'], 'bytesOut' => (int) $row['bandwidth']]) }}"
                                                    x-show="shown($el)">
<x-ui.table.cell label="Name" class="flex min-w-0 items-center gap-2"><span class="flex min-w-0 flex-1 items-baseline gap-1.5">
                                                        <span class="truncate text-[12px] text-black dark:text-fg">{{ $row['name'] }}</span>
                                                        @if (! empty($row['isService']))
                                                            <span class="shrink-0 text-[10px] font-medium tracking-wide text-neutral-400 uppercase dark:text-fg-faint">Service</span>
                                                        @endif
                                                        @if (! empty($row['domain']))
                                                            <span class="hidden truncate text-[11px] text-neutral-400 sm:inline dark:text-fg-faint">{{ $row['domain'] }}</span>
                                                        @endif
                                                    </span></x-ui.table.cell>
<x-ui.table.cell align="right" label="Requests" class="flex items-center justify-end gap-3"><div class="h-1 w-[4.5rem] shrink-0 overflow-hidden rounded-full bg-neutral-100 dark:bg-white/[0.03]" title="Request volume relative to the busiest row in this list"><div class="h-full rounded-full bg-[var(--chart-status-3xx)]" style="width: {{ $appWidth }}%;"></div></div><span class="min-w-[2.75rem] text-right text-[12px] font-medium tabular-nums text-black dark:text-fg" title="{{ number_format($row['requests']) }} requests">{{ compactNumber($row['requests']) }}</span></x-ui.table.cell>
<x-ui.table.cell align="right" label="Bandwidth" class="text-[11px] tabular-nums text-neutral-400 dark:text-fg-faint">{{ formatBytes($row['bandwidth']) }}</x-ui.table.cell>
</x-ui.table.row>
                                            @endforeach
<x-slot:footer>
@include('livewire.traffic._pager')
</x-slot:footer>
</x-ui.table>
                                    @endif
                                </div>
                            @endif
                        </div>
                    @endif
                    @if (! empty($topPaths))
                        <div class="min-w-0">
                            <div class="mb-2 flex items-center gap-1.5"><h3 class="text-[13px]! leading-5! font-semibold! text-neutral-950 dark:text-fg">Paths</h3><x-helper helper="The most requested paths." label="About paths" /></div>
                            @include('livewire.traffic._paths-list', ['paths' => $topPaths])
                        </div>
                    @endif
                </div>

                <div x-show="tab === 'visitors'" x-cloak class="grid gap-6" data-analytics-visitors>
                    @if (! empty($countries))
                        @include('livewire.traffic._geo', [
                            'countries' => $countries,
                            'cities' => trafficCityRows(data_get($breakdowns, 'city', [])),
                            'attribution' => $attribution,
                        ])
                    @endif
                    <div class="grid gap-6 lg:grid-cols-2">
                        @include('livewire.traffic._breakdown-block', ['dimension' => 'devices', 'label' => 'Devices', 'rows' => $deviceRows, 'helper' => 'Requests by device type.'])
                        @include('livewire.traffic._breakdown-block', ['dimension' => 'browser', 'label' => 'Browsers', 'rows' => $rowsOf('browser'), 'helper' => 'Browsers by requests.'])
                        @include('livewire.traffic._breakdown-block', ['dimension' => 'os', 'label' => 'Operating systems', 'rows' => $rowsOf('os'), 'helper' => 'Operating systems by requests.'])
                        @include('livewire.traffic._breakdown-block', ['dimension' => 'referer', 'label' => 'Referrers', 'rows' => $rowsOf('referer'), 'helper' => 'The sites that sent visitors, by requests.'])
                        @if ($ipModeEnum !== \App\Enums\TrafficIpMode::Off)
                            @include('livewire.traffic._breakdown-block', ['dimension' => 'ip', 'label' => $ipModeEnum->breakdownLabel(), 'rows' => $rowsOf('ip'), 'helper' => $ipModeEnum->breakdownHelper()])
                        @endif
                    </div>
                </div>

                <div x-show="tab === 'responses'" x-cloak class="grid gap-6" data-analytics-responses>
                    <div class="grid gap-6 lg:grid-cols-2">
                        @include('livewire.traffic._breakdown-block', ['dimension' => 'status-class', 'label' => 'Status classes', 'rows' => $statusClassRows, 'helper' => 'Requests by status class: 2xx success, 3xx redirect, 4xx client error, 5xx server error.'])
                        @include('livewire.traffic._breakdown-block', ['dimension' => 'status', 'label' => 'Status codes', 'rows' => $rowsOf('status'), 'helper' => 'The most frequent status codes.'])
                        @include('livewire.traffic._breakdown-block', ['dimension' => 'protocol', 'label' => 'HTTP versions', 'rows' => $rowsOf('protocol'), 'helper' => 'Requests by HTTP version.'])
                        @include('livewire.traffic._breakdown-block', ['dimension' => 'cache', 'label' => 'Cache', 'rows' => $rowsOf('cache'), 'helper' => 'Cache outcome (hit, miss, bypass) by requests.'])
                    </div>
                </div>

                <div x-show="tab === 'bots'" x-cloak class="grid gap-6" data-analytics-bots>
                    @include('livewire.traffic._breakdown-block', ['dimension' => 'agent', 'label' => 'AI agents and bots', 'rows' => $rowsOf('agent'), 'helper' => 'Bots and AI crawlers (GPTBot, ClaudeBot, Googlebot) by requests.'])
                    @include('livewire.traffic._breakdown-block', ['dimension' => 'useragent', 'label' => 'User agents', 'rows' => $rowsOf('useragent'), 'helper' => 'The most frequent User-Agent strings.'])
                </div>
            </x-ui.section>
            </div>
        @endif
    @endif
</div>
