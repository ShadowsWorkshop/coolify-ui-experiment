{{--
    Waterfall (docs/ui/data.md#waterfall), the web library's: one row per span on a shared time axis, each bar where it
    starts and as long as it takes, like the timing of a request in a browser's network panel. A row: the label
    (indented by `depth`), the bar on the timeline with its `detail` beside it (or below it when neither side has room),
    its length at the right. Spans without `start` follow each other. Ticks and light grid lines mark the time. Hover or
    focus a row: the others fade; its tooltip tells start and end. Values in ms.
    <x-ui.waterfall label="Timing" :spans="[['label' => 'Total', 'duration' => 120], ['label' => 'App', 'duration' => 90, 'depth' => 1]]" />
--}}
@props([
    // list of ['label', 'duration' (ms), 'start'?, 'depth'?, 'tone'? (accent|success|warning|error|info|neutral), 'color'?, 'detail'?]
    'spans' => [],
    // End of the axis (ms). Default (and at least): the end of the last span.
    'total' => null,
    'label' => 'Timing',
    // Ticks on the axis.
    'ticks' => 4,
])

@php
    // "87 ms", "1.25 s", "2 min 5 s" (the library's duration()).
    $format = function (float $ms): string {
        $nb = "\u{00A0}";
        $fixed = fn (float $value, int $digits) => rtrim(rtrim(number_format($value, $digits, '.', ''), '0'), '.');
        return match (true) {
            ! is_finite($ms) || $ms <= 0 => "0{$nb}ms",
            $ms < 1 => $fixed($ms, 2)."{$nb}ms",
            $ms < 9.95 => $fixed($ms, 1)."{$nb}ms",
            $ms < 999.5 => round($ms)."{$nb}ms",
            $ms < 9995 => $fixed($ms / 1000, 2)."{$nb}s",
            $ms < 59950 => $fixed($ms / 1000, 1)."{$nb}s",
            default => intdiv((int) round($ms / 1000), 60)."{$nb}min".((int) round($ms / 1000) % 60 ? $nb.((int) round($ms / 1000) % 60)."{$nb}s" : ''),
        };
    };
    // Layout: where each span starts and ends, the end of the axis, the side of the bar its detail goes to.
    $at = 0;
    $placed = [];
    foreach ($spans as $span) {
        $start = max(0, $span['start'] ?? $at);
        $length = max(0, (float) $span['duration']);
        $at = $start + $length;
        $placed[] = [...$span, 'start' => $start, 'duration' => $length, 'end' => $at];
    }
    $end = max((float) ($total ?? 0), ...array_merge([0], array_column($placed, 'end'))) ?: 1;
    foreach ($placed as &$row) {
        $after = 1 - $row['end'] / $end;
        $before = $row['start'] / $end;
        $row['place'] = max($after, $before) < 0.3 ? 'below' : ($after >= $before ? 'after' : 'before');
    }
    unset($row);
    // The time axis: a round step (1, 2, 5 × 10ⁿ ms, then clock steps) for about `ticks` steps.
    $steps = [];
    foreach ([-3, -2, -1, 0, 1, 2] as $power) {
        foreach ([1, 2, 5] as $m) {
            $steps[] = round($m * 10 ** $power, 6);
        }
    }
    foreach ([1, 2, 5, 10, 15, 20, 30] as $n) {
        $steps[] = $n * 1000;
    }
    foreach ([1, 2, 5, 10, 15, 20, 30] as $n) {
        $steps[] = $n * 60000;
    }
    $raw = $end / max(1, $ticks);
    $step = collect($steps)->first(fn ($s) => $s >= $raw * (1 - 1e-9)) ?? $raw;
    if ($step > $end) {
        $step = collect($steps)->filter(fn ($s) => $s <= $end)->last() ?? $step;
    }
    $tickList = [];
    for ($i = 0; $i * $step <= $end * (1 + 1e-9) && $i < 50; $i++) {
        $tickList[] = round($i * $step, 6);
    }
    [$unit, $size] = $end < 1000 ? ['ms', 1] : ($step < 60000 ? ['s', 1000] : ['min', 60000]);
    $tickLabel = fn ($t) => $t == 0 ? '0' : rtrim(rtrim(number_format($t / $size, 3, '.', ''), '0'), '.')."\u{00A0}".$unit;
    $pct = fn ($n) => min(100, $n / $end * 100).'%';
    $tones = ['accent' => 'var(--color-accent)', 'success' => 'var(--ui-success, #10b981)', 'warning' => 'var(--ui-warning, #f59e0b)', 'error' => 'var(--ui-error, #ef4444)', 'info' => 'var(--ui-info, #3b82f6)', 'neutral' => 'var(--ui-fg-3)'];
@endphp

<div {{ $attributes->class(['ui-waterfall']) }} role="table" aria-label="{{ $label }}" x-data="{ hover: -1 }">
    <div class="ui-waterfall-axis" role="presentation">
        <span></span>
        <span class="ui-waterfall-ticks">
            @foreach ($tickList as $i => $tick)
                <span @class(['ui-waterfall-tick', '-translate-x-full' => $i > 0 && $tick / $end > 0.9, '-translate-x-1/2' => $i > 0 && $tick / $end <= 0.9]) style="left: {{ $pct($tick) }}">{{ $tickLabel($tick) }}</span>
            @endforeach
        </span>
        <span></span>
    </div>
    @foreach ($placed as $i => $row)
        <div class="ui-waterfall-row" role="row" tabindex="0" :data-faded="hover >= 0 && hover !== {{ $i }} ? '' : null"
            title="{{ $row['label'] }}{{ isset($row['detail']) ? ' ('.$row['detail'].')' : '' }}: {{ $format($row['start']) }} → {{ $format($row['end']) }}"
            x-on:pointerenter="hover = {{ $i }}" x-on:pointerleave="hover = -1" x-on:focus="hover = {{ $i }}" x-on:blur="hover = -1">
            <span role="cell" class="ui-waterfall-label" style="padding-left: {{ ($row['depth'] ?? 0) * 0.875 }}rem">
                @if ($row['depth'] ?? 0)<span class="ui-waterfall-indent" aria-hidden="true"></span>@endif
                <span class="truncate">{{ $row['label'] }}</span>
            </span>
            <span role="cell" class="ui-waterfall-track">
                @foreach ($tickList as $tick)
                    <span class="ui-waterfall-grid" style="left: {{ $pct($tick) }}" aria-hidden="true"></span>
                @endforeach
                <span class="ui-waterfall-bar" style="left: {{ $pct($row['start']) }}; width: {{ $pct($row['duration']) }}; background: {{ $row['color'] ?? $tones[$row['tone'] ?? 'accent'] }}"></span>
                @if (isset($row['detail']) && $row['place'] !== 'below')
                    <span @class(['ui-waterfall-detail', 'text-right' => $row['place'] === 'before'])
                        style="left: {{ $row['place'] === 'after' ? 'calc('.$pct($row['end']).' + 0.5rem)' : '0' }}; right: {{ $row['place'] === 'before' ? 'calc(100% - '.$pct($row['start']).' + 0.5rem)' : '0' }}">{{ $row['detail'] }}</span>
                @endif
            </span>
            <span role="cell" class="ui-waterfall-value">{{ $format($row['duration']) }}</span>
            @if (isset($row['detail']) && $row['place'] === 'below')
                <span class="ui-waterfall-below">{{ $row['detail'] }}</span>
            @endif
        </div>
    @endforeach
</div>
