{{-- Row actions at the far right: icon buttons or a <x-table.row-actions> menu. --}}
@aware(['as' => 'grid'])

@if ($as === 'table')
    <td {{ $attributes->class(['ui-table-cell ui-table-actions']) }}><div>{{ $slot }}</div></td>
@else
    <div role="cell" {{ $attributes->class(['ui-table-cell ui-table-actions']) }}><div>{{ $slot }}</div></div>
@endif
