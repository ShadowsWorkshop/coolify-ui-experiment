<div>
    <x-slot:title>
        {{ data_get_str($server, 'name')->limit(10) }} > Proxy metrics | Coolify
    </x-slot>

    <livewire:server.navbar :server="$server" />

    @php
        // The charts do not render again (wire:ignore): one text for every range.
        $waiting = 'No values yet. Live reads one every 5 seconds while this page is open; the other ranges show a value a minute, kept for 24 hours.';
        $runtimeOff = $runtimeOn ? 'No runtime values yet. If you turned the metrics on just now, restart the proxy.' : 'Turn on the runtime metrics to see this.';
    @endphp

    <div class="server-settings-workspace application-settings-workspace mt-4 grid w-full max-w-none min-w-0 gap-8 lg:mt-0 xl:grid-cols-[210px_minmax(0,1fr)] xl:gap-8">
        <x-server.sidebar :server="$server" activeMenu="proxy" activeSubMenu="metrics" />

        <div class="flex w-full min-w-0 flex-col gap-6" @if ($traefik) x-data="proxyMetrics()" @endif>
            @if (! $traefik)
                <x-ui.section title="Metrics">
                    <x-ui.empty size="sm" icon="graph" title="Metrics need Traefik on a validated server"
                        description="This page reads the Traefik proxy container." />
                </x-ui.section>
            @else
                @if ($server->hasPendingProxyConfiguration())
                    <x-ui.notice variant="row" tone="warning" icon="refresh" title="Restart required"
                        detail="The saved proxy configuration differs from the running one. Restart the proxy to apply it." />
                @endif

                {{-- a. The process: CPU and memory. Live, as n4-supervisor's Nginx page: a value every 5 s, the last 15 minutes. --}}
                <x-ui.section id="server-proxy-metrics-process-section" title="Process"
                    info="The Traefik process in the proxy container: its CPU, as a share of all {{ $cores }} {{ Str::plural('core', $cores) }} of the server, and its memory. Live: a value every 5 seconds while this page is open, the last 15 minutes. The other ranges: a value a minute, which Coolify reads in the background and keeps for 24 hours.">
                    <x-slot:actions>
                        <span class="text-xs text-neutral-500 dark:text-fg-dim" x-text="updatedText"></span>
                        <x-ui.select id="range" live size="sm" aria-label="Time range"
                            :options="collect(\App\Livewire\Server\Proxy\Metrics::RANGES)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values()->all()" />
                        {{-- Live / Paused: only for Live (the range changes in the browser; the page does not render again). --}}
                        <span class="mx-1 h-5 w-px bg-neutral-200 dark:bg-white/[0.08]" aria-hidden="true" x-show="$wire.range === 'live'" @if ($range !== 'live') x-cloak @endif></span>
                        <x-ui.button size="sm" x-show="$wire.range === 'live'" x-on:click="live = ! live; if (live) fetch()" x-bind:aria-pressed="live ? 'true' : 'false'" data-proxy-metrics-live>
                            <span class="inline-flex items-center gap-1.5" x-show="live"><x-ui.badge.dot tone="success" live /> Live</span>
                            <span class="inline-flex items-center gap-1.5" x-show="! live" x-cloak><x-reicon name="play-circle" class="size-3.5" /> Paused</span>
                        </x-ui.button>
                    </x-slot:actions>
                    <div class="grid min-w-0 gap-4 lg:grid-cols-2">
                        <x-ui.area-chart title="CPU" unit="%" label="CPU of the Traefik process over the chosen time range" class="proxy-metric-chart"
                            x-data="proxyMetricChart([{ key: 'cpu', name: 'CPU' }], 'percent', {{ \Illuminate\Support\Js::from($totals) }})" wire:ignore :empty-text="$waiting"
                            failed-text="Coolify could not read the proxy container. It tries again in a few seconds." />
                        <x-ui.area-chart title="Memory" label="Memory of the Traefik process over the chosen time range" class="proxy-metric-chart"
                            x-data="proxyMetricChart([{ key: 'memory', name: 'Memory' }], 'bytes', {{ \Illuminate\Support\Js::from($totals) }})" wire:ignore :empty-text="$waiting"
                            failed-text="Coolify could not read the proxy container. It tries again in a few seconds." />
                    </div>
                </x-ui.section>

                {{-- b. Network: bytes in and out of the container, and the open connections (Prometheus). --}}
                <x-ui.section id="server-proxy-metrics-network-section" title="Network"
                    info="The bytes the proxy container receives and sends a second, on all its networks (requests, answers and the traffic to the apps), and the connections that Traefik has open now.">
                    <div class="grid min-w-0 gap-4 lg:grid-cols-2">
                        <x-ui.area-chart title="Traffic" unit="/s" label="Bytes a second in and out of the proxy container over the chosen time range" class="proxy-metric-chart"
                            x-data="proxyMetricChart([{ key: 'in', name: 'In' }, { key: 'out', name: 'Out' }], 'rate')" wire:ignore :empty-text="$waiting"
                            failed-text="Coolify could not read the proxy container. It tries again in a few seconds." />
                        <x-ui.area-chart title="Open connections" label="Connections that Traefik has open, over the chosen time range" class="proxy-metric-chart"
                            x-data="proxyMetricChart([{ key: 'connections', name: 'Connections' }], 'count')" wire:ignore :empty-text="$runtimeOff"
                            failed-text="Coolify could not read the proxy container. It tries again in a few seconds." />
                    </div>
                </x-ui.section>

                {{-- c. The Go runtime of Traefik (Prometheus metrics; off by default). --}}
                <x-ui.section id="server-proxy-metrics-runtime-section" title="Go runtime"
                    info="Traefik is a Go program. Goroutines are its light tasks (at least one for each open connection); threads are the operating system threads that run them. The heap is the memory that Go uses for its data; garbage collections free it. From Traefik's Prometheus metrics.">
                    @if (! $runtimeOn)
                        <x-ui.notice variant="row" tone="accent" icon="graph" class="mb-4" title="Runtime metrics are off"
                            detail="Coolify turns on Traefik's Prometheus metrics on 127.0.0.1:8082 inside the proxy container. The port is not published, so only Coolify reads them. The proxy needs a restart."
                            data-proxy-metrics-off>
                            @if ($canUpdate)
                                <x-slot:action>
                                    <x-ui.button size="sm" wire:click="turnOnMetrics" loading-target="turnOnMetrics" data-proxy-metrics-turn-on>Turn on runtime metrics</x-ui.button>
                                </x-slot:action>
                            @endif
                        </x-ui.notice>
                    @endif
                    <div class="grid min-w-0 gap-4 lg:grid-cols-2">
                        <x-ui.area-chart title="Goroutines and threads" label="Goroutines and threads of Traefik over the chosen time range" class="proxy-metric-chart"
                            x-data="proxyMetricChart([{ key: 'goroutines', name: 'Goroutines' }, { key: 'threads', name: 'Threads' }], 'count')" wire:ignore :empty-text="$runtimeOff"
                            failed-text="Coolify could not read the proxy container. It tries again in a few seconds." />
                        <x-ui.area-chart title="Heap in use" label="Go heap in use by Traefik over the chosen time range" class="proxy-metric-chart"
                            x-data="proxyMetricChart([{ key: 'heap', name: 'Heap' }], 'bytes')" wire:ignore :empty-text="$runtimeOff"
                            failed-text="Coolify could not read the proxy container. It tries again in a few seconds." />
                        <x-ui.area-chart title="Garbage collections" unit="a minute" label="Garbage collections a minute over the chosen time range" class="proxy-metric-chart"
                            x-data="proxyMetricChart([{ key: 'gc', name: 'Collections' }], 'count')" wire:ignore :empty-text="$runtimeOff"
                            failed-text="Coolify could not read the proxy container. It tries again in a few seconds." />
                    </div>
                </x-ui.section>
            @endif
        </div>
    </div>
</div>
