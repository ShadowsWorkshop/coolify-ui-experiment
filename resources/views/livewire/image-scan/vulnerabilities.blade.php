@php
    $muted = 'text-[11px] text-neutral-500 dark:text-fg-faint';
@endphp

<div class="flex flex-col gap-6">
    @if ($offState === 'server')
        <x-empty title="Image scanning is off for {{ $serverName }}."
            :description="$serverUrl === null ? 'Ask a team admin to turn it on.' : null" icon-name="shield-alert">
            @if ($serverUrl !== null)
                <x-slot:actions>
                    <x-ui.button :href="$serverUrl"  :wire:navigate="wireNavigate() !== ''">Turn on</x-ui.button>
                </x-slot:actions>
            @endif
        </x-empty>
    @elseif ($offState === 'application')
        <x-empty title="Image scanning is off for this app."
            description="Turn on Scan this app in the settings below." icon-name="shield-alert" />
    @else
        @php
            $isScanning = $progress !== null;
            $checkNeeded = ($card['status'] ?? null) === 'check_needed' && ! ($card['checking'] ?? false);
        @endphp

        {{-- Main card (spec 15.7, 15.11): the status sentence and the one action first, then the why-list, the
             provenance, and the running image. One image renders open without a list frame; several images are a list,
             worst first, with the worst one open. --}}
        <x-application.settings-section id="security-section" title="Security">
            @if (filled($card['badge'] ?? null))
                <x-slot:badges>
                    <x-status-badge :type="$card['badgeType']" :label="$card['badge']" />
                </x-slot:badges>
            @endif
            <x-slot:actions>
                @if ($checkedAt !== null)
                    <span class="{{ $muted }}" data-tooltip="{{ $checkedAt->toDayDateTimeString() }}">
                        Checked {{ $checkedAt->diffForHumans() }}
                    </span>
                @endif
                @if ($canUpdate)
                    <x-forms.button :isHighlighted="$checkNeeded || ($card === null && ! $isApplication)"  wire:click="scanNow" :disabled="$isScanning">
                        <x-reicon name="refresh" class="size-3.5" />
                        Scan now
                    </x-forms.button>
                @endif
            </x-slot:actions>

            <div class="flex flex-col gap-4">
                @foreach ($errorMessages as $error)
                    <x-callout type="danger" title="The last scan could not run">
                        {{ $error['message'] }}
                        <x-image-scan.error-log :detail="$error['detail']" />
                    </x-callout>
                @endforeach

                @if ($isScanning)
                    <div class="flex flex-col divide-y divide-neutral-200 overflow-hidden rounded-lg border border-neutral-200 dark:divide-white/[0.06] dark:border-white/[0.08]"
                        role="status" aria-live="polite">
                        @foreach ($checkpoints as $checkpoint)
                            <x-checkpoint-item :title="$checkpoint['title']" :status="$checkpoint['status']" />
                        @endforeach
                    </div>
                @endif

                @if ($card === null)
                    @unless ($isScanning || $errorMessages !== [])
                        <x-empty size="sm" :title="$isApplication ? 'Not scanned yet. The next deploy scans the image.' : 'Not scanned yet.'" />
                    @endunless
                @elseif ($card['single'] && count($card['rows']) === 1)
                    {{-- One image: the open row without the list frame and without a second status (spec 15.11). --}}
                    <div wire:key="security-image-{{ $card['rows'][0]['key'] }}">
                        @include('livewire.image-scan.partials.security-image', ['row' => $card['rows'][0], 'single' => true])
                    </div>
                @else
                    @if ($card['header'] !== null)
                        <p class="text-[15px] font-medium leading-6 text-neutral-950 dark:text-fg">{{ $card['header'] }}</p>
                    @endif

                    <ul class="flex flex-col divide-y divide-neutral-200 rounded-lg border border-neutral-200 dark:divide-white/[0.06] dark:border-white/[0.08]"
                        aria-label="Images">
                        @foreach ($card['rows'] as $row)
                            @php
                                $bodyId = 'security-image-'.$row['key'].'-body';
                            @endphp
                            <li wire:key="security-image-{{ $row['key'] }}" x-data="{ open: @js($row['open']) }">
                                <div class="flex flex-col gap-2 px-3 py-2.5 sm:flex-row sm:items-center sm:gap-3">
                                    <button type="button" class="group flex min-w-0 flex-1 items-center gap-2 rounded-md text-left focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-coollabs dark:focus-visible:outline-brand"
                                        x-on:click="open = ! open" aria-expanded="{{ $row['open'] ? 'true' : 'false' }}"
                                        x-bind:aria-expanded="open ? 'true' : 'false'" aria-controls="{{ $bodyId }}">
                                        <x-reicon name="chevron-down"
                                            @class([
                                                'size-3.5 shrink-0 text-neutral-500 transition-transform duration-[180ms] ease-[cubic-bezier(0.23,1,0.32,1)] motion-reduce:transition-none dark:text-fg-faint',
                                                '-rotate-90' => ! $row['open'],
                                            ])
                                            ::class="{ '-rotate-90': ! open }" />
                                        <span class="flex min-w-0 flex-col">
                                            @if ($row['name'] !== null)
                                                <span class="truncate text-[13px] font-medium text-neutral-950 dark:text-fg">{{ $row['name'] }}</span>
                                                <code class="truncate font-mono text-[11px] text-neutral-500 dark:text-fg-faint" title="{{ $row['ref'] }}">{{ $row['ref'] }}</code>
                                            @else
                                                <code class="truncate font-mono text-[12px] text-neutral-900 dark:text-fg" title="{{ $row['ref'] }}">{{ $row['ref'] }}</code>
                                            @endif
                                        </span>
                                    </button>
                                    <div class="flex shrink-0 flex-wrap items-center gap-2 pl-5.5 sm:pl-0">
                                        @if ($row['badge'] !== null)
                                            <x-status-badge :type="$row['badgeType']" :label="$row['badge']" />
                                        @else
                                            <span class="{{ $muted }}">{{ $row['status'] === 'ok' ? 'No action needed' : 'Not checked' }}</span>
                                        @endif
                                        @if ($row['mergedWith'] !== null)
                                            <span class="{{ $muted }}">Updated with {{ $row['mergedWith'] }}</span>
                                        @elseif ($row['primary'] !== null)
                                            @include('livewire.image-scan.partials.security-action', ['action' => $row['primary'], 'primary' => $loop->first, 'withSentence' => false, 'keyPrefix' => $row['key']])
                                        @endif
                                    </div>
                                </div>
                                {{-- A check only the user can unblock (registry login, daily limit) shows also on a closed row. --}}
                                @foreach ($row['versionNotes'] as $versionNote)
                                    <p class="-mt-1 truncate px-3 pb-2 text-[11px] text-neutral-500 sm:pl-8.5 dark:text-fg-faint" title="{{ $versionNote['text'] }}">
                                        {{ $versionNote['text'] }}
                                        @if ($versionNote['link'] !== null)
                                            <a href="{{ $versionNote['link'] }}" class="underline underline-offset-4 hover:text-neutral-950 dark:hover:text-fg" {{ wireNavigate() }}>Registry logins</a>
                                        @endif
                                    </p>
                                @endforeach
                                {{-- Height and opacity animate together (grid rows 0fr → 1fr); nothing animates on load. --}}
                                <div id="{{ $bodyId }}"
                                    @class([
                                        'grid transition-[grid-template-rows,opacity] duration-[180ms] ease-[cubic-bezier(0.23,1,0.32,1)] motion-reduce:transition-none',
                                        'grid-rows-[1fr] opacity-100' => $row['open'],
                                        'grid-rows-[0fr] opacity-0' => ! $row['open'],
                                    ])
                                    x-bind:class="{ 'grid-rows-[1fr] opacity-100': open, 'grid-rows-[0fr] opacity-0': ! open }"
                                    @unless ($row['open']) inert @endunless x-bind:inert="! open">
                                    <div class="min-h-0 overflow-hidden">
                                        <div class="px-3 pb-3 pt-1 sm:pl-8.5">
                                            @include('livewire.image-scan.partials.security-image', ['row' => $row, 'single' => false])
                                        </div>
                                    </div>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </x-application.settings-section>

        @if ($scans->isNotEmpty())
            <x-application.settings-section id="all-findings-section" :title="'All findings ('.number_format($findingCount).')'"
                collapsible>
                <x-slot:actions>
                    <x-table.search pill placeholder="Search by ID or package" loading-target="search"
                        wire:model.live.debounce.300ms="search" />
                    <x-table.filter square title="Severity" :active-count="count($severities)" reset-action="resetFilters">
                        <span class="px-2 pb-1 pt-2 text-[10px] font-medium uppercase tracking-wider text-neutral-400 dark:text-fg-faint">Severity</span>
                        @foreach ($severityOptions as $option)
                            @php $selected = in_array($option, $severities, true); @endphp
                            <button type="button" class="listbox-option" role="option"
                                aria-selected="{{ $selected ? 'true' : 'false' }}"
                                wire:click="toggleSeverity('{{ $option }}')">
                                <span>{{ ucfirst($option) }}</span>
                                <x-ui.option-check />
                            </button>
                        @endforeach
                    </x-table.filter>
                    <x-image-scan.export-menu size="sm" :count="$shownCount" />
                </x-slot:actions>

                @if ($truncated)
                    <div class="mb-3">
                        <x-callout type="info" title="Too many results">Only part of the results is shown, with the problems that attackers are using first.</x-callout>
                    </div>
                @endif

                {{-- The segmented controls and the image picker are too wide for the header: they stay in a band. --}}
                @if (! $showIgnored || count($imageOptions) > 1)
                <x-table.toolbar class="mb-3">
                    @unless ($showIgnored)
                        <x-ui.segmented aria-label="Fix state" class="max-w-full flex-wrap" wire:model.live="fixState" :value="$fixState"
                            :options="collect($fixStates)->map(fn ($label, $value) => ['value' => $value, 'label' => $label, 'count' => number_format($stateCounts[$value])])->values()->all()" />
                    @endunless

                    <x-image-scan.image-select :options="$imageOptions" :selected="$images" action="selectImage" />

                    @unless ($showIgnored)
                        <x-ui.segmented aria-label="Group results" wire:model.live="view" :value="$view"
                            :options="[['value' => 'package', 'label' => 'By package'], ['value' => 'cve', 'label' => 'By CVE']]" />
                    @endunless
                </x-table.toolbar>
                @endif

                @if ($showIgnored)
                    <div class="flex items-center justify-between gap-2 mb-3">
                        <span class="text-[12px] font-medium text-neutral-700 dark:text-fg">Ignored</span>
                        <button type="button" class="text-[12px] font-medium text-coollabs hover:underline dark:text-brand-light"
                            wire:click="$set('showIgnored', false)">Back to the results</button>
                    </div>
                @endif

                <div class="relative">
                    <x-table.loading target="search,fixState,setFixState,toggleSeverity,toggleImage,selectImage,showImageFindings,resetFilters,view,showIgnored,previousPage,nextPage,gotoPage,perPage" />

                    @if ($items->isEmpty())
                        @if (! $showIgnored && ! $hasFilters && $fixState === 'fixed')
                            <x-empty size="sm" title="No finding has a fixed version.">
                                @if ($stateCounts['no_fix'] > 0)
                                    <x-slot:actions>
                                        <x-ui.button wire:click="setFixState('no_fix')">
                                            No fix yet ({{ number_format($stateCounts['no_fix']) }})
                                        </x-ui.button>
                                    </x-slot:actions>
                                @endif
                            </x-empty>
                        @elseif ($hasFilters)
                            <x-empty size="sm" title="No matching findings"
                                description="Try another search, or reset the filters." />
                        @else
                            <x-empty size="sm" :title="$showIgnored ? 'No ignored findings.' : 'No findings in this group.'" />
                        @endif
                    @elseif (! $showIgnored && $view === 'package')
                        <x-ui.table label="Packages with findings" :min-width="$showsImage ? '52rem' : null"
                            :columns="$showsImage
                                ? 'minmax(10rem, 1.3fr) minmax(8rem, 1fr) minmax(8rem, 1fr) minmax(9rem, 1fr) 6rem 2.5rem'
                                : 'minmax(10rem, 1.4fr) minmax(8rem, 1fr) minmax(9rem, 1fr) 6rem 2.5rem'">
                            <x-slot:head>
                                <x-ui.table.th>Package</x-ui.table.th>
                                @if ($showsImage)
                                    <x-ui.table.th class="image-scan-secondary">Image</x-ui.table.th>
                                @endif
                                <x-ui.table.th class="image-scan-secondary">Version</x-ui.table.th>
                                <x-ui.table.th class="image-scan-severity-cell">Severity</x-ui.table.th>
                                <x-ui.table.th class="image-scan-secondary">Findings</x-ui.table.th>
                                <x-ui.table.th align="right"><span class="sr-only">Actions</span></x-ui.table.th>
                            </x-slot:head>
                            @foreach ($items as $group)
                                <div wire:key="package-{{ $group['key'] }}" x-data="{ open: false }"
                                    class="border-b border-neutral-200 last:border-b-0 dark:border-white/[0.08]">
                                    <x-ui.table.row>
                                        <x-ui.table.cell class="flex items-center gap-1.5">
                                            <x-ui.button variant="ghost" size="sm" square x-on:click="open = !open"
                                                aria-expanded="false" x-bind:aria-expanded="open ? 'true' : 'false'"
                                                :label="'Show the findings of '.$group['package']">
                                                <x-reicon name="chevron-down" class="size-3.5 transition-transform duration-150"
                                                    ::class="open ? 'rotate-0' : '-rotate-90'" />
                                            </x-ui.button>
                                            <span class="truncate text-[12px] font-medium text-neutral-950 dark:text-fg"
                                                title="{{ $group['package'] }}">{{ $group['package'] }}</span>
                                        </x-ui.table.cell>
                                        @if ($showsImage)
                                            <x-ui.table.cell label="Image" class="image-scan-secondary"><span class="block truncate {{ $muted }}" title="{{ $group['image'] }}">{{ $group['image'] }}</span></x-ui.table.cell>
                                        @endif
                                        <x-ui.table.cell label="Version" class="image-scan-secondary">
                                            <span class="block truncate font-mono text-[11px] text-neutral-600 dark:text-fg-dim"
                                                title="{{ $group['version'] }}{{ $group['fixed'] ? ' → '.$group['fixed'] : '' }}">{{ $group['version'] }}@if ($group['fixed']) → {{ $group['fixed'] }}@endif</span>
                                        </x-ui.table.cell>
                                        <x-ui.table.cell class="image-scan-severity-cell flex flex-wrap items-center gap-1">
                                            <x-image-scan.severity-badge :severity="$group['severity']" />
                                            @if ($group['kev'])
                                                <span data-tooltip="Attackers are using this, according to CISA.">
                                                    <x-status-badge type="error" label="Known exploited" />
                                                </span>
                                            @endif
                                        </x-ui.table.cell>
                                        <x-ui.table.cell label="Findings" class="image-scan-secondary"><span class="text-[12px] tabular-nums text-neutral-600 dark:text-fg-dim">{{ number_format($group['count']) }}</span></x-ui.table.cell>
                                        <x-ui.table.actions>
                                            @if ($canUpdate)
                                                <x-ui.button variant="ghost" size="sm" square tooltip="Ignore package"
                                                    :label="'Ignore '.$group['package']"
                                                    x-on:click="$dispatch('open-ignore-modal', {
                                                        target: {{ \Illuminate\Support\Js::from($group['package']) }},
                                                        kind: 'package',
                                                        owner: {{ \Illuminate\Support\Js::from($group['owner']) }},
                                                        neverAllowed: {{ \Illuminate\Support\Js::from($group['never_allowed']) }},
                                                    })">
                                                    <x-reicon name="eye-off2" class="size-3.5" />
                                                </x-ui.button>
                                            @endif
                                        </x-ui.table.actions>
                                    </x-ui.table.row>
                                    <div x-show="open" x-cloak x-transition.opacity.duration.150ms
                                        class="border-t border-neutral-200 bg-neutral-50/60 dark:border-white/[0.06] dark:bg-white/[0.0075]">
                                        @foreach ($group['rows'] as $row)
                                            @include('livewire.image-scan.partials.finding-row', ['row' => $row, 'nested' => true])
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach
                        </x-ui.table>
                    @else
                        <x-ui.table label="Findings" :min-width="$showsImage ? '52rem' : null"
                            :columns="$showsImage
                                ? 'minmax(11rem, 1.2fr) minmax(8rem, 1fr) minmax(8rem, 1fr) minmax(8rem, 1fr) minmax(9rem, 1fr) 5.5rem'
                                : 'minmax(11rem, 1.2fr) minmax(8rem, 1fr) minmax(8rem, 1fr) minmax(9rem, 1fr) 5.5rem'">
                            <x-slot:head>
                                <x-ui.table.th>Finding</x-ui.table.th>
                                <x-ui.table.th class="image-scan-secondary">Package</x-ui.table.th>
                                @if ($showsImage)
                                    <x-ui.table.th class="image-scan-secondary">Image</x-ui.table.th>
                                @endif
                                <x-ui.table.th class="image-scan-secondary">Version</x-ui.table.th>
                                <x-ui.table.th class="image-scan-severity-cell">Severity</x-ui.table.th>
                                <x-ui.table.th align="right"><span class="sr-only">Actions</span></x-ui.table.th>
                            </x-slot:head>
                            @foreach ($items as $row)
                                @include('livewire.image-scan.partials.finding-row', ['row' => $row, 'nested' => false])
                            @endforeach
                        </x-ui.table>
                    @endif
                </div>

                @if ($groupedFindingCount !== null && $items->total() > 0)
                    <p class="{{ $muted }} tabular-nums mt-3">
                        {{ trans_choice('{1} 1 finding|[2,*] :count findings', $groupedFindingCount, ['count' => number_format($groupedFindingCount)]) }}
                        in {{ trans_choice('{1} 1 package|[2,*] :count packages', $items->total(), ['count' => number_format($items->total())]) }}
                    </p>
                @endif

                <x-table-pagination :from="$items->firstItem() ?? 0" :to="$items->lastItem() ?? 0" :total="$items->total()"
                    :current-page="$items->currentPage()" :last-page="$items->lastPage()"
                    wire-target="previousPage,nextPage,perPage" previous-action="previousPage" next-action="nextPage">
                    <x-slot:pageSize>
                        <x-page-size-select model="perPage" livewire storage-key="coolify.page-size.image-scan-findings" />
                    </x-slot:pageSize>
                </x-table-pagination>

                @if ($ignoredCount > 0 && ! $showIgnored)
                    <div class="mt-3">
                        <button type="button" class="text-[12px] font-medium text-coollabs hover:underline dark:text-brand-light"
                            wire:click="$set('showIgnored', true)">{{ number_format($ignoredCount) }} ignored</button>
                    </div>
                @endif
            </x-application.settings-section>
        @endif

        @if ($canUpdate)
            @include('livewire.image-scan.partials.ignore-modal')
        @endif
    @endif
</div>
