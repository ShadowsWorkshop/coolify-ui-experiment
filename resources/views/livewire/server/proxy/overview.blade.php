<div>
    <x-slot:title>
        {{ data_get_str($server, 'name')->limit(10) }} > Proxy | Coolify
    </x-slot>

    <livewire:server.navbar :server="$server" />

    @php
        $canUpdate = auth()->user()?->can('update', $server) ?? false;
        $cell = 'min-w-0 truncate text-[12px] text-neutral-600 dark:text-fg-dim';
    @endphp

    <div
        class="server-settings-workspace application-settings-workspace mt-4 grid w-full max-w-none min-w-0 gap-8 lg:mt-0 xl:grid-cols-[210px_minmax(0,1fr)] xl:gap-8">
        <x-server.sidebar :server="$server" activeMenu="proxy" activeSubMenu="overview" />

        <div class="flex w-full min-w-0 flex-col gap-6">
            @if (! $server->isFunctional())
                <x-ui.section title="Proxy">
                    <x-ui.empty size="sm" title="Server validation required" description="Validate this server before checking its proxy." icon="servers" />
                </x-ui.section>
            @elseif (! $traefik)
                <x-ui.section title="Proxy">
                    <x-ui.empty size="sm" icon="network" title="The overview reads Traefik only"
                        description="This server uses {{ $server->proxyType() ? Str::title($server->proxyType()) : 'no proxy' }}. Its settings are on the Configuration page." />
                </x-ui.section>
            @else
                {{-- a. What to fix, as "Action required" of the server Overview (the same component and Ignored list). --}}
                <x-server.attention id="server-proxy-attention-section"
                    info="What to fix about the proxy of this server: domains that do not work, apps that do not run, and HTTPS certificates that are missing or expire soon."
                    :items="$attention['items']" :ignored="$attention['ignored']" :can-update="$canUpdate"
                    storage-key="coolify.page-size.server-proxy-attention" empty-title="Every domain works"
                    empty-testid="server-proxy-all-good" />

                {{-- b. Resource usage, as the server Overview's (x-server-resource-gauges): the chart of the proxy
                     container's CPU and memory (Sentinel) and rows of values against their limits; Display options and
                     the link in the header. --}}
                <div x-data="serverUsageDisplay(@js(['cpu', 'memory']), @js(['connections', 'backends', '2xx', '3xx', '4xx', '5xx']), 'proxy')" class="contents">
                    <x-ui.section id="server-proxy-usage-section" title="Resource usage"
                        info="The coolify-proxy container: CPU and memory from Sentinel (CPU as a share of all the cores of the server), the proxy's values against their limits, and the share of each kind of answer in the last 15 minutes.">
                        <x-slot:actions>
                            <x-server-usage-display :server="$server" scope="proxy"
                                :lines="['cpu' => 'CPU', 'memory' => 'Memory']"
                                :rows="['connections' => 'Connections', 'backends' => 'Backend health', '2xx' => '2xx responses', '3xx' => '3xx responses', '4xx' => '4xx responses', '5xx' => '5xx responses']" />
                            <x-ui.button size="sm" :href="route('server.proxy.requests', ['server_uuid' => $server->uuid])" navigate>View requests <x-reicon name="arrow-right" class="size-3.5" /></x-ui.button>
                        </x-slot:actions>
                        @if (! $server->isMetricsEnabled())
                            <x-ui.empty size="sm" icon="analytics" title="Usage metrics are off"
                                description="Turn on metrics in Sentinel to see the CPU and memory of the proxy.">
                                <x-slot:actions>
                                    <x-ui.button size="sm" :href="route('server.sentinel', ['server_uuid' => $server->uuid])" navigate>Open Sentinel <x-reicon name="arrow-right" class="size-3.5" /></x-ui.button>
                                </x-slot:actions>
                            </x-ui.empty>
                        @else
                            <div class="usage-split" :data-no-gauges="shownCount(gaugeKeys) === 0 ? '' : null" wire:poll.15s.visible="refreshDials">
                                <x-ui.area-chart title="Usage" unit="%" label="CPU and memory of the proxy container over time, in percent"
                                    class="usage-chart" x-show="shownCount(gaugeKeys) > 0" x-data="proxyUsageChart({{ \Illuminate\Support\Js::from($usageTotals) }})" wire:ignore
                                    empty-text="No history yet. Sentinel sends a value every few seconds."
                                    failed-text="The history could not load. Coolify tries again in a few seconds." />
                                <dl class="usage-rows" x-show="shownCount(rowKeys) > 0">
                                    @foreach ($dials as [$dialKey, $dialLabel, $dialInfo, $dialValue, $dialLimit, $dialPercent, $dialTone])
                                        <template x-if="shown('{{ $dialKey }}')">
                                            <div class="usage-row" data-usage-row="{{ $dialKey }}" data-proxy-dial="{{ $dialKey }}">
                                                <span class="ui-ring usage-row-ring" data-tone="{{ $dialPercent === null ? 'none' : $dialTone }}" aria-hidden="true"><svg viewBox="0 0 36 36"><circle class="ui-ring-track" cx="18" cy="18" r="15" /><circle class="ui-ring-fill" cx="18" cy="18" r="15" pathLength="100" stroke-dasharray="{{ round(max(0, min(100, (float) $dialPercent)), 1) }} 100" /></svg></span>
                                                <dt class="usage-row-label">{{ $dialLabel }}<x-ui.tooltip :label="'About '.$dialLabel" align="start"><x-slot:content>{{ $dialInfo }}</x-slot:content></x-ui.tooltip></dt>
                                                <dd class="usage-row-value"><b class="usage-row-current">{{ $dialValue }}</b>@if ($dialLimit)<span class="usage-row-limit">{{ $dialLimit }}</span>@endif</dd>
                                            </div>
                                        </template>
                                    @endforeach
                                </dl>
                                <x-ui.empty size="sm" class="col-span-full" x-show="shownCount(gaugeKeys) + shownCount(rowKeys) === 0" x-cloak
                                    icon="settings" title="Nothing to show" description="All lines and rows are hidden in Display options.">
                                    <x-slot:actions>
                                        <x-ui.button size="sm" x-on:click="showAll()">Show all</x-ui.button>
                                    </x-slot:actions>
                                </x-ui.empty>
                            </div>
                        @endif
                    </x-ui.section>
                </div>

                {{-- c. Traefik's own warnings and errors by kind: its own component, which reads the log after the page has loaded. --}}
                <livewire:server.proxy.messages :server="$server" wire:key="proxy-messages-{{ $server->id }}" />
            @endif
        </div>
    </div>
</div>
