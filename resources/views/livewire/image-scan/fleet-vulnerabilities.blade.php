@php
    $groupLabel = 'px-2 pb-1 pt-2 text-[10px] font-medium uppercase tracking-wider text-neutral-400 dark:text-fg-faint';
    $muted = 'text-[11px] text-neutral-500 dark:text-fg-faint';
    $secondary = 'truncate text-[11px] text-neutral-600 dark:text-fg-dim';
@endphp

<div class="flex w-full min-w-0 flex-col gap-6"
    x-data="{ reloadTimer: null }"
    x-init="$watch('$wire.reloadPending', (pending) => {
        if (pending && reloadTimer === null) {
            reloadTimer = setTimeout(() => { reloadTimer = null; $wire.reloadPendingResults() }, {{ \App\Livewire\ImageScan\FleetVulnerabilities::RELOAD_INTERVAL * 1000 }})
        }
    })">
    <x-slot:title>
        Security | Coolify
    </x-slot>

    <div class="min-w-0">
        <h1 class="min-w-0 text-[24px]! leading-7! font-semibold! tracking-tight!">Security</h1>
        <p class="mt-1 text-[13px] text-neutral-500 dark:text-fg-dim">
            What each resource of your team needs, from its last image scan.
        </p>
    </div>

    @if ($serversNotScanning > 0)
        @php
            $serversKey = 'coolify.image-scan.servers-not-scanning-dismissed.'.currentTeam()->id.'.'.$serversNotScanning;
        @endphp
        <div x-data="{ hidden: localStorage.getItem(@js($serversKey)) === '1' }" x-show="!hidden" x-cloak
            wire:key="servers-not-scanning-{{ $serversNotScanning }}">
            <x-callout type="info" dismissible
                :title="$serversNotScanning === 1 ? '1 server does not scan images.' : $serversNotScanning.' servers do not scan images.'"
                on-dismiss="localStorage.setItem({{ \Illuminate\Support\Js::from($serversKey) }}, '1'); hidden = true">
                <a href="{{ route('server.index') }}" {{ wireNavigate() }}
                    class="font-medium text-coollabs hover:underline dark:text-brand-light">Go to servers</a>
            </x-callout>
        </div>
    @endif

    <div class="min-w-0 overflow-hidden table-shell">
        <x-table.toolbar class="border-b border-neutral-200 p-3 dark:border-white/[0.08]">
            <x-table.search pill placeholder="Search by CVE, GHSA, or package" loading-target="search"
                wire:model.live.debounce.300ms="search" />

            <x-table.filter square :active-count="count($statuses) + count($servers) + count($projects)" reset-action="resetFilters">
                <span class="{{ $groupLabel }}">Status</span>
                @foreach ($statusOptions as $option => $optionLabel)
                    @php
                        $selected = in_array($option, $statuses, true);
                    @endphp
                    <button type="button" class="listbox-option" role="option" wire:key="status-option-{{ $option }}"
                        aria-selected="{{ $selected ? 'true' : 'false' }}"
                        wire:click="toggleStatus('{{ $option }}')">
                        <span>{{ $optionLabel }}</span>
                        <x-ui.option-check />
                    </button>
                @endforeach
                @if ($serverOptions !== [])
                    <span class="{{ $groupLabel }}">Server</span>
                    @foreach ($serverOptions as $uuid => $name)
                        @php
                            $selected = in_array($uuid, $servers, true);
                        @endphp
                        <button type="button" class="listbox-option" role="option" wire:key="server-option-{{ $uuid }}"
                            aria-selected="{{ $selected ? 'true' : 'false' }}"
                            wire:click="toggleServer({{ \Illuminate\Support\Js::from($uuid) }})">
                            <span class="truncate" title="{{ $name }}">{{ $name }}</span>
                            <x-ui.option-check />
                        </button>
                    @endforeach
                @endif
                @if ($projectOptions !== [])
                    <span class="{{ $groupLabel }}">Project</span>
                    @foreach ($projectOptions as $uuid => $name)
                        @php
                            $selected = in_array($uuid, $projects, true);
                        @endphp
                        <button type="button" class="listbox-option" role="option" wire:key="project-option-{{ $uuid }}"
                            aria-selected="{{ $selected ? 'true' : 'false' }}"
                            wire:click="toggleProject({{ \Illuminate\Support\Js::from($uuid) }})">
                            <span class="truncate" title="{{ $name }}">{{ $name }}</span>
                            <x-ui.option-check />
                        </button>
                    @endforeach
                @endif
            </x-table.filter>

            <x-image-scan.export-menu size="sm" :count="$shownCount" noun="resource" :with-ids="false" />
        </x-table.toolbar>

        <div class="relative">
            <x-table.loading target="search,toggleStatus,toggleServer,toggleProject,toggleNotChecked,resetFilters,previousPage,nextPage,gotoPage,perPage" />

            @if ($items->isEmpty())
                @if ($searching)
                    <x-empty size="sm" title="No scanned image has this vulnerability or package."
                        description="Check the ID, or search for the package name." />
                @elseif ($hasFilters)
                    <x-empty size="sm" title="No matching resources" description="Try other filters, or reset them." />
                @elseif (! $hasResources)
                    <x-empty size="sm" title="No resources yet" description="The resources of your team show here." />
                @elseif ($hidesNotChecked)
                    <x-empty size="sm" title="No resource was scanned yet"
                        description="Resources that were not scanned are hidden. Coolify scans an image when it deploys or starts it on a server that scans images." />
                @endif
            @else
                {{-- Below 1280px the Checked column hides. --}}
                <x-ui.table :framed="false" label="Resources" columns="var(--fleet-cols)"
                    class="[--fleet-cols:minmax(10rem,1.3fr)_minmax(8rem,0.9fr)_minmax(12rem,1.8fr)_minmax(7rem,0.8fr)_6.5rem] max-xl:[--fleet-cols:minmax(10rem,1.3fr)_minmax(8rem,0.9fr)_minmax(10rem,1.6fr)_minmax(7rem,0.8fr)]">
                    <x-slot:head>
                        <x-ui.table.th>Resource</x-ui.table.th>
                        <x-ui.table.th>{{ $searching ? 'Match' : 'Status' }}</x-ui.table.th>
                        <x-ui.table.th class="image-scan-fleet-action">{{ $searching ? 'State' : 'Action' }}</x-ui.table.th>
                        <x-ui.table.th class="image-scan-secondary">Server</x-ui.table.th>
                        <x-ui.table.th class="image-scan-secondary max-xl:hidden!">Checked</x-ui.table.th>
                    </x-slot:head>
                    @foreach ($items as $entry)
                        @php
                            $resource = $entry['resource'];
                            $security = $entry['security'];
                            $status = $security->status;
                            $checkedAt = $security->checkedAt ?? $entry['scans']->max('scanned_at');
                            $action = $searching ? null : \App\Services\ImageScan\TeamVulnerabilities::action($security);
                            $statusLabel = \App\Services\ImageScan\TeamVulnerabilities::statusLabel($status);
                            $badgeType = match ($status) {
                                \App\Enums\SecurityStatusType::UpdateNow => 'error',
                                \App\Enums\SecurityStatusType::UpdateAvailable => 'warning',
                                \App\Enums\SecurityStatusType::NoFix, \App\Enums\SecurityStatusType::CheckNeeded => 'neutral',
                                default => null,
                            };
                        @endphp
                        <x-ui.table.row wire:key="fleet-{{ $entry['key'] }}">
                            <x-ui.table.cell class="flex items-center gap-2">
                                <span class="flex size-5 shrink-0 items-center justify-center overflow-hidden rounded text-neutral-500 dark:text-fg-dim">
                                    <x-resource-logo :resource="$resource" icon-class="size-3.5" />
                                </span>
                                <div class="min-w-0">
                                    <div class="flex min-w-0 items-center gap-1.5">
                                        @if ($entry['link'])
                                            <a href="{{ $entry['link'] }}" {{ wireNavigate() }}
                                                class="block min-w-0 truncate text-[12px] font-medium text-neutral-950 hover:underline dark:text-fg"
                                                title="{{ $resource->name }}">{{ $resource->name }}</a>
                                        @else
                                            <span class="block min-w-0 truncate text-[12px] font-medium text-neutral-950 dark:text-fg">{{ $resource->name }}</span>
                                        @endif
                                        @if ($searching && $badgeType !== null)
                                            <x-status-badge :type="$badgeType" :label="$statusLabel" class="h-5! px-1.5! text-[10px]!" />
                                        @endif
                                    </div>
                                    <span class="block truncate {{ $muted }}"
                                        title="{{ $entry['project']?->name }} / {{ $entry['environment']?->name }}">{{ $entry['project']?->name }} / {{ $entry['environment']?->name }}</span>
                                </div>
                            </x-ui.table.cell>

                            @if ($searching)
                                @php
                                    $match = $entry['match'];
                                @endphp
                                <x-ui.table.cell label="Match" class="flex flex-wrap items-center gap-1.5">
                                    <x-image-scan.severity-badge :severity="$match['severity']" />
                                    <span class="min-w-0 truncate font-mono text-[11px] text-neutral-700 dark:text-fg"
                                        title="{{ $match['id'] }} {{ $match['package'] }} {{ $match['version'] }}">{{ $match['id'] }} · {{ $match['package'] }} {{ $match['version'] }}</span>
                                    @if ($match['more'] > 0)
                                        <span class="{{ $muted }}">+{{ number_format($match['more']) }} more</span>
                                    @endif
                                </x-ui.table.cell>
                                <x-ui.table.cell label="State" class="image-scan-fleet-action">
                                    <span class="text-[12px] text-neutral-700 dark:text-fg">{{ $stateLabels[$match['state']] }}@if ($match['state'] === 'fixed' && filled($match['fixedIn']))<span class="{{ $muted }}"> → {{ $match['fixedIn'] }}</span>@endif</span>
                                </x-ui.table.cell>
                            @else
                                @php
                                    $imagesLine = \App\Services\ImageScan\TeamVulnerabilities::imagesLine($security, $entry['images']);
                                @endphp
                                <x-ui.table.cell class="flex flex-col items-start justify-center gap-0.5">
                                    @if ($badgeType !== null)
                                        <x-status-badge :type="$badgeType" :label="$statusLabel" />
                                    @else
                                        <span class="{{ $muted }}">{{ $statusLabel }}</span>
                                    @endif
                                    @if ($imagesLine !== null)
                                        <span class="{{ $muted }} tabular-nums">{{ $imagesLine }}</span>
                                    @endif
                                </x-ui.table.cell>
                                <x-ui.table.cell class="image-scan-fleet-action">
                                    @if ($action !== null)
                                        @php
                                            $actionClass = $action['muted'] ? 'text-[12px] text-neutral-500 dark:text-fg-faint' : 'text-[12px] text-neutral-800 dark:text-fg';
                                        @endphp
                                        @if ($action['link'] && $entry['link'])
                                            <a href="{{ $entry['link'] }}#security-section" {{ wireNavigate() }}
                                                class="line-clamp-2 underline decoration-neutral-400/40 underline-offset-4 transition-colors hover:text-neutral-950 hover:decoration-current dark:decoration-white/25 dark:hover:text-fg dark:hover:decoration-current {{ $actionClass }}"
                                                title="{{ $action['text'] }}">{{ $action['text'] }}</a>
                                        @else
                                            <span class="line-clamp-2 {{ $actionClass }}">{{ $action['text'] }}</span>
                                        @endif
                                    @endif
                                </x-ui.table.cell>
                            @endif

                            <x-ui.table.cell label="Server" class="image-scan-secondary">
                                <span class="block {{ $secondary }}" title="{{ $entry['server']?->name }}">{{ $entry['server']?->name }}</span>
                            </x-ui.table.cell>
                            <x-ui.table.cell label="Checked" class="image-scan-secondary max-xl:hidden!">
                                <span class="{{ $muted }}" @if ($checkedAt) title="{{ $checkedAt->toDayDateTimeString() }}" @endif>{{ $checkedAt?->diffForHumans() }}</span>
                            </x-ui.table.cell>
                        </x-ui.table.row>
                    @endforeach
                </x-ui.table>
            @endif
        </div>

        <x-table-pagination :from="$items->firstItem() ?? 0" :to="$items->lastItem() ?? 0" :total="$items->total()"
            :current-page="$items->currentPage()" :last-page="$items->lastPage()"
            wire-target="previousPage,nextPage,perPage" previous-action="previousPage" next-action="nextPage">
            <x-slot:pageSize>
                <x-page-size-select model="perPage" livewire storage-key="coolify.page-size.image-scan-fleet" :selected="$perPage" />
            </x-slot:pageSize>
        </x-table-pagination>

        @if ($searchCapped)
            <div class="border-t border-neutral-200 px-4 py-2.5 text-[12px] text-neutral-500 dark:border-white/[0.08] dark:text-fg-faint">
                Only the first {{ \App\Services\ImageScan\TeamVulnerabilities::MAX_DECODED_SCANS }} images with a match were searched. Filter by server or project to see the rest.
            </div>
        @endif
        @if ($notScannedLine)
            <div class="border-t border-neutral-200 px-4 py-2.5 text-[12px] text-neutral-500 dark:border-white/[0.08] dark:text-fg-faint">
                {{ $notScannedLine }}
                @if ($notCheckedToggle !== null)
                    <button type="button" wire:click="toggleNotChecked"
                        class="font-medium text-neutral-700 underline decoration-neutral-400/40 underline-offset-4 transition-colors hover:text-neutral-950 hover:decoration-current dark:text-fg-dim dark:decoration-white/25 dark:hover:text-fg">{{ $notCheckedToggle }}</button>
                @endif
            </div>
        @endif
    </div>
</div>
