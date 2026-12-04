{{-- CPU and memory of a resource container (Sentinel), in one section with the range and Live in its header, as the
     server Metrics page. $overview: the "Resource usage" section of the application Overview, with "View all metrics". --}}
@php
    $isApplication = $resource->getMorphClass() === 'App\Models\Application';
    $server = $resource->destination->server;
    $title = $overview ? 'Resource usage' : 'CPU and memory';
    $info = 'CPU and memory of this container, reported by Sentinel. As in docker stats: 100% CPU means one core is fully busy, so a container that uses more cores can go above 100%.';
    $state = match (true) {
        $isApplication && $resource->build_pack === 'dockercompose' => 'compose',
        ! $server->isMetricsEnabled() => 'disabled',
        ! str($resource->status)->contains('running') => 'stopped',
        default => 'ready',
    };
    $metricsUrl = $isApplication ? route('project.application.metrics', [
        'project_uuid' => $resource->environment->project->uuid,
        'environment_uuid' => $resource->environment->uuid,
        'application_uuid' => $resource->uuid,
    ]) : null;
@endphp
<div class="flex flex-col gap-6" @if ($state === 'ready') x-init="$wire.loadData()" @endif>
    @if ($state === 'ready' && $this->pollSeconds())
        <div wire:key="metrics-poll-{{ $this->pollSeconds() }}" wire:poll.{{ $this->pollSeconds() }}s="pollData" class="hidden"></div>
    @endif
    <x-ui.section :id="$overview ? 'application-usage-section' : 'usage-metrics-section'" :title="$title" :info="$info">
        <x-slot:actions>
            @if ($state === 'ready')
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
                <x-live-toggle :active="$live" storageKey="resource-metrics-live" title="Up to one hour: new values every 5 seconds. Longer ranges: every minute." />
            @elseif ($state === 'disabled')
                <x-ui.button size="sm" :href="route('server.metrics', ['server_uuid' => $server->uuid])" navigate>Server metrics <x-reicon name="arrow-right" class="size-3.5" /></x-ui.button>
            @endif
            @if ($overview && $metricsUrl && $state === 'ready')
                <x-ui.button size="sm" :href="$metricsUrl" navigate>View all metrics <x-reicon name="arrow-right" class="size-3.5" /></x-ui.button>
            @endif
        </x-slot:actions>
        @if ($state === 'compose')
            <x-ui.empty size="sm" icon="dashboard" title="Metrics unavailable" description="Container metrics are not available for Docker Compose applications." />
        @elseif ($state === 'disabled')
            <x-ui.empty size="sm" icon="dashboard" title="Metrics are off on this server" description="Turn on metrics for the server to collect the CPU and memory of this container." />
        @elseif ($state === 'stopped')
            <x-ui.empty size="sm" icon="dashboard" title="Container is not running" description="Start the application to collect its CPU and memory." />
        @else
            <div class="grid min-w-0 gap-4 lg:grid-cols-2">
                <x-ui.area-chart title="CPU" unit="%" label="CPU of this container over the chosen time range" class="metric-chart" wire:ignore
                    x-data="metricChart({{ \Illuminate\Support\Js::from(['event' => 'refreshChartData-'.$chartId.'-cpu', 'kind' => 'percent', 'range' => 'interval', 'lines' => [['key' => 'cpu', 'name' => 'CPU', 'field' => 'seriesData']]]) }})" empty-text="No data for this time range." />
                <x-ui.area-chart title="Memory" label="Memory of this container over the chosen time range" class="metric-chart" wire:ignore
                    x-data="metricChart({{ \Illuminate\Support\Js::from(['event' => 'refreshChartData-'.$chartId.'-memory', 'kind' => 'bytes', 'range' => 'interval', 'lines' => [['key' => 'memory', 'name' => 'Memory', 'field' => 'seriesData', 'scale' => 1048576]]]) }})" empty-text="No data for this time range." />
            </div>
        @endif
    </x-ui.section>
</div>
