{{--
    One choice from a few visible options (use x-ui.select for more than ~5). docs/ui/forms.md#radio-group
    <x-ui.radio-group name="plan" wire:model="plan" aria-label="Plan" :options="[['value' => 'a', 'label' => 'A', 'description' => '…']]" />
    Attributes (wire:model, x-model, wire:change, …) go on every radio; class and aria-* on the group.
    Keyboard: the browser's radio keys (arrows move the choice, Tab leaves the group).
--}}
@props([
    'options' => [], // list of ['value' => …, 'label' => …, 'description' => ?string, 'disabled' => bool]
    'name' => null,
    'value' => null, // checked value without Livewire
    'inline' => false,
    'variant' => 'default', // default | card
    'disabled' => false,
])

@php
    $groupName = $name ?? 'radio-'.substr(md5(json_encode($options).spl_object_id($attributes)), 0, 8);
    $radioAttributes = $attributes->except(['class', 'aria-label', 'aria-labelledby', 'aria-describedby', 'id']);
@endphp

<div role="radiogroup" {{ $attributes->only(['class', 'aria-label', 'aria-labelledby', 'aria-describedby', 'id'])->class(['ui-radio-group']) }}
    data-variant="{{ $variant }}" @if ($inline) data-inline @endif>
    @foreach ($options as $option)
        <label class="ui-radio" data-variant="{{ $variant }}">
            <input type="radio" class="ui-radio-input" name="{{ $groupName }}" value="{{ $option['value'] }}"
                {{ $radioAttributes }} @checked($value !== null && (string) $value === (string) $option['value'])
                @disabled($disabled || ($option['disabled'] ?? false))>
            <span class="ui-radio-dot" aria-hidden="true"></span>
            <span class="ui-radio-text">
                <span class="ui-radio-title">{{ $option['label'] }}</span>
                @if (! empty($option['description']))
                    <span class="ui-radio-description">{{ $option['description'] }}</span>
                @endif
            </span>
        </label>
    @endforeach
</div>
