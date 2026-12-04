{{--
    One breakdown dimension as a block of the Details tabs of Analytics: a small title and a sortable, paginated table.
    Renders nothing without rows (the tab hides empty breakdowns). Handles the
    per-dimension presentation: referrers get a DuckDuckGo favicon + an openable
    external link (rel="noopener noreferrer nofollow", new tab), devices are mapped
    to friendly capitalized labels, container tooling user agents (Docker, BuildKit,
    …) are hidden behind a toggle, and Sentinel's `__other__` overflow bucket reads
    as "Other". Expects `$dimension`, `$label`, `$rows` in scope; optional `$helper`.

    @param string   $dimension  Sentinel dimension key (referer, device, agent, …)
    @param string   $label      Section title
    @param iterable $rows       breakdown rows: ['value', 'requests', 'bytesOut']
    @param ?string  $helper     optional section helper text
--}}
@php
    $rows = $rows ?? [];
    $helper = $helper ?? 'Top '.strtolower($label).' by request count for the selected range.';
    $maxRequests = max(1, (int) collect($rows)->max('requests'));
@endphp
<div class="min-w-0" data-breakdown="{{ $dimension }}">
    @if (collect($rows)->isNotEmpty())
        <div class="mb-2 flex items-center gap-1.5">
            <h3 class="text-[13px]! leading-5! font-semibold! text-neutral-950 dark:text-fg">{{ $label }}</h3>
            <x-helper :helper="$helper" :label="'About '.$label" />
        </div>
    @endif
    @if (collect($rows)->isNotEmpty())
        {{-- Keyed so the lazy-load morph does not reuse the placeholder skeleton nodes. --}}
        <x-ui.table label="{{ $label }}" columns="minmax(9rem,1fr) 8rem 5.5rem" wire:key="analytics-{{ $dimension }}-table" x-data="trafficTable()">
<x-slot:head>
<x-ui.table.th>@include('livewire.traffic._sort-header', ['column' => 'name', 'label' => 'Name', 'text' => true])</x-ui.table.th>
<x-ui.table.th align="right">@include('livewire.traffic._sort-header', ['column' => 'requests', 'label' => 'Requests'])</x-ui.table.th>
<x-ui.table.th align="right">@include('livewire.traffic._sort-header', ['column' => 'bytesOut', 'label' => 'Bandwidth', 'title' => 'Total response data sent'])</x-ui.table.th>
</x-slot:head>
@foreach ($rows as $row)
                @php
                    $value = (string) ($row['value'] ?? '');
                    $isOther = $value === '__other__';
                    $isHidable = $dimension === 'useragent' && isContainerToolingUserAgent($value);
                    $host = ! $isOther && $dimension === 'referer' ? refererHost($value) : null;
                    $display = $isOther
                        ? 'Other'
                        : match ($dimension) {
                            'device' => deviceLabel($value),
                            'referer' => $host ?? 'Direct / none',
                            'status' => $value === '0' ? 'No response status (0)' : ($value !== '' ? $value : 'Unknown'),
                            default => $value !== '' ? $value : 'Unknown',
                        };
                    $requests = (int) ($row['requests'] ?? 0);
                    $bytesOut = (int) ($row['bytesOut'] ?? 0);
                    $width = min(100, round(($requests / $maxRequests) * 100, 1));
                @endphp
                <x-ui.table.row wire:key="analytics-{{ $dimension }}-{{ md5($value) }}"
                    data-row="{{ json_encode(['name' => $display, 'requests' => $requests, 'bytesOut' => $bytesOut]) }}" :data-pinned="$isOther ? '' : null" :data-hidable="$isHidable ? '' : null"
                    x-show="shown($el)">
<x-ui.table.cell label="Name" class="flex min-w-0 items-center gap-2">@if ($dimension === 'referer' && $host)
                        <img src="{{ refererFaviconUrl($host) }}" alt="" loading="lazy" width="16" height="16"
                            class="size-4 shrink-0 rounded-sm" onerror="this.style.visibility='hidden'">
                        <a href="https://{{ $host }}" target="_blank" rel="noopener noreferrer nofollow"
                            class="min-w-0 flex-1 truncate text-[12px] text-black hover:underline dark:text-fg">{{ $display }}</a>
                    @else
                        <span class="min-w-0 flex-1 truncate text-[12px] text-black dark:text-fg" title="{{ $display }}">{{ $display }}</span>
                    @endif</x-ui.table.cell>
<x-ui.table.cell align="right" label="Requests" class="flex items-center justify-end gap-3"><div class="h-1 w-[4.5rem] shrink-0 overflow-hidden rounded-full bg-neutral-100 dark:bg-white/[0.03]" title="Request volume relative to the busiest row in this list"><div class="h-full rounded-full bg-[var(--chart-status-3xx)]" style="width: {{ $width }}%;"></div></div><span class="min-w-[2.75rem] text-right text-[12px] font-medium tabular-nums text-black dark:text-fg" title="{{ number_format($requests) }} requests">{{ compactNumber($requests) }}</span></x-ui.table.cell>
<x-ui.table.cell align="right" label="Bandwidth" class="text-[11px] tabular-nums text-neutral-400 dark:text-fg-faint">{{ formatBytes($bytesOut) }}</x-ui.table.cell>
</x-ui.table.row>
            @endforeach
<x-slot:footer>
<div x-show="hiddenCount > 0" x-cloak
                class="flex items-center border-t border-neutral-200 px-4 py-2 dark:border-white/[0.07]">
                <x-ui.button variant="ghost" size="sm" x-on:click="toggleHidden()"
                    x-text="showHidden ? 'Hide container tooling' : `Show ${hiddenCount} container tooling ${hiddenCount === 1 ? 'agent' : 'agents'} (Docker, BuildKit, …)`"></x-ui.button>
            </div>
            @include('livewire.traffic._pager')
</x-slot:footer>
</x-ui.table>
    @endif
</div>
