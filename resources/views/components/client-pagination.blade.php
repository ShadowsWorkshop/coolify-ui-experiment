{{-- Client-side pager bar. Renders <x-ui.pager> (docs/ui/overlays.md); props are the same. --}}
@props([
    'summary',
    'total',
    'pageSizeModel',
    'storageKey',
    'options' => [10, 25, 50, 100],
    'previousAction' => 'page = Math.max(1, page - 1)',
    'nextAction' => 'page = Math.min(totalPages, page + 1)',
    'previousDisabled' => 'page === 1',
    'nextDisabled' => 'page >= totalPages',
])

<x-ui.pager :summary="$summary" :total="$total" :page-size-model="$pageSizeModel" :storage-key="$storageKey"
    :options="$options" :previous-action="$previousAction" :next-action="$nextAction"
    :previous-disabled="$previousDisabled" :next-disabled="$nextDisabled" :attributes="$attributes" />
