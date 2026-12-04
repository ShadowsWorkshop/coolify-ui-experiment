{{--
    Cells of one server table row, inside <x-ui.table.row x-data="serverTableRow(uuid, { facts, target })">
    (resources/js/server-usage.js): the server (icon, name and status badge on one line, then the badge note
    and the description or "OS · architecture"), CPU, memory and disk meters, the inbound and outbound rates, the package updates of
    the last patch check, and the actions (the slot, e.g. the star). "—": no value (no saved patch check, or
    one usage value missing); a row with no usage at all says why in one cell. Each cell has its value as data-sort, so a table that sorts its rows in the DOM sorts by numbers.
--}}
@props(['href' => null, 'hrefBind' => null])

<x-ui.table.cell class="flex items-center gap-3" x-bind:data-sort="facts.name">
    <x-server-icon bind="facts.iconUrl" class="resource-glyph" />
    {{-- .server-name-box (a container): the name line (name and status badge), then the status line. When it is
         too narrow for the name and the full badge, the badge shows only its dot and the status line starts
         with the state word, so the name keeps its distinguishing part and the state is always text. --}}
    <div class="server-name-box min-w-0 flex-1" x-bind:data-state="facts.badge?.state">
        <div class="server-name-line min-h-5">
            <p class="server-name truncate text-[14px] leading-5 font-medium text-black dark:text-fg" x-text="facts.name"></p>
            <x-ui.badge class="server-row-badge shrink-0" x-show="facts.badge" x-bind:data-tone="facts.badge?.tone ?? 'neutral'"
                x-bind:data-state="facts.badge?.state"><span class="server-badge-label" x-text="facts.badge?.label"></span></x-ui.badge>
        </div>
        {{-- Status line: the state word (only with a collapsed badge), the badge note (why it is not Online, in the
             badge tone), then the description. With a note it wraps (two lines at most), so the cause is
             readable without hover; without one it is one truncated line. --}}
        <p class="server-status-line text-[12px] leading-4 text-neutral-500 dark:text-fg-faint" x-show="facts.badge || note || subtitle"
            x-bind:data-text="note || subtitle ? 'yes' : 'no'" x-bind:class="note ? 'line-clamp-2' : 'truncate'"
            x-bind:title="[note, subtitle].filter(Boolean).join(' · ')"><span class="server-status-note server-state-label" aria-hidden="true"
                x-bind:data-tone="facts.badge?.tone" x-text="facts.badge?.label"></span><span class="server-state-sep" aria-hidden="true"
                x-show="note || subtitle"> · </span><span class="server-status-note" x-show="note"
                x-bind:data-tone="facts.badge?.tone" x-text="note"></span><span x-show="note && subtitle" aria-hidden="true"> · </span><span
                x-text="subtitle"></span></p>
    </div>
</x-ui.table.cell>
{{-- Usage: while it loads, the values are faint bars (data-usage), not "—". When no value can come, the five
     usage cells hide and the last cell says why over their columns. --}}
@foreach (['cpu' => 'CPU', 'memory' => 'Memory', 'disk' => 'Disk'] as $key => $label)
    <x-ui.table.cell :label="$label" x-show="!message" x-bind:data-usage="state" x-bind:data-sort="stats.{{ $key }} ?? ''">
        <x-ui.meter :label="$label" bind="stats.{{ $key }}" />
        @if ($key === 'cpu')
            <span class="sr-only" x-show="state === 'loading'">Loading usage</span>
        @endif
    </x-ui.table.cell>
@endforeach
@foreach (['rx' => ['Inbound', '↓'], 'tx' => ['Outbound', '↑']] as $key => [$label, $arrow])
    <x-ui.table.cell :label="$label" align="right" class="tabular-nums whitespace-nowrap" x-show="!message"
        x-bind:data-usage="state" x-bind:data-sort="stats.{{ $key }} ?? ''">
        <span aria-hidden="true" class="text-neutral-400 dark:text-fg-faint">{{ $arrow }}</span>
        <span class="server-table-rate" x-text="byteRate(stats.{{ $key }})">—</span>
    </x-ui.table.cell>
@endforeach
<x-ui.table.cell label="Updates" align="right" class="tabular-nums"
    x-bind:data-sort="facts.patchStatus && !facts.patchStatus.failed ? facts.patchStatus.updates : ''"
    x-bind:title="facts.patchCheckedAt || 'Never checked'">
    <div class="leading-5">
        <span class="block" x-text="updatesText">—</span>
        <span class="block text-[12px] leading-4" x-show="updatesNote" x-text="updatesNote"
            x-bind:class="facts.patchStatus?.failed ? 'text-red-500 dark:text-red-400' : 'text-(--ui-warning-text)'"></span>
    </div>
</x-ui.table.cell>
<x-ui.table.cell label="Actions" align="right" class="flex items-center justify-end gap-1">
    {{ $slot }}
    {{-- Settings: opens the server page, like a click on the row. `href` for a server-rendered row,
         `href-bind` (an Alpine expression) for an x-for row. --}}
    <x-ui.button variant="ghost" size="sm" square navigate label="Server settings"
        :href="$href ?? '#'" :x-bind:href="$hrefBind" x-bind:aria-label="`Open the settings of ${facts.name}`">
        <x-reicon name="settings" class="size-4" />
    </x-ui.button>
</x-ui.table.cell>
{{-- Why no usage value can come ("Metrics off", "No usage: server unreachable", …), over the five usage
     columns (.server-table-usage-note). Last in the DOM, so a DOM sort still finds each column's cell. --}}
<x-ui.table.cell label="Usage" class="server-table-usage-note text-[12px] text-neutral-500 dark:text-fg-faint" x-show="message" x-cloak aria-colspan="5" span="cpu memory disk inbound outbound">
    <span x-text="message"></span>
</x-ui.table.cell>
