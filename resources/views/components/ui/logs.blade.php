{{--
    The log viewer (docs/ui/data.md#logs). Every log in the app uses it: container logs through
    livewire:project.shared.get-logs (`live`), and fixed lines through `lines`.
    Views: Coolify (the shared x-ui.table look), Plain text (the raw lines), JSON. Rows are built in
    resources/js/log-format.js with text nodes only, and only the rows on screen exist.
    <x-ui.logs label="Transfer log" :lines="[['time' => '12:00:01', 'level' => 'info', 'text' => 'Ready']]" />
--}}
@props([
    // [['time' => ?, 'level' => debug|info|warn|error, 'text' => …], …] or plain strings. A missing level is read from the text.
    'lines' => [],
    'label' => 'Logs',
    'wrap' => false,
    'emptyText' => 'No logs yet.',
    'emptyHint' => null,
    // Lines come from the surrounding GetLogs Livewire component.
    'live' => false,
    // Time ranges of a live log: value => label.
    'ranges' => [],
    // CSS selector of an element in a section header: the time range, Live and the menus go there.
    'actionsTarget' => null,
    'collapsible' => false,
    'expanded' => true,
    'timezone' => null,
    'fileName' => 'logs',
    // Must stay the same between Livewire renders: a changed x-data starts a second viewer.
    'viewerId' => null,
])

@php
    $columns = '10.5rem 6rem minmax(14rem,1fr)';
    $columnsWithoutTime = '1.25rem 6rem minmax(14rem,1fr)';
    $viewerId ??= 'logs-'.\Illuminate\Support\Str::random(8);
@endphp

<div x-data="logViewer(@js([
        'live' => (bool) $live,
        'collapsible' => (bool) $collapsible,
        'expanded' => (bool) $expanded,
        'wrap' => (bool) $wrap,
        'timezone' => $timezone,
        'containerName' => $fileName,
        'viewerId' => $viewerId,
        'actionsTarget' => $actionsTarget,
    ]))" x-on:keydown.window="handleKeyDown($event)"
    @unless ($live) data-log-lines="{{ json_encode(array_values($lines), JSON_INVALID_UTF8_SUBSTITUTE) }}" @endunless
    {{ $attributes->class(['ui-logs-root']) }}>
    {{ $header ?? '' }}

    {{-- Livewire must not touch this part: Alpine owns its state and its rows. --}}
    <div wire:ignore data-log-ref="logPanel" x-show="expanded" {{ $collapsible ? 'x-collapse.duration.200ms' : '' }}
        class="ui-logs" @if ($live) data-live-source @endif
        :data-log-viewer="fullscreen ? 'fullscreen' : (expanded ? 'expanded' : 'collapsed')"
        :data-log-view="format" :data-wrap="wrap ? 'true' : 'false'" :data-color="colorLogs ? 'true' : 'false'"
        :data-show-time="showTime ? 'true' : 'false'">

        {{-- One row of the Coolify view and its details: the markup of Recent activity. log-format.js fills copies. --}}
        <template data-log-ref="rowTemplate">
            <x-ui.table.row clickable data-log-line>
                <x-ui.table.cell label="When" class="relative min-w-0 pl-5 text-[12px] text-neutral-600 tabular-nums dark:text-fg-dim">
                    <x-reicon name="chevron-down" data-log-chevron class="absolute top-1/2 left-0 size-3 -translate-y-1/2 -rotate-90 opacity-30 transition" />
                    <span class="block truncate" data-log-time></span>
                </x-ui.table.cell>
                <x-ui.table.cell label="Level" class="flex items-center">
                    <x-ui.badge variant="tag" dot tone="neutral" data-log-badge><span data-log-badge-text></span></x-ui.badge>
                </x-ui.table.cell>
                <x-ui.table.cell label="Message" class="flex min-w-0 items-center gap-2" data-line-text>
                    <span class="shrink-0 text-[12px]" data-log-source hidden></span>
                    <span class="ui-logs-message truncate text-neutral-800 dark:text-fg" data-log-message></span>
                </x-ui.table.cell>
            </x-ui.table.row>
        </template>
        <template data-log-ref="detailsTemplate">
            <div class="ui-table-row-details">
                <div class="col-start-3 col-end-[-1] min-w-0 pt-1 pb-4" data-log-details>
                    <div class="w-fit max-w-full min-w-[28rem] overflow-hidden rounded-lg border border-neutral-200 dark:border-white/[0.07]">
                        <dl class="grid gap-x-4 gap-y-1.5 border-b border-neutral-100 px-4 py-3 text-[12px] last:border-b-0 dark:border-white/[0.05]"
                            style="grid-template-columns: minmax(6rem, max-content) minmax(0, 1fr)" data-log-fields></dl>
                        <div class="border-b border-neutral-100 px-4 py-3 last:border-b-0 dark:border-white/[0.05]">
                            <p class="mb-1.5 text-[11px] font-medium text-neutral-500 dark:text-fg-dim">Raw line</p>
                            <p class="font-mono text-[12px] leading-5 wrap-anywhere whitespace-pre-wrap text-neutral-800 dark:text-fg" data-log-raw></p>
                        </div>
                    </div>
                </div>
            </div>
        </template>

        @if ($actionsTarget)
            <template x-teleport="{{ $actionsTarget }}">
                <div class="contents" x-show="! fullscreen">
                    <x-ui.logs.controls :live="$live" :ranges="$ranges" :id-prefix="$viewerId.'-header'" :viewer-id="$viewerId" />
                </div>
            </template>
        @endif

        {{-- One row. With a section header the controls are there, and here only in full screen. --}}
        <div data-log-ref="toolbar" class="ui-logs-toolbar" role="toolbar" aria-label="Log controls"
            @if ($actionsTarget) x-cloak x-show="fullscreen" @endif>
            @unless ($live)
                <span class="ui-logs-title">{{ $label }}</span>
            @endunless
            <x-ui.logs.controls :live="$live" :ranges="$ranges" :id-prefix="$viewerId" :viewer-id="$viewerId" />
            {{ $toolbar ?? '' }}
            <x-ui.button size="sm" square variant="ghost" label="Exit full screen" x-cloak x-show="fullscreen"
                data-log-exit-fullscreen x-on:click="toggleFullscreen()">
                <x-reicon name="x" class="size-3.5" />
            </x-ui.button>
        </div>

        <x-ui.table :label="$label" :columns="$columns" class="ui-logs-table" persist="logs" sort="when-desc" model="logSort"
            x-bind:style="'--ui-table-cols: ' + (showTime ? {{ \Illuminate\Support\Js::from($columns) }} : {{ \Illuminate\Support\Js::from($columnsWithoutTime) }})">
            <x-slot:head x-show="format === 'coolify'">
                <x-ui.table.th class="pl-5" column="when" type="date" :hideable="false"><span x-show="showTime">When</span></x-ui.table.th>
                <x-ui.table.th column="level">Level</x-ui.table.th>
                <x-ui.table.th column="message">Message</x-ui.table.th>
            </x-slot:head>
            <div class="ui-logs-state" x-cloak x-show="loading && lineCount === 0" role="status">
                <x-loading compact aria-label="Loading logs" />
                <span>Loading logs</span>
            </div>
            <div class="ui-logs-state" x-show="!loading && lineCount === 0" role="status">
                <div>
                    <p>{{ $emptyText }}</p>
                    @if ($emptyHint)
                        <span>{{ $emptyHint }}</span>
                    @endif
                </div>
            </div>
            <div class="ui-logs-state" x-cloak x-show="lineCount > 0 && visibleCount === 0" role="status">
                <p>No lines match this search or filter.</p>
            </div>
            <div data-log-ref="list" class="ui-logs-list" data-log-rows role="presentation" x-cloak x-show="visibleCount > 0">
                <template x-for="row in pageRows" :key="row.key">
                    <div class="ui-logs-page-row" role="presentation" :data-index="row.index"
                        x-effect="paintRow($el, row)" x-on:click="toggleRow(row.line, $event)"></div>
                </template>
            </div>
            <x-slot:footer>
                <x-ui.pager summary="pageSummary" total="visibleCount" page-size-model="perPage" :options="[25, 50, 100]"
                    storage-key="coolify.page-size.logs" label="Log pages" data-log-pager />
            </x-slot:footer>
        </x-ui.table>
    </div>
</div>
