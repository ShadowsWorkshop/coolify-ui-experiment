{{--
    Columns menu of the <x-ui.table> with persist="<table>" (docs/ui/data.md#column-visibility): a checkbox per
    column, labelled with the header text. The first column (the row's identity) and headers with
    :hideable="false" always show (checked, disabled); one other column at least stays. The choice is kept with
    the table's widths and sort (localStorage) and applies to every table with that key on the page.
    Put it in the page toolbar, e.g. only in the table view:
    <x-ui.table.columns table="servers-table" x-show="viewMode === 'table'" x-cloak />
    resources/js/ui/data.js uiTableColumns.
--}}
@props([
    // The `persist` key of the table(s).
    'table',
    'size' => 'md',
])

<div x-data="uiTableColumns(@js($table))" {{ $attributes->class(['ui-table-columns contents']) }}>
    <x-ui.menu label="Columns" panel-class="w-52">
        <x-slot:trigger>
            <x-ui.button :size="$size">
                <svg class="size-3.5 opacity-65" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <rect x="3.5" y="4.5" width="17" height="15" rx="2" stroke="currentColor" stroke-width="1.7" />
                    <path d="M9.5 4.5v15M14.5 4.5v15" stroke="currentColor" stroke-width="1.7" />
                </svg>
                <span>Columns</span>
                <span class="ui-table-columns-count normal-case" x-show="hidden.length > 0" x-cloak x-text="hidden.length + ' hidden'"></span>
            </x-ui.button>
        </x-slot:trigger>
        <x-ui.menu.heading>Show columns</x-ui.menu.heading>
        <template x-for="column in columns" :key="column.key">
            <x-ui.menu.item :checked="false" keep-open x-bind:aria-checked="columnShown(column.key) ? 'true' : 'false'"
                x-bind:disabled="!canToggleColumn(column.key)" x-bind:title="column.locked ? 'Always shown' : null"
                x-on:click="toggleColumn(column.key)">
                <span x-text="column.label"></span>
                <x-slot:check><x-ui.option-check /></x-slot:check>
            </x-ui.menu.item>
        </template>
        <x-ui.menu.separator />
        <x-ui.menu.item x-bind:disabled="hidden.length === 0" x-on:click="showAllColumns()">Show all columns</x-ui.menu.item>
    </x-ui.menu>
</div>
