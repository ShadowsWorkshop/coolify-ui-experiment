{{-- The servers of one island (Favorites or the others) as a grid or a table. $items is the Alpine list. --}}
<div x-cloak x-show="viewMode === 'grid'" class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
    <template x-for="server in {{ $items }}" :key="server.uuid">
        <x-server-card />
    </template>
</div>

{{-- Table: components/server-table (usage and network load per visible row). --}}
<x-ui.table x-show="viewMode === 'table'" label="Servers" persist="servers-table" model="sortBy" lines
    x-on:ui-table-sort="page = 1" columns="var(--server-table-cols)" class="server-table">
    <x-slot:head>
        <x-server-table.head />
    </x-slot:head>
    <template x-for="server in {{ $items }}" :key="server.uuid">
        <x-ui.table.row x-bind:link="server.href" x-bind:link-label="`Open ${server.name}`" x-bind:link-title="server.name" class="text-[13px]"
            x-data="serverTableRow(server.uuid, { facts: server, target: server })">
            <x-server-table.cells href-bind="server.href">
                <x-star-button item="server" class="is-row" />
            </x-server-table.cells>
        </x-ui.table.row>
    </template>
</x-ui.table>
