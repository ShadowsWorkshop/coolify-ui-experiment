{{-- `square`: an icon button with the title, or the chosen filters, as its tooltip (the library's FilterMenu in a section header). `duotone`: its icon in the duotone style, 16px with an outlined shape. --}}
@props(['activeCount' => 0, 'activeText' => null, 'resetAction', 'resetLabel' => 'Reset filters', 'icon' => 'filter', 'title' => 'Filter', 'width' => 'w-44!', 'square' => false, 'duotone' => false])

<div class="table-filter" @if ($square) data-size="sm" @endif>
    <x-table.dropdown :panel-class="$width.' overflow-hidden! p-0!'" :multiselectable="true">
        <x-slot:trigger>
            @if ($square)
                <x-ui.button square size="sm" :variant="$activeCount > 0 ? 'primary' : 'default'" :tooltip="$activeText ?: $title"
                    aria-label="{{ $activeText ?: $title }}" aria-haspopup="listbox" x-bind:aria-expanded="open">
                    <x-reicon :name="$icon" :variant="$duotone ? 'duotone' : null" class="{{ $duotone ? 'size-4' : 'size-3.5' }}" />
                </x-ui.button>
            @else
            <x-ui.button :variant="$activeCount > 0 ? 'primary' : 'default'" class="max-w-80 min-w-0"
                aria-haspopup="listbox" x-bind:aria-expanded="open" :title="$activeText ?: null">
                <x-reicon :name="$icon" :variant="$duotone ? 'duotone' : null" class="{{ $duotone ? 'size-4' : 'size-3.5' }} shrink-0" />
                <span class="truncate">{{ $activeText ?: $title }}</span>
                @if ($activeCount > 0)
                    <span class="shrink-0 rounded-full bg-neutral-100 px-1.5 py-0.5 text-[10px] font-medium text-neutral-500 dark:bg-white/[0.035] dark:text-fg-dim">{{ $activeCount }}</span>
                @endif
            </x-ui.button>
            @endif
        </x-slot:trigger>
        <div class="ui-scroll-hint max-h-80 overflow-y-auto p-1">{{ $slot }}</div>
        <div class="border-t border-neutral-200 bg-white p-1 dark:border-white/10 dark:bg-raised">
            <button type="button" class="listbox-option text-neutral-500 dark:text-fg-dim"
                wire:click="{{ $resetAction }}" @click="close()" @disabled($activeCount === 0)>
                <span>{{ $resetLabel }}</span>
                <x-reicon name="x" class="size-3.5" />
            </button>
        </div>
    </x-table.dropdown>
</div>
