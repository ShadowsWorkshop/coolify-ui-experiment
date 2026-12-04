<div data-connection-failures>
    @php
        use App\Models\ServerConnectionFailure as Failure;
        $factLabel = 'text-[11px] font-medium text-neutral-500 dark:text-fg-dim';
    @endphp
    <x-ui.section id="server-connection-failures" title="Failure history"
        info="Failed connection checks and validations of this server, newest first. Open a row for the details.">
        <x-ui.table label="Failure history" columns="9rem minmax(14rem,1fr) 9rem">
            <x-slot:head>
                <x-ui.table.th class="pl-5">When</x-ui.table.th>
                <x-ui.table.th>What failed</x-ui.table.th>
                <x-ui.table.th>Check</x-ui.table.th>
            </x-slot:head>
            @forelse ($failures as $failure)
                <x-ui.table.row wire:key="connection-failure-{{ $failure->id }}" data-connection-failure="{{ $failure->kind }}">
                    {{-- "When" and the time start 20px in; the chevron sits in that space, as in Recent activity of the server Overview. --}}
                    <x-ui.table.cell label="When" class="relative min-w-0 pl-5 text-[12px] text-neutral-600 dark:text-fg-dim">
                        <x-reicon name="chevron-down" ::class="open ? 'opacity-70' : '-rotate-90 opacity-30'" class="absolute top-1/2 left-0 size-3 -translate-y-1/2 transition-transform" />
                        <span class="block truncate"><x-ui.time :datetime="$failure->last_seen_at" /></span>
                    </x-ui.table.cell>
                    <x-ui.table.cell label="What failed" class="flex min-w-0 items-center gap-2">
                        <span class="cx-act-dot" data-result="fail"></span>
                        <span class="shrink-0 font-medium text-neutral-950 dark:text-fg">{{ $failure->title() }}</span>
                        @if ($failure->occurrences > 1)
                            <x-ui.badge variant="tag">{{ $failure->occurrences }} times</x-ui.badge>
                        @endif
                        <span class="truncate text-neutral-500 dark:text-fg-dim">{{ Str::before((string) $failure->message, "\n") }}</span>
                    </x-ui.table.cell>
                    <x-ui.table.cell label="Check" class="truncate text-[12px] text-neutral-600 dark:text-fg-dim">{{ Failure::SOURCES[$failure->source] ?? $failure->source }}</x-ui.table.cell>
                    <x-slot:details>
                        <div class="col-start-2 col-end-[-1] min-w-0 pt-1 pb-4" data-connection-failure-details>
                            <div class="overflow-hidden rounded-lg border border-neutral-200 dark:border-white/[0.07]">
                                <div class="grid grid-cols-2 gap-4 border-b border-neutral-100 px-4 py-3 last:border-b-0 sm:grid-cols-3 dark:border-white/[0.05]">
                                    <div class="min-w-0"><p class="{{ $factLabel }}">Failed step</p><p class="mt-0.5 truncate text-[13px] text-neutral-900 dark:text-fg">{{ Failure::STEPS[$failure->step] ?? 'Validation' }}</p></div>
                                    <div class="min-w-0"><p class="{{ $factLabel }}">First seen</p><p class="mt-0.5 truncate text-[13px] text-neutral-900 dark:text-fg"><x-ui.time :datetime="$failure->created_at" /></p></div>
                                    <div class="min-w-0"><p class="{{ $factLabel }}">Last seen</p><p class="mt-0.5 truncate text-[13px] text-neutral-900 dark:text-fg"><x-ui.time :datetime="$failure->last_seen_at" /></p></div>
                                </div>
                                @if ($failure->advice())
                                    <div class="border-b border-neutral-100 px-4 py-3 last:border-b-0 dark:border-white/[0.05]">
                                        <p class="{{ $factLabel }}">What to do</p>
                                        <p class="mt-0.5 text-[13px] text-neutral-800 dark:text-fg">{{ $failure->advice() }}</p>
                                    </div>
                                @endif
                                @if ($failure->checks)
                                    <div class="border-b border-neutral-100 px-4 py-3 last:border-b-0 dark:border-white/[0.05]">
                                        <p class="{{ $factLabel }} mb-1.5">Checks</p>
                                        <ul class="grid gap-1.5">
                                            @foreach ($failure->checks as $check)
                                                <li class="flex min-w-0 items-center gap-2 text-[13px]">
                                                    <span class="cx-act-dot" data-result="{{ $check['state'] ?? '' }}"></span>
                                                    <span class="shrink-0 text-neutral-900 dark:text-fg">{{ Failure::STEPS[$check['key'] ?? ''] ?? ($check['key'] ?? '') }}</span>
                                                    <span class="truncate text-neutral-500 dark:text-fg-dim">{{ $check['detail'] ?? ($check['value'] ?? '') }}</span>
                                                    @isset($check['ms'])<span class="ml-auto shrink-0 text-[12px] text-neutral-500 dark:text-fg-dim">{{ $check['ms'] }} ms</span>@endisset
                                                </li>
                                            @endforeach
                                        </ul>
                                    </div>
                                @endif
                                @if ($failure->message && ! $failure->output)
                                    <div class="relative border-b border-neutral-100 px-4 py-3 last:border-b-0 dark:border-white/[0.05]">
                                        <p class="{{ $factLabel }} mb-0.5">Error</p>
                                        <x-copy-button :value="$failure->message" label="Copy error" class="absolute top-2 right-2" />
                                        <p class="max-h-56 overflow-y-auto font-mono text-[12.5px] leading-6 break-words whitespace-pre-wrap text-neutral-800 dark:text-fg">{{ $failure->message }}</p>
                                    </div>
                                @endif
                                @if ($failure->output)
                                    <div class="border-b border-neutral-100 px-4 py-3 last:border-b-0 dark:border-white/[0.05]">
                                        <p class="{{ $factLabel }} mb-1">Validation output</p>
                                        {{-- Cleaned when it is saved (as validation_logs of the server). --}}
                                        <div class="max-h-56 overflow-y-auto font-mono text-[12.5px] leading-6 break-words text-neutral-800 dark:text-fg">{!! $failure->output !!}</div>
                                    </div>
                                @endif
                            </div>
                        </div>
                    </x-slot:details>
                </x-ui.table.row>
            @empty
                <x-ui.table.empty text="No failed checks." />
            @endforelse
            <x-slot:footer>
        @if ($failures->hasPages())
            <x-table-pagination :from="$failures->firstItem() ?? 0" :to="$failures->lastItem() ?? 0" :total="$failures->total()"
                :current-page="$failures->currentPage()" :last-page="$failures->lastPage()" wire-target="setPage,previousPage,nextPage"
                previous-action="previousPage" next-action="nextPage" />
        @endif
            </x-slot:footer>
        </x-ui.table>
    </x-ui.section>
</div>
