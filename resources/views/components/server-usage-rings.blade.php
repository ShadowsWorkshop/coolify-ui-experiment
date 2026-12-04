@props([
    // Alpine expression of the server UUID.
    'uuid',
    // Alpine expression of the page's server item: it gets the loaded values as `stats` (the page sorts by
    // them) and shares them with the table row of the same server (serverUsageRings in
    // resources/js/server-usage.js); 'null' for none.
    'target' => 'null',
])

{{-- One row on a server card: a tiny ring per value ("◔ 3% CPU"), then the network as a tiny two-bar meter
     with the total as a short rate ("▮▮ 6.3K/s Net"; the title has the full in and out rates). The labels
     always show; a narrow card wraps the row. While it loads, the values are faint bars (data-usage), not
     "—". When no value can come (metrics off, no data yet, unreachable, not validated, disabled), one note
     says why instead of the rings. Loads lazily, see resources/js/server-usage.js. --}}
<x-ui.ring.group x-data="serverUsageRings({{ $uuid }}, 'serverUsage', { target: {{ $target }} })" x-bind:data-usage="state"
    {{ $attributes->class(['ui-rings-inline']) }}>
    @foreach (['cpu' => 'CPU', 'memory' => 'Mem', 'disk' => 'Disk'] as $key => $ringLabel)
        <x-ui.ring :label="$ringLabel" bind="usage.{{ $key }}" x-show="!message"
            ::title="`{{ $ringLabel }}: ${r.known ? Number(usage.{{ $key }}).toFixed(1) + ' %' : (state === 'loading' ? 'loading' : 'no value')}`" />
    @endforeach
    {{-- Network: a tiny two-bar meter (left inbound, right outbound; log scale), the total, "Net". --}}
    <span class="ui-ring ui-net" role="img" x-show="!message" x-bind:aria-label="netTitle" x-bind:title="netTitle"
        x-bind:data-tone="netTotal === '—' ? 'none' : ''">
        <svg viewBox="0 0 14 14" aria-hidden="true">
            <rect class="ui-net-track" x="2" y="1" width="4" height="12" rx="1.25" />
            <rect class="ui-net-track" x="8" y="1" width="4" height="12" rx="1.25" />
            <rect class="ui-net-in" x="2" width="4" rx="1.25" x-bind:y="13 - netBar(usage.rx)" x-bind:height="netBar(usage.rx)" y="13" height="0" />
            <rect class="ui-net-out" x="8" width="4" rx="1.25" x-bind:y="13 - netBar(usage.tx)" x-bind:height="netBar(usage.tx)" y="13" height="0" />
        </svg>
        <span><b x-text="netTotal">—</b><small>Net</small></span>
    </span>
    <x-ui.ring.note x-show="message" x-text="message" x-cloak />
    <span class="sr-only" x-show="state === 'loading'">Loading usage</span>
</x-ui.ring.group>
