{{-- Skeleton rows while a table loads. <x-ui.table loading> renders them; use this one for a custom count. --}}
@aware(['as' => 'grid'])
@props(['rows' => 5, 'cols' => 3])

@php $widths = ['75%', '50%', '66%']; @endphp
@for ($r = 0; $r < $rows; $r++)
    @if ($as === 'table')
        <tr class="ui-table-row ui-table-loading" aria-hidden="true">
            @for ($c = 0; $c < $cols; $c++)
                <td class="ui-table-cell"><span class="ui-table-skeleton" style="width: {{ $widths[($r + $c) % 3] }}"></span></td>
            @endfor
        </tr>
    @else
        <div class="data-table-row ui-table-row ui-table-loading" aria-hidden="true"
            style="--ui-table-loading-cols: {{ $cols }}">
            @for ($c = 0; $c < $cols; $c++)
                <div class="ui-table-cell"><span class="ui-table-skeleton" style="width: {{ $widths[($r + $c) % 3] }}"></span></div>
            @endfor
        </div>
    @endif
@endfor
@if ($as !== 'table')
    <span class="sr-only" role="status">Loading</span>
@endif
