{{--
    Copy button. Docs: docs/ui/foundations.md#clipboard.
    <x-ui.clipboard value="coolify" />   <x-ui.clipboard resolve="$wire.getToken()" label="Copy token" />
    <x-ui.clipboard value="10.0.0.4" pill />  (the value in a round mono pill with the copy button)
--}}
@props([
    'value' => null,
    'resolve' => null, // a JS expression (may be a promise) for the value, e.g. "$wire.loadLogs()"
    'label' => 'Copy to clipboard',
    'pill' => false,
    'iconVariant' => null, // outline | duotone: fixes the style of the icon (14px follows outline otherwise)
])

@php
    $valueExpression = $resolve ?? \Illuminate\Support\Js::from($value);
    $isDisabled = $resolve === null && blank($value);
@endphp

@if ($pill)
    <span class="ui-clipboard-pill">
        <span class="ui-clipboard-pill-value" title="{{ $value }}">{{ $slot->isEmpty() ? $value : $slot }}</span>
        <x-ui.clipboard :value="$value" :resolve="$resolve" :label="$label" :icon-variant="$iconVariant" {{ $attributes }} />
    </span>
@else
    <button type="button" title="{{ $label }}" aria-label="{{ $label }}" @disabled($isDisabled)
        {{ $attributes->class(['ui-clipboard icon-button group shrink-0']) }}
        x-data="copyButton" @click="copy(await ({{ $valueExpression }}))"
        x-bind:aria-label="copied ? 'Copied' : @js($label)">
        <span class="ui-clipboard-icon">
            <x-ui.icon name="copy" :size="14" :variant="$iconVariant" x-show="!copied" />
            <x-ui.icon name="check" :size="14" data-copied-icon x-cloak x-show="copied"
                x-transition:enter="transition-transform duration-200 ease-out"
                x-transition:enter-start="scale-50" x-transition:enter-end="scale-100" />
        </span>
    </button>
@endif
