{{-- Row action menu for tables: a "..." icon button at the far right of the row.
     Put <x-table.row-action> items in the default slot. Put destructive items in
     the danger slot: they show in red, below a divider. A click on any item
     closes the menu, also when the item opens a modal. Renders <x-ui.menu> (docs/ui/overlays.md). --}}
@props([
    'label' => 'Actions',
])

<x-ui.menu :label="$label" panel-class="w-44! min-w-0!">
    <x-slot:trigger>
        <x-ui.button variant="ghost" square size="sm" :label="$label">
            <x-reicon name="dots-horizontal" class="size-4" />
        </x-ui.button>
    </x-slot:trigger>
    {{ $slot }}
    @if (isset($danger) && $danger->isNotEmpty())
        <x-slot:danger>{{ $danger }}</x-slot:danger>
    @endif
</x-ui.menu>
