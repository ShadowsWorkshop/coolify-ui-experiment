<?php
$tabButtonBase = 'relative inline-flex h-7 items-center justify-center rounded-md px-2.5 text-[12px] font-medium transition-colors disabled:cursor-not-allowed disabled:opacity-40';
$tabButtonActive = 'bg-white text-black shadow-sm ring-1 ring-neutral-200 dark:bg-white/[0.09] dark:text-fg dark:ring-white/[0.08]';
$tabButtonInactive = 'text-neutral-500 hover:text-black dark:text-fg-faint dark:hover:text-fg';

// Tiles read "Fleet …" across all servers, but just "CPU / Memory / …" when scoped to one.
$scoped = $serverUuid !== '';

$cpuHelper = $scoped
    ? 'Average usage of all CPU cores on this server. 100% means that all cores are fully busy.'
    : 'Average CPU usage of the servers. The value of each server is the average of all its CPU cores, so 100% means that all cores are fully busy. Servers are not weighted by their number of cores.';

$rangeListboxOptions = [
    ['value' => '24h', 'label' => 'Last 24 hours'],
    ['value' => '7d', 'label' => 'Last 7 days'],
    ['value' => '30d', 'label' => 'Last 30 days'],
];

$serverListboxOptions = array_merge(
    [['value' => '', 'label' => 'All servers']],
    collect($serverOptions)->map(fn ($name, $uuid) => ['value' => $uuid, 'label' => $name])->values()->all(),
);
?>
<div class="flex w-full min-w-0 flex-col gap-6">
    <x-slot:title>
        Metrics | Coolify
    </x-slot>

    {{-- Header --}}
    <div class="flex flex-col gap-4">
        <div class="min-w-0">
            <h1 class="min-w-0 text-[24px]! leading-7! font-semibold! tracking-tight!">Metrics</h1>
            <p class="mt-1 text-[13px] text-neutral-500 dark:text-fg-dim">
                Resource usage across every server, reported by Sentinel.
            </p>
        </div>

        @if ($servers->isNotEmpty())
            <div class="flex flex-wrap items-center gap-2">
                <div class="relative w-full transition-opacity sm:w-52"
                    wire:loading.class="pointer-events-none opacity-60" wire:target="serverUuid">
                    <x-forms.listbox id="serverUuid" live :options="$serverListboxOptions" placeholder="All servers"
                        canGate="view" :canResource="$servers->first()" />
                    <div class="absolute inset-0 hidden items-center justify-center rounded-lg bg-white/70 dark:bg-base/70"
                        wire:loading.flex wire:target="serverUuid">
                        <x-loading compact aria-label="Loading metrics" />
                    </div>
                </div>

                <div class="flex w-full items-center gap-2 sm:ml-auto sm:w-auto">
                    <div class="relative w-full transition-opacity sm:w-44"
                        wire:loading.class="pointer-events-none opacity-60" wire:target="setRange">
                        <x-forms.listbox id="range" onChange="setRange" :onChangeArgs="[]" :options="$rangeListboxOptions" />
                        <div class="absolute inset-0 hidden items-center justify-center rounded-lg bg-white/70 dark:bg-base/70"
                            wire:loading.flex wire:target="setRange">
                            <x-loading compact aria-label="Loading metrics" />
                        </div>
                    </div>
                    <x-live-toggle :active="$live" storageKey="metrics-live" :restoreLive="$range === '24h'" title="Turn live refresh on or off (updates every 60 seconds)" />
                </div>
            </div>
        @endif
    </div>

    @if ($this->pollSeconds())
        <div wire:poll.{{ $this->pollSeconds() }}s="pollData" class="hidden"></div>
    @endif

    @if ($servers->isEmpty())
        <x-empty size="sm" title="No server metrics yet"
            description="{{ empty($enableableServers) ? 'Enable metrics on a server to see fleet resource usage here.' : 'Enable metrics to collect CPU, memory, disk, and network history. This starts Sentinel; your applications keep running.' }}"
            icon-name="graph">
            <x-slot:contents>
                <div class="flex flex-wrap items-center justify-center gap-3">
                    @if (! empty($enableableServers))
                        <x-forms.button isHighlighted wire:click="enableMetrics">
                            {{ count($enableableServers) === 1
                                ? 'Enable metrics on '.\Illuminate\Support\Str::limit($enableableServers[0], 24)
                                : 'Enable metrics on '.count($enableableServers).' servers' }}
                        </x-forms.button>
                    @endif
                    <x-ui.button :href="route('server.index')" :wire:navigate="wireNavigate() !== '' ?: null">
                        View servers
                    </x-ui.button>
                </div>
            </x-slot:contents>
        </x-empty>
    @else
        {{-- Overview KPIs --}}
        <x-application.settings-section id="metrics-overview-section" title="Overview"
            helper="{{ $scoped ? 'Current resource usage for the selected server.' : 'Current resource usage across the selected servers.' }}">
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
                <x-ui.stat label="Servers online">
                    {{ $kpis['serversOnline'] ?? 0 }}<span class="text-neutral-400 dark:text-fg-faint">/{{ $kpis['serversTotal'] ?? 0 }}</span>
                    @php
                        $sTotal = max(1, (int) ($kpis['serversTotal'] ?? 0));
                        $sOnline = (int) ($kpis['serversOnline'] ?? 0);
                        $sReporting = min($sOnline, (int) ($kpis['serversReporting'] ?? 0));
                        $sAttention = min($sReporting, (int) ($kpis['needsAttention'] ?? 0));
                        $sHealthy = max(0, $sReporting - $sAttention);
                        $sNoMetrics = $sOnline - $sReporting;
                        $sOffline = max(0, $sTotal - $sOnline);
                    @endphp
                    <x-slot:chart>
                        <div class="flex h-9 flex-col justify-center gap-1.5">
                            <div class="flex h-2 overflow-hidden rounded-full bg-neutral-200 dark:bg-white/[0.04] [&>div]:transition-[width] [&>div]:duration-700 [&>div]:ease-out">
                                @if ($sHealthy > 0)<div class="bg-emerald-500" style="width: {{ $sHealthy / $sTotal * 100 }}%"></div>@endif
                                @if ($sAttention > 0)<div class="bg-orange-400 dark:bg-warning" style="width: {{ $sAttention / $sTotal * 100 }}%"></div>@endif
                                @if ($sNoMetrics > 0)<div class="bg-neutral-400 dark:bg-white/30" style="width: {{ $sNoMetrics / $sTotal * 100 }}%"></div>@endif
                                @if ($sOffline > 0)<div class="bg-red-500 dark:bg-red-400" style="width: {{ $sOffline / $sTotal * 100 }}%"></div>@endif
                            </div>
                            <div class="flex flex-wrap items-center gap-x-2 text-[10px] text-neutral-500 dark:text-fg-dim">
                                <span>{{ $sHealthy }} healthy</span>
                                @if ($sAttention > 0)<span class="text-orange-500 dark:text-warning">{{ $sAttention }} attention</span>@endif
                                @if ($sNoMetrics > 0)<span title="Coolify can reach these servers, but Sentinel did not return current metrics.">{{ $sNoMetrics }} no metrics</span>@endif
                                @if ($sOffline > 0)<span class="text-red-500 dark:text-red-400">{{ $sOffline }} offline</span>@endif
                            </div>
                        </div>
                    </x-slot:chart>
                </x-ui.stat>
                <x-ui.stat :label="$scoped ? 'CPU' : 'Fleet CPU'" :value="round($kpis['cpuAvg'] ?? 0).'%'"
                    :hint="($kpis['cpuApproximate'] ?? false) ? '~ averaged, not core-weighted' : null">
                    <x-slot:chart>
                        @include('livewire.traffic._sparkline', [
                            'id' => $chartId.'-spark-cpu',
                            'initial' => $chartData['cpuSpark'] ?? [],
                            'color' => '#3b82f6',
                            'categories' => $chartData['sparkCategories'] ?? [],
                            'event' => 'refreshChartData-'.$chartId,
                            'key' => 'cpuSpark',
                            'label' => $scoped ? 'CPU' : 'Fleet CPU',
                            'format' => 'percent',
                        ])
                    </x-slot:chart>
                </x-ui.stat>
                <x-ui.stat :label="$scoped ? 'Memory' : 'Fleet memory'" :value="round($kpis['memPercent'] ?? 0).'%'">
                    <x-slot:chart>
                        @include('livewire.traffic._sparkline', [
                            'id' => $chartId.'-spark-memory',
                            'initial' => $chartData['memSpark'] ?? [],
                            'color' => '#8b5cf6',
                            'categories' => $chartData['sparkCategories'] ?? [],
                            'event' => 'refreshChartData-'.$chartId,
                            'key' => 'memSpark',
                            'label' => 'Memory used',
                            'format' => 'bytes',
                        ])
                    </x-slot:chart>
                </x-ui.stat>
                <x-ui.stat :label="$scoped ? 'Disk' : 'Fleet disk'" :value="round($kpis['diskPercent'] ?? 0).'%'">
                    <x-slot:chart>
                        @include('livewire.traffic._sparkline', [
                            'id' => $chartId.'-spark-disk',
                            'initial' => $chartData['diskSpark'] ?? [],
                            'color' => '#ef4444',
                            'categories' => $chartData['sparkCategories'] ?? [],
                            'event' => 'refreshChartData-'.$chartId,
                            'key' => 'diskSpark',
                            'label' => $scoped ? 'Disk' : 'Fleet disk',
                            'format' => 'percent',
                        ])
                    </x-slot:chart>
                </x-ui.stat>
                <x-ui.stat :label="$scoped ? 'Network' : 'Fleet network'" :value="formatBytes(($kpis['netRx'] ?? 0) + ($kpis['netTx'] ?? 0)).'/s'">
                    <x-slot:chart>
                        @include('livewire.traffic._sparkline', [
                            'id' => $chartId.'-spark-network',
                            'initial' => $chartData['netSpark'] ?? [],
                            'color' => '#10b981',
                            'categories' => $chartData['sparkCategories'] ?? [],
                            'event' => 'refreshChartData-'.$chartId,
                            'key' => 'netSpark',
                            'label' => 'Network',
                            'format' => 'bytes',
                        ])
                    </x-slot:chart>
                </x-ui.stat>
                <x-ui.stat label="Containers" :value="compactNumber($kpis['containers'] ?? 0)" class="col-span-2 sm:col-span-1">
                    <x-slot:chart>
                        <div class="flex h-9 flex-col justify-center">
                            @if (! empty($topContainers))
                                @php
                                    $hottest = $this->containerMeta($topContainers[0]['id']);
                                    $hottestValue = match ($containerMetric) {
                                        'memory' => formatBytes($topContainers[0]['memUsed'] ?? 0),
                                        'disk' => formatBytes($topContainers[0]['diskBytes'] ?? 0),
                                        'network' => formatBytes($topContainers[0]['net'] ?? 0).'/s',
                                        default => round($topContainers[0]['cpu'] ?? 0).'%',
                                    };
                                @endphp
                                <span class="truncate text-[13px] font-medium text-black dark:text-fg">{{ $hottest['name'] }}</span>
                                <span class="text-[10px] text-neutral-500 dark:text-fg-dim">hottest, {{ $hottestValue }}</span>
                            @endif
                        </div>
                    </x-slot:chart>
                </x-ui.stat>
            </div>
        </x-application.settings-section>

        {{-- Trend charts: the lines of every target server, from loadData(). --}}
        <x-application.settings-section id="metrics-trends-section" title="Trends" :helper="$cpuHelper">
            <div class="grid min-w-0 gap-4 lg:grid-cols-2">
                <x-ui.area-chart title="CPU" unit="%" label="CPU over the chosen time range" class="metric-chart" wire:ignore
                    x-data="metricChart({{ \Illuminate\Support\Js::from(['event' => 'refreshChartData-'.$chartId, 'kind' => 'percent', 'range' => 'range', 'lines' => [['key' => 'cpu', 'name' => 'CPU', 'field' => 'cpu']], 'initial' => $chartData]) }})" empty-text="No data for this time range." />
                <x-ui.area-chart title="Memory used" label="Memory used over the chosen time range" class="metric-chart" wire:ignore
                    x-data="metricChart({{ \Illuminate\Support\Js::from(['event' => 'refreshChartData-'.$chartId, 'kind' => 'bytes', 'range' => 'range', 'lines' => [['key' => 'memory', 'name' => 'Memory', 'field' => 'memory']], 'initial' => $chartData]) }})" empty-text="No data for this time range." />
                <x-ui.area-chart title="Network" unit="/s" label="Bytes a second received and sent over the chosen time range" class="metric-chart" wire:ignore
                    x-data="metricChart({{ \Illuminate\Support\Js::from(['event' => 'refreshChartData-'.$chartId, 'kind' => 'rate', 'range' => 'range', 'lines' => [['key' => 'rx', 'name' => 'Received', 'field' => 'networkRx'], ['key' => 'tx', 'name' => 'Sent', 'field' => 'networkTx']], 'initial' => $chartData]) }})" empty-text="No data for this time range." />
                <x-ui.area-chart title="Load average" label="Load average over the chosen time range" class="metric-chart" wire:ignore
                    x-data="metricChart({{ \Illuminate\Support\Js::from(['event' => 'refreshChartData-'.$chartId, 'kind' => 'count', 'range' => 'range', 'lines' => [['key' => 'load', 'name' => 'Load', 'field' => 'load']], 'initial' => $chartData]) }})" empty-text="No data for this time range." />
                <x-ui.area-chart title="Disk" unit="%" label="Disk use over the chosen time range" class="metric-chart" wire:ignore
                    x-data="metricChart({{ \Illuminate\Support\Js::from(['event' => 'refreshChartData-'.$chartId, 'kind' => 'percent', 'range' => 'range', 'lines' => [['key' => 'disk', 'name' => 'Disk', 'field' => 'disk']], 'initial' => $chartData]) }})" empty-text="No data for this time range." />
            </div>
        </x-application.settings-section>

        {{-- Servers table --}}
        <x-application.settings-section id="metrics-servers-section" title="Servers"
            helper="Per-server resource pressure. Select a column header to sort.">
            <x-ui.table :collapse="false" label="Servers"
                columns="minmax(9rem, 1.4fr) 8rem 8rem 8rem 5rem 8rem 5.5rem"
                x-data="trafficTable({ per: Number.MAX_SAFE_INTEGER, key: 'cpu' })">
                <x-slot:head>
                    <x-ui.table.th>@include('livewire.traffic._sort-header', ['column' => 'name', 'label' => 'Server', 'text' => true])</x-ui.table.th>
                    @foreach (['cpu' => 'CPU', 'memory' => 'Memory', 'disk' => 'Disk', 'load' => 'Load', 'network' => 'Network'] as $column => $label)
                        <x-ui.table.th>@include('livewire.traffic._sort-header', ['column' => $column, 'label' => $label, 'text' => true, 'dir' => 'desc', 'title' => $column === 'cpu' ? 'Sort by CPU. 100% means that all cores of the server are fully busy.' : null])</x-ui.table.th>
                    @endforeach
                    <x-ui.table.th align="right">@include('livewire.traffic._sort-header', ['column' => 'containers', 'label' => 'Containers'])</x-ui.table.th>
                </x-slot:head>
                    @foreach (collect($serverRows)->sortByDesc(fn ($r) => $r['cpu'] ?? -1) as $row)
                        @php
                            $memPercent = ($row['memTotal'] ?? 0) ? round($row['memUsed'] / $row['memTotal'] * 100, 1) : null;
                            $sortValues = [
                                'name' => $row['name'],
                                'cpu' => $row['cpu'],
                                'memory' => $memPercent,
                                'disk' => $row['diskPercent'],
                                'load' => $row['load1'],
                                'network' => $row['netRx'] === null ? null : $row['netRx'] + $row['netTx'],
                                'containers' => $row['containers'],
                            ];
                        @endphp
                        {{-- Servers without metrics have no values, so they stay last in each sort. --}}
                        <x-ui.table.row wire:key="fleet-server-{{ $row['uuid'] }}" data-row="{{ json_encode($sortValues) }}" :data-pinned="$row['reporting'] ? null : true"
                            x-show="shown($el)">
                            <x-ui.table.cell class="flex items-center gap-2">
                                <a href="{{ route('server.metrics', ['server_uuid' => $row['uuid']]) }}"
                                    class="min-w-0 truncate text-[13px] font-medium text-black hover:underline dark:text-fg" {{ wireNavigate() }}>{{ $row['name'] }}</a>
                                @if (! $row['online'])
                                    <x-ui.badge tone="warning" class="shrink-0">Offline</x-ui.badge>
                                @elseif (! $row['reporting'])
                                    <x-ui.badge class="shrink-0" title="Coolify can reach this server, but Sentinel did not return current metrics.">No metrics</x-ui.badge>
                                @endif
                            </x-ui.table.cell>
                            <x-ui.table.cell>@include('livewire.fleet._usage-cell', ['percent' => $row['cpu'], 'kind' => 'cpu'])</x-ui.table.cell>
                            <x-ui.table.cell>@include('livewire.fleet._usage-cell', ['percent' => $memPercent, 'kind' => 'memory'])</x-ui.table.cell>
                            <x-ui.table.cell>@include('livewire.fleet._usage-cell', ['percent' => $row['diskPercent'], 'kind' => 'disk'])</x-ui.table.cell>
                            <x-ui.table.cell class="tabular-nums text-neutral-600 dark:text-fg-dim">{{ $row['load1'] === null ? '-' : number_format($row['load1'], 2) }}</x-ui.table.cell>
                            <x-ui.table.cell class="tabular-nums text-neutral-600 dark:text-fg-dim">{{ $row['netRx'] === null ? '-' : formatBytes($row['netRx'] + $row['netTx']).'/s' }}</x-ui.table.cell>
                            <x-ui.table.cell align="right" class="tabular-nums text-neutral-600 dark:text-fg-dim">{{ $row['containers'] ?? '-' }}</x-ui.table.cell>
                        </x-ui.table.row>
                    @endforeach
            </x-ui.table>
        </x-application.settings-section>

        {{-- Hottest containers --}}
        <x-application.settings-section id="metrics-containers-section" title="Hottest containers"
            helper="{{ $scoped ? 'Busiest containers on this server, sortable by resource usage.' : 'Busiest containers across the fleet, sortable by resource usage.' }}">
            @if (empty($topContainers))
                <div>
                    <x-empty size="sm" title="No container metrics"
                        description="Container metrics need a Sentinel build with the bulk endpoints." />
                </div>
            @else
                @php
                    $containerMetrics = ['cpu' => 'CPU', 'memUsed' => 'Memory', 'diskBytes' => 'Disk', 'net' => 'Network'];
                    $maxMetrics = [];
                    foreach ($containerMetrics as $key => $label) {
                        $maxMetrics[$key] = max(1, collect($topContainers)->max($key) ?? 0);
                    }
                @endphp
                <x-ui.table :collapse="false" label="Hottest containers" min-width="54rem"
                    columns="2.25rem minmax(9rem, 1.7fr) minmax(6rem, 0.9fr) repeat(4, minmax(7rem, 1fr))"
                    x-data="trafficTable({ per: Number.MAX_SAFE_INTEGER, key: 'cpu' })">
                    <x-slot:head>
                        <x-ui.table.th align="center">#</x-ui.table.th>
                        <x-ui.table.th>@include('livewire.traffic._sort-header', ['column' => 'name', 'label' => 'Container', 'text' => true])</x-ui.table.th>
                        <x-ui.table.th>@include('livewire.traffic._sort-header', ['column' => 'server', 'label' => 'Server', 'text' => true])</x-ui.table.th>
                        @foreach ($containerMetrics as $key => $label)
                            <x-ui.table.th align="right">@include('livewire.traffic._sort-header', ['column' => $key, 'label' => $label, 'title' => $key === 'cpu' ? 'Sort by CPU. 100% means one CPU core is fully busy, so a container can go above 100%.' : null])</x-ui.table.th>
                        @endforeach
                    </x-slot:head>
                        @foreach ($topContainers as $c)
                            @php
                                $meta = $this->containerMeta($c['id']);
                            @endphp
                            <x-ui.table.row wire:key="fleet-container-{{ $c['serverUuid'] ?? $c['server'] }}-{{ $c['id'] }}"
                                data-row="{{ json_encode(['name' => $meta['name'], 'server' => $c['server'], 'cpu' => $c['cpu'] ?? 0, 'memUsed' => $c['memUsed'] ?? 0, 'diskBytes' => $c['diskBytes'] ?? 0, 'net' => $c['net'] ?? 0]) }}"
                                x-show="shown($el)">
                                <x-ui.table.cell align="center" class="text-[12px] tabular-nums text-neutral-400 dark:text-fg-faint">{{ $loop->iteration }}</x-ui.table.cell>
                                <x-ui.table.cell class="flex flex-col">
                                    @if ($meta['link'])
                                        <a href="{{ $meta['link'] }}" class="truncate text-[13px] font-medium text-black hover:underline dark:text-fg" {{ wireNavigate() }}>{{ $meta['name'] }}</a>
                                    @else
                                        <span class="truncate text-[13px] font-medium text-black dark:text-fg">{{ $meta['name'] }}</span>
                                    @endif
                                    @if ($meta['image'])
                                        <span class="truncate font-mono text-[11px] text-neutral-400 dark:text-fg-faint">{{ $meta['image'] }}</span>
                                    @endif
                                </x-ui.table.cell>
                                <x-ui.table.cell class="truncate text-[12px] text-neutral-500 dark:text-fg-dim">{{ $c['server'] }}</x-ui.table.cell>
                                @foreach ($containerMetrics as $key => $label)
                                    @php
                                        $pct = min(100, round(($c[$key] ?? 0) / $maxMetrics[$key] * 100, 1));
                                        $display = match ($key) {
                                            'cpu' => round($c[$key] ?? 0).'%',
                                            'net' => formatBytes($c[$key] ?? 0).'/s',
                                            default => formatBytes($c[$key] ?? 0),
                                        };
                                    @endphp
                                    <x-ui.table.cell class="flex items-center justify-end gap-2.5">
                                        <div class="hidden h-1.5 w-10 shrink-0 overflow-hidden rounded-full bg-neutral-100 xl:block dark:bg-white/[0.03]"
                                            title="{{ $pct }}% of the busiest">
                                            <div class="h-full rounded-full bg-[var(--chart-status-3xx)] transition-[width] duration-700 ease-out" style="width: {{ $pct }}%"></div>
                                        </div>
                                        <span class="whitespace-nowrap text-right text-[13px] tabular-nums text-black dark:text-fg">{{ $display }}</span>
                                    </x-ui.table.cell>
                                @endforeach
                            </x-ui.table.row>
                        @endforeach
                </x-ui.table>
            @endif
        </x-application.settings-section>
    @endif
</div>
