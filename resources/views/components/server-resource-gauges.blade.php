@props([
    'server',
])

@php
    $meta = $server->server_metadata ?? [];
    $cores = $meta['cpus'] ?? null;
    $coreCount = is_numeric($cores) && $cores > 0 ? (int) $cores : null;
    // Disk total from the System information refresh: the hover shows "7.9 GB of 16.3 GB".
    $diskTotalBytes = is_numeric($meta['disk_total_bytes'] ?? null) ? (int) $meta['disk_total_bytes'] : null;
    $loadMax = $coreCount ?? 1;
    $settings = $server->settings;
    $buildSlots = max(1, (int) ($settings->concurrent_builds ?? 2));
    $queueLimit = max(1, (int) ($settings->deployment_queue_limit ?? 25));
    $cleanupAt = max(1, (int) ($settings->docker_cleanup_threshold ?? 80));
    // A "Deployments only" server does not build: its build slots row says so instead of a count.
    $buildsHere = $settings->effectiveServerRole() !== \App\Enums\ServerRole::DEPLOYMENT;
    $gpus = $server->detectedGpus();
    $gpuName = $gpus ? (count($gpus) > 1 ? count($gpus).'× ' : '').str($gpus[0]['name'] ?? 'GPU')->replace('NVIDIA ', '')->limit(18) : null;
    // Keys of the Display options menu (x-server-usage-display) for what this server has: the lines of the chart (a
    // server with a GPU gets a GPU line, read with nvidia-smi every 30 s), then the rows.
    $lineKeys = array_merge(['cpu', 'memory', 'disk'], empty($gpus) ? [] : ['gpu']);
    $rowKeys = ['load', 'inodes', 'conntrack', 'reclaim', 'builds', 'queue'];
    // What 100 % is per line, for the amounts on hover.
    $chartTotals = ['cpu' => $coreCount, 'memory' => is_numeric($meta['memory_bytes'] ?? null) ? (int) $meta['memory_bytes'] : null, 'disk' => $diskTotalBytes, 'gpu' => ! empty($gpus), 'gpuName' => $gpuName];
    $loader = 'serverUsageRings('.\Illuminate\Support\Js::from($server->uuid)->toHtml().", 'serverResources')";
    $route = ['server_uuid' => $server->uuid];
    // When no value can show: one empty state (shared x-ui.empty) instead of empty gauges and rows.
    // State => icon, title, description, link label, link.
    $emptyStates = [
        'empty' => ['analytics', 'Waiting for usage data', 'Sentinel has not reported usage for this server yet. It reports every minute.', 'Open Sentinel', route('server.sentinel', $route)],
        'off' => ['analytics', 'Usage metrics are off', 'Turn on metrics in Sentinel to see live CPU, memory, disk and network usage.', 'Open Sentinel', route('server.sentinel', $route)],
        'unreachable' => ['alert-circle', 'Server unreachable', 'Coolify cannot connect to this server, so it cannot read its usage.', 'Open Connection', route('server.connection', $route)],
        'unusable' => ['alert-circle', 'Server not validated', 'Validate the connection first. Then Coolify can read the usage.', 'Open General', route('server.general', $route)],
        'disabled' => ['alert-circle', 'Coolify does not connect', 'This server is disabled or moved to another instance.', 'Open General', route('server.general', $route)],
        'error' => ['alert-triangle', 'Usage could not load', 'Reading the values from Sentinel failed. Coolify tries again every 30 seconds.', null, null],
    ];
@endphp

{{-- A chart card: CPU, memory, disk (and the GPU on a server with one) over the time range of Display options, one
     area line each on one 0-100 % axis, the live value of each line in its legend; beside it rows with a small ring,
     each value against its limit: load, inodes, conntrack, reclaimable disk space, build slots and the deployment
     queue. Display
     options (x-server-usage-display, in the section header) hides any line or row and sets the time range.
     The same loader as the card rings (resources/js/server-usage.js). While no value can show, one empty state
     replaces both. --}}
