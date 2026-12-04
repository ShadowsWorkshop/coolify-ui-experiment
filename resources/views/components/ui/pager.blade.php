{{--
    Pager bar under a list or table: a summary ("1–10 of 42"), a page size select and
    previous / next buttons. Client side (Alpine) by default: the expressions run in the scope
    around (e.g. x-data with page, totalPages). Livewire: pass wire:click actions in
    `previous-action` / `next-action` as `$wire.previousPage()`.
    Hidden while `total` (an expression) is at most the smallest page size.
    <x-ui.pager summary="`${from}–${to} of ${total}`" total="total" page-size-model="perPage" storage-key="servers-per-page" />
--}}
@props([
    // Alpine expression for the summary text.
    'summary',
    // Alpine expression: the number of rows.
    'total',
    // Alpine property of the page size (see x-ui.pager.size). Null: no size select.
    'pageSizeModel' => null,
    'storageKey' => null,
    'options' => [10, 25, 50, 100],
    'previousAction' => 'page = Math.max(1, page - 1)',
    'nextAction' => 'page = Math.min(totalPages, page + 1)',
    'previousDisabled' => 'page === 1',
    'nextDisabled' => 'page >= totalPages',
    'label' => 'Pagination',
])

<footer x-bind:hidden="Number({{ $total }}) <= {{ (int) min($options) }}" aria-label="{{ $label }}"
    {{ $attributes->class('pager ui-pager') }}>
    <div class="flex items-center gap-3">
        <span class="ui-pager-summary" x-text="{{ $summary }}"></span>
        @if ($pageSizeModel)
            <x-ui.pager.size :model="$pageSizeModel" :storage-key="$storageKey" :options="$options" />
        @endif
    </div>
    <div class="flex items-center gap-1">
        <button type="button" class="ui-pager-button" x-on:click="{{ $previousAction }}" x-bind:disabled="{{ $previousDisabled }}"
            aria-label="Previous page">
            <x-reicon name="arrow-right" class="size-3.5 rotate-180" />
        </button>
        <button type="button" class="ui-pager-button" x-on:click="{{ $nextAction }}" x-bind:disabled="{{ $nextDisabled }}"
            aria-label="Next page">
            <x-reicon name="arrow-right" class="size-3.5" />
        </button>
    </div>
</footer>
