{{--
    Arc gauge: one live value against its scale (docs/ui/data.md#gauge). A 270° arc in the brand
    color, amber from 70 %, red from 90 % of full scale, a knob at the value, the label above, the
    readout in the middle, the caption and the 0 / max ends below. No value: an empty arc and "—".
    Static: <x-ui.gauge label="CPU" :value="42" caption="2 cores" />
    Live (Alpine): <x-ui.gauge label="CPU" bind="usage.cpu" caption-bind="coresText" />
--}}
@props([
    'label' => '',
    // Static value; null: no data.
    'value' => null,
    'max' => 100,
    // 'percent' (readout "42 %"), 'mbit' (kbit/s, Mbit/s, Gbit/s), 'load' ("0.57", no unit), or a unit text such as 'GB'.
    'unit' => 'percent',
    'caption' => null,
    // Text at the max end. Default: the max.
    'maxText' => null,
    // Alpine expression of the value (live gauges). The readout and tone follow it.
    'bind' => null,
    // Alpine expression of the caption.
    'captionBind' => null,
])

@php
    // A 270° arc around (100, 100) with radius 78, from 135° (bottom left) to 45° (bottom right).
    $arc = 'M 44.85 155.15 A 78 78 0 1 1 155.15 155.15';
    $known = is_numeric($value);
    $fraction = $known ? max(0, min(1, $value / ($max ?: 1))) : 0;
    $angle = deg2rad(135 + 270 * $fraction);
    $g = [
        'percent' => round($fraction * 100, 2),
        'x' => round(100 + 78 * cos($angle), 2),
        'y' => round(100 + 78 * sin($angle), 2),
        'text' => ! $known ? '—' : ($unit === 'load' ? number_format($value, 2, '.', '') : (string) round($value)),
        'unit' => ! $known || $unit === 'load' ? '' : ($unit === 'percent' ? '%' : $unit),
        'tone' => ! $known ? 'none' : ($fraction >= 0.9 ? 'bad' : ($fraction >= 0.7 ? 'warn' : '')),
    ];
    if ($known && $unit === 'mbit') {
        // Same steps as linkRate() in resources/js/ui/data.js.
        [$g['text'], $g['unit']] = match (true) {
            $value < 1 => [number_format($value * 1000, 0, '.', ''), 'kbit/s'],
            $value < 1000 => [number_format($value, $value < 10 ? 1 : 0, '.', ''), 'Mbit/s'],
            default => [number_format($value / 1000, 2, '.', ''), 'Gbit/s'],
        };
    }
    $live = filled($bind);
@endphp

<div role="meter" aria-label="{{ $label }}" aria-valuemin="0" aria-valuemax="{{ $max }}"
    @if ($known) aria-valuenow="{{ $value }}" @endif data-tone="{{ $g['tone'] }}"
    @if ($live) x-data="{ get g() { return uiGauge({{ $bind }}, {{ $max }}, @js($unit)) } }" :data-tone="g.tone"
        :aria-valuenow="g.known ? g.value : null" @endif
    {{ $attributes->class(['ui-gauge']) }}>
    <svg viewBox="0 0 200 200" aria-hidden="true">
        <path class="ui-gauge-track" d="{{ $arc }}" pathLength="100" />
        <path class="ui-gauge-value" d="{{ $arc }}" pathLength="100" stroke-dasharray="{{ $g['percent'] }} 100"
            @if ($live) :stroke-dasharray="`${g.percent} 100`" @endif />
        <circle class="ui-gauge-knob" r="3.2" cx="{{ $g['x'] }}" cy="{{ $g['y'] }}"
            @if ($g['percent'] < 0.4) style="opacity: 0" @endif
            @if ($live) :cx="g.x" :cy="g.y" :style="g.percent < 0.4 ? 'opacity: 0' : ''" @endif />
        <text class="ui-gauge-label" x="100" y="76">{{ \Illuminate\Support\Str::upper($label) }}</text>
        <text class="ui-gauge-readout" x="100" y="108"><tspan @if ($live) x-text="g.text" @endif>{{ $g['text'] }}</tspan><tspan
                class="ui-gauge-unit" dx="2" @if ($live) x-text="g.unit" @endif>{{ $g['unit'] }}</tspan></text>
        <text class="ui-gauge-caption" x="100" y="175" @if ($captionBind) x-text="{{ $captionBind }}" @endif>{{ $caption }}</text>
        <text class="ui-gauge-end" x="44.85" y="175">0</text>
        <text class="ui-gauge-end" x="155.15" y="175">{{ $maxText ?? $max }}</text>
    </svg>
</div>
