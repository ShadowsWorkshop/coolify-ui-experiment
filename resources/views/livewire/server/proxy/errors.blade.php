<div>
    <x-slot:title>
        {{ data_get_str($server, 'name')->limit(10) }} > Proxy errors | Coolify
    </x-slot>

    <livewire:server.navbar :server="$server" />

    @php
        $when = fn (?string $at) => $at ? \Illuminate\Support\Carbon::parse($at) : null;
        $span = \App\Support\ProxyLog::WITHIN[$within] ?? '';
    @endphp

    <div class="server-settings-workspace application-settings-workspace mt-4 grid w-full max-w-none min-w-0 gap-8 lg:mt-0 xl:grid-cols-[210px_minmax(0,1fr)] xl:gap-8">
        <x-server.sidebar :server="$server" activeMenu="proxy" activeSubMenu="errors" />

        <div class="flex w-full min-w-0 flex-col gap-6">
            @if (! $traefik)
                <x-ui.section title="Errors">
                    <x-ui.empty size="sm" icon="network" title="Errors need Traefik on a validated server"
                        description="This page reads the output of the Traefik proxy." />
                </x-ui.section>
            @else
                {{-- The messages, newest first, a page at a time; a row opens below itself (as Recent activity on the server Overview). --}}
                <x-ui.section id="server-proxy-error-log-section" title="Error log"
                    info="The warnings and errors that Traefik wrote itself, newest first. Click a row for what it means and its fields. Proxy › Overview groups them by kind.">
                    <x-slot:actions>
                        @if ($ok && $levelCounts['all'] > 0)
                            <x-table.search pill duotone placeholder="Search the messages" loading-target="search" maxlength="100" wire:model.live.debounce.300ms="search" />
                        @endif
                        <x-ui.button size="sm" square label="Refresh" wire:click="refresh" data-proxy-refresh>
                            <x-reicon name="refresh" variant="duotone" class="size-4" wire:loading.class="animate-spin" wire:target="refresh" />
                        </x-ui.button>
                        @if ($ok && $levelCounts['all'] > 0)
                            <x-table.filter square duotone title="Level" :active-count="$level === 'all' ? 0 : 1"
                                :active-text="$level === 'all' ? null : \App\Livewire\Server\Proxy\Errors::LEVEL[$level].' ('.$levelCounts[$level].')'"
                                reset-action="$set('level', 'all')" reset-label="Show all" width="w-52!">
                                <span class="block px-2 pt-2 pb-1 text-[11px] font-medium text-neutral-500 dark:text-fg-dim">Level</span>
                                @foreach (collect(\App\Livewire\Server\Proxy\Errors::LEVEL)->except('all') as $optionValue => $optionLabel)
                                    <button type="button" class="listbox-option" role="option" wire:key="proxy-error-level-{{ $optionValue }}"
                                        aria-selected="{{ $level === $optionValue ? 'true' : 'false' }}" wire:click="$set('level', '{{ $optionValue }}')" @click="close()"
                                        data-proxy-error-level="{{ $optionValue }}">
                                        <span>{{ $optionLabel }} <span class="text-neutral-500 tabular-nums dark:text-fg-dim">({{ $levelCounts[$optionValue] }})</span></span>
                                        <x-ui.option-check />
                                    </button>
                                @endforeach
                            </x-table.filter>
                        @endif
                        <x-ui.select id="within" live size="sm" aria-label="Time span"
                            :options="collect(\App\Support\ProxyLog::WITHIN)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values()->all()" />
                        <x-ui.menu hover size="sm" label="Error actions" panel-class="min-w-40" data-proxy-error-actions>
                            <x-slot:trigger>
                                <x-ui.button size="sm">Actions <x-reicon name="chevron-down" class="size-3.5" /></x-ui.button>
                            </x-slot:trigger>
                            <x-ui.menu.item icon="file-content" :href="route('server.proxy.logs', ['server_uuid' => $server->uuid])">Open proxy logs</x-ui.menu.item>
                            <x-ui.menu.item icon="globe" :href="route('server.proxy.requests', ['server_uuid' => $server->uuid])">View requests</x-ui.menu.item>
                        </x-ui.menu>
                    </x-slot:actions>
                    @if (! $ok)
                        <x-ui.empty size="sm" icon="alert-circle" title="Coolify could not read the proxy log" description="Check the connection to the server." />
                    @elseif ($levelCounts['all'] === 0)
                        <x-ui.empty size="sm" icon="check-circle" title="No warnings or errors" description="Traefik wrote no warning or error in the {{ strtolower($span) }}." />
                    @elseif ($shown->total() === 0)
                        <x-ui.empty size="sm" icon="search" title="No matching messages" description="Try another search or level." />
                    @else
                        <x-ui.table label="Error log" columns="9rem 6.5rem minmax(18rem,1fr)" class="transition-opacity"
                            wire:loading.class="opacity-50 pointer-events-none" wire:target="level,search,previousPage,nextPage,perPage">
                            <x-slot:head>
                                <x-ui.table.th class="pl-5">When</x-ui.table.th>
                                <x-ui.table.th>Level</x-ui.table.th>
                                <x-ui.table.th>Message</x-ui.table.th>
                            </x-slot:head>
                            @foreach ($shown as $message)
                                <x-ui.table.row wire:key="proxy-log-{{ md5(($message['at'] ?? '').$message['text'].$loop->index) }}" data-proxy-log-line>
                                    {{-- "When" and the time start 20px in; the chevron sits in that space, out of the text column. --}}
                                    <x-ui.table.cell class="relative min-w-0 pl-5 text-[12px] text-neutral-600 tabular-nums dark:text-fg-dim" title="{{ $when($message['at'])?->toDayDateTimeString() }}">
                                        <x-reicon name="chevron-down" ::class="open ? 'opacity-70' : '-rotate-90 opacity-30'" class="absolute top-1/2 left-0 size-3 -translate-y-1/2 transition" />
                                        <span class="block truncate">{{ $when($message['at'])?->format('M j, H:i:s') ?? '—' }}</span>
                                    </x-ui.table.cell>
                                    <x-ui.table.cell label="Level" class="flex items-center"><x-ui.badge variant="tag" dot :tone="$message['level'] === 'error' ? 'error' : 'warning'">{{ $message['level'] === 'error' ? 'Error' : 'Warning' }}</x-ui.badge></x-ui.table.cell>
                                    <x-ui.table.cell label="Message" class="flex min-w-0 items-center gap-2">
                                        <span class="shrink-0 font-medium text-neutral-950 dark:text-fg">{{ $message['kind']['label'] }}</span>
                                        <span class="truncate text-neutral-500 dark:text-fg-dim" title="{{ $message['text'] }}">{{ $message['text'] }}</span>
                                    </x-ui.table.cell>
                                    <x-slot:details>
                                        <div class="col-start-3 col-end-[-1] min-w-0 pt-1 pb-4" data-proxy-log-details>
                                            {{-- Starts at the Message column; as wide as its content (at least 28rem, at most the rest of the row). --}}
                                            <div class="w-fit max-w-full min-w-[28rem] overflow-hidden rounded-lg border border-neutral-200 dark:border-white/[0.07]">
                                                <div class="border-b border-neutral-100 px-4 py-3 last:border-b-0 dark:border-white/[0.05]">
                                                    <p class="mb-1.5 text-[11px] font-medium text-neutral-500 dark:text-fg-dim">Message</p>
                                                    <p class="font-mono text-[12px] leading-5 break-words text-neutral-800 dark:text-fg">{{ $message['text'] }}</p>
                                                </div>
                                                <div class="border-b border-neutral-100 px-4 py-3 last:border-b-0 dark:border-white/[0.05]">
                                                    <p class="mb-1.5 text-[11px] font-medium text-neutral-500 dark:text-fg-dim">What it means</p>
                                                    <p class="text-[13px] leading-6 break-words text-neutral-800 dark:text-fg">{{ $message['note'] }}</p>
                                                </div>
                                                @if ($message['fields'] !== [])
                                                    <dl class="grid gap-x-4 gap-y-1.5 border-b border-neutral-100 px-4 py-3 text-[12px] last:border-b-0 dark:border-white/[0.05]" style="grid-template-columns: 8rem minmax(0, 1fr)">
                                                        @foreach ($message['fields'] as $fieldName => $fieldValue)
                                                            <dt class="truncate text-neutral-500 dark:text-fg-dim" title="{{ $fieldName }}">{{ $fieldName }}</dt>
                                                            <dd class="font-mono break-words whitespace-pre-line text-neutral-800 dark:text-fg">{{ $fieldValue }}</dd>
                                                        @endforeach
                                                    </dl>
                                                @endif
                                                {{-- When, kind. --}}
                                                <div class="flex flex-wrap items-center gap-x-4 gap-y-1 bg-neutral-50 px-4 py-2 text-[11px] text-neutral-500 dark:bg-white/[0.02] dark:text-fg-dim">
                                                    <span class="inline-flex items-center gap-1.5"><x-reicon name="calendar" variant="duotone" class="size-4" />{{ $when($message['at'])?->toDayDateTimeString() ?? 'Time not known' }} UTC</span>
                                                    <span class="inline-flex items-center gap-1.5"><x-reicon name="network" variant="duotone" class="size-4" />{{ $message['kind']['label'] }} · Traefik</span>
                                                </div>
                                            </div>
                                        </div>
                                    </x-slot:details>
                                </x-ui.table.row>
                            @endforeach
                            <x-slot:footer>
                                <x-table-pagination :from="$shown->firstItem()" :to="$shown->lastItem()" :total="$shown->total()"
                                    :current-page="$shown->currentPage()" :last-page="$shown->lastPage()" wire-target="previousPage,nextPage,perPage"
                                    previous-action="previousPage" next-action="nextPage">
                                    <x-slot:pageSize>
                                        <x-page-size-select model="perPage" livewire storage-key="coolify.page-size.server-proxy-error-log" />
                                    </x-slot:pageSize>
                                </x-table-pagination>
                            </x-slot:footer>
                        </x-ui.table>
                    @endif
                </x-ui.section>
            @endif
        </div>
    </div>
</div>
