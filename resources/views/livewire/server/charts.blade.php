<div>
    <x-slot:title>
        {{ data_get_str($server, 'name')->limit(10) }} > Metrics | Coolify
    </x-slot>

    <livewire:server.navbar :server="$server" />

    <div
        class="server-settings-workspace application-settings-workspace mt-4 grid w-full max-w-none min-w-0 gap-8 lg:mt-0 xl:grid-cols-[210px_minmax(0,1fr)] xl:gap-8">
        <x-server.sidebar :server="$server" activeMenu="metrics" />

        <div class="application-settings-form flex w-full flex-col gap-6"
            @if ($server->isMetricsEnabled()) x-init="$wire.loadData()" @endif>
            @if ($server->isMetricsEnabled())
                @if ($this->pollSeconds())
                    <div wire:key="metrics-poll-{{ $this->pollSeconds() }}" wire:poll.{{ $this->pollSeconds() }}s="pollData" class="hidden"></div>
                @endif
                @php
                    $canUpdate = auth()->user()?->can('update', $server) ?? false;
                    $choice = fn (string $property, string $label) => ['property' => $property, 'label' => $label];
                @endphp
                {{-- As Security › Automation: a circuit whose nodes are their own controls (.uc in connection.css). Sentinel
                     takes a sample, keeps the history on the server, and reports to Coolify. --}}
                <x-ui.section id="server-metrics-overview-section" title="Metrics"
                    info="Sentinel runs on this server: it takes a CPU, memory, network and disk sample on the schedule, keeps the history on the server, and reports to Coolify. A change restarts Sentinel.">
                    <div class="uc-wrap uc-card">
                        <div class="uc mtr-flow" data-metrics-circuit>
                            <div class="uc-node is-source" data-on>
                                <span class="uc-ring"><x-reicon name="pie-chart" /></span>
                                <span class="uc-label"><b>Sentinel</b><span>on this server</span></span>
                                <span class="uc-ctl"><x-ui.switch :checked="true" :disabled="! $canUpdate" aria-label="Collect metrics" x-on:click.prevent="$wire.toggleMetrics()" /></span>
                            </div>
                            @foreach ([
                                ['sentinelMetricsRefreshRateSeconds', 'search', 'Collect', 'a sample every'],
                                ['sentinelMetricsHistoryDays', 'database', 'Keep history', 'on the server for'],
                                ['sentinelPushIntervalSeconds', 'upload', 'Report', 'to Coolify every'],
                            ] as [$property, $icon, $name, $line])
                                <span class="uc-wire" data-on></span>
                                <div class="uc-node" data-on>
                                    <span class="uc-ring"><x-reicon :name="$icon" /></span>
                                    <span class="uc-label"><b>{{ $name }}</b><span>{{ $line }}</span></span>
                                    <span class="uc-ctl"><span class="inline-block w-24 align-middle">
                                        <x-ui.select :id="'metrics-'.$property" :wire="false" :value="(string) (int) $this->{$property}" onChange="saveSetting" :onChangeArgs="[$property]"
                                            :aria-label="$name" :disabled="! $canUpdate" :options="$this->settingOptions($property)" />
                                    </span></span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </x-ui.section>

                {{-- The metrics of Sentinel, as the charts of Proxy › Metrics. loadData() sends all lines in one event. --}}
                <x-ui.section id="server-usage-metrics-section" title="CPU and memory"
                    info="CPU is the average of all cores: 100% means that all cores are fully busy. Memory is the share of physical memory in use.">
                    <x-slot:actions>
                        <x-ui.select id="interval" size="sm" onChange="setInterval" aria-label="Time range" :options="[
                            ['value' => 5, 'label' => 'Last 5 minutes'],
                            ['value' => 10, 'label' => 'Last 10 minutes'],
                            ['value' => 30, 'label' => 'Last 30 minutes'],
                            ['value' => 60, 'label' => 'Last hour'],
                            ['value' => 720, 'label' => 'Last 12 hours'],
                            ['value' => 10080, 'label' => 'Last week'],
                            ['value' => 43200, 'label' => 'Last 30 days'],
                        ]" />
                        <span class="mx-1 h-5 w-px bg-neutral-200 dark:bg-white/[0.08]" aria-hidden="true"></span>
                        <x-live-toggle :active="$live" storageKey="server-metrics-live" title="Up to one hour: new values every 5 seconds. Longer ranges: every minute." />
                    </x-slot:actions>
                    <div class="grid min-w-0 gap-4 lg:grid-cols-2">
                        <x-ui.area-chart title="CPU" unit="%" label="CPU of this server over the chosen time range" class="metric-chart" wire:ignore
                            x-data="metricChart({{ \Illuminate\Support\Js::from(['event' => 'refreshChartData-'.$chartId.'-metrics', 'kind' => 'percent', 'range' => 'interval', 'lines' => [['key' => 'cpu', 'name' => 'CPU', 'field' => 'cpuSeries']]]) }})" empty-text="No data for this time range." />
                        <x-ui.area-chart title="Memory" unit="%" label="Memory of this server over the chosen time range" class="metric-chart" wire:ignore
                            x-data="metricChart({{ \Illuminate\Support\Js::from(['event' => 'refreshChartData-'.$chartId.'-metrics', 'kind' => 'percent', 'range' => 'interval', 'lines' => [['key' => 'memory', 'name' => 'Memory', 'field' => 'memorySeries']]]) }})" empty-text="No data for this time range." />
                    </div>
                </x-ui.section>
                <x-ui.section id="server-system-metrics-section" title="Network, load and disk"
                    info="The bytes a second over all network interfaces, the one minute load average, and the share of the root filesystem in use.">
                    <div class="grid min-w-0 gap-4 lg:grid-cols-2">
                        <x-ui.area-chart title="Network" unit="/s" label="Bytes a second received and sent by this server over the chosen time range" class="metric-chart" wire:ignore
                            x-data="metricChart({{ \Illuminate\Support\Js::from(['event' => 'refreshChartData-'.$chartId.'-metrics', 'kind' => 'rate', 'range' => 'interval', 'lines' => [['key' => 'rx', 'name' => 'Received', 'field' => 'networkRxSeries'], ['key' => 'tx', 'name' => 'Sent', 'field' => 'networkTxSeries']]]) }})" empty-text="No data for this time range." />
                        <x-ui.area-chart title="Load average" label="One minute load average of this server over the chosen time range" class="metric-chart" wire:ignore
                            x-data="metricChart({{ \Illuminate\Support\Js::from(['event' => 'refreshChartData-'.$chartId.'-metrics', 'kind' => 'count', 'range' => 'interval', 'lines' => [['key' => 'load', 'name' => 'Load', 'field' => 'loadSeries']]]) }})" empty-text="No data for this time range." />
                        <x-ui.area-chart title="Disk" unit="%" label="Use of the root filesystem over the chosen time range" class="metric-chart" wire:ignore
                            x-data="metricChart({{ \Illuminate\Support\Js::from(['event' => 'refreshChartData-'.$chartId.'-metrics', 'kind' => 'percent', 'range' => 'interval', 'lines' => [['key' => 'disk', 'name' => 'Disk', 'field' => 'diskSeries']]]) }})" empty-text="No data for this time range." />
                    </div>
                </x-ui.section>
            @elseif ($server->isSentinelEnabled())
                <x-ui.section id="server-metrics-overview-section" title="Metrics"
                    helper="Inspect recent CPU and memory usage reported by Sentinel.">
                    <x-ui.empty size="sm" title="Metrics are disabled"
                        description="Enable metrics to begin collecting CPU and memory history for this server."
                        icon="dashboard">
                        <x-slot:actions>
                            <x-forms.button canGate="update" :canResource="$server" isHighlighted
                                wire:click="toggleMetrics">
                                Enable metrics
                            </x-forms.button>
                        </x-slot:actions>
                    </x-ui.empty>
                </x-ui.section>
            @else
                <x-ui.section id="server-metrics-overview-section" title="Metrics"
                    helper="Inspect recent CPU and memory usage reported by Sentinel.">
                    <x-ui.empty size="sm" title="Metrics unavailable"
                        description="Sentinel metrics are unavailable on build and Swarm servers."
                        icon="dashboard">
                        <x-slot:actions>
                            <x-ui.button :href="route('server.sentinel', ['server_uuid' => $server->uuid])" navigate>
                                View Sentinel
                                <x-external-link />
                            </x-ui.button>
                        </x-slot:actions>
                    </x-ui.empty>
                </x-ui.section>
            @endif

        </div>
    </div>
</div>
