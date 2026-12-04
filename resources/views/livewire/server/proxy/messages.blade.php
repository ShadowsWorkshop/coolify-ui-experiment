{{-- "Proxy messages" of Proxy › Overview (Livewire\Server\Proxy\Messages): Traefik's own warnings and errors by kind. The
     log is read after the page has loaded (wire:init); skeleton rows show until then. --}}
@php
    $cell = 'min-w-0 truncate text-[12px] text-neutral-600 dark:text-fg-dim';
    $when = fn (?string $at) => $at ? \Illuminate\Support\Carbon::parse($at) : null;
    $span = \App\Support\ProxyLog::WITHIN[$within] ?? '';
    $lineList = fn (array $lines) => collect($lines)->map(fn ($l) => ($when($l['at'])?->format('M j, H:i:s') ?? '—').'  '.$l['text'].' '.collect($l['fields'])->map(fn ($v, $k) => $k.'='.$v)->implode(' '))->implode(PHP_EOL);
@endphp
{{-- The section is the root, so the divider between sections finds it. --}}
<x-ui.section id="server-proxy-message-errors-section" title="Proxy messages" wire:init="loadMessages" data-proxy-messages
        info="Warnings and errors that Traefik wrote itself (configuration, certificates, connections to apps), grouped by kind. Open a row for what it means and its newest lines.">
        <x-slot:actions>
            <x-ui.button size="sm" square label="Refresh" wire:click="refresh" data-proxy-refresh>
                <x-reicon name="refresh" variant="duotone" class="size-4" wire:loading.class="animate-spin" wire:target="refresh" />
            </x-ui.button>
            <x-ui.select id="within" live size="sm" aria-label="Time span"
                :options="collect(\App\Support\ProxyLog::WITHIN)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values()->all()" />
            <x-ui.menu hover size="sm" label="Proxy message actions" panel-class="min-w-40" data-proxy-message-actions>
                <x-slot:trigger>
                    <x-ui.button size="sm">Actions <x-reicon name="chevron-down" class="size-3.5" /></x-ui.button>
                </x-slot:trigger>
                <x-ui.menu.item icon="alert-circle" :href="route('server.proxy.errors', ['server_uuid' => $server->uuid])">View error log</x-ui.menu.item>
                <x-ui.menu.item icon="file-content" :href="route('server.proxy.logs', ['server_uuid' => $server->uuid])">Open proxy logs</x-ui.menu.item>
            </x-ui.menu>
        </x-slot:actions>
        @if (! $ready)
            <x-ui.table loading :loading-rows="3" :cols="5" label="Reading the proxy log" columns="9rem 6.5rem 6rem 8rem minmax(16rem,2fr)" data-proxy-messages-loading />
        @elseif (! $ok)
            <x-ui.empty size="sm" icon="alert-circle" title="Coolify could not read the proxy log" description="Check the connection to the server." />
        @elseif ($messageGroups->isEmpty())
            <x-ui.empty size="sm" icon="check-circle" title="No warnings or errors" description="Traefik wrote no warning or error in the {{ strtolower($span) }}." />
        @else
            <x-ui.table label="Proxy messages" columns="9rem 6.5rem 6rem 8rem minmax(16rem,2fr)" class="transition-opacity"
                wire:loading.class="opacity-50 pointer-events-none" wire:target="within,refresh,previousPage,nextPage,groupsPerPage">
                <x-slot:head>
                    <x-ui.table.th class="pl-5">Kind</x-ui.table.th>
                    <x-ui.table.th>Level</x-ui.table.th>
                    <x-ui.table.th>Count</x-ui.table.th>
                    <x-ui.table.th>Last seen</x-ui.table.th>
                    <x-ui.table.th>Recent message</x-ui.table.th>
                </x-slot:head>
                @foreach ($messageGroups as $group)
                    <x-ui.table.row wire:key="proxy-message-{{ $group['key'] }}" data-proxy-message="{{ $group['kind']['key'] }}">
                        <x-ui.table.cell class="relative flex min-w-0 items-center pl-5">
                            <x-reicon name="chevron-down" ::class="open ? 'opacity-70' : '-rotate-90 opacity-30'" class="absolute top-1/2 left-0 size-3 -translate-y-1/2 transition" />
                            <span class="truncate font-medium text-neutral-950 dark:text-fg">{{ $group['kind']['label'] }}</span>
                        </x-ui.table.cell>
                        <x-ui.table.cell label="Level" class="flex items-center"><x-ui.badge variant="tag" dot :tone="$group['level'] === 'error' ? 'error' : 'warning'">{{ $group['level'] === 'error' ? 'Error' : 'Warning' }}</x-ui.badge></x-ui.table.cell>
                        <x-ui.table.cell label="Count" class="{{ $cell }} tabular-nums">{{ number_format($group['count']) }}</x-ui.table.cell>
                        <x-ui.table.cell label="Last seen" class="{{ $cell }}">{{ $when($group['last'])?->diffForHumans() ?? '—' }}</x-ui.table.cell>
                        <x-ui.table.cell label="Recent message" class="{{ $cell }}" title="{{ $group['text'] }}">{{ $group['text'] }}</x-ui.table.cell>
                        <x-slot:details>
                            <div class="col-start-1 col-end-[-1] grid min-w-0 gap-2 pt-1 pb-4 pl-5" data-proxy-message-details>
                                <p class="text-[12.5px] text-neutral-700 dark:text-fg-dim">{{ $group['note'] }}</p>
                                <x-ui.code.block title="Newest lines" :code="$lineList($group['lines'])" wrap />
                            </div>
                        </x-slot:details>
                    </x-ui.table.row>
                @endforeach
                <x-slot:footer>
                    <x-table-pagination :from="$messageGroups->firstItem()" :to="$messageGroups->lastItem()" :total="$messageGroups->total()"
                        :current-page="$messageGroups->currentPage()" :last-page="$messageGroups->lastPage()"
                        wire-target="previousPage,nextPage,groupsPerPage" previous-action="previousPage('groups')" next-action="nextPage('groups')">
                        <x-slot:pageSize>
                            <x-page-size-select model="groupsPerPage" livewire storage-key="coolify.page-size.server-proxy-messages" />
                        </x-slot:pageSize>
                    </x-table-pagination>
                </x-slot:footer>
            </x-ui.table>
        @endif
</x-ui.section>
