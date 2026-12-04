{{-- A text toggle that folds open a boxed block. Renders <x-ui.disclosure> (docs/ui/overlays.md). --}}
@props([
    'title' => 'Advanced settings',
    'contentClass' => '',
])

<x-ui.disclosure :title="$title" :content-class="$contentClass" :attributes="$attributes">
    {{ $slot }}
</x-ui.disclosure>
