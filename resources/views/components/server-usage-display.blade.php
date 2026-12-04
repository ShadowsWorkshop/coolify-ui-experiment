{{--
    Display options of the Resource usage section: the time range of the chart (5, 10, 30 minutes or 1 hour), a
    checkbox per line of the chart and per row (all on by default). Without a GPU, the GPU line shows disabled and
    unchecked ("GPU (not available)"). The choice is kept in this browser for
    every server (serverUsageDisplay() in resources/js/server-usage.js) and applies to x-server-resource-gauges at once.
--}}
@props([
    'server',
    // Another section with its own lines and rows (Proxy › Overview): key => label, and the scope of its kept choice.
    'lines' => null,
    'rows' => null,
    'scope' => 'server',
])

@php
    $hasGpu = $lines === null && ! empty($server->detectedGpus());
    $lineItems = $lines ?? ['cpu' => 'CPU', 'memory' => 'Memory', 'disk' => 'Disk', 'gpu' => $hasGpu ? 'GPU' : 'GPU (not available)'];
    // Lines this server cannot show: listed, disabled and unchecked.
    $unavailable = $lines !== null || $hasGpu ? [] : ['gpu'];
    $rowItems = $rows ?? ['load' => 'Load', 'inodes' => 'Inodes', 'conntrack' => 'Conntrack', 'reclaim' => 'Reclaimable disk space', 'builds' => 'Build slots', 'queue' => 'Deployment queue'];
    $ranges = [5 => '5 minutes', 10 => '10 minutes', 30 => '30 minutes', 60 => '1 hour'];
@endphp

<div x-data="serverUsageDisplay([], [], @js($scope))" {{ $attributes->class(['contents']) }}>
    <x-ui.menu label="Display options" panel-class="w-60">
        <x-slot:trigger>
            <x-ui.button size="sm"><x-reicon name="settings" class="size-3.5" />Display options</x-ui.button>
        </x-slot:trigger>
        {{-- The time range of the chart: one of four. --}}
        <x-ui.menu.heading class="flex items-center justify-between">
            <span>Time range</span>
            <button type="button" role="menuitem" tabindex="-1" data-keep-open class="usage-display-reset"
                x-on:click="showAll()" x-bind:disabled="hidden.length === 0 && range === 60">Reset</button>
        </x-ui.menu.heading>
        @foreach ($ranges as $rangeMinutes => $rangeLabel)
            <x-ui.menu.item :checked="false" radio keep-open x-bind:aria-checked="range === {{ $rangeMinutes }} ? 'true' : 'false'"
                x-on:click="setRange({{ $rangeMinutes }})" data-usage-range="{{ $rangeMinutes }}">
                <span>{{ $rangeLabel }}</span>
                {{-- The check follows aria-checked (Alpine), so the active range shows. --}}
                <x-slot:check><x-reicon name="check" class="ui-menu-check usage-range-check" /></x-slot:check>
            </x-ui.menu.item>
        @endforeach
        @foreach (['Chart lines' => $lineItems, 'Rows' => $rowItems] as $groupLabel => $items)
            <x-ui.menu.separator />
            <x-ui.menu.heading>{{ $groupLabel }}</x-ui.menu.heading>
            @foreach ($items as $itemKey => $itemLabel)
                @php($itemOff = in_array($itemKey, $unavailable, true))
                <x-ui.menu.item :checked="false" keep-open :disabled="$itemOff"
                    x-bind:aria-checked="{{ $itemOff ? 'false' : 'true' }} && shown('{{ $itemKey }}') ? 'true' : 'false'"
                    x-on:click="toggleShown('{{ $itemKey }}')" data-usage-display="{{ $itemKey }}">
                    <span>{{ $itemLabel }}</span>
                    <x-slot:check><x-ui.option-check /></x-slot:check>
                </x-ui.menu.item>
            @endforeach
        @endforeach
    </x-ui.menu>
</div>
