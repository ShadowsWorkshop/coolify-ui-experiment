{{--
    Header of the server tables (/servers list, dashboard Servers, /ui demo); the rows use
    <x-server-table.cells>. Put it in the head slot of <x-ui.table lines columns="var(--server-table-cols)"
    class="server-table">. Numeric columns sort as numbers, high to low first; empty values are last.
    The Columns menu (<x-ui.table.columns>) can hide every column except Server and Actions.
--}}
<x-ui.table.th column="name">Server</x-ui.table.th>
<x-ui.table.th column="cpu" type="number">CPU</x-ui.table.th>
<x-ui.table.th column="memory" type="number">Memory</x-ui.table.th>
<x-ui.table.th column="disk" type="number">Disk</x-ui.table.th>
<x-ui.table.th column="inbound" type="number" align="right" title="Receive rate">Inbound</x-ui.table.th>
<x-ui.table.th column="outbound" type="number" align="right" title="Transmit rate">Outbound</x-ui.table.th>
<x-ui.table.th column="updates" type="number" align="right" title="Package updates of the last patch check">Updates</x-ui.table.th>
<x-ui.table.th align="right" :resize="false" :hideable="false">Actions</x-ui.table.th>
