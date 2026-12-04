<div>
    <x-slot:title>
        Team Audit Log | Coolify
    </x-slot>

    <x-team.settings-layout>
        <div class="application-settings-form">
            <x-application.settings-section title="Audit log"
                description="Activity from the last 90 days for the current team.">
                <x-slot:actions>
                    <x-table.search pill placeholder="Search activity" wire:model.live.debounce.300ms="search" />
                    <x-forms.listbox id="action" live size="sm" aria-label="Activity" canGate="viewAdmin" :canResource="currentTeam()"
                        :options="$actionOptions" />
                    <x-forms.listbox id="source" live size="sm" aria-label="Source" canGate="viewAdmin" :canResource="currentTeam()" :options="[
                        ['value' => 'all', 'label' => 'All sources'],
                        ['value' => 'ui', 'label' => 'Web UI'],
                        ['value' => 'api', 'label' => 'API'],
                        ['value' => 'mcp', 'label' => 'MCP'],
                        ['value' => 'webhook', 'label' => 'Webhook'],
                    ]" />
                </x-slot:actions>

                @if ($events->isNotEmpty())
                    <x-ui.table columns="14rem minmax(0,1fr) 12rem 9rem" min-width="760px" label="Audit log"
                        class="transition-opacity" wire:loading.class="opacity-50 pointer-events-none"
                        wire:target="search,action,source,setSort,setPage,previousPage,nextPage">
                        <x-slot:head>
                            <x-ui.table.th><x-table.sort-header label="Actor" asc="actor-asc" desc="actor-desc" action="setSort"
                                :current="$sort" /></x-ui.table.th>
                            <x-ui.table.th><x-table.sort-header label="Activity" asc="activity-asc" desc="activity-desc"
                                action="setSort" :current="$sort" /></x-ui.table.th>
                            <x-ui.table.th><x-table.sort-header label="Source" asc="source-asc" desc="source-desc" action="setSort"
                                :current="$sort" /></x-ui.table.th>
                            <x-ui.table.th align="right"><x-table.sort-header label="Time" asc="time-asc" desc="time-desc" first="desc"
                                action="setSort" :current="$sort" class="justify-self-end" /></x-ui.table.th>
                        </x-slot:head>
                        @foreach ($events as $event)
                            <x-ui.table.row wire:key="audit-event-{{ $event->id }}" x-data="{ expanded: false }">
                                <x-ui.table.cell label="Actor" class="min-w-0">
                                    <div class="truncate text-[12px] font-medium text-black dark:text-fg">
                                        {{ $event->actor_name ?: Str::headline($event->actor_type) }}
                                    </div>
                                    @if ($event->actor_email)
                                        <div class="truncate text-[11px] text-neutral-500 dark:text-fg-faint">
                                            {{ $event->actor_email }}
                                        </div>
                                    @endif
                                    @if ($event->actor_token_name)
                                        <div class="truncate text-[11px] text-neutral-500 dark:text-fg-faint"
                                            title="Token: {{ $event->actor_token_name }}">
                                            Token: {{ $event->actor_token_name }}
                                        </div>
                                    @endif
                                </x-ui.table.cell>
                                <x-ui.table.cell label="Activity" class="min-w-0">
                                    <div class="truncate text-[13px] font-medium text-black dark:text-fg">
                                        {{ $event->description }}
                                    </div>
                                    <div class="mt-0.5 truncate text-[11px] text-neutral-500 dark:text-fg-faint">
                                        {{ $event->event }}
                                    </div>
                                    @if (filled($event->changes))
                                        <button type="button" @click="expanded = ! expanded"
                                            class="mt-1 text-[11px] font-medium text-accent hover:underline"
                                            :aria-expanded="expanded">
                                            <span x-text="expanded ? 'Hide changes' : 'View changes'">View changes</span>
                                        </button>
                                    @endif
                                </x-ui.table.cell>
                                <x-ui.table.cell label="Source" class="flex items-center gap-2 text-[12px] text-neutral-500 dark:text-fg-dim">
                                    <x-ui.badge variant="tag">{{ Str::upper($event->source) }}</x-ui.badge>
                                    <span>{{ Str::headline($event->action) }}</span>
                                </x-ui.table.cell>
                                <x-ui.table.cell label="Time" align="right" class="self-center text-[11px] text-neutral-500 dark:text-fg-faint">
                                    <x-ui.time :datetime="$event->created_at" />
                                </x-ui.table.cell>
                                @if (filled($event->changes))
                                    <div x-cloak x-show="expanded" x-collapse style="grid-column: 1 / -1"
                                        class="rounded-md border border-neutral-200 bg-neutral-50 px-4 py-3 dark:border-white/[0.07] dark:bg-white/[0.01]">
                                        <div class="grid grid-cols-[12rem_minmax(0,1fr)_minmax(0,1fr)] gap-4 pb-2 text-[10px] font-medium uppercase tracking-wide text-neutral-500 dark:text-fg-faint">
                                            <span>Field</span>
                                            <span>Previous value</span>
                                            <span>New value</span>
                                        </div>
                                        @foreach ($event->changes as $field => $change)
                                            <div class="grid grid-cols-[12rem_minmax(0,1fr)_minmax(0,1fr)] gap-4 border-t border-neutral-200 py-2 text-[12px] dark:border-white/[0.07]">
                                                <span class="font-medium text-black dark:text-fg">{{ Str::headline($field) }}</span>
                                                <span class="break-words whitespace-pre-wrap text-neutral-600 dark:text-fg-dim">{{ is_array($change['old']) ? json_encode($change['old'], JSON_UNESCAPED_SLASHES) : (is_bool($change['old']) ? ($change['old'] ? 'True' : 'False') : ($change['old'] ?? 'None')) }}</span>
                                                <span class="break-words whitespace-pre-wrap text-neutral-600 dark:text-fg-dim">{{ is_array($change['new']) ? json_encode($change['new'], JSON_UNESCAPED_SLASHES) : (is_bool($change['new']) ? ($change['new'] ? 'True' : 'False') : ($change['new'] ?? 'None')) }}</span>
                                            </div>
                                        @endforeach
                                    </div>
                                @endif
                            </x-ui.table.row>
                        @endforeach
                    <x-slot:footer>
<x-table-pagination :from="$events->firstItem() ?? 0" :to="$events->lastItem() ?? 0"
                        :total="$events->total()" :current-page="$events->currentPage()"
                        :last-page="$events->lastPage()" wire-target="setPage,previousPage,nextPage"
                        previous-action="previousPage" next-action="nextPage">
                        <x-slot:pageSize>
                            <x-page-size-select model="perPage" livewire storage-key="coolify.page-size.audit-log"
                                canGate="viewAdmin" :canResource="currentTeam()" />
                        </x-slot:pageSize>
                    </x-table-pagination>
</x-slot:footer>
</x-ui.table>

                    
                @else
                    <x-empty title="No activity found"
                        description="Team actions will appear here as they happen." icon-name="time-back" size="sm" />
                @endif
            </x-application.settings-section>
        </div>
    </x-team.settings-layout>
</div>
