<?php

use Illuminate\Support\Facades\Blade;

it('renders the standard table toolbar controls', function () {
    $html = Blade::render(<<<'BLADE'
        <x-table.toolbar>
            <x-slot:search>
                <x-table.search placeholder="Search deployments" wire:model.live="search" />
            </x-slot:search>
            <x-table.filter :active-count="2" reset-action="clearFilters">
                <button class="listbox-option">Success</button>
            </x-table.filter>
            <x-table.sort>
                <button class="listbox-option">Newest first</button>
            </x-table.sort>
        </x-table.toolbar>
    BLADE);

    expect($html)
        ->toContain('table-toolbar')
        ->toContain('table-search')
        ->toContain('wire:model.live="search"')
        ->not->toContain('x-teleport="body"')
        ->not->toContain('floatingDropdown(')
        ->toContain("panelStyle: 'position: fixed; min-width: 0; visibility: hidden;'")
        ->toContain("this.panelStyle = 'position: fixed; min-width: 0; visibility: hidden;'")
        ->toContain('position: fixed')
        ->toContain('min-width: 0')
        ->toContain('getBoundingClientRect()')
        ->toContain('x-show="open"')
        ->toContain('aria-multiselectable="true"')
        ->toContain('Reset filters')
        ->toContain('wire:click="clearFilters"')
        ->toContain('Sort');
});

it('renders the Columns menu and the column visibility hooks of x-ui.table', function () {
    $html = Blade::render(<<<'BLADE'
        <x-ui.table.columns table="demo-table" />
        <x-ui.table columns="minmax(10rem,1fr) 6rem 6rem 3rem" label="Demo" persist="demo-table">
            <x-slot:head>
                <x-ui.table.th column="name">Name</x-ui.table.th>
                <x-ui.table.th column="cpu" type="number">CPU</x-ui.table.th>
                <x-ui.table.th column="disk" type="number">Disk</x-ui.table.th>
                <x-ui.table.th align="right" :hideable="false">Actions</x-ui.table.th>
            </x-slot:head>
            <x-ui.table.row>
                <x-ui.table.cell>web-1</x-ui.table.cell>
                <x-ui.table.cell>3</x-ui.table.cell>
                <x-ui.table.cell>4</x-ui.table.cell>
                <x-ui.table.cell>…</x-ui.table.cell>
                <x-ui.table.cell span="cpu disk">No usage</x-ui.table.cell>
            </x-ui.table.row>
        </x-ui.table>
    BLADE);

    expect($html)
        ->toContain("x-data=\"uiTableColumns('demo-table')\"")
        ->toContain('role="menuitemcheckbox"')
        ->toContain('x-on:click="toggleColumn(column.key)"')
        ->toContain('Show all columns')
        ->toContain('data-ui-table="demo-table"')
        ->toContain('data-hideable="false"')
        ->toContain('data-span="cpu disk"')
        ->not->toContain('data-col-hidden');
});
