{{-- Page size select. Renders <x-ui.pager.size> (docs/ui/overlays.md); props are the same. --}}
@props([
    'model',
    'livewire' => false,
    'options' => [10, 25, 50, 100],
    // The page size shown before a saved one is read; the first option when null.
    'selected' => null,
    'storageKey' => null,
    'canGate' => null,
    'canResource' => null,
])

@php
    $disabled = $canGate && $canResource
        && ! Illuminate\Support\Facades\Gate::allows($canGate, $canResource);
@endphp

<x-ui.pager.size :model="$model" :livewire="$livewire" :options="$options" :selected="$selected"
    :storage-key="$storageKey" :disabled="$disabled" :attributes="$attributes" />
