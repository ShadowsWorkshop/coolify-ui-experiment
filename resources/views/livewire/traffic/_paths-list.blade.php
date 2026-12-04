{{--
    Sortable, paginated "top paths" list. Each row shows the request path, a
    proportional request-volume bar, and right-aligned compact metrics. Select a
    column header to sort by it. The path links to its live URL when the owning
    domain is known (new tab, rel="noopener noreferrer nofollow"); the domain shows
    next to the path so the same path of two apps stays apart. Sentinel's
    `__other__` overflow row reads as "Other paths" and stays last. Expects
    `$paths` in scope; optional `$keyPrefix` to namespace wire:keys.

    @param iterable $paths      path rows: ['path', 'domain'?, 'requests', 'bytesOut', 's4xx', 's5xx', 'p95']
    @param ?string  $keyPrefix  wire:key prefix (default "analytics-path")
--}}
@php
    $paths = $paths ?? [];
    $keyPrefix = $keyPrefix ?? 'analytics-path';
    $maxRequests = max(1, (int) collect($paths)->max('requests'));
    $muted = 'text-neutral-300 dark:text-fg-faint';
@endphp
@if (collect($paths)->isEmpty())
    <x-empty size="sm" title="No path data" description="No requests were recorded for the selected range."
        icon-name="unordered-list" />
@else
    {{-- Keyed so the lazy-load morph inserts fresh nodes instead of reusing the
         placeholder skeleton; reused nodes keep their old Alpine scope and the
         pager and sort buttons stop working. --}}
    <x-ui.table label="Top paths" columns="minmax(14rem,1fr) 8rem 4rem 4rem 4.5rem 5.5rem 5rem" min-width="760px" wire:key="{{ $keyPrefix }}-table" x-data="trafficTable()">
<x-slot:head>
<x-ui.table.th>@include('livewire.traffic._sort-header', ['column' => 'name', 'label' => 'Path', 'text' => true])</x-ui.table.th>
<x-ui.table.th align="right">@include('livewire.traffic._sort-header', ['column' => 'requests', 'label' => 'Requests'])</x-ui.table.th>
<x-ui.table.th align="right">@include('livewire.traffic._sort-header', ['column' => 's4xx', 'label' => '4xx', 'title' => 'HTTP 4xx client-error responses'])</x-ui.table.th>
<x-ui.table.th align="right">@include('livewire.traffic._sort-header', ['column' => 's5xx', 'label' => '5xx', 'title' => 'HTTP 5xx server-error responses'])</x-ui.table.th>
<x-ui.table.th align="right">@include('livewire.traffic._sort-header', ['column' => 'errorRate', 'label' => 'Error %', 'title' => 'Percentage of requests with a 4xx or 5xx response'])</x-ui.table.th>
<x-ui.table.th align="right">@include('livewire.traffic._sort-header', ['column' => 'bytesOut', 'label' => 'Bandwidth', 'title' => 'Total response data sent'])</x-ui.table.th>
<x-ui.table.th align="right">@include('livewire.traffic._sort-header', ['column' => 'p95', 'label' => 'p95', 'title' => '95% of requests completed within this response time'])</x-ui.table.th>
</x-slot:head>
@foreach ($paths as $path)
                @php
                    $domain = $path['domain'] ?? null;
                    $pathStr = (string) ($path['path'] ?? '');
                    $isOther = $pathStr === '__other__';
                    $href = $domain && ! $isOther ? 'https://'.$domain.$pathStr : null;
                    $requests = (int) ($path['requests'] ?? 0);
                    $s4xx = (int) ($path['s4xx'] ?? 0);
                    $s5xx = (int) ($path['s5xx'] ?? 0);
                    $bytesOut = (int) ($path['bytesOut'] ?? 0);
                    $p95 = (float) ($path['p95'] ?? 0);
                    $errorRate = $requests > 0 ? round((($s4xx + $s5xx) / $requests) * 100, 1) : 0;
                    $width = min(100, round(($requests / $maxRequests) * 100, 1));
                    $rowHash = md5($domain."\n".$pathStr);
                    $sort = ['name' => $pathStr.' '.$domain, 'requests' => $requests, 's4xx' => $s4xx, 's5xx' => $s5xx, 'errorRate' => $errorRate, 'bytesOut' => $bytesOut, 'p95' => $p95];
                @endphp
                <x-ui.table.row wire:key="{{ $keyPrefix }}-{{ $rowHash }}"
                    data-row="{{ json_encode($sort) }}" :data-pinned="$isOther ? '' : null"
                    x-show="shown($el)">
