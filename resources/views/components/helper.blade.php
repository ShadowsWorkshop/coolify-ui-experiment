{{-- Renders x-ui.tooltip (rich). Docs: docs/ui/foundations.md#tooltip. --}}
@props([
    'helper',
    'label' => 'More information',
])

{{-- One line without a trigger: a Livewire @if marker in the slot would hide the info icon (x-ui.tooltip draws it only for an empty slot). --}}
@if (isset($trigger) || isset($icon))
    <x-ui.tooltip :label="$label" trigger-class="info-helper" popup-class="info-helper-popup" {{ $attributes }}>
        {{ $trigger ?? $icon }}
        <x-slot:content>{!! $helper !!}</x-slot:content>
    </x-ui.tooltip>
@else
    <x-ui.tooltip :label="$label" trigger-class="info-helper" popup-class="info-helper-popup" {{ $attributes }}><x-slot:content>{!! $helper !!}</x-slot:content></x-ui.tooltip>
@endif
