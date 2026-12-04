{{--
    Usage meter: one percent as a thin bar (48 × 4px, green, amber from 70 %, red from 90 %, like
    x-ui.ring) and the value after it ("21.5 %"), in tabular figures (docs/ui/data.md#meter).
    No value: an empty track and "—". For table cells (server tables).
    Static: <x-ui.meter label="CPU" :value="21.5" />
    Not a usage: <x-ui.meter label="Days left" :value="60" tone="warn" text="12 d" />
    Live (Alpine): <x-ui.meter label="CPU" bind="stats.cpu" />
--}}
@props([
    'label' => '',
    // Static percent; null: no data.
    'value' => null,
    // Alpine expression of the percent (live meters). No x-data of its own, so a row link stays clickable.
    'bind' => null,
    // A value that is not a usage (more is better, e.g. the time a certificate has left): set the tone yourself
    // ('', 'warn', 'bad') and the text after the bar ("54 d"). Default: the usage tones and "21.5 %".
    'tone' => null,
    'text' => null,
])

@php
    $known = is_numeric($value);
    $percent = $known ? max(0, min(100, (float) $value)) : 0;
    $tone = ! $known ? 'none' : ($tone ?? ($percent >= 90 ? 'bad' : ($percent >= 70 ? 'warn' : '')));
    $live = filled($bind);
@endphp

<span role="meter" aria-label="{{ $label }}" aria-valuemin="0" aria-valuemax="100"
    @if ($known) aria-valuenow="{{ $percent }}" @endif data-tone="{{ $tone }}"
    @if ($live) x-bind:data-tone="uiMeter({{ $bind }}).tone" x-bind:aria-valuenow="uiMeter({{ $bind }}).known ? uiMeter({{ $bind }}).percent : null" @endif
    {{ $attributes->class(['ui-meter']) }}>
    <span class="ui-meter-track" aria-hidden="true"><span class="ui-meter-fill" style="width: {{ $percent }}%"
        @if ($live) x-bind:style="`width: ${uiMeter({{ $bind }}).percent}%`" @endif></span></span>
    <span class="ui-meter-value" @if ($live) x-text="uiMeter({{ $bind }}).text" @endif>{{ $text ?? ($known ? number_format((float) $value, 1).' %' : '—') }}</span>
</span>
