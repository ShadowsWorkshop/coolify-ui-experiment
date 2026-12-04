{{-- `square`: an icon button with "Sort" as its tooltip and compact rows, for a section header (as x-table.filter square). --}}
@props(['square' => false])

<div class="table-sort" @if ($square) data-size="sm" @endif>
    <x-table.dropdown panel-class="w-44!">
        <x-slot:trigger>
            @if ($square)
                <x-ui.button square size="sm" tooltip="Sort" aria-label="Sort" aria-haspopup="listbox" x-bind:aria-expanded="open">
                    <x-reicon name="sort-direction" class="size-3.5" />
                </x-ui.button>
            @else
            <x-ui.button aria-haspopup="listbox" x-bind:aria-expanded="open">
                <x-reicon name="sort-direction" class="size-3.5" />
                Sort
            </x-ui.button>
            @endif
        </x-slot:trigger>
        {{ $slot }}
    </x-table.dropdown>
</div>
