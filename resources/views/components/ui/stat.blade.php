{{--
    Stat (docs/ui/data.md#stat): one number with a label. A <dl>, so a row of stats reads as
    label / value pairs. variant="stat" (default): the big number tile with a delta and a hint.
    variant="info": one fact with an icon (server page details), a 15px value on one line.
    <x-ui.stat label="Deployments" value="128" delta="12%" trend="up" hint="Last 30 days" />
    <x-ui.stat variant="info" label="Memory" value="3.8 GB"><x-slot:icon><svg …/></x-slot:icon></x-ui.stat>
    `href`: the whole tile is a link (an <a> around the <dl>), a little stronger on hover.
    The `hint` slot replaces the hint prop for a rich hint (a red count).
--}}
@props([
    'label',
    'value' => null,
    'variant' => 'stat',
    // Change vs. the last period, e.g. '4.2%'. The arrow shows `trend`.
    'delta' => null,
    // 'up', 'down' or 'flat'. Default: from the sign of `delta` ('+' up, '-' down).
    'trend' => null,
    // Is the change good? Default: up is good, down is bad. False for errors and latency.
    'good' => null,
    // Small line under the value, e.g. "Last 30 days".
    'hint' => null,
    'loading' => false,
    // The tile opens this page.
    'href' => null,
])

@php
    $info = $variant === 'info';
    $deltaText = $delta === null ? null : ltrim((string) $delta, '+-−');
    $trend ??= $delta === null ? null : (preg_match('/^[-−]/u', (string) $delta) ? 'down' : (str_starts_with((string) $delta, '+') ? 'up' : 'flat'));
    $good ??= $trend !== 'down';
    $tone = $trend === 'flat' ? 'flat' : ($good ? 'good' : 'bad');
    $hasIcon = isset($icon) && $icon->isNotEmpty();
    $hasChart = isset($chart) && $chart->isNotEmpty();
    $tag = filled($href) ? 'a' : 'dl';
@endphp

<{{ $tag }} data-variant="{{ $variant }}" @if ($loading) aria-busy="true" @endif
    @if (filled($href)) href="{{ $href }}" {{ wireNavigate() }} @endif {{ $attributes->class(['ui-stat']) }}>
    <?php if (filled($href)): ?><dl class="ui-stat-items"><?php endif; ?>
    <dt class="ui-stat-label">
        @if ($hasIcon)
            <span class="ui-stat-icon" aria-hidden="true">{{ $icon }}</span>
        @endif
        <span>{{ $label }}</span>
    </dt>
    @if ($loading)
        <dd class="ui-stat-value"><span class="ui-table-skeleton ui-stat-skeleton"></span><span class="sr-only">Loading</span></dd>
    @else
        <dd class="ui-stat-value" @if ($info && is_string($value) && ! $attributes->has('title')) title="{{ $value }}" @endif>
            {{ $slot->isNotEmpty() ? $slot : ($value ?? '—') }}</dd>
        @if (! $info && ($deltaText !== null || $hint))
            <dd class="ui-stat-meta">
                @if ($deltaText !== null)
                    <span class="ui-stat-delta" data-tone="{{ $tone }}">
                        @if ($trend === 'up')
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                                stroke-linejoin="round" aria-hidden="true"><path d="M12 19V5M5 12l7-7 7 7" /></svg>
                            <span class="sr-only">Up</span>
                        @elseif ($trend === 'down')
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                                stroke-linejoin="round" aria-hidden="true"><path d="M12 5v14M19 12l-7 7-7-7" /></svg>
                            <span class="sr-only">Down</span>
                        @endif
                        {{ $deltaText }}
                    </span>
                @endif
                @if ($hint)
                    <span>{{ $hint }}</span>
                @endif
            </dd>
        @endif
        @if ($hasChart)
            <dd class="ui-stat-chart">{{ $chart }}</dd>
        @endif
    @endif
    <?php if (filled($href)): ?></dl><?php endif; ?>
</{{ $tag }}>
