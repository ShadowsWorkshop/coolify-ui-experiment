<div>
    {{-- Security › Vulnerabilities of a server: what to do first (Action required), then one row per vulnerability, of a
         system package or of a Docker image, with a Show filter, its fix, Update or Open, and details as Recent activity. --}}
    <x-process-dialog @startupdate.window="processDialogOpen = true" closeWithX size="xl">
        <x-slot:title>Package Update Logs</x-slot:title>
        <x-slot:content>
            <div class="flex h-full min-h-0 flex-col">
                <livewire:activity-monitor fullHeight />
            </div>
        </x-slot:content>
    </x-process-dialog>
    @php
        $hostSummary = $hostScan?->summary;
        $canUpdate = auth()->user()?->can('update', $server) ?? false;
        $rebootItem = collect($attention['items'])->contains('key', 'vuln-reboot');
    @endphp

    @if (! $hostScanAvailable && ! $hostScan)
        <x-ui.section id="server-host-vulnerabilities-section" title="Vulnerabilities">
            <x-ui.empty size="sm" icon="shield-alert" title="The scanner is off for {{ $server->name }}."
                description="Turn on the scanner to check the system and the Docker images of this server.">
                <x-slot:actions>
                    <x-ui.button size="sm" :href="route('server.security.scanner', ['server_uuid' => $server->uuid])" navigate>Open Scanner <x-reicon name="arrow-right" class="size-3.5" /></x-ui.button>
                </x-slot:actions>
            </x-ui.empty>
        </x-ui.section>
    @else
    <div class="flex flex-col gap-6" @if ($hostScanRunning) wire:poll.10s="loadResult" @endif>
        {{-- The reboot of the server, opened by the reboot item of Action required. --}}
        @if ($rebootItem && $canUpdate)
            <div class="hidden" aria-hidden="true">
                <x-modal-confirmation title="Reboot server?" buttonTitle="Reboot server" submitAction="rebootServer"
                    warningMessage="The containers on this server stop until the server is back." :actions="[
                        'The server reboots in a few seconds and starts the fixed kernel.',
                        'All containers on this server stop, and the containers with a restart policy start again after the reboot.',
                        'The server is not reachable for a few minutes.',
                    ]"
                    confirmationText="{{ $server->name }}" confirmationLabel="Enter the server name to confirm"
                    shortConfirmationLabel="Server name" :confirmWithPassword="false" step2ButtonText="Reboot server">
                    <x-slot:trigger>
                        <x-ui.button id="server-vulns-reboot-trigger">Reboot server</x-ui.button>
                    </x-slot:trigger>
                </x-modal-confirmation>
            </div>
        @endif

        <x-server.attention id="server-vulns-attention-section"
            info="What to do about the vulnerabilities of this server, most urgent first. An item that you ignore here is also ignored on the server Overview."
            :items="$attention['items']" :ignored="$attention['ignored']" :can-update="$canUpdate"
            storage-key="coolify.page-size.server-vulns-attention" empty-title="Nothing to do"
            empty-testid="server-vulns-all-good" />

        {{-- a. Summary: the numbers, the time of the last scan, and Scan now. --}}
        <x-ui.section id="server-vulns-summary-section" title="Summary"
            info="Known vulnerabilities in the system packages of this server and in the Docker images that run on it. Coolify checks the system every day and after a package update, and an image when it deploys. Vulnerabilities that the distribution does not fix are not shown.">
            <x-slot:actions>
                @if ($hostScanRunning)
                    <span class="inline-flex items-center gap-1.5 text-xs text-neutral-500 dark:text-fg-dim">
                        <x-ui.progress variant="spinner" size="sm" inline /> Scanning…
                    </span>
                @elseif ($hostScan?->scanned_at)
                    <span class="text-xs text-neutral-500 dark:text-fg-dim" title="{{ $hostScan->scanned_at->toDayDateTimeString() }}">Scanned {{ $hostScan->scanned_at->diffForHumans() }}</span>
                @endif
                @if ($hostScanAvailable && $canUpdate)
                    <x-ui.button size="sm" wire:click="scanHostPackages" loading-target="scanHostPackages" :disabled="$hostScanRunning">
                        <x-reicon name="refresh" class="size-3.5" />
                        Scan now
                    </x-ui.button>
                @endif
            </x-slot:actions>

            @if (! $hostScan?->scanned_at && ! $hasRows)
                <x-ui.empty size="sm" icon="refresh" :title="$hostScanRunning ? 'Scanning the system packages…' : 'Not scanned yet'"
                    :description="$hostScanRunning ? 'This can take a few minutes.' : 'Coolify scans the system every day, and each Docker image when it deploys. Scan now to see the system at once.'" />
            @elseif (! $hasRows)
                <x-ui.notice variant="row" tone="success" icon="check-circle" title="No relevant vulnerabilities"
                    detail="The system packages and the Docker images have no critical, high, or known-exploit vulnerabilities." data-testid="server-vulns-none" />
            @else
                @php
                    // Label, value, x-reicon name: the count of the Show filter that a click sets (the same number as in the dropdown).
                    $count = fn (int $n) => $n === 0 ? 'None' : $n.' '.Str::plural('vulnerability', $n);
                    // Label, value, x-reicon name, the Show filter that the tile sets.
                    $statTiles = [
                        ['In the system', $count($showCounts['system']), 'servers', 'system'],
                        ['In Docker images', $count($showCounts['images']), 'docker', 'images'],
                        ['Critical', $count($showCounts['critical']), 'hexagon-alert', 'critical'],
                        ['Exploit risk', $count($showCounts['exploit']), 'siren', 'exploit'],
                        ['Fix available', $count($showCounts['fix']), 'bandage', 'fix'],
                    ];
                @endphp
                {{-- The numbers as the cards of System information (server General): an icon chip, the label, the value. A
                     click shows those vulnerabilities in the list (again: all). --}}
                <div class="@container min-w-0" data-vuln-stats>
                    <dl class="grid min-w-0 grid-cols-2 gap-2 @min-[60rem]:grid-cols-5">
                        @foreach ($statTiles as [$tileLabel, $tileValue, $tileIcon, $tileShow])
                            <button type="button" wire:click="$set('show', '{{ $show === $tileShow ? 'all' : $tileShow }}')"
                                x-on:click="$nextTick(() => document.getElementById('server-host-vulnerabilities-section')?.scrollIntoView({ behavior: 'smooth', block: 'start' }))"
                                aria-pressed="{{ $show === $tileShow ? 'true' : 'false' }}" title="Show these in the list"
                                @class([
                                    'flex min-w-0 cursor-pointer items-center gap-3 rounded-xl border bg-neutral-50 p-3 text-left transition-colors hover:border-neutral-300 dark:bg-white/[0.04] dark:hover:border-white/[0.14]',
                                    'border-coollabs dark:border-brand-light' => $show === $tileShow,
                                    'border-neutral-200 dark:border-white/[0.07]' => $show !== $tileShow,
                                ])
                                data-vuln-stat="{{ $tileShow }}">
                                <span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-neutral-500/10 text-neutral-500 dark:text-fg-dim" aria-hidden="true">
                                    <x-reicon :name="$tileIcon" class="size-[18px]" />
                                </span>
                                <span class="min-w-0 flex-1">
                                    <dt class="block truncate text-[13px] font-medium text-neutral-950 dark:text-fg">{{ $tileLabel }}</dt>
                                    <dd class="mt-0.5 truncate text-[12px] text-neutral-500 dark:text-fg-dim">{{ $tileValue }}</dd>
                                </span>
                            </button>
                        @endforeach
                    </dl>
                </div>
            @endif
        </x-ui.section>

        {{-- b. The list: search, View, Show, Export, and the table. --}}
        @if ($hasRows)
        <x-ui.section id="server-host-vulnerabilities-section" title="Vulnerabilities"
            info="A row for each CVE in the system and in each app (Split by app), or one row for each CVE (Merge same CVEs). Click a row for the packages, the fixed versions and the advisory.">
                <x-slot:actions>
                    <x-table.search pill placeholder="Search by ID, package or resource" loading-target="search" maxlength="100"
                        wire:model.live.debounce.300ms="search" />
                    <x-ui.select id="view" live size="sm" aria-label="View"
                        :options="[['value' => 'rows', 'label' => 'Split by app', 'description' => 'The system and each app get their own row'], ['value' => 'cves', 'label' => 'Merge same CVEs', 'description' => 'One row for each CVE, for the system and all apps']]" />
                    <x-ui.select id="show" live size="sm" aria-label="Show"
                        :options="collect(\App\Livewire\Server\Security\HostVulnerabilities::SHOW)->map(fn ($label, $value) => ['value' => $value, 'label' => $label.' ('.$showCounts[$value].')'])->values()->all()" />
                    <x-image-scan.export-menu size="sm" :count="$shownCount" />
                </x-slot:actions>

                @if ($shownHostFindings->isEmpty())
                    <x-ui.empty size="sm" title="No matching vulnerabilities" icon="search"
                        :description="trim($search) !== '' ? 'Try another ID, package or resource, or clear the search.' : 'No vulnerability of this kind.'" />
                @else
                    <x-ui.table label="Vulnerabilities" class="transition-opacity"
                        columns="minmax(13rem,1.5fr) 8.5rem minmax(10rem,1fr) 6rem minmax(9.5rem,0.9fr)"
                        wire:loading.class="opacity-50 pointer-events-none" wire:target="show,view,search,previousPage,nextPage,perPage,sortFindings">
                        <x-slot:head>
                            <x-ui.table.th class="pl-5"><x-ui.table.sort label="Vulnerability" asc="vulnerability_asc" desc="vulnerability_desc" action="sortFindings" :current="$sortBy" /></x-ui.table.th>
                            <x-ui.table.th>Type</x-ui.table.th>
                            <x-ui.table.th><x-ui.table.sort label="Package" asc="package_asc" desc="package_desc" action="sortFindings" :current="$sortBy" /></x-ui.table.th>
                            <x-ui.table.th><x-ui.table.sort label="Severity" asc="severity_asc" desc="severity_desc" first="desc" action="sortFindings" :current="$sortBy" /></x-ui.table.th>
                            <x-ui.table.th>Fix</x-ui.table.th>
                        </x-slot:head>
                        @foreach ($shownHostFindings as $group)
                            @php
                                $first = $group[0];
                                $finding = $first['finding'];
                                $types = collect($group)->pluck('type')->unique();
                                $isImage = $types->count() === 1 && $first['type'] === 'image';
                                $places = collect($group)->map(fn ($row) => $row['type'] === 'image' ? $row['where'] : 'system')->unique();
                                $systemRows = collect($group)->where('type', 'system');
                                $findings = collect($group)->pluck('finding');
                                $packages = $findings->pluck('package')->unique()->values();
                                $signal = $findings->map(fn ($f) => \App\Services\ImageScan\SecurityRules::exploitSignal($f))->filter()->sortBy(fn ($s) => $s === \App\Services\ImageScan\SecurityRules::EXPLOITED ? 0 : 1)->first();
                                $fixingUpdates = $systemRows->isEmpty() ? [] : $systemRows->pluck('finding')->flatMap(fn ($f) => \App\Actions\Server\CheckUpdates::isOtherKernelPackage($f->package, $f->version, $runningKernel) ? [] : \App\Actions\Server\CheckUpdates::fixingUpdates($f->package, $result))->unique('package')->values()->all();
                                $updateRiskLabels = collect($fixingUpdates)->pluck('risk')->filter()->unique()->map(fn ($risk) => \App\Actions\Server\CheckUpdates::RISK_LABELS[$risk] ?? null)->filter()->values()->all();
                                $kernelStatuses = $systemRows->pluck('finding')->map(fn ($f) => \App\Actions\Server\CheckUpdates::kernelStatus($f->package, $f->version, $f->fixedIn, $result))->filter()->unique();
                                $isOtherKernel = $types->count() === 1 && ! $isImage && $findings->every(fn ($f) => \App\Actions\Server\CheckUpdates::isOtherKernelPackage($f->package, $f->version, $runningKernel));
                                $fixedIn = $findings->pluck('fixedIn')->filter()->unique()->values();
                                $advisoryUrl = \App\Services\ImageScan\ResourceScans::advisoryUrl($finding->displayId);
                                $likelihood = \App\Services\ImageScan\ResourceScans::exploitLikelihood($finding->epss);
                                $aliases = array_values(array_filter($finding->aliases, fn (string $alias) => $alias !== $finding->displayId));
                            @endphp
                            <x-ui.table.row wire:key="vuln-{{ md5($first['type'].'|'.$first['where'].'|'.($finding->displayId ?: $finding->id)) }}" data-vulnerability="{{ $finding->displayId }}" data-type="{{ $first['type'] }}">
                                <x-ui.table.cell class="relative flex min-w-0 flex-col justify-center pl-5">
                                    <x-reicon name="chevron-down" ::class="open ? 'opacity-70' : '-rotate-90 opacity-30'" class="absolute top-1/2 left-0 size-3 -translate-y-1/2 transition" />
                                    <span class="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1">
                                        <span class="shrink-0 text-[12.5px] font-medium text-neutral-950 dark:text-fg">{{ $finding->displayId }}</span>
                                        @if ($signal === \App\Services\ImageScan\SecurityRules::EXPLOITED)
                                            <x-ui.badge variant="tag" tone="error">Known exploit</x-ui.badge>
                                        @elseif ($signal === \App\Services\ImageScan\SecurityRules::LIKELY)
                                            <x-ui.badge variant="tag" tone="warning">Exploit likely</x-ui.badge>
                                        @endif
                                    </span>
                                    @if (filled($finding->title))
                                        <span class="mt-0.5 truncate text-[11.5px] text-neutral-500 dark:text-fg-faint">{{ $finding->title }}</span>
                                    @endif
                                </x-ui.table.cell>
                                <x-ui.table.cell label="Type" class="flex min-w-0 items-center gap-1.5 text-[12px] text-neutral-600 dark:text-fg-dim">
                                    <x-reicon :name="$types->count() > 1 ? 'layers' : ($isImage ? 'docker' : 'servers')" class="size-4 shrink-0 opacity-70" />
                                    <span class="truncate">{{ $types->count() > 1 ? 'System and image' : ($isImage ? 'Docker image' : 'System package') }}</span>
                                </x-ui.table.cell>
                                <x-ui.table.cell label="Package" class="flex min-w-0 flex-col justify-center">
                                    <span class="min-w-0 truncate font-mono text-[12.5px] text-neutral-950 dark:text-fg" title="{{ $packages->implode(', ') }}">{{ $packages->first() }}</span>
                                    @if ($places->count() > 1)
                                        <span class="mt-0.5 truncate text-[11.5px] text-neutral-500 dark:text-fg-faint" title="{{ $places->map(fn ($place) => $place === 'system' ? 'the system' : $place)->implode(', ') }}">in {{ collect([$places->contains('system') ? 'the system' : null, ($apps = $places->reject(fn ($place) => $place === 'system')->count()) > 0 ? $apps.' '.Str::plural('app', $apps) : null])->filter()->implode(' and ') }}</span>
                                    @elseif ($isImage)
                                        <span class="mt-0.5 truncate text-[11.5px] text-neutral-500 dark:text-fg-faint" title="{{ $first['image'] }}">in {{ $first['where'] }}</span>
                                    @elseif ($packages->count() > 1)
                                        <span class="mt-0.5 text-[11.5px] text-neutral-500 dark:text-fg-faint">and {{ $packages->count() - 1 }} more</span>
                                    @endif
                                </x-ui.table.cell>
                                <x-ui.table.cell label="Severity" class="flex items-center">
                                    <x-ui.badge variant="tag" dot :tone="['critical' => 'error', 'high' => 'warning', 'medium' => 'info'][$finding->severity] ?? 'neutral'">{{ ucfirst($finding->severity) }}</x-ui.badge>
                                </x-ui.table.cell>
                                <x-ui.table.cell label="Fix" class="flex min-w-0 items-center gap-2 text-[12.5px]">
                                    @if ($kernelStatuses->contains('fixed_after_reboot'))
                                        <span class="size-1.5 shrink-0 rounded-full bg-warning" aria-hidden="true"></span>
                                        <span class="truncate text-neutral-700 dark:text-fg">Fixed after a reboot</span>
                                    @elseif ($isOtherKernel)
                                        <span class="size-1.5 shrink-0 rounded-full bg-neutral-400" aria-hidden="true"></span>
                                        <span class="truncate text-neutral-700 dark:text-fg">Kernel not running</span>
                                    @elseif ($fixingUpdates !== [])
                                        <span class="size-1.5 shrink-0 rounded-full bg-success" aria-hidden="true"></span>
                                        <span class="truncate text-neutral-700 dark:text-fg">Update available</span>
                                    @elseif ($fixedIn->isNotEmpty())
                                        <span class="size-1.5 shrink-0 rounded-full bg-success" aria-hidden="true"></span>
                                        <span class="truncate text-neutral-700 dark:text-fg">{{ $isImage ? 'Fixed in a newer image' : 'Fixed in a newer version' }}</span>
                                    @else
                                        <span class="truncate text-neutral-500 dark:text-fg-faint">No fix yet</span>
                                    @endif
                                </x-ui.table.cell>
                                <x-slot:details>
                                    {{-- As the details of Recent activity on the server Overview: a card under the row. --}}
                                    <div class="col-start-1 col-end-[-1] min-w-0 pt-1 pr-4 pb-4 pl-5" data-vulnerability-details>
                                        <div class="w-fit max-w-full min-w-[28rem] overflow-hidden rounded-lg border border-neutral-200 dark:border-white/[0.07]">
                                            @if (filled($finding->summary ?: $finding->title))
                                                <div class="border-b border-neutral-100 px-4 py-3 last:border-b-0 dark:border-white/[0.05]">
                                                    <p class="mb-1.5 text-[11px] font-medium text-neutral-500 dark:text-fg-dim">What it is</p>
                                                    <p class="text-[13px] leading-6 break-words text-neutral-800 dark:text-fg">{{ $finding->summary ?: $finding->title }}</p>
                                                </div>
                                            @endif
                                            {{-- The packages: where each is, the installed version, the version with the fix. --}}
                                            <div class="border-b border-neutral-100 px-4 py-3 last:border-b-0 dark:border-white/[0.05]">
                                                <p class="mb-1 text-[11px] font-medium text-neutral-500 dark:text-fg-dim">{{ Str::plural('Package', $findings->count()) }}</p>
                                                {{-- The shared table, as the list above (grid, its header and rows). --}}
                                                <x-ui.table label="Packages of {{ $finding->displayId }}"
                                                    columns="minmax(10rem,1.2fr) minmax(8rem,1fr) minmax(8rem,1fr)">
                                                    <x-slot:head>
                                                        <x-ui.table.th>Package</x-ui.table.th>
                                                        <x-ui.table.th>Installed</x-ui.table.th>
                                                        <x-ui.table.th>Fixed in</x-ui.table.th>
                                                    </x-slot:head>
                                                    @foreach ($group as $groupRow)
                                                        @php $item = $groupRow['finding']; @endphp
                                                        <x-ui.table.row>
                                                            <x-ui.table.cell label="Package" class="flex min-w-0 items-center">
                                                                <span class="min-w-0 truncate font-mono text-[12.5px] text-neutral-950 dark:text-fg">{{ $item->package }}</span>
                                                            </x-ui.table.cell>
                                                            <x-ui.table.cell label="Installed" class="flex min-w-0 items-center font-mono text-[12px]">
                                                                <span class="min-w-0 truncate text-neutral-700 dark:text-fg">{{ $item->version }}</span>
                                                            </x-ui.table.cell>
                                                            <x-ui.table.cell label="Fixed in" class="flex min-w-0 items-center font-mono text-[12px]">
                                                                @if ($item->fixedIn)
                                                                    <span class="min-w-0 truncate text-neutral-900 dark:text-fg">{{ $item->fixedIn }}</span>
                                                                @else
                                                                    <span class="truncate font-sans text-neutral-500 dark:text-fg-faint">No fix yet</span>
                                                                @endif
                                                            </x-ui.table.cell>
                                                        </x-ui.table.row>
                                                    @endforeach
                                                </x-ui.table>
                                            </div>
                                            @php
                                                $exploitText = $finding->kev
                                                    ? 'A working exploit is known (CISA list). It makes an attack easier; it does not mean that this server was attacked.'
                                                    : ($likelihood !== null ? 'No known exploit yet. Chance that one comes out: '.$likelihood.'.' : null);
                                            @endphp
                                            @if ($exploitText)
                                                <div class="border-b border-neutral-100 px-4 py-3 last:border-b-0 dark:border-white/[0.05]">
                                                    <p class="mb-1.5 text-[11px] font-medium text-neutral-500 dark:text-fg-dim">Exploit</p>
                                                    <p class="text-[13px] leading-6 break-words text-neutral-800 dark:text-fg">{{ $exploitText }}</p>
                                                </div>
                                            @endif
                                            @php
                                                $facts = array_values(array_filter([
                                                    $fixingUpdates !== [] ? ['Update', collect($fixingUpdates)->map(fn ($u) => data_get($u, 'package').' '.data_get($u, 'new_version'))->implode("\n").($updateRiskLabels !== [] ? "\n".implode('. ', $updateRiskLabels).'.' : '')] : null,
                                                    $kernelStatuses->contains('fixed_after_reboot') ? ['Kernel', 'The server runs kernel '.$runningKernel.'. The kernel that starts after a reboot has the fix.'] : null,
                                                    $isOtherKernel ? ['Kernel', 'No risk now: the server does not run this kernel (it runs '.$runningKernel.').'] : null,
                                                    $types->contains('image') ? ['Fix in images', $fixedIn->isNotEmpty() ? 'Rebuild or update the image so that it has the fixed version.' : 'No fixed version yet.'] : null,
                                                    $finding->cvssScore !== null ? ['CVSS score', number_format($finding->cvssScore, 1).' of 10'] : null,
                                                    $aliases !== [] ? ['Also known as', implode(', ', $aliases)] : null,
                                                ]));
                                            @endphp
                                            @if ($facts !== [])
                                                <dl class="grid gap-x-4 gap-y-1.5 border-b border-neutral-100 px-4 py-3 text-[12px] last:border-b-0 dark:border-white/[0.05]" style="grid-template-columns: 7rem minmax(0, 1fr)">
                                                    @foreach ($facts as [$factLabel, $factValue])
                                                        <dt class="text-neutral-500 dark:text-fg-dim">{{ $factLabel }}</dt>
                                                        <dd class="break-words whitespace-pre-line text-neutral-800 dark:text-fg">{{ $factValue }}</dd>
                                                    @endforeach
                                                </dl>
                                            @endif
                                            {{-- Where and when, with the advisory. --}}
                                            <div class="flex flex-wrap items-center gap-x-4 gap-y-1 bg-neutral-50 px-4 py-2 text-[11px] text-neutral-500 dark:bg-white/[0.02] dark:text-fg-dim">
                                                <span class="inline-flex items-center gap-1.5"><x-reicon :name="$isImage ? 'docker' : 'servers'" class="size-4" />{{ $isImage ? $first['where'] : $server->name }}{{ $places->count() > 1 ? ' and '.($places->count() - 1).' more' : '' }}</span>
                                                @if ($systemRows->isNotEmpty() && $hostScan?->scanned_at)
                                                    <span class="inline-flex items-center gap-1.5"><x-reicon name="calendar" class="size-4" />Scanned {{ $hostScan->scanned_at->diffForHumans() }}</span>
                                                @endif
                                                @if ($advisoryUrl !== null)
                                                    <a href="{{ $advisoryUrl }}" target="_blank" rel="noopener noreferrer" class="ml-auto font-medium text-neutral-800 hover:underline dark:text-fg">Open advisory ↗</a>
                                                @endif
                                            </div>
                                        </div>
                                    </div>
                                </x-slot:details>
                            </x-ui.table.row>
                        @endforeach
                        <x-slot:footer>
                            <x-table-pagination :from="$shownHostFindings->firstItem() ?? 0" :to="$shownHostFindings->lastItem() ?? 0"
                                :total="$shownHostFindings->total()" :current-page="$shownHostFindings->currentPage()"
                                :last-page="$shownHostFindings->lastPage()" wire-target="previousPage,nextPage,perPage"
                                previous-action="previousPage" next-action="nextPage">
                                <x-slot:pageSize>
                                    <x-page-size-select model="perPage" livewire storage-key="coolify.page-size.server-host-vulnerabilities" />
                                </x-slot:pageSize>
                            </x-table-pagination>
                        </x-slot:footer>
                    </x-ui.table>
                @endif

                @if ($otherKernelCount > 0 || $hostScan?->findings_truncated)
                    <p class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-1 text-[12px] text-neutral-500 dark:text-fg-faint">
                        @if ($hostScan?->findings_truncated)
                            <span>The list shows the most important system vulnerabilities of a larger result.</span>
                        @endif
                        @if ($otherKernelCount > 0)
                            <span>{{ $otherKernelCount }} {{ Str::plural('vulnerability', $otherKernelCount) }} in installed kernels that do not run are {{ $showOtherKernels ? 'shown' : 'hidden' }}.</span>
                            <x-ui.button variant="none" wire:click="$toggle('showOtherKernels')" class="cursor-pointer font-medium underline underline-offset-4">{{ $showOtherKernels ? 'Hide' : 'Show' }}</x-ui.button>
                            @if ($hasOldKernels && $canUpdate)
                                <x-server.remove-unused-packages-button :packageManager="data_get($result, 'package_manager')" buttonTitle="Remove old kernels" />
                            @endif
                        @endif
                    </p>
                @endif
        </x-ui.section>
        @endif
    </div>
    @endif
</div>
