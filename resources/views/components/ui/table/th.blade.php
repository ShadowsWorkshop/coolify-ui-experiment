{{--
    Header cell of <x-ui.table>. `column` (a key) makes it a sort button and names its width and sort in
    the browser (docs/ui/data.md#table); `type` (text, number, date) sorts the cells right (numbers and
    dates start high to low). The edge of a header drags to resize the column (← → when focused,
    double-click resets). A Livewire table that sorts on the server puts a <x-ui.table.sort> inside.
    `hideable` false: the Columns menu (x-ui.table.columns) cannot hide it (the first column never hides).
--}}
@aware(['as' => 'grid', 'resizable' => true, 'columns' => null])
@props([
    'align' => 'left',
    // Current sort of this column: 'asc', 'desc' or null (aria-sort). For server-side sorting.
    'sort' => null,
    // Key of the column: sort button and kept width.
    'column' => null,
    'type' => 'text',
    'sortable' => true,
    // false: this column has no resize edge.
    'resize' => true,
    // false: always shown (x-ui.table.columns lists it checked and disabled).
    'hideable' => true,
])

@php
    $ariaSort = match ($sort) {
        'asc' => 'ascending',
        'desc' => 'descending',
        default => null,
    };
    $sortButton = filled($column) && $sortable;
    // A resize edge only where the controller runs: keyed columns, a grid template, or a real <table>.
    $handle = $resize && $resizable && (filled($column) || filled($columns) || $as === 'table');
    $name = trim(preg_replace('/\s+/', ' ', strip_tags((string) $slot))) ?: (string) $column;
    $tag = $as === 'table' ? 'th' : 'div';
@endphp

<{{ $tag }} @if ($as === 'table') scope="col" @else role="columnheader" @endif data-align="{{ $align }}"
    @if (filled($column)) data-column="{{ $column }}" data-type="{{ $type }}" @endif
    @if ($ariaSort) aria-sort="{{ $ariaSort }}" @endif @if (! $hideable) data-hideable="false" @endif
    {{ $attributes->class(['ui-table-th']) }}>@if ($sortButton)<button type="button" data-sort-key="{{ $column }}" class="table-sort-header ui-table-sort"><span class="truncate">{{ $slot }}</span><svg class="table-sort-header-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 15l6-6 6 6" /></svg></button>@else{{ $slot }}@endif
    @if ($handle)<button type="button" data-resize class="ui-table-resize" aria-label="Resize {{ $name }} column" title="Drag to resize, double-click to reset"></button>@endif
</{{ $tag }}>
