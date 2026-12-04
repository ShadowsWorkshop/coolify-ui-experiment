{{--
    Checkbox with an optional label and description. docs/ui/forms.md#checkbox
    Attributes (id, name, value, wire:model, x-model, wire:click, …) go on the <input>.
    variant="inline" (default): box, then the text. variant="row": the Coolify settings row (text left, box right, the row hovers).
    indeterminate: the box shows a dash (set it again from Alpine with x-bind:indeterminate).
--}}
@props([
    'label' => null,
    'description' => null,
    'helper' => null,
    'checked' => false,
    'indeterminate' => false,
    'disabled' => false,
    'invalid' => false,
    'variant' => 'inline',
    'fullWidth' => false,
    'html' => false, // the label is trusted HTML (legacy x-forms.checkbox)
])

@php
    $inputId = $attributes->get('id');
@endphp

<div class="ui-checkbox" data-variant="{{ $variant }}" @if ($fullWidth) data-full @endif
    @if ($disabled) data-disabled @endif>
    {{-- explicit "for": otherwise the label forwards clicks to its first labelable child, the helper button --}}
    <label @if ($inputId) for="{{ $inputId }}" @endif class="ui-checkbox-label">
        <span class="ui-checkbox-box">
            <input type="checkbox" {{ $attributes->class(['ui-checkbox-input'])->merge(array_filter([
                'aria-invalid' => $invalid ? 'true' : null,
            ])) }} @disabled($disabled) @checked($checked)
                @if ($indeterminate) x-init="$el.indeterminate = true" @endif />
            <span class="ui-checkbox-mark"></span>
            <svg class="ui-checkbox-check" viewBox="0 0 12 12" fill="none" aria-hidden="true">
                <path d="m2.25 6.15 2.35 2.3 5.15-5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"
                    stroke-linejoin="round" />
            </svg>
            <svg class="ui-checkbox-dash" viewBox="0 0 12 12" fill="none" aria-hidden="true">
                <path d="M3 6h6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" />
            </svg>
        </span>
        @if ($label || $description || $slot->isNotEmpty() || $variant === 'row')
            <span class="ui-checkbox-text">
                @if ($label || $helper)
                    <span class="ui-checkbox-title">
                        @if ($html)
                            {!! $label !!}
                        @else
                            {{ $label }}
                        @endif
                        @if ($helper)
                            <x-helper :helper="$helper" />
                        @endif
                    </span>
                @endif
                {{ $slot }}
                @if ($description)
                    <span class="ui-checkbox-description">{{ $description }}</span>
                @endif
            </span>
        @endif
    </label>
</div>
