{{--
    Segmented control: 2–5 short choices that switch a view or mode. docs/ui/forms.md#segmented
    <x-ui.segmented aria-label="View" wire:model.live="view" :options="[['value' => 'grid', 'label' => 'Grid', 'icon' => 'grid', 'iconOnly' => true], …]" />
    Attributes (wire:model, x-model, aria-label, …) go on the group (x-modelable). Keyboard: ← → move the choice.
--}}
@props([
    'options' => [], // list of ['value' => …, 'label' => …, 'icon' => ?reicon, 'iconOnly' => bool, 'count' => ?int, 'disabled' => bool]
    'value' => null,
    'size' => 'md', // md (28px buttons) | sm (24px)
    'name' => null, // adds a hidden input for plain forms
])

@php
    $values = array_map(fn ($option) => $option['value'], $options);
@endphp

<div role="radiogroup" {{ $attributes->class(['ui-segmented']) }} data-size="{{ $size }}"
    x-data="{
        value: @js($value),
        values: @js($values),
        isOn(option) { return String(this.value) === String(option); },
        keydown(event) {
            const step = event.key === 'ArrowRight' || event.key === 'ArrowDown' ? 1 : event.key === 'ArrowLeft' || event.key === 'ArrowUp' ? -1 : 0;
            if (!step) return;
            event.preventDefault();
            const buttons = [...$el.querySelectorAll('[role=radio]:not(:disabled)')];
            const index = buttons.indexOf(document.activeElement);
            const next = buttons[(index + step + buttons.length) % buttons.length];
            next.click();
            next.focus();
        },
    }" x-modelable="value" x-on:keydown="keydown($event)">
    @foreach ($options as $index => $option)
        @php
            $iconOnly = ! empty($option['icon']) && ! empty($option['iconOnly']);
            $checked = $value !== null && (string) $value === (string) $option['value'];
        @endphp
        <button type="button" role="radio" class="ui-segmented-option"
            aria-checked="{{ $checked ? 'true' : 'false' }}" tabindex="{{ $checked || ($value === null && $index === 0) ? '0' : '-1' }}"
            x-bind:aria-checked="isOn(@js($option['value'])) ? 'true' : 'false'"
            x-bind:tabindex="isOn(@js($option['value'])) || (value === null && {{ $index }} === 0) ? 0 : -1"
            x-on:click="value = @js($option['value'])" @if ($iconOnly) data-icon-only aria-label="{{ $option['label'] }}" title="{{ $option['label'] }}" @endif
            @disabled($option['disabled'] ?? false)>
            @if (! empty($option['icon']))
                <x-reicon :name="$option['icon']" />
            @endif
            @unless ($iconOnly)
                <span>{{ $option['label'] }}</span>
                @isset($option['count'])
                    <span class="ui-segmented-count">({{ $option['count'] }})</span>
                @endisset
            @endunless
        </button>
    @endforeach
    @if ($name)
        <input type="hidden" name="{{ $name }}" x-bind:value="value" value="{{ $value }}">
    @endif
</div>
