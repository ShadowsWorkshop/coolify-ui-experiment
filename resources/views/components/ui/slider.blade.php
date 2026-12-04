{{--
    A value on a scale, set by dragging. docs/ui/forms.md#slider
    A native range input (invisible, over the track) does dragging and the keys (arrows, Home / End, Page Up / Down),
    so screen readers and touch work as usual. Attributes (wire:model, x-model) go on the root (x-modelable).
    <x-ui.slider label="Replicas" wire:model.live="replicas" :min="1" :max="10" :marks="[1, 5, 10]" />
--}}
@props([
    'value' => 0,
    'min' => 0,
    'max' => 100,
    'step' => 1,
    'label' => null,
    'suffix' => '', // after the value: "%", "×", " GB"
    'hideValue' => false,
    'marks' => [], // list of numbers, or ['value' => …, 'label' => …]
    'disabled' => false,
    'name' => null,
    'id' => null,
])

@php
    $inputId = $id ?? 'slider-'.substr(md5(($label ?? '').spl_object_id($attributes)), 0, 8);
    $marks = array_map(fn ($mark) => is_array($mark) ? $mark : ['value' => $mark, 'label' => (string) $mark], $marks);
    $span = max($max - $min, 1e-9);
@endphp

<div {{ $attributes->class(['ui-slider']) }} @if ($disabled) data-disabled @endif
    x-data="{ value: @js((float) $value), get pct() { return Math.min(1, Math.max(0, (this.value - {{ $min }}) / {{ $span }})); } }"
    x-modelable="value">
    @if ($label || ! $hideValue)
        <div class="ui-slider-head">
            @if ($label)
                <label for="{{ $inputId }}" class="ui-field-label">{{ $label }}</label>
            @else
                <span></span>
            @endif
            @unless ($hideValue)
                <span class="ui-slider-value" x-text="value + @js($suffix)">{{ $value }}{{ $suffix }}</span>
            @endunless
        </div>
    @endif
    <div class="ui-slider-track" style="--ui-slider-pct: {{ ($value - $min) / $span }}" x-bind:style="{ '--ui-slider-pct': pct }">
        <span class="ui-slider-rail"></span>
        <span class="ui-slider-fill"></span>
        @foreach ($marks as $mark)
            <span class="ui-slider-mark" aria-hidden="true"
                style="left: calc({{ ($mark['value'] - $min) / $span }} * (100% - 14px) + 7px)"
                x-bind:data-on="value >= {{ $mark['value'] }} ? '' : null"></span>
        @endforeach
        <span class="ui-slider-thumb"></span>
        <input type="range" id="{{ $inputId }}" class="ui-slider-input" min="{{ $min }}" max="{{ $max }}"
            step="{{ $step }}" value="{{ $value }}" x-model.number="value"
            x-bind:aria-valuetext="value + @js($suffix)" @if ($name) name="{{ $name }}" @endif
            @if (! $label && $attributes->has('aria-label')) aria-label="{{ $attributes->get('aria-label') }}" @endif
            @disabled($disabled)>
    </div>
    @if (collect($marks)->contains(fn ($mark) => filled($mark['label'] ?? null)))
        <div class="ui-slider-labels">
            @foreach ($marks as $mark)
                <button type="button" style="left: {{ $loop->first ? '0' : ($loop->last ? '100%' : 'calc('.(($mark['value'] - $min) / $span).' * (100% - 14px) + 7px)') }}"
                    x-on:click="value = {{ $mark['value'] }}" x-bind:data-on="value === {{ $mark['value'] }} ? '' : null"
                    @disabled($disabled)>{{ $mark['label'] }}</button>
            @endforeach
        </div>
    @endif
</div>
