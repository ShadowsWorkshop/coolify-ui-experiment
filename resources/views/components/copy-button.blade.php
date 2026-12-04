{{-- Renders x-ui.clipboard. Docs: docs/ui/foundations.md#clipboard. --}}
@props([
    'value' => null,
    'resolve' => null,
    'label' => 'Copy to clipboard',
])

<x-ui.clipboard :value="$value" :resolve="$resolve" :label="$label" {{ $attributes }} />