<x-ui.table.cell label="Name" class="flex min-w-0 items-center gap-2">@if ($isOther)
                        <span class="min-w-0 flex-1 truncate text-[12px] text-neutral-500 dark:text-fg-dim"
                            title="All paths outside the top paths that Sentinel tracks">Other paths</span>
                    @else
                        <span class="flex min-w-0 flex-1 items-baseline gap-1.5">
                            @if ($href)
                                <a href="{{ $href }}" target="_blank" rel="noopener noreferrer nofollow"
                                    class="truncate text-[12px] text-black hover:underline dark:text-fg">{{ $pathStr }}</a>
                            @else
                                <span class="truncate text-[12px] text-black dark:text-fg">{{ $pathStr }}</span>
                            @endif
                            @if ($domain)
                                <span class="max-w-48 shrink-0 truncate text-[11px] text-neutral-400 dark:text-fg-faint" title="{{ $domain }}">{{ $domain }}</span>
                            @endif
                        </span>
                    @endif</x-ui.table.cell>
<x-ui.table.cell align="right" label="Requests" class="flex items-center justify-end gap-3"><div class="h-1 w-[4.5rem] shrink-0 overflow-hidden rounded-full bg-neutral-100 dark:bg-white/[0.03]" title="Request volume relative to the busiest row in this list"><div class="h-full rounded-full bg-[var(--chart-status-3xx)]" style="width: {{ $width }}%;"></div></div><span class="min-w-[2.75rem] text-right text-[12px] font-medium tabular-nums text-black dark:text-fg" title="{{ number_format($requests) }} requests">{{ compactNumber($requests) }}</span></x-ui.table.cell>
<x-ui.table.cell align="right" label="4xx" @class(['text-[12px] tabular-nums ', $s4xx > 0 ? 'font-medium text-pink-600 dark:text-pink-400' : $muted])
                        title="{{ number_format($s4xx) }} client-error responses">{{ compactNumber($s4xx) }}</x-ui.table.cell>
<x-ui.table.cell align="right" label="5xx" @class(['text-[12px] tabular-nums', $s5xx > 0 ? 'font-medium text-purple-600 dark:text-purple-400' : $muted])
                        title="{{ number_format($s5xx) }} server-error responses">{{ compactNumber($s5xx) }}</x-ui.table.cell>
<x-ui.table.cell align="right" label="Error %" @class(['text-[11px] tabular-nums ', $errorRate > 0 ? 'text-neutral-500 dark:text-fg-dim' : $muted])
                        title="Combined 4xx and 5xx response rate">{{ $errorRate }}%</x-ui.table.cell>
<x-ui.table.cell align="right" label="Bandwidth" class="text-[11px] tabular-nums text-neutral-400 dark:text-fg-faint">{{ formatBytes($bytesOut) }}</x-ui.table.cell>
<x-ui.table.cell align="right" label="p95" class="text-[11px] tabular-nums text-neutral-400 dark:text-fg-faint"
                        title="p95 latency: {{ number_format($p95, 1) }} ms">{{ formatLatency($p95) }}</x-ui.table.cell>
</x-ui.table.row>
            @endforeach
<x-slot:footer>
@include('livewire.traffic._pager')
</x-slot:footer>
</x-ui.table>
@endif
