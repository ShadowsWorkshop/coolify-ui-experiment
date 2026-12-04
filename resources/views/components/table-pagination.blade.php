@props([
    'from' => 0,
    'to' => 0,
    'total' => 0,
    'currentPage' => 1,
    'lastPage' => 1,
    /** Smallest page size the page-size slot offers */
    'minPageSize' => 10,
    /** Comma-separated Livewire actions that should show the loading state */
    'wireTarget' => null,
    'firstAction' => null,
    'previousAction' => null,
    'nextAction' => null,
    'lastAction' => null,
])

@php
    $onFirstPage = (int) $currentPage <= 1;
    $onLastPage = (int) $currentPage >= (int) $lastPage;
    $hasLoading = filled($wireTarget);
    // Keep the footer while a larger page size hides the pages, so the user can change it back.
    $hidden = isset($pageSize) ? (int) $total <= (int) $minPageSize : (int) $lastPage <= 1;
@endphp

<footer @if ($hidden) hidden @endif {{ $attributes->class('pager flex min-h-11 items-center justify-between border-t border-neutral-200 px-4 text-[11px] text-neutral-500 dark:border-white/[0.08] dark:text-fg-faint') }}>
    <div class="flex items-center gap-3">
        <span class="inline-flex h-7 items-center whitespace-nowrap tabular-nums">{{ $from }}–{{ $to }} of {{ $total }}</span>
        @isset($pageSize)
            {{ $pageSize }}
        @endisset
        @if ($hasLoading)
            <span wire:loading.inline-flex wire:target="{{ $wireTarget }}" class="inline-flex items-center"
                aria-live="polite">
                <x-ui.progress variant="spinner" size="sm" inline />
                <span class="sr-only">Loading page…</span>
            </span>
        @endif
    </div>
    <div class="flex items-center gap-1">
        <x-ui.button square size="sm" label="Previous page" :disabled="$onFirstPage"
            :wire:click="filled($previousAction) ? $previousAction : null"
            :wire:loading.attr="$hasLoading ? 'disabled' : null" :wire:target="$hasLoading ? $wireTarget : null">
            <x-reicon name="arrow-right" class="size-3.5 rotate-180" />
        </x-ui.button>
        <x-ui.button square size="sm" label="Next page" :disabled="$onLastPage"
            :wire:click="filled($nextAction) ? $nextAction : null"
            :wire:loading.attr="$hasLoading ? 'disabled' : null" :wire:target="$hasLoading ? $wireTarget : null">
            <x-reicon name="arrow-right" class="size-3.5" />
        </x-ui.button>
    </div>
</footer>
