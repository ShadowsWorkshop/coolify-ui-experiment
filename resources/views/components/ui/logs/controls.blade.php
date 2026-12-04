{{--
    The controls of <x-ui.logs>, in one row: search, Refresh, Level, containers, time range, Live, Display options, Actions.
    Rendered in the viewer's Alpine scope, in its toolbar or teleported into a section header.
--}}
@props([
    'live' => false,
    'ranges' => [],
    'idPrefix' => 'logs',
    'viewerId' => '',
])

@php
    $views = ['coolify' => 'Coolify', 'plain' => 'Plain text', 'json' => 'JSON'];
    // Value of the sort => [label, what counts as selected]. A column header can also set the other direction.
    $sorts = [
        'when-desc' => ['Newest first', "logSort === 'when-desc'"],
        'when-asc' => ['Oldest first', "logSort === 'when-asc'"],
        'level-asc' => ['Level', "logSort.startsWith('level-')"],
        'message-asc' => ['Message', "logSort.startsWith('message-')"],
    ];
    $levelTones = ['error' => 'error', 'warning' => 'warning', 'info' => 'blue', 'debug' => 'accent'];
    $rangeOptions = collect($ranges)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values()->all();
@endphp

<div class="contents" data-log-search>
    <x-table.search pill duotone placeholder="Find in logs" data-log-search-input="{{ $viewerId }}"
        x-model.debounce.300ms="searchQuery" x-bind:aria-keyshortcuts="findShortcut"
        x-on:keydown.enter.prevent="goToMatch($event.shiftKey ? -1 : 1)" />
</div>
<div class="ui-logs-matches" x-cloak x-show="appliedQuery">
    <span class="ui-logs-match-count" data-log-match-count x-text="matchLabel" aria-live="polite"></span>
    <x-ui.button variant="ghost" square size="sm" label="Previous match" data-log-match="previous"
        x-bind:disabled="matchCount === 0" x-on:click="goToMatch(-1)">
        <x-reicon name="chevron-down" class="size-3.5 rotate-180" />
    </x-ui.button>
    <x-ui.button variant="ghost" square size="sm" label="Next match" data-log-match="next"
        x-bind:disabled="matchCount === 0" x-on:click="goToMatch(1)">
        <x-reicon name="chevron-down" class="size-3.5" />
    </x-ui.button>
</div>

@if ($live)
    <x-ui.button size="sm" square label="Refresh" data-log-refresh x-on:click="reload()">
        <x-reicon name="refresh" variant="duotone" class="size-4" x-bind:class="refreshing && 'animate-spin'" />
    </x-ui.button>
@endif

<x-ui.menu size="sm" label="Log levels" panel-class="ui-logs-menu w-52" data-log-levels>
    <x-slot:trigger>
        <x-ui.button size="sm" square label="Level" data-log-level-menu
            x-bind:class="hasFilter && 'button-highlighted'" x-bind:data-tooltip="levelSummary" x-bind:aria-label="levelSummary">
            <x-reicon name="filter" variant="duotone" class="size-4" />
        </x-ui.button>
    </x-slot:trigger>
    <x-ui.menu.heading>Level</x-ui.menu.heading>
    @foreach ($levelTones as $level => $tone)
        <x-ui.menu.item keep-open :checked="false" data-log-level-filter="{{ $level }}"
            x-bind:aria-checked="logFilters.{{ $level }} ? 'true' : 'false'"
            x-on:click="toggleLogFilter('{{ $level }}')">
            <span class="ui-logs-level-option">
                <x-ui.badge variant="tag" dot :tone="$tone">{{ ucfirst($level) }}</x-ui.badge>
                <span class="ui-logs-count" x-text="levelCounts.{{ $level }}.toLocaleString()"></span>
            </span>
            <x-slot:check><x-ui.option-check /></x-slot:check>
        </x-ui.menu.item>
    @endforeach
</x-ui.menu>

