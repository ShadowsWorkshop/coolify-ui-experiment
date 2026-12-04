{{-- Body of a table without rows: a short grey line (`text`), or the slot (e.g. a <x-empty size="sm">). --}}
@aware(['as' => 'grid'])
@props(['text' => 'Nothing here yet.'])

@if ($as === 'table')
    <tr {{ $attributes->class(['ui-table-empty']) }}>
        <td colspan="100">{{ $slot->isEmpty() ? $text : $slot }}</td>
    </tr>
@else
    <div role="row" {{ $attributes->class(['ui-table-empty']) }}>
        <div role="cell">{{ $slot->isEmpty() ? $text : $slot }}</div>
    </div>
@endif
