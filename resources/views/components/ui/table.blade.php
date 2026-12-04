{{--
    Table (docs/ui/data.md#table): one rounded frame, a header band, rows with faint lines and the
    band as hover. One API for the CSS-grid tables Coolify uses (as="grid", the default) and a real
    <table> (as="table"). Below 640px the rows stack, each cell with its label (collapse).
    Columns resize (drag a header edge) and headers with a `column` sort instantly in the browser;
    widths and sort are kept per table (`persist`). `lines`: column lines. resources/js/ui/data.js uiTable.
    A table with `persist` can hide columns: put <x-ui.table.columns table="<persist>" /> in the page toolbar.
    <x-ui.table columns="minmax(12rem,1fr) 8rem 4rem" label="Servers" persist="servers" sort="name-asc">
        <x-slot:head>
            <x-ui.table.th column="name">Name</x-ui.table.th>
            <x-ui.table.th column="resources" type="number">Resources</x-ui.table.th>
            <x-ui.table.th align="right"><span class="sr-only">Actions</span></x-ui.table.th>
        </x-slot:head>
        <x-ui.table.row link="/servers/1" link-label="Open web-1">
            <x-ui.table.cell label="Name">web-1</x-ui.table.cell> …
        </x-ui.table.row>
    </x-ui.table>
--}}
@props([
    // grid: div rows on a CSS grid (Coolify's .data-table). table: a real <table>.
    'as' => 'grid',
    // grid: the grid-template-columns of the header and every row.
    'columns' => null,
    // Accessible name of the table.
    'label' => null,
    // Below 640px the rows stack and the header hides; cells show their `label`.
    'collapse' => true,
    // The rounded frame (.table-shell). Off inside a flush card that has its own edge.
    'framed' => true,
    // Narrower than this, the table scrolls sideways, e.g. '600px'.
    'minWidth' => null,
    // Shows skeleton rows instead of the rows (first load).
    'loading' => false,
    'loadingRows' => 5,
    // Number of columns of the skeleton rows. Default: counted from `columns`, else 3.
    'cols' => null,
    // grid: extra classes on the inner .data-table (page scroll rules). Head classes: <x-slot:head class="…">.
    'tableClass' => null,
    // Drag a header edge to resize a column. false: fixed columns.
    'resizable' => true,
    // Key of the kept widths, sort and hidden columns in this browser (localStorage). Default: the column keys.
    // x-ui.table.columns finds the table by this key.
    'persist' => null,
    // First sort of a table sorted in the browser, e.g. 'name-asc' or 'resources-desc'.
    'sort' => null,
    // Alpine variable that holds the sort ("key-dir") when the page sorts its own data (client pages).
    // The table sets it and dispatches `ui-table-sort` (e.g. x-on:ui-table-sort="page = 1").
    'model' => null,
    // Column lines: a hairline between the columns, full row height (Gitbay's tables). The cells get the padding.
    'lines' => false,
])

@php
    if ($cols === null && filled($columns)) {
        // Count the top-level tokens of the template: "minmax(1rem, 1fr) 8rem" is 2.
        $depth = 0;
        $cols = 0;
        $inToken = false;
        foreach (str_split($columns) as $char) {
            $depth += $char === '(' ? 1 : ($char === ')' ? -1 : 0);
            if ($char === ' ' && $depth === 0) {
                $inToken = false;
            } elseif (! $inToken) {
                $inToken = true;
                $cols++;
            }
        }
    }
    $cols = $cols ?: 3;
    // The controller (uiTable) runs where it can do something: keyed columns, or resizable columns.
    $head = $head ?? null;
    $keyed = $head && str_contains((string) $head, 'data-column=');
    $controlled = $head && ($keyed || ($resizable && (filled($columns) || $as === 'table')));
    $controller = $controlled
        ? 'x-data="uiTable('.e(json_encode(['persist' => $persist, 'sort' => $sort, 'model' => $model, 'collapse' => (bool) $collapse], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP)).')"'
            .' x-on:click="tableClick($event)" x-on:dblclick="tableDblclick($event)"'
            .' x-on:pointerdown="tablePointerdown($event)" x-on:keydown="tableKeydown($event)"'
            .(filled($persist) ? ' data-ui-table="'.e($persist).'"' : '')
        : '';
    $style = collect([
        filled($columns) ? '--ui-table-cols: '.$columns : null,
        filled($minWidth) ? '--ui-table-min: '.$minWidth : null,
    ])->filter()->implode('; ');
@endphp

<div {{ $attributes->class(['ui-table', 'table-shell' => $framed])->merge(filled($style) ? ['style' => $style] : []) }} data-as="{{ $as }}"
    @if ($collapse) data-collapse @endif @if (filled($columns)) data-cols @endif @if ($lines) data-lines @endif
    @if ($loading) aria-busy="true" @endif>
    @if ($as === 'table')
        <div class="ui-table-scroll" {!! $controller !!}>
            <table class="ui-table-el" @if ($label) aria-label="{{ $label }}" @endif>
                @if ($head)
                    <thead>
                        <tr {{ $head->attributes->class(['ui-table-head']) }}>{{ $head }}</tr>
                    </thead>
                @endif
                <tbody>
                    @if ($loading)
                        <x-ui.table.loading :rows="$loadingRows" :cols="$cols" />
                    @else
                        {{ $slot }}
                    @endif
                </tbody>
            </table>
        </div>
    @else
        <div role="table" @class(['data-table ui-table-scroll', $tableClass]) @if ($label) aria-label="{{ $label }}" @endif {!! $controller !!}>
            @if ($head)
                <div role="row" {{ $head->attributes->class(['data-table-header ui-table-head']) }}>{{ $head }}</div>
            @endif
            <div class="ui-table-body" role="rowgroup">
                @if ($loading)
                    <x-ui.table.loading :rows="$loadingRows" :cols="$cols" />
                @else
                    {{ $slot }}
                @endif
            </div>
        </div>
    @endif
    @isset($footer)
        <div class="ui-table-footer">{{ $footer }}</div>
    @endisset
</div>
