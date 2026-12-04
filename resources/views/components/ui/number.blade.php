{{--
    Number with − and + buttons (resources/js/number-stepper.js). docs/ui/forms.md#number
    Attributes (id, name, wire:model, min, max, step, placeholder, …) go on the <input type="number">.
    ↑ ↓ step by `step` (browser), the buttons step and keep the value between min and max. `suffix`: a unit ("MB").
--}}
@props([
    'value' => null,
    'suffix' => null,
    'invalid' => false,
    'readonly' => false,
    'disabled' => false,
    'required' => false,
])

<div class="ui-number" @if (filled($suffix)) data-suffix @endif>
    <x-ui.input :attributes="$attributes->merge(['inputmode' => 'decimal'])" type="number" :value="$value"
        :invalid="$invalid" :readonly="$readonly" :disabled="$disabled" :required="$required" :lock="false" />
    @if (filled($suffix))
        <span class="ui-input-affix" data-side="suffix" aria-hidden="true">{{ $suffix }}</span>
    @endif
</div>
