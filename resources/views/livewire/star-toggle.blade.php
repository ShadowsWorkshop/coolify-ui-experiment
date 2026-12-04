<x-ui.button variant="ghost" size="sm" square wire:click="toggle" wire:loading.attr="disabled"
    :tooltip="$starred ? 'Remove from the dashboard' : 'Add to the dashboard'"
    :label="$starred ? 'Unstar' : 'Star'" :pressed="$starred">
    <x-reicon :name="$starred ? 'star-filled' : 'star'" class="size-4" />
</x-ui.button>
