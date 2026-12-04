{{-- One item of <x-table.row-actions>. Renders a link (with wire:navigate when enabled) when href is set. Renders <x-ui.menu.item>. --}}
@props([
    'href' => null,
])

<x-ui.menu.item :href="$href" :attributes="$attributes">{{ $slot }}</x-ui.menu.item>