@if ($live)
    <div class="contents" x-cloak x-show="multipleSources">
        <x-ui.menu size="sm" label="Containers" panel-class="ui-logs-menu" data-log-containers>
            <x-slot:trigger>
                <x-ui.button size="sm" data-log-container-menu x-bind:class="sourceFilter && 'button-highlighted'">
                    <x-reicon name="layers" variant="duotone" class="size-4" />
                    <span class="ui-logs-trigger-text" x-text="sourceSummary">All containers</span>
                    <x-reicon name="chevron-down" class="size-3.5" />
                </x-ui.button>
            </x-slot:trigger>
            <x-ui.menu.item :checked="false" radio data-log-container=""
                x-bind:aria-checked="sourceFilter === '' ? 'true' : 'false'" x-on:click="setSourceFilter('')">
                <span>All containers</span>
                <x-slot:check><x-reicon name="check" class="ui-menu-check usage-range-check" /></x-slot:check>
            </x-ui.menu.item>
            <template x-for="source in sources" :key="source">
                <button type="button" role="menuitemradio" tabindex="-1" class="ui-menu-item listbox-option justify-start!"
                    :data-log-container="source" :aria-checked="sourceFilter === source ? 'true' : 'false'"
                    x-on:click="setSourceFilter(source)">
                    <span class="ui-menu-label" x-text="source"></span>
                    <x-reicon name="check" class="ui-menu-check usage-range-check" />
                </button>
            </template>
        </x-ui.menu>
    </div>

    <span class="mx-1 h-5 w-px bg-neutral-200 dark:bg-white/[0.08]" aria-hidden="true"></span>
    {{-- As Proxy > Metrics: the time range, and Live / Paused, between two separators. --}}
    <div class="contents" data-log-range>
        <x-ui.select :html-id="$idPrefix.'-range'" :wire="false" value="15m" size="sm" aria-label="Time range"
            x-model="range" :options="$rangeOptions" />
    </div>
    <x-ui.button size="sm" x-on:click="toggleLive()" x-bind:aria-pressed="streaming ? 'true' : 'false'" data-log-live>
        <span class="inline-flex items-center gap-1.5" x-show="streaming"><x-ui.badge.dot tone="success" live /> Live</span>
        <span class="inline-flex items-center gap-1.5" x-show="! streaming" x-cloak><x-reicon name="play-circle" variant="duotone" class="size-4" /> Paused</span>
    </x-ui.button>
    <span class="mx-1 h-5 w-px bg-neutral-200 dark:bg-white/[0.08]" aria-hidden="true"></span>
@endif

