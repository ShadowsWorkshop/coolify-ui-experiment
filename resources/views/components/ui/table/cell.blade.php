{{--
    Cell of <x-ui.table.row>. `label`: shown before the value when the rows stack (small screens).
    `sort`: the value a sortable column sorts by (default: the cell text), e.g. a count or a timestamp.
    `span`: the column keys a cell covers (a note over several columns, after the column cells; the page places
    it). When some of them are hidden (x-ui.table.columns) it covers the visible ones, with none it hides.
--}}
@aware(['as' => 'grid'])
@props([
    'label' => null,
    'align' => 'left',
    'sort' => null,
    'span' => null,
])

@if ($as === 'table')
    <td data-align="{{ $align }}" @if ($label) data-label="{{ $label }}" @endif @if (! is_null($sort)) data-sort="{{ $sort }}" @endif @if (filled($span)) data-span="{{ $span }}" @endif
        {{ $attributes->class(['ui-table-cell']) }}>{{ $slot }}</td>
@else
    <div role="cell" data-align="{{ $align }}" @if ($label) data-label="{{ $label }}" @endif @if (! is_null($sort)) data-sort="{{ $sort }}" @endif @if (filled($span)) data-span="{{ $span }}" @endif
        {{ $attributes->class(['ui-table-cell']) }}>{{ $slot }}</div>
@endif
