{{--
    Sparkline of a KPI stat card: x-ui.chart.sparkline, live from the chart payload of the host component.

    @param string   $id        unique DOM id for this spark
    @param array    $initial   initial numeric series (first paint)
    @param string   $colorVar  CSS custom property for the line color (e.g. --chart-status-3xx); or $color
    @param ?string  $event     Livewire event with the updates
    @param ?string  $key       payload key with the numeric array
    @param ?array   $categories initial times of the values
--}}
@php
    $initial = $initial ?? [];
    $colorVar = $colorVar ?? '--chart-status-3xx';
    $color = $color ?? '';
    $event = $event ?? '';
    $key = $key ?? '';
    $initialCategories = $categories ?? array_column($series ?? [], 'bucket');
    $label = $label ?? match ($key) {
        'requestsSpark' => 'Requests',
        'uniquesSpark' => 'Visitors',
        'bandwidthSpark' => 'Bandwidth',
        'errorsSpark' => 'Errors',
        'latencySpark' => 'p95 latency',
        default => 'Value',
    };
    $format = $format ?? match ($key) {
        'bandwidthSpark' => 'bytes',
        'latencySpark' => 'ms',
        default => 'number',
    };
@endphp
<x-ui.chart.sparkline live :id="$id" wire:ignore :height="36" style="--ui-spark: {{ $color ?: 'var('.$colorVar.')' }}"
    x-data="uiSparkline({{ \Illuminate\Support\Js::from([
        'initial' => array_values($initial), 'categories' => array_values($initialCategories), 'event' => $event, 'key' => $key,
        'format' => $format, 'label' => $label, 'height' => 36,
    ]) }})" :label="$label" />
