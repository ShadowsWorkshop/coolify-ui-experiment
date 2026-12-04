{{-- Renders x-ui.empty. Docs: docs/ui/foundations.md#empty. --}}
@props([
    'title',
    'description' => null,
    'size' => 'base', // sm | base | lg
    'iconName' => null, // reicon name; use with icon-name="…"
])

@php
    $hasIconSlot = isset($icon) && $icon instanceof \Illuminate\View\ComponentSlot && ! $icon->isEmpty();

    // Prefer contents; fall back to actions (legacy slot name used in several views).
    $footer = null;
    if (isset($contents) && $contents instanceof \Illuminate\View\ComponentSlot && ! $contents->isEmpty()) {
        $footer = $contents;
    } elseif (isset($actions) && $actions instanceof \Illuminate\View\ComponentSlot && ! $actions->isEmpty()) {
        $footer = $actions;
    }
@endphp

<x-ui.empty :title="$title" :description="$description" :size="$size" :icon="$hasIconSlot ? null : $iconName" {{ $attributes }}>
    @if ($hasIconSlot)
        <x-slot:icon>{{ $icon }}</x-slot:icon>
    @endif
    @if ($footer)
        <x-slot:actions>{{ $footer }}</x-slot:actions>
    @endif
</x-ui.empty>
