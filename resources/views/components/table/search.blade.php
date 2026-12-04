{{--
    Search field of a list. `pill`: the web library's search pill for a section header (Input variant="pill"): an icon
    button that opens into a field on a click and stays open while it has text; Esc clears it, × clears it.
    <x-table.search pill placeholder="IP, path or hostname" loading-target="search" wire:model.live.debounce.300ms="search" />
    `duotone`: the pill's search icon in the duotone style, 16px with an outlined shape.
--}}
@props([
    'pill' => false,
    'duotone' => false,
    'placeholder' => 'Search',
    'loadingTarget' => null,
    'disabled' => false,
    'clearAction' => null,
    'clearWhen' => null,
])

@if ($pill)
    <label class="button ui-search-pill" title="{{ $placeholder }}" x-data @if ($duotone) data-duotone @endif>
        @if ($loadingTarget)
            <x-reicon name="search" :variant="$duotone ? 'duotone' : null" class="{{ $duotone ? 'size-4' : 'size-3.5' }}" wire:loading.remove wire:target="{{ $loadingTarget }}" />
            <x-ui.progress variant="spinner" size="sm" inline wire:loading wire:target="{{ $loadingTarget }}" />
        @else
            <x-reicon name="search" :variant="$duotone ? 'duotone' : null" class="{{ $duotone ? 'size-4' : 'size-3.5' }}" />
        @endif
        <span class="ui-search-pill-field">
            <input type="search" placeholder="{{ $placeholder }}" aria-label="{{ $placeholder }}" x-ref="input"
                x-on:keydown.escape.prevent="$el.value = ''; $el.dispatchEvent(new Event('input', { bubbles: true })); $el.blur()"
                {{ $attributes->except(['loading-target']) }} @disabled($disabled) />
            {{-- The pill is a <label>: the click must not reach the input as well. --}}
            <button type="button" class="ui-search-pill-clear" aria-label="Clear search" title="Clear search"
                x-on:click.prevent="$refs.input.value = ''; $refs.input.dispatchEvent(new Event('input', { bubbles: true })); $refs.input.focus()">
                <x-reicon name="x" class="size-3" />
            </button>
        </span>
    </label>
@else
<div class="table-search relative min-w-0 w-full">
    <input type="search" placeholder="{{ $placeholder }}" aria-label="{{ $placeholder }}"
        {{ $attributes->class(['input w-full pl-8!'])->except(['loading-target']) }} @disabled($disabled) />
    <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-2.5">
        @if ($loadingTarget)
            <x-reicon name="search" class="size-3.5 text-neutral-400 dark:text-fg-faint"
                wire:loading.remove wire:target="{{ $loadingTarget }}" />
            <x-ui.progress variant="spinner" size="sm" inline wire:loading wire:target="{{ $loadingTarget }}"
                class="text-neutral-400 dark:text-fg-dim" />
        @else
            <x-reicon name="search" class="size-3.5 text-neutral-400 dark:text-fg-faint" />
        @endif
    </div>
    @if ($clearAction && $clearWhen)
        <x-ui.button variant="ghost" square size="sm" label="Clear search" x-cloak x-show="{{ $clearWhen }}"
            x-on:click="{{ $clearAction }}" class="absolute top-1/2 right-0.5 -translate-y-1/2">
            <x-reicon name="x" class="size-3" />
        </x-ui.button>
    @endif
</div>
@endif
