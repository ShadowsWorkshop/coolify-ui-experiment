<?php
$spark = 'refreshChartData-'.$chartId.'-status';
$rangeOptions = [['value' => '24h', 'label' => '24 hours'], ['value' => '7d', 'label' => '7 days'], ['value' => '30d', 'label' => '30 days']];
?>
<div class="contents">
@if ($servers->isNotEmpty() && $overview)
<section class="section-island mb-0! min-w-0">
    <x-ui.section.heading title="Traffic analytics"
        subtitle="Team-wide request volume across servers with traffic analytics enabled">
        <x-slot:actions>
            {{-- A choice calls setRange(); the group dims while the data loads. --}}
            <x-ui.segmented aria-label="Time range" :options="$rangeOptions" :value="$range"
                x-init="$watch('value', (range) => $wire.setRange(range))"
                wire:loading.class="pointer-events-none opacity-60" wire:target="setRange" />
            <x-ui.button size="sm" :href="route('analytics')" :wire:navigate="wireNavigate() !== '' ?: null" class="group shrink-0">
                Open analytics
                <x-reicon name="arrow-right" class="size-3 opacity-70 transition-transform duration-150 ease-out group-hover:translate-x-0.5" />
            </x-ui.button>
        </x-slot:actions>
    </x-ui.section.heading>

    {{-- Sparkline KPI cards. Each links through to the full analytics page. --}}
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
@foreach ([
    ['label' => 'Requests', 'value' => compactNumber($overview['requests'] ?? 0), 'title' => number_format($overview['requests'] ?? 0).' requests', 'id' => 'requests', 'color' => '--chart-status-3xx', 'key' => 'requestsSpark', 'initial' => $this->requestsSpark()],
    ['label' => 'Unique visitors', 'value' => compactNumber($overview['uniqueVisitors'] ?? 0), 'title' => number_format($overview['uniqueVisitors'] ?? 0).' unique visitors', 'id' => 'visitors', 'color' => '--chart-status-2xx', 'key' => 'uniquesSpark', 'initial' => $this->uniquesSpark(), 'approximate' => $uniquesApproximate],
    ['label' => 'Bandwidth', 'value' => formatBytes($this->bandwidthBytes()), 'title' => null, 'id' => 'bandwidth', 'color' => '--chart-spark-bandwidth', 'key' => 'bandwidthSpark', 'initial' => $this->bandwidthSpark()],
    ['label' => 'Error rate', 'value' => $this->errorRate().'%', 'title' => null, 'id' => 'errors', 'color' => '--chart-status-5xx', 'key' => 'errorsSpark', 'initial' => $this->errorsSpark()],
] as $kpi)
            <a href="{{ route('analytics') }}" {{ wireNavigate() }} class="group flex rounded-[10px]">
                <x-ui.stat :label="$kpi['label']" class="w-full transition-colors group-hover:bg-neutral-50 dark:group-hover:bg-white/[0.03]">
                    <span @if ($kpi['title']) title="{{ $kpi['title'] }}" @endif>{{ $kpi['value'] }}</span>
                    @if ($kpi['approximate'] ?? false)
                        <x-ui.badge variant="tag" tone="warning" class="align-middle"
                            title="Summed across {{ $servers->count() }} servers; visitors seen on multiple servers may be double-counted.">~ approximate</x-ui.badge>
                    @endif
                    <x-slot:chart>
                        @include('livewire.traffic._sparkline', [
                            'id' => $chartId.'-spark-'.$kpi['id'],
                            'initial' => $kpi['initial'],
                            'colorVar' => $kpi['color'],
                            'event' => $spark,
                            'key' => $kpi['key'],
                        ])
                    </x-slot:chart>
                </x-ui.stat>
            </a>
@endforeach
        </div>
</section>
@endif
</div>
