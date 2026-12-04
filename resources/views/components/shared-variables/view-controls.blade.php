@props(['label', 'storageKey'])

<div class="mb-4 flex items-center justify-end gap-2">
    <x-table.search pill :placeholder="'Search '.strtolower($label)" x-model.debounce.150ms="search" />

    {{-- Only the view that is not current shows, as an icon: the button switches to that view. --}}
    <div class="view-toggle w-fit">
        @foreach (['list' => ['List view', 'unordered-list'], 'grid' => ['Grid view', 'grid']] as $mode => [$viewLabel, $icon])
            <x-ui.button variant="ghost" square size="sm" :label="$viewLabel"
                x-on:click="viewMode = '{{ $mode }}'; localStorage.setItem('{{ $storageKey }}', '{{ $mode }}')"
                x-show="viewMode !== '{{ $mode }}'" x-cloak>
                <x-reicon :name="$icon" class="size-3.5" />
            </x-ui.button>
        @endforeach
    </div>
</div>
