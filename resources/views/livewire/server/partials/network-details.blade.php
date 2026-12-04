{{-- Details of one Docker network (Docker > Destinations), under its table row. $network: the array of Server\Destinations::load(). --}}
@php
    $factLabel = 'text-[11px] font-medium text-neutral-500 dark:text-fg-dim';
    $fact = 'mt-0.5 truncate text-[13px] text-neutral-900 dark:text-fg';
    $flags = array_keys(array_filter(['Internal (no outside access)' => $network['internal'], 'IPv6' => $network['ipv6'], 'Attachable' => $network['attachable']]));
@endphp
<div class="col-start-1 col-end-[-1] min-w-0 pt-1 pb-4 pl-5" data-network-details>
    <div class="overflow-hidden rounded-lg border border-neutral-200 dark:border-white/[0.07]">
        <div class="grid grid-cols-2 gap-4 border-b border-neutral-100 px-4 py-3 last:border-b-0 sm:grid-cols-4 dark:border-white/[0.05]">
            <div class="min-w-0"><p class="{{ $factLabel }}">Network ID</p><p class="{{ $fact }}">{{ $network['id'] }}</p></div>
            <div class="min-w-0"><p class="{{ $factLabel }}">Driver</p><p class="{{ $fact }}">{{ $network['driver'] }} · {{ $network['scope'] }}</p></div>
            <div class="min-w-0"><p class="{{ $factLabel }}">Gateway</p><p class="{{ $fact }}">{{ $network['gateway'] ?: 'None' }}</p></div>
            <div class="min-w-0"><p class="{{ $factLabel }}">Created</p><p class="{{ $fact }}">
                @if ($network['created_at'])<x-ui.time :datetime="\Illuminate\Support\Carbon::createFromTimestamp($network['created_at'])" />@else Unknown @endif
            </p></div>
        </div>
        @if ($flags !== [])
            <div class="border-b border-neutral-100 px-4 py-3 last:border-b-0 dark:border-white/[0.05]">
                <p class="{{ $factLabel }} mb-1.5">Options</p>
                <div class="flex flex-wrap gap-1.5">
                    @foreach ($flags as $flag)<x-ui.badge variant="tag">{{ $flag }}</x-ui.badge>@endforeach
                </div>
            </div>
        @endif
        <div class="border-b border-neutral-100 px-4 py-3 last:border-b-0 dark:border-white/[0.05]" data-row-ignore>
            <p class="{{ $factLabel }} mb-1.5">Connected containers</p>
            <x-ui.table label="Connected containers" columns="minmax(12rem,1fr) 10rem">
                <x-slot:head>
                    <x-ui.table.th>Container</x-ui.table.th>
                    <x-ui.table.th>IP address</x-ui.table.th>
                </x-slot:head>
                @forelse ($network['containers'] as $container)
                    <x-ui.table.row wire:key="network-{{ $network['name'] }}-{{ $container['name'] }}">
                        <x-ui.table.cell class="truncate text-[12px] font-medium text-neutral-950 dark:text-fg" title="{{ $container['name'] }}">{{ $container['name'] }}</x-ui.table.cell>
                        <x-ui.table.cell label="IP address" class="truncate text-[12px] text-neutral-600 dark:text-fg-dim">{{ $container['ip'] ?: '–' }}</x-ui.table.cell>
                    </x-ui.table.row>
                @empty
                    <x-ui.table.empty text="No running container is connected." />
                @endforelse
            </x-ui.table>
        </div>
    </div>
</div>
