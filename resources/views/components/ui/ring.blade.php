{{--
    Usage ring: one percent as a small ring (28px, green, amber from 70 %, red from 90 %) with the
    value and its label beside it (docs/ui/data.md#ring). No value: an empty ring and "—".
    Static: <x-ui.ring label="CPU" :value="42" />
    Live (Alpine): <x-ui.ring label="CPU" bind="usage.cpu" />
--}}
@props([
    'label' => '',
    // Static percent; null: no data.
    'value' => null,
    // Alpine expression of the percent (live rings).
    'bind' => null,
])

@php
    $known = is_numeric($value);
    $percent = $known ? max(0, min(100, (float) $value)) : 0;
    $tone = ! $known ? 'none' : ($percent >= 90 ? 'bad' : ($percent >= 70 ? 'warn' : ''));
    $live = filled($bind);
@endphp

<span role="meter" aria-label="{{ $label }}" aria-valuemin="0" aria-valuemax="100"
    @if ($known) aria-valuenow="{{ $percent }}" @endif data-tone="{{ $tone }}"
    @if ($live) x-data="{ get r() { return uiRing({{ $bind }}) } }" :data-tone="r.tone"
        :aria-valuenow="r.known ? r.percent : null" @endif
    {{ $attributes->class(['ui-ring']) }}>
    <svg viewBox="0 0 36 36" aria-hidden="true">
        <circle class="ui-ring-track" cx="18" cy="18" r="15" />
        <circle class="ui-ring-fill" cx="18" cy="18" r="15" pathLength="100" stroke-dasharray="{{ $percent }} 100"
            @if ($live) :stroke-dasharray="`${r.percent} 100`" @endif />
    </svg>
    <span><b @if ($live) x-text="r.label" @endif>{{ $known ? round($percent).'%' : '—' }}</b><small>{{ $label }}</small></span>
</span>