<div x-data="{{ $loader }}" {{ $attributes }}>
<div x-show="! message" class="usage-split" :data-off="state !== 'ok' ? '' : null" x-data="serverUsageDisplay(@js($lineKeys), @js($rowKeys))"
    :data-no-gauges="shownCount(gaugeKeys) === 0 ? '' : null">
    {{-- The chart card: x-ui.area-chart with serverUsageChart() (resources/js/server-usage.js) as its data: the history,
         read again every 10 s, and the live values of the usage loader. Line colors: .usage-chart in data.css. --}}
    <x-ui.area-chart title="Usage" unit="%" label="CPU, memory and disk usage of the server over time, in percent"
        class="usage-chart" x-show="shownCount(gaugeKeys) > 0" x-data="serverUsageChart({{ \Illuminate\Support\Js::from($chartTotals) }})"
        empty-text="No history yet. Sentinel sends a value every few seconds."
        failed-text="The history could not load. Coolify tries again in a few seconds." />

    {{-- Each ring is the value against its limit. --}}
    <dl class="usage-rows" x-show="shownCount(rowKeys) > 0">
        <template x-if="shown('load')">
            <div class="usage-row" data-usage-row="load" x-data="{ get r() { return uiRing(usage.load == null ? null : usage.load / {{ $loadMax }} * 100) } }">
                <span class="ui-ring usage-row-ring" :data-tone="r.tone" aria-hidden="true"><svg viewBox="0 0 36 36"><circle class="ui-ring-track" cx="18" cy="18" r="15" /><circle class="ui-ring-fill" cx="18" cy="18" r="15" pathLength="100" :stroke-dasharray="`${r.percent} 100`" /></svg></span>
                <dt class="usage-row-label">Load<x-ui.tooltip label="About Load" align="start"><x-slot:content>Load average over one minute, against the {{ $loadMax }} logical {{ $loadMax === 1 ? 'CPU' : 'CPUs' }}. Above that number, processes wait for CPU time.</x-slot:content></x-ui.tooltip></dt>
                <dd class="usage-row-value"><b class="usage-row-current" x-text="usage.load == null ? '—' : Number(usage.load).toFixed(2)">—</b><span class="usage-row-limit"> / {{ $loadMax }}</span></dd>
            </div>
        </template>
        <template x-if="shown('inodes')">
            <div class="usage-row" data-usage-row="inodes"
                x-data="{ inodes: undefined, async init() { this.inodes = await $wire.inodeUsage() }, short(n) { return n >= 1e6 ? (n / 1e6).toFixed(1) + 'M' : n >= 1e3 ? Math.round(n / 1e3) + 'k' : String(n) }, get r() { return uiRing(this.inodes ? this.inodes.used / this.inodes.total * 100 : null) } }">
                <span class="ui-ring usage-row-ring" :data-tone="r.tone" aria-hidden="true"><svg viewBox="0 0 36 36"><circle class="ui-ring-track" cx="18" cy="18" r="15" /><circle class="ui-ring-fill" cx="18" cy="18" r="15" pathLength="100" :stroke-dasharray="`${r.percent} 100`" /></svg></span>
                <dt class="usage-row-label">Inodes<x-ui.tooltip label="About Inodes" align="start"><x-slot:content>Files and folders on the root disk, against the most it can hold. When the inodes run out, the disk counts as full even with free space, and deployments fail. Checked every 5 minutes.</x-slot:content></x-ui.tooltip></dt>
                <dd class="usage-row-value"><b class="usage-row-current" x-text="inodes === undefined ? '…' : inodes ? short(inodes.used) : '—'">…</b><span class="usage-row-limit" x-show="inodes" x-text="inodes ? ' / ' + short(inodes.total) : ''"></span></dd>
            </div>
        </template>
        <template x-if="shown('conntrack')">
            <div class="usage-row" data-usage-row="conntrack"
                x-data="{ conntrack: undefined, timer: null, async read() { this.conntrack = await $wire.conntrackUsage() }, init() { this.read(); this.timer = setInterval(() => this.read(), 60000) }, destroy() { clearInterval(this.timer) }, short(n) { return n >= 1e6 ? (n / 1e6).toFixed(1) + 'M' : n >= 1e3 ? Math.round(n / 1e3) + 'k' : String(n) }, get r() { return uiRing(this.conntrack ? this.conntrack.used / this.conntrack.total * 100 : null) } }">
                <span class="ui-ring usage-row-ring" :data-tone="r.tone" aria-hidden="true"><svg viewBox="0 0 36 36"><circle class="ui-ring-track" cx="18" cy="18" r="15" /><circle class="ui-ring-fill" cx="18" cy="18" r="15" pathLength="100" :stroke-dasharray="`${r.percent} 100`" /></svg></span>
                <dt class="usage-row-label">Conntrack<x-ui.tooltip label="About Conntrack" align="start"><x-slot:content>Network connections that the kernel tracks for Docker and the firewall, against the most its table holds (nf_conntrack_max). When the table is full, the server drops new connections. Read every minute.</x-slot:content></x-ui.tooltip></dt>
                <dd class="usage-row-value"><b class="usage-row-current" x-text="conntrack === undefined ? '…' : conntrack ? short(conntrack.used) : '—'">…</b><span class="usage-row-limit" x-show="conntrack" x-text="conntrack ? ' / ' + short(conntrack.total) : ''"></span></dd>
            </div>
        </template>
        <template x-if="shown('reclaim')">
            <div class="usage-row" data-usage-row="reclaim" x-data="{ get r() { return uiRing(usage.disk == null ? null : usage.disk / {{ $cleanupAt }} * 100) } }">
                <span class="ui-ring usage-row-ring" :data-tone="r.tone" aria-hidden="true"><svg viewBox="0 0 36 36"><circle class="ui-ring-track" cx="18" cy="18" r="15" /><circle class="ui-ring-fill" cx="18" cy="18" r="15" pathLength="100" :stroke-dasharray="`${r.percent} 100`" /></svg></span>
                <dt class="usage-row-label">Reclaimable disk space<x-ui.tooltip label="About Reclaimable disk space" align="start"><x-slot:content>Disk usage against the automatic cleanup. At {{ $cleanupAt }}% disk, Coolify frees space: it removes unused images, containers and build cache.</x-slot:content></x-ui.tooltip></dt>
                <dd class="usage-row-value"><b class="usage-row-current" x-text="usage.disk == null ? '—' : Math.round(usage.disk) + '%'{!! $diskTotalBytes ? " + ' (' + (usage.disk / 100 * {$diskTotalBytes} / 1073741824).toFixed(0) + ' GB)'" : '' !!}">—</b><span class="usage-row-limit"> / <x-ui.tooltip label="Auto reclaim threshold" align="end" trigger-class="usage-row-limit-tip">{{ $cleanupAt }}%<x-slot:content>Auto reclaim at {{ $cleanupAt }}%: when the disk reaches it, Coolify removes unused images, containers and build cache.</x-slot:content></x-ui.tooltip></span></dd>
            </div>
        </template>
        <template x-if="shown('builds')">
            @if ($buildsHere)
                <div class="usage-row" data-usage-row="builds" x-data="{ get r() { return uiRing(usage.deployments ? usage.deployments.building / {{ $buildSlots }} * 100 : null) } }">
                    <span class="ui-ring usage-row-ring" :data-tone="r.tone" aria-hidden="true"><svg viewBox="0 0 36 36"><circle class="ui-ring-track" cx="18" cy="18" r="15" /><circle class="ui-ring-fill" cx="18" cy="18" r="15" pathLength="100" :stroke-dasharray="`${r.percent} 100`" /></svg></span>
                    <dt class="usage-row-label">Build slots<x-ui.tooltip label="About Build slots" align="start"><x-slot:content>Deployments that build on this server now, against its Concurrent builds setting ({{ $buildSlots }}). More builds wait in the queue.</x-slot:content></x-ui.tooltip></dt>
                    <dd class="usage-row-value"><b class="usage-row-current" x-text="usage.deployments ? usage.deployments.building : '—'">—</b><span class="usage-row-limit"> / {{ $buildSlots }} building</span></dd>
                </div>
            @else
                <div class="usage-row" data-usage-row="builds" data-builds-off x-data="{ get r() { return uiRing(null) } }">
                    <span class="ui-ring usage-row-ring" :data-tone="r.tone" aria-hidden="true"><svg viewBox="0 0 36 36"><circle class="ui-ring-track" cx="18" cy="18" r="15" /><circle class="ui-ring-fill" cx="18" cy="18" r="15" pathLength="100" :stroke-dasharray="`${r.percent} 100`" /></svg></span>
                    <dt class="usage-row-label"><s>Build slots</s><x-ui.tooltip label="About Build slots" align="start"><x-slot:content>This server does not build: its role is Deployments only, so its images are built on a build server. Change the role in Configuration on the General page.</x-slot:content></x-ui.tooltip></dt>
                    <dd class="usage-row-value">Server role is set to Deployments only</dd>
                </div>
            @endif
        </template>
        <template x-if="shown('queue')">
            <div class="usage-row" data-usage-row="queue" x-data="{ get r() { return uiRing(usage.deployments ? usage.deployments.queued / {{ $queueLimit }} * 100 : null) } }">
                <span class="ui-ring usage-row-ring" :data-tone="r.tone" aria-hidden="true"><svg viewBox="0 0 36 36"><circle class="ui-ring-track" cx="18" cy="18" r="15" /><circle class="ui-ring-fill" cx="18" cy="18" r="15" pathLength="100" :stroke-dasharray="`${r.percent} 100`" /></svg></span>
                <dt class="usage-row-label">Deployment queue<x-ui.tooltip label="About Deployment queue" align="start"><x-slot:content>Deployments that wait to start, against the queue limit ({{ $queueLimit }}). When the queue is full, Coolify rejects new deployments.</x-slot:content></x-ui.tooltip></dt>
                <dd class="usage-row-value"><b class="usage-row-current" x-text="usage.deployments ? usage.deployments.queued : '—'">—</b><span class="usage-row-limit"> / {{ $queueLimit }} queued</span></dd>
            </div>
        </template>
    </dl>
    {{-- Everything hidden in Display options. --}}
    <x-ui.empty size="sm" class="col-span-full" x-show="shownCount(gaugeKeys) + shownCount(rowKeys) === 0" x-cloak
        icon="settings" title="Nothing to show" description="All lines and rows are hidden in Display options.">
        <x-slot:actions>
            <x-ui.button size="sm" x-on:click="showAll()">Show all</x-ui.button>
        </x-slot:actions>
    </x-ui.empty>
</div>
@foreach ($emptyStates as $emptyState => [$emptyIcon, $emptyTitle, $emptyText, $emptyLink, $emptyHref])
    <x-ui.empty size="sm" x-show="state === '{{ $emptyState }}'" x-cloak data-usage-state="{{ $emptyState }}"
        :icon="$emptyIcon" :title="$emptyTitle" :description="$emptyText">
        <x-slot:actions>
            @if ($emptyHref)
                <x-ui.button size="sm" :href="$emptyHref" navigate>{{ $emptyLink }} <x-reicon name="arrow-right" class="size-3.5" /></x-ui.button>
            @else
                <x-ui.button size="sm" x-on:click="load()">Try again</x-ui.button>
            @endif
        </x-slot:actions>
    </x-ui.empty>
@endforeach
</div>
