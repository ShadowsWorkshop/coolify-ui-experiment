{{--
    Sortable, paginated "top hosts" list — request volume grouped by served hostname
    (an app's primary domain), with a proportional bar and right-aligned compact
    metrics. Select a column header to sort by it. Links each host to its live
    origin. Expects `$hosts` in scope.

    @param iterable $hosts      host rows: ['host', 'requests', 'bandwidth']
    @param ?string  $keyPrefix  wire:key prefix (default "analytics-host")
--}}
@php
    $hosts = $hosts ?? [];
    $keyPrefix = $keyPrefix ?? 'analytics-host';
    $maxRequests = max(1, (int) collect($hosts)->max('requests'));
@endphp
@if (empty($hosts))
    <x-empty size="sm" title="No host data" description="No hostnames were recorded for the selected range."
        icon-name="unordered-list" />
@else
    {{-- Keyed so the lazy-load morph does not reuse the placeholder skeleton nodes. --}}
    <x-ui.table label="Top hosts" columns="minmax(9rem,1fr) 8rem 5.5rem" wire:key="{{ $keyPrefix }}-table" x-data="trafficTable()">
<x-slot:head>
<x-ui.table.th>@include('livewire.traffic._sort-header', ['column' => 'name', 'label' => 'Host', 'text' => true])</x-ui.table.th>
<x-ui.table.th align="right">@include('livewire.traffic._sort-header', ['column' => 'requests', 'label' => 'Requests'])</x-ui.table.th>
<x-ui.table.th align="right">@include('livewire.traffic._sort-header', ['column' => 'bytesOut', 'label' => 'Bandwidth', 'title' => 'Total response data sent'])</x-ui.table.th>
</x-slot:head>
@foreach ($hosts as $row)
                @php
                    $host = (string) ($row['host'] ?? '');
                    $known = $host !== '';
                    $requests = (int) ($row['requests'] ?? 0);
                    $bandwidth = (int) ($row['bandwidth'] ?? 0);
                    $width = min(100, round(($requests / $maxRequests) * 100, 1));
                @endphp
                <x-ui.table.row wire:key="{{ $keyPrefix }}-{{ md5($host) }}"
                    data-row="{{ json_encode(['name' => $host, 'requests' => $requests, 'bytesOut' => $bandwidth]) }}" :data-pinned="! $known ? '' : null"
                    x-show="shown($el)">
<x-ui.table.cell label="Name" class="flex min-w-0 items-center gap-2">@if ($known)
                        <a href="https://{{ $host }}" target="_blank" rel="noopener noreferrer nofollow"
                            class="min-w-0 flex-1 truncate text-[12px] text-black hover:underline dark:text-fg">{{ $host }}</a>
                    @else
                        <span class="min-w-0 flex-1 truncate text-[12px] text-neutral-500 dark:text-fg-dim">Unknown host</span>
                    @endif</x-ui.table.cell>
<x-ui.table.cell align="right" label="Requests" class="flex items-center justify-end gap-3"><div class="h-1 w-[4.5rem] shrink-0 overflow-hidden rounded-full bg-neutral-100 dark:bg-white/[0.03]" title="Request volume relative to the busiest row in this list"><div class="h-full rounded-full bg-[var(--chart-status-3xx)]" style="width: {{ $width }}%;"></div></div><span class="min-w-[2.75rem] text-right text-[12px] font-medium tabular-nums text-black dark:text-fg" title="{{ number_format($requests) }} requests">{{ compactNumber($requests) }}</span></x-ui.table.cell>
<x-ui.table.cell align="right" label="Bandwidth" class="text-[11px] tabular-nums text-neutral-400 dark:text-fg-faint">{{ formatBytes($bandwidth) }}</x-ui.table.cell>
</x-ui.table.row>
            @endforeach
<x-slot:footer>
@include('livewire.traffic._pager')
</x-slot:footer>
</x-ui.table>
@endif
