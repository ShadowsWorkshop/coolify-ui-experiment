{{--
    Sparkline (docs/ui/data.md#charts): a small SVG line of recent values, no axes, e.g. in a
    <x-ui.stat> chart slot. Pure SVG, no chart library.
    <x-ui.chart.sparkline :values="[3, 5, 4, 8, 6]" label="Requests, last 7 days" />
    Live, with a hover (Alpine uiSparkline()): <x-ui.chart.sparkline live x-data="uiSparkline({…})" />
    The color of the line: --ui-spark.
--}}
@props([
    'values' => [],
    // Accessible name; the values follow it.
    'label' => 'Trend',
    'height' => 32,
    // Fill under the line.
    'area' => true,
    // The line comes from uiSparkline() in x-data, and the card shows the value under the pointer.
    'live' => false,
])

@if ($live)
    <div {{ $attributes->class(['ui-sparkline-live']) }} x-on:pointermove="hover($event)" x-on:pointerleave="index = null">
        <svg viewBox="0 0 100 {{ $height }}" preserveAspectRatio="none" role="img" x-bind:aria-label="summary" style="height: {{ $height }}px" class="ui-sparkline">
            <polygon class="ui-sparkline-area" x-bind:points="area" />
            <polyline class="ui-sparkline-line" x-bind:points="line" vector-effect="non-scaling-stroke" />
        </svg>
        <span class="ui-sparkline-dot" x-show="index !== null" x-cloak x-bind:style="dot" aria-hidden="true"></span>
        <template x-teleport="body">
            <div class="ui-sparkline-tip" x-show="index !== null" x-cloak x-bind:style="`left: ${tipX}px; top: ${tipY}px`">
                <b x-text="tipValue"></b><span x-text="tipTime"></span>
            </div>
        </template>
    </div>
@else

@php
    $values = array_values(array_map('floatval', $values));
    $n = count($values);
    $min = $n ? min($values) : 0;
    $max = $n ? max($values) : 0;
    $span = ($max - $min) ?: 1;
    $w = 100;
    $h = (float) $height;
    $points = collect($values)->map(fn ($v, $i) => round($n > 1 ? $i / ($n - 1) * $w : $w / 2, 2).','.round($h - 2 - ($v - $min) / $span * ($h - 4), 2))->implode(' ');
@endphp

<svg viewBox="0 0 {{ $w }} {{ $h }}" preserveAspectRatio="none" role="img"
    aria-label="{{ $label }}: {{ implode(', ', array_map(fn ($v) => rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.'), $values)) }}"
    style="height: {{ $h }}px" {{ $attributes->class(['ui-sparkline']) }}>
    @if ($n > 1)
        @if ($area)
            <polygon class="ui-sparkline-area" points="0,{{ $h }} {{ $points }} {{ $w }},{{ $h }}" />
        @endif
        <polyline class="ui-sparkline-line" points="{{ $points }}" vector-effect="non-scaling-stroke" />
    @endif
</svg>
@endif