<x-ui.menu size="sm" label="Display options" panel-class="ui-logs-menu w-52">
    <x-slot:trigger>
        <x-ui.button size="sm" data-log-display-options><x-reicon name="settings" variant="duotone" class="size-4" />Display options</x-ui.button>
    </x-slot:trigger>
    <x-ui.menu.heading>View</x-ui.menu.heading>
    @foreach ($views as $viewKey => $viewLabel)
        <x-ui.menu.item :checked="false" radio keep-open x-bind:aria-checked="format === '{{ $viewKey }}' ? 'true' : 'false'"
            x-on:click="format = '{{ $viewKey }}'" data-log-format="{{ $viewKey }}">
            <span>{{ $viewLabel }}</span>
            <x-slot:check><x-reicon name="check" class="ui-menu-check usage-range-check" /></x-slot:check>
        </x-ui.menu.item>
    @endforeach
    <x-ui.menu.separator />
    <x-ui.menu.heading>Sort</x-ui.menu.heading>
    @foreach ($sorts as $sortKey => [$sortLabel, $sortActive])
        <x-ui.menu.item :checked="false" radio keep-open x-bind:aria-checked="{{ $sortActive }} ? 'true' : 'false'"
            x-on:click="logSort = '{{ $sortKey }}'" data-log-sort="{{ $sortKey }}">
            <span>{{ $sortLabel }}</span>
            <x-slot:check><x-reicon name="check" class="ui-menu-check usage-range-check" /></x-slot:check>
        </x-ui.menu.item>
    @endforeach
    <x-ui.menu.separator />
    <x-ui.menu.heading>Show</x-ui.menu.heading>
    <x-ui.menu.item :checked="false" keep-open x-bind:aria-checked="showTime ? 'true' : 'false'"
        x-bind:disabled="format === 'plain'" x-on:click="toggleTimestamps()" data-log-option="timestamps">
        <span>Timestamps</span>
        <x-slot:check><x-ui.option-check /></x-slot:check>
    </x-ui.menu.item>
    <x-ui.menu.item :checked="false" keep-open x-bind:aria-checked="wrap ? 'true' : 'false'"
        x-bind:disabled="format === 'coolify'" x-on:click="toggleWrap()" data-log-option="wrap">
        <span>Wrap lines</span>
        <x-slot:check><x-ui.option-check /></x-slot:check>
    </x-ui.menu.item>
    <x-ui.menu.item :checked="false" keep-open x-bind:aria-checked="colorLogs ? 'true' : 'false'"
        x-on:click="toggleColorLogs()" data-log-option="color">
        <span>Color text by level</span>
        <x-slot:check><x-ui.option-check /></x-slot:check>
    </x-ui.menu.item>
    <x-ui.menu.item :checked="false" keep-open x-bind:aria-checked="onlyMatches ? 'true' : 'false'"
        x-on:click="toggleOnlyMatches()" data-log-option="only-matches">
        <span>Show only matching lines</span>
        <x-slot:check><x-ui.option-check /></x-slot:check>
    </x-ui.menu.item>
    @if ($live)
        <x-ui.menu.separator />
        <div class="ui-logs-lines" x-on:keydown="keepFieldKeys($event)">
            <div class="ui-logs-lines-head">
                <span class="ui-logs-lines-label" x-text="loadingAll ? 'Loading all' : 'Lines to load'">Lines to load</span>
                <x-ui.segmented size="sm" aria-label="Lines to load" value="limit" x-model="linesMode" data-log-lines-mode
                    :options="[['value' => 'all', 'label' => 'All'], ['value' => 'limit', 'label' => 'Limit']]" />
            </div>
            <input type="number" class="ui-logs-lines-input" min="1" max="50000" placeholder="100" aria-label="Number of lines"
                title="Up to 50,000" data-log-lines-input x-cloak x-show="linesMode === 'limit'" x-model="linesInput"
                x-on:change="applyLines()" x-on:keydown.enter.prevent="applyLines()" />
        </div>
    @endif
</x-ui.menu>

<x-ui.menu hover size="sm" label="Log actions" panel-class="ui-logs-menu w-60">
    <x-slot:trigger>
        <x-ui.button size="sm" data-log-actions>Actions <x-reicon name="chevron-down" class="size-3.5" /></x-ui.button>
    </x-slot:trigger>
    <x-ui.menu.item icon="copy" x-on:click="copyLogs()" data-log-option="copy">Copy logs</x-ui.menu.item>
    <x-ui.menu.item icon="download" x-on:click="downloadLogs()" data-log-option="download">{{ $live ? 'Download visible logs on screen' : 'Download logs' }}</x-ui.menu.item>
    @if ($live)
        <x-ui.menu.item icon="download" x-bind:disabled="downloadingAll" x-on:click="downloadAllLogs()" data-log-option="download-all">
            <span x-text="downloadingAll ? 'Downloading full log' : 'Download full log'">Download full log</span>
        </x-ui.menu.item>
    @endif
    <x-ui.menu.item icon="external-link" x-on:click="toggleFullscreen()" data-log-option="fullscreen">
        <span x-text="fullscreen ? 'Exit full screen' : 'Full screen'">Full screen</span>
    </x-ui.menu.item>
    @if ($live)
        <x-ui.menu.separator />
        <p class="ui-logs-menu-note">Copied and downloaded logs hide secrets. The live view shows the raw output.</p>
    @endif
</x-ui.menu>
