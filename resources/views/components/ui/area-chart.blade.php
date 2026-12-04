{{--
    Area chart card (docs/ui/data.md#area-chart): lines over time on one value axis, drawn as SVG by uiAreaChart()
    (resources/js/ui/area-chart.js, no chart library). The page gives the data: put its Alpine data (uiAreaChart(source)
    or a page function built on it) in `x-data`, and the line colors as CSS variables --area-line-<key>.
    The card has the title and unit, a legend (each line's name and newest value; slot `legend` replaces it), the chart
    with its hover (a crosshair, a marker on each line, the values at that time), and the loading, empty and failed
    states.
    <x-ui.area-chart title="Usage" unit="%" label="CPU and memory over time" x-data="myChart()" style="--area-line-cpu: #1d4ed8" />
--}}
@props([
    'title' => null,
    // Small text after the title, such as "%" or "GB".
    'unit' => null,
    // What the chart shows, for screen readers.
    'label' => 'Chart',
    'height' => '13rem',
    'emptyText' => 'No data yet.',
    'failedText' => 'The data could not load.',
])

<figure {{ $attributes->class(['ui-chart ui-area-chart']) }} x-bind:data-loading="loading ? '' : null">
    <figcaption class="ui-chart-head">
        @if ($title)
            <span class="ui-chart-title">{{ $title }}@if ($unit)<span class="ui-area-chart-unit">{{ $unit }}</span>@endif</span>
        @endif
        <div class="ui-chart-legend ui-area-chart-legend">
            @isset($legend)
                {{ $legend }}
            @else
                <template x-for="item in legend" :key="item.key">
                    <span class="ui-area-chart-key" :data-line="item.key" :title="item.caption ? `${item.name}: ${item.value} · ${item.caption}` : null">
                        <span class="ui-area-chart-swatch" :style="`background: ${item.color}`" aria-hidden="true"></span>
                        <span class="ui-area-chart-name" x-text="item.name"></span>
                        <b class="ui-area-chart-value" x-text="item.value"></b>
                    </span>
                </template>
            @endisset
        </div>
        {{ $actions ?? '' }}
    </figcaption>
    {{-- The SVG comes from the chart's `svg` getter (x-html); the hover is HTML over it. --}}
    <div class="ui-chart-body ui-area-chart-body" style="min-height: {{ $height }}" x-ref="canvas"
        x-on:pointermove="move($event)" x-on:pointerleave="pointer = null">
        <svg class="ui-area-chart-svg" x-show="!empty" :width="width" :height="height" :viewBox="`0 0 ${width} ${height}`" x-html="svg"
            role="img" aria-label="{{ $label }}"></svg>
        <template x-if="hover">
            <div class="ui-area-chart-hover" aria-hidden="true">
                <span class="ui-area-chart-cross" :style="`left: ${hover.cx}px; top: ${hover.top}px; height: ${hover.height}px`"></span>
                <template x-for="row in hover.rows" :key="row.key">
                    <span class="ui-area-chart-marker" :style="`left: ${hover.cx}px; top: ${row.cy}px; background: ${row.color}`"></span>
                </template>
                <div class="ui-area-chart-tooltip" :data-flip="hover.flip ? '' : null" :style="`left: ${hover.cx}px; top: ${hover.top}px`">
                    <span class="ui-area-chart-tooltip-time" x-text="timeText(hover.time)"></span>
                    <template x-for="row in hover.rows" :key="row.key">
                        <span class="ui-area-chart-tooltip-row">
                            <span class="ui-area-chart-dot" :style="`background: ${row.color}`"></span>
                            <span class="ui-area-chart-tooltip-name" x-text="row.name"></span>
                            <b x-text="row.label"></b>
                            <span class="ui-area-chart-tooltip-amount" x-show="row.amount" x-text="row.amount"></span>
                        </span>
                    </template>
                </div>
            </div>
        </template>
        {{-- Loading: a chart-shaped skeleton (value labels, a dashed grid, a soft line with its fill, time labels) with a
             shimmer that sweeps across it; the legend values are placeholders too (data-loading on the card). --}}
        <div class="ui-chart-state" data-skeleton role="status" x-show="loading">
            <div class="ui-area-chart-ghost" aria-hidden="true">
                <span class="ui-area-chart-ghost-ticks"><i></i><i></i><i></i><i></i><i></i></span>
                <span class="ui-area-chart-ghost-plot">
                    <svg viewBox="0 0 400 120" preserveAspectRatio="none">
                        <line class="ui-area-chart-ghost-grid" x1="0" x2="400" y1="1" y2="1" />
                        <line class="ui-area-chart-ghost-grid" x1="0" x2="400" y1="30" y2="30" />
                        <line class="ui-area-chart-ghost-grid" x1="0" x2="400" y1="60" y2="60" />
                        <line class="ui-area-chart-ghost-grid" x1="0" x2="400" y1="90" y2="90" />
                        <path class="ui-area-chart-ghost-area" d="M0 92 C40 74 70 96 110 80 C150 64 180 42 220 56 C260 70 290 47 330 40 C362 34 386 52 400 46 L400 120 L0 120 Z" />
                        <path class="ui-area-chart-ghost-line" d="M0 92 C40 74 70 96 110 80 C150 64 180 42 220 56 C260 70 290 47 330 40 C362 34 386 52 400 46" />
                    </svg>
                </span>
                <span class="ui-area-chart-ghost-axis"><i></i><i></i><i></i><i></i><i></i></span>
            </div>
            <span class="sr-only">Loading</span>
        </div>
        <div class="ui-chart-state" x-show="empty" x-cloak x-text="loadFailed ? @js($failedText) : @js($emptyText)"></div>
    </div>
</figure>
