<div>
    <x-slot:title>
        {{ data_get_str($server, 'name')->limit(10) }} > Updates | Coolify
    </x-slot>

    <livewire:server.navbar :server="$server" />

    <x-process-dialog @startupdate.window="processDialogOpen = true" closeWithX size="xl">
        <x-slot:title>Package Update Logs</x-slot:title>
        <x-slot:content>
            <div class="flex h-full min-h-0 flex-col">
                <livewire:activity-monitor fullHeight />
            </div>
        </x-slot:content>
    </x-process-dialog>

    @php
        $totalUpdates = count($updates);
        $heldCount = count(data_get($result, 'held_updates', []));
        $packageManager = data_get($result, 'package_manager');
        $checkedAt = $server->settings->patch_checked_at;
        $fullUpgradeOnly = in_array($packageManager, \App\Actions\Server\CheckUpdates::FULL_UPGRADE_ONLY, true);
        $rebootRequired = data_get($result, 'reboot_required') === true;
        $rebootPackages = data_get($result, 'reboot_packages', []);
        $canUpdate = auth()->user()?->can('update', $server) ?? false;
        $canSelect = ! $fullUpgradeOnly && $canUpdate;
        $impactLabels = \App\Actions\Server\CheckUpdates::IMPACT_LABELS;
        $canRemoveUnused = \App\Actions\Server\RemoveUnusedPackages::supports($packageManager);
        // "openssh-server, openssh-sftp-server" or "curl, git and 9 more".
        $names = function (array $packages, int $shown = 2): string {
            $rest = count($packages) - $shown;

            return implode(', ', array_slice($packages, 0, $shown)).($rest > 0 ? ' and '.$rest.' more' : '');
        };
    @endphp

    <div
        class="server-settings-workspace application-settings-workspace mt-4 grid w-full max-w-none min-w-0 gap-8 lg:mt-0 xl:grid-cols-[210px_minmax(0,1fr)] xl:gap-8">
        <x-server.sidebar :server="$server" activeMenu="security" activeSubMenu="patches" />

    <div class="application-settings-form flex w-full min-w-0 flex-col gap-6">
        @if (! $server->isFunctional())
            <x-ui.empty size="sm" icon="shield-alert" title="Coolify cannot reach {{ $server->name }}."
                description="Updates run commands on the server. Validate the server first." />
        @else

        {{-- The reboot of the server: its dialog, opened by the Reboot needed item of Action required. --}}
        @if ($rebootRequired && $canUpdate)
            <div class="hidden" aria-hidden="true">
                <x-modal-confirmation title="Reboot server?" buttonTitle="Reboot server"
                    submitAction="rebootServer"
                    warningMessage="The containers on this server stop until the server is back." :actions="[
                        'The server reboots in a few seconds.',
                        'All containers on this server stop, and the containers with a restart policy start again after the reboot.',
                        'The server is not reachable for a few minutes.',
                    ]"
                    confirmationText="{{ $server->name }}"
                    confirmationLabel="Enter the server name to confirm"
                    shortConfirmationLabel="Server name" :confirmWithPassword="false"
                    step2ButtonText="Reboot server">
                    <x-slot:trigger>
                        <x-ui.button id="server-updates-reboot-trigger">Reboot server</x-ui.button>
                    </x-slot:trigger>
                </x-modal-confirmation>
            </div>
        @endif

        {{-- a. Action required: what to do about the updates, the list of the server Overview (shared component,
             with Ignore). Reboot and Check now are buttons, the others link to their place. --}}
        <x-server.attention id="server-updates-attention-section"
            info="What to do about the updates of this server, most urgent first. An item that you ignore here is also ignored on the server Overview."
            :items="$attention['items']" :ignored="$attention['ignored']" :can-update="$canUpdate"
            storage-key="coolify.page-size.server-updates-attention" empty-title="Nothing to do"
            empty-testid="server-updates-all-good" />

        {{-- b. Available updates: the list, and the buttons to check and to update. --}}
        <div @if ($checking) wire:poll.10s="loadResult" @endif>
        <x-ui.section id="server-available-updates-section" title="Available updates"
            info="Operating system packages with a newer version, read with the package manager of the server ({{ $packageManager ?? 'apt, dnf, zypper, pacman or apk' }}). Select packages to update only those; Impact says what an update restarts.">
            <x-slot:actions>
                @if ($checking)
                    <span class="inline-flex items-center gap-1.5 text-xs text-neutral-500 dark:text-fg-dim">
                        <x-ui.progress variant="spinner" size="sm" inline /> Checking…
                    </span>
                @elseif ($checkedAt)
                    <span class="text-xs text-neutral-500 dark:text-fg-dim" title="{{ $checkedAt->toDayDateTimeString() }}">Checked {{ $checkedAt->diffForHumans() }}</span>
                @endif
                {{-- The list controls, only when the list shows (as the body below). --}}
                @if (! $error && $checkedAt && ($totalUpdates > 0 || $heldCount > 0))
                    <x-table.search pill placeholder="Search packages" loading-target="search" maxlength="100"
                        wire:model.live.debounce.300ms="search" />
                    <x-ui.select id="kind" live size="sm" aria-label="Show"
                        :options="collect(\App\Livewire\Server\Security\Patches::KINDS)->map(fn ($label, $value) => ['value' => $value, 'label' => $label.' ('.$counts[$value].')'])->values()->all()" />
                    @if ($selectedPackages !== [])
                        <x-ui.button size="sm" variant="ghost" wire:click="$set('selectedPackages', [])">Clear selection</x-ui.button>
                    @endif
                @endif
                @if ($canUpdate)
                    <x-ui.button size="sm" wire:click="checkForUpdates" loading-target="checkForUpdates" :disabled="$checking">
                        <x-reicon name="refresh" class="size-3.5" />
                        Check now
                    </x-ui.button>
                    @if (! $checking && ! $error && $totalUpdates > 0)
                        @php
                            $planCount = count($plan['packages']);
                            $planActions = array_values(array_filter([
                                $plan['mode'] === 'all'
                                    ? 'Coolify updates all '.$planCount.' '.Str::plural('package', $planCount).($plan['security'] > 0 ? ', '.$plan['security'].' with security fixes' : '').'.'
                                    : 'Coolify updates '.implode(', ', $plan['packages']).'.',
                                isset($plan['restarts']['docker']) ? 'Docker restarts: every container on this server stops and starts again.' : null,
                                isset($plan['restarts']['ssh']) ? 'The SSH server restarts. Open SSH sessions and the connection of Coolify stay.' : null,
                                isset($plan['restarts']['services']) ? 'Core system services restart ('.implode(', ', $plan['restarts']['services']).'). Containers keep running.' : null,
                                $plan['reboot'] !== [] ? 'The server needs a reboot to apply '.implode(', ', $plan['reboot']).'. Coolify does not reboot it.' : null,
                                $plan['restarts'] === [] && $plan['reboot'] === [] ? 'Nothing restarts, and no reboot is needed.' : null,
                            ]));
                        @endphp
                        {{-- The dialog has wire:ignore; a new key renders it again when the selection changes. --}}
                        <div wire:key="update-plan-{{ md5($plan['mode'].implode(',', $plan['packages'])) }}">
                            <x-modal-confirmation :title="$plan['mode'] === 'all' ? 'Update all packages?' : 'Update the selected packages?'"
                                :submitAction="$plan['mode'] === 'all' ? 'updateAllPackages' : 'updateSelectedPackages'" :actions="$planActions"
                                warningMessage="Coolify cannot roll back a package update. The log of the update opens when it starts."
                                :confirmWithText="false" :confirmWithPassword="false" step2ButtonText="Update">
                                <x-slot:trigger>
                                    <x-ui.button size="sm" variant="primary">{{ $plan['mode'] === 'all' ? 'Update all' : 'Update '.$planCount.' selected' }}</x-ui.button>
                                </x-slot:trigger>
                            </x-modal-confirmation>
                        </div>
                    @endif
                @endif
            </x-slot:actions>

            @if ($error)
                <x-ui.notice tone="danger" title="Could not check for updates">{{ $error }}</x-ui.notice>
            @elseif (! $checkedAt)
                <x-ui.empty size="sm" icon="refresh" :title="$checking ? 'Checking for updates…' : 'Not checked yet'"
                    :description="$checking ? 'Coolify reads the installed packages. This can take a few minutes.' : 'Coolify checks for updates on its schedule (see Automation). Check now to see them at once.'" />
            @elseif ($totalUpdates === 0 && $heldCount === 0)
                <x-ui.notice variant="row" tone="success" icon="check-circle" title="The server is up to date"
                    detail="No package has a newer version." data-testid="server-updates-up-to-date" />
            @else
                @if ($totalUpdates === 0)
                    {{-- Only held back updates: nothing that Coolify can update. --}}
                    <x-ui.notice variant="row" tone="success" icon="check-circle" title="Nothing to update" class="mb-4"
                        :detail="$heldCount.' '.Str::plural('update', $heldCount).' '.($heldCount === 1 ? 'is' : 'are').' held back on the server. The list shows why.'" />
                @endif
                @if ($fullUpgradeOnly)
                    <p class="mb-3 text-[12.5px] text-neutral-500 dark:text-fg-dim">Arch Linux supports only a full upgrade, so all packages update together.</p>
                @endif
                @if ($shownUpdates->isEmpty())
                    <x-ui.empty size="sm" title="No matching updates" icon="search"
                        :description="trim($search) !== '' ? 'Try another package name, or clear the search.' : 'No update of this kind.'" />
                @else
                    <x-ui.table label="Package updates" class="transition-opacity"
                        columns="1.25rem minmax(9rem,1fr) 5.5rem minmax(17rem,1.9fr) minmax(8.5rem,0.9fr) 6.75rem"
                        wire:loading.class="opacity-50 pointer-events-none" wire:target="kind,search,previousPage,nextPage,perPage,toggleAllPackages,updatePackage">
                        <x-slot:head>
                            <x-ui.table.th>
                                @if ($canSelect)
                                    <x-ui.checkbox wire:click="toggleAllPackages" :checked="$allMatchingSelected"
                                        aria-label="Select all shown packages" wire:loading.attr="disabled" />
                                @endif
                            </x-ui.table.th>
                            <x-ui.table.th>Package</x-ui.table.th>
                            <x-ui.table.th>Type</x-ui.table.th>
                            <x-ui.table.th>Version</x-ui.table.th>
                            <x-ui.table.th>Impact</x-ui.table.th>
                            <x-ui.table.th align="right"><span class="sr-only">Actions</span></x-ui.table.th>
                        </x-slot:head>
                        @foreach ($shownUpdates as $update)
                            @php
                                $package = data_get($update, 'package');
                                $held = $update['held'];
                                $impact = $update['impact'];
                                $current = data_get($update, 'current_version');
                            @endphp
                            <x-ui.table.row wire:key="package-update-{{ $package }}-{{ data_get($update, 'architecture') }}" data-package="{{ $package }}">
                                <x-ui.table.cell class="flex items-center">
                                    @if ($canSelect && ! $held)
                                        <x-ui.checkbox wire:model.live="selectedPackages" value="{{ $package }}"
                                            id="select-package-{{ $package }}" aria-label="Select {{ $package }}" />
                                    @endif
                                </x-ui.table.cell>
                                <x-ui.table.cell class="flex min-w-0 items-center">
                                    <span class="min-w-0 truncate font-mono text-[12.5px] text-neutral-950 dark:text-fg">{{ $package }}</span>
                                </x-ui.table.cell>
                                <x-ui.table.cell class="flex min-w-0 items-center" data-type="{{ data_get($update, 'security') ? 'security' : 'normal' }}">
                                    @if (data_get($update, 'security'))
                                        <x-ui.badge variant="tag" tone="error">Security</x-ui.badge>
                                    @else
                                        <x-ui.badge variant="tag">Normal</x-ui.badge>
                                    @endif
                                </x-ui.table.cell>
                                <x-ui.table.cell class="flex min-w-0 items-center gap-1.5 font-mono text-[12px]" title="{{ $current }} → {{ data_get($update, 'new_version') }}">
                                    @if ($current && $current !== 'unknown')
                                        <span class="min-w-0 truncate text-neutral-500 dark:text-fg-dim">{{ $current }}</span>
                                        <x-reicon name="arrow-right" class="size-3 shrink-0 text-neutral-400 dark:text-fg-faint" />
                                    @endif
                                    <span class="min-w-0 truncate text-neutral-900 dark:text-fg">{{ data_get($update, 'new_version') }}</span>
                                </x-ui.table.cell>
                                <x-ui.table.cell class="flex min-w-0 items-center gap-2 text-[12.5px]">
                                    @if ($held)
                                        <span class="size-1.5 shrink-0 rounded-full bg-warning" aria-hidden="true"></span>
                                        <span class="truncate text-neutral-700 dark:text-fg">{{ data_get($update, 'held_reason') === 'phased' ? 'Held back: phased rollout' : 'Held back on the server' }}</span>
                                    @elseif ($impact !== null)
                                        <span @class(['size-1.5 shrink-0 rounded-full', 'bg-error' => $impact === 'docker', 'bg-warning' => $impact !== 'docker']) aria-hidden="true"></span>
                                        <span class="truncate text-neutral-700 dark:text-fg">{{ $impactLabels[$impact] }}</span>
                                    @else
                                        <span class="text-neutral-400 dark:text-fg-faint">—</span>
                                    @endif
                                </x-ui.table.cell>
                                <x-ui.table.cell class="flex items-center justify-end">
                                    @if ($canUpdate && ! $held && ! $fullUpgradeOnly)
                                        <x-ui.button size="sm" wire:click="updatePackage('{{ $package }}')" loading-target="updatePackage('{{ $package }}')">Update now</x-ui.button>
                                    @endif
                                </x-ui.table.cell>
                            </x-ui.table.row>
                        @endforeach
                        <x-slot:footer>
                            <x-table-pagination :from="$shownUpdates->firstItem() ?? 0" :to="$shownUpdates->lastItem() ?? 0"
                                :total="$shownUpdates->total()" :current-page="$shownUpdates->currentPage()"
                                :last-page="$shownUpdates->lastPage()" wire-target="previousPage,nextPage,perPage"
                                previous-action="previousPage" next-action="nextPage">
                                <x-slot:pageSize>
                                    <x-page-size-select model="perPage" livewire storage-key="coolify.page-size.server-package-updates" />
                                </x-slot:pageSize>
                            </x-table-pagination>
                        </x-slot:footer>
                    </x-ui.table>
                @endif
            @endif
        </x-ui.section>
        </div>

        {{-- c. Unused packages: what `autoremove` removes, so the operator sees it before the removal; remove all, the
             selected ones or one. dnf and zypper cannot list them: then one line and the button. --}}
        @php
            $unusedTotal = $unused?->total();
        @endphp
        @if ($canRemoveUnused && $checkedAt && ! $checking && ! $error && $unusedTotal !== 0)
            @php
                $unusedNames = collect(data_get($result, 'unused', []))->map(fn ($package) => is_array($package) ? $package['package'] : $package)->all();
                $selectedUnusedCount = count($selectedUnused);
                $allUnusedSelected = $unusedNames !== [] && array_diff($unusedNames, $selectedUnused) === [];
            @endphp
            <x-ui.section id="server-unused-packages-section" title="Unused packages"
                info="Packages that were installed for another package and that nothing needs anymore, and old kernels. The running kernel stays. Removing them frees disk space.">
                <x-slot:actions>
                    @if ($canUpdate)
                        <div wire:key="remove-unused-{{ md5(implode(',', $selectedUnused)) }}">
                            <x-modal-confirmation title="Remove unused packages?"
                                :submitAction="$selectedUnusedCount > 0 ? 'removeSelectedUnused' : 'removeUnusedPackages'" :actions="[
                                    $selectedUnusedCount > 0 ? 'Coolify removes '.implode(', ', $selectedUnused).'.' : ($unused === null ? 'The package manager removes the packages that nothing needs, and old kernels.' : 'Coolify removes '.implode(', ', $unusedNames).'.'),
                                    'The running kernel stays installed.',
                                ]"
                                :confirmWithText="false" :confirmWithPassword="false" step2ButtonText="Remove">
                                <x-slot:trigger>
                                    <x-ui.button size="sm">{{ $selectedUnusedCount > 0 ? 'Remove '.$selectedUnusedCount.' selected' : ($unused === null ? 'Remove unused packages' : 'Remove all '.$unusedTotal) }}</x-ui.button>
                                </x-slot:trigger>
                            </x-modal-confirmation>
                        </div>
                    @endif
                </x-slot:actions>
                @if ($unused === null)
                    <p class="text-[13px] text-neutral-500 dark:text-fg-dim">The package manager of this server ({{ $packageManager }}) finds them when it removes them.</p>
                @else
                    <x-ui.table label="Unused packages" columns="1.25rem minmax(12rem,1.4fr) minmax(12rem,1.2fr) 6.75rem" class="transition-opacity" data-unused-packages
                        wire:loading.class="opacity-50 pointer-events-none" wire:target="toggleAllUnused,removeUnusedPackage,previousPage,nextPage,unusedPerPage">
                        <x-slot:head>
                            <x-ui.table.th>
                                @if ($canUpdate)
                                    <x-ui.checkbox wire:click="toggleAllUnused" :checked="$allUnusedSelected" aria-label="Select all unused packages" wire:loading.attr="disabled" />
                                @endif
                            </x-ui.table.th>
                            <x-ui.table.th>Package</x-ui.table.th>
                            <x-ui.table.th>Version</x-ui.table.th>
                            <x-ui.table.th align="right"><span class="sr-only">Actions</span></x-ui.table.th>
                        </x-slot:head>
                        @foreach ($unused as $row)
                            <x-ui.table.row wire:key="unused-{{ $row['package'] }}" data-unused="{{ $row['package'] }}">
                                <x-ui.table.cell class="flex items-center">
                                    @if ($canUpdate)
                                        <x-ui.checkbox wire:model.live="selectedUnused" value="{{ $row['package'] }}"
                                            id="select-unused-{{ $row['package'] }}" aria-label="Select {{ $row['package'] }}" />
                                    @endif
                                </x-ui.table.cell>
                                <x-ui.table.cell class="flex min-w-0 items-center">
                                    <span class="min-w-0 truncate font-mono text-[12.5px] text-neutral-950 dark:text-fg">{{ $row['package'] }}</span>
                                </x-ui.table.cell>
                                <x-ui.table.cell class="flex min-w-0 items-center">
                                    <span class="min-w-0 truncate font-mono text-[12px] text-neutral-600 dark:text-fg-dim">{{ $row['version'] ?? '—' }}</span>
                                </x-ui.table.cell>
                                <x-ui.table.cell class="flex items-center justify-end">
                                    @if ($canUpdate)
                                        <x-ui.button size="sm" wire:click="removeUnusedPackage('{{ $row['package'] }}')" loading-target="removeUnusedPackage('{{ $row['package'] }}')">Remove</x-ui.button>
                                    @endif
                                </x-ui.table.cell>
                            </x-ui.table.row>
                        @endforeach
                        <x-slot:footer>
                            <x-table-pagination :from="$unused->firstItem() ?? 0" :to="$unused->lastItem() ?? 0"
                                :total="$unused->total()" :current-page="$unused->currentPage()"
                                :last-page="$unused->lastPage()" wire-target="previousPage,nextPage,unusedPerPage"
                                previous-action="previousPage('unusedPage')" next-action="nextPage('unusedPage')">
                                <x-slot:pageSize>
                                    <x-page-size-select model="unusedPerPage" livewire storage-key="coolify.page-size.server-unused-packages" />
                                </x-slot:pageSize>
                            </x-table-pagination>
                        </x-slot:footer>
                    </x-ui.table>
                @endif
            </x-ui.section>
        @endif

        {{-- d. History: what changed on the server and when, from the log of the package manager, with the Coolify runs. --}}
        @if ($checkedAt && ! $error && is_array(data_get($result, 'history')))
            @php
                $actionWords = ['upgrade' => 'Updated', 'install' => 'Installed', 'reinstall' => 'Reinstalled', 'downgrade' => 'Downgraded', 'remove' => 'Removed', 'purge' => 'Removed'];
            @endphp
            <x-ui.section id="server-update-history-section" title="History"
                info="Changes of the package manager on this server, the newest first: the updates that Coolify ran (with who started them and the log), the automatic security updates, and the commands that someone or something ran on the server. Read from /var/log/apt/history.log at the last check.">
                @if ($history->isEmpty())
                    <p class="text-[13px] text-neutral-500 dark:text-fg-dim">The package manager has no changes in its log.</p>
                @else
                    <x-ui.table label="Update history" columns="minmax(7rem,0.6fr) minmax(16rem,1.8fr) minmax(11rem,1.1fr) minmax(6rem,0.6fr) 2.75rem" class="transition-opacity"
                        wire:loading.class="opacity-50 pointer-events-none" wire:target="previousPage,nextPage,historyPerPage,showLog">
                        <x-slot:head>
                            <x-ui.table.th class="pl-5">When</x-ui.table.th>
                            <x-ui.table.th>Change</x-ui.table.th>
                            <x-ui.table.th>Source</x-ui.table.th>
                            <x-ui.table.th>Result</x-ui.table.th>
                            <x-ui.table.th align="right"><span class="sr-only">Actions</span></x-ui.table.th>
                        </x-slot:head>
                        @foreach ($history as $entry)
                            @php
                                $at = \Illuminate\Support\Carbon::parse($entry['at']);
                                $counts = collect($entry['counts'])->sortDesc();
                                $main = $counts->keys()->first();
                                $parts = $counts->map(fn ($count, $action) => strtolower($actionWords[$action] ?? 'changed').' '.$count)->values();
                                $changed = collect($entry['packages'])->pluck('package')->unique()->values()->all();
                                $what = $entry['what'] ?? null;
                                $what ??= $main !== null
                                    ? ucfirst($parts->count() > 1 ? $parts->slice(0, -1)->implode(', ').' and '.$parts->last() : $parts->first()).' '.Str::plural('package', (int) $counts->last())
                                    : ($changed !== [] ? 'Update '.$names($changed) : 'Change');
                                $failed = filled($entry['error']);
                                $hasDetails = $entry['packages'] !== [] || filled($entry['command']) || $failed;
                            @endphp
                            <x-ui.table.row wire:key="history-{{ $entry['at'] }}-{{ $loop->index }}" data-history="{{ $entry['source'] }}" x-on:toggle-row="open = ! open">
                                <x-ui.table.cell class="relative min-w-0 truncate pl-5 text-[12.5px] text-neutral-700 dark:text-fg" title="{{ $at->toDayDateTimeString() }}">
                                    @if ($hasDetails)
                                        <x-reicon name="chevron-down" ::class="open ? 'opacity-70' : '-rotate-90 opacity-30'" class="absolute top-1/2 left-0 size-3 -translate-y-1/2 transition" />
                                    @endif
                                    {{ $at->diffForHumans(short: true) }}
                                </x-ui.table.cell>
                                <x-ui.table.cell class="min-w-0">
                                    <span class="block truncate text-[12.5px] font-medium text-neutral-950 dark:text-fg">{{ $what }}</span>
                                    @if ($changed !== [] && $main !== null)
                                        <span class="block truncate font-mono text-[11.5px] text-neutral-500 dark:text-fg-dim">{{ $names($changed, 3) }}</span>
                                    @endif
                                </x-ui.table.cell>
                                <x-ui.table.cell class="flex min-w-0 items-center gap-2 text-[12.5px] text-neutral-700 dark:text-fg">
                                    @switch($entry['source'])
                                        @case('coolify')
                                            <x-reicon name="server-update" class="size-3.5 shrink-0 text-neutral-500 dark:text-fg-dim" />
                                            <span class="truncate">Coolify{{ filled($entry['by'] ?? null) ? ' · '.$entry['by'] : '' }}</span>
                                            @break
                                        @case('automatic')
                                            <x-reicon name="time-back" class="size-3.5 shrink-0 text-neutral-500 dark:text-fg-dim" />
                                            <span class="truncate">Automatic updates</span>
                                            @break
                                        @default
                                            <x-reicon name="terminal" class="size-3.5 shrink-0 text-neutral-500 dark:text-fg-dim" />
                                            <span class="truncate" title="{{ $entry['command'] }}">Command{{ filled($entry['user']) ? ' · '.$entry['user'] : '' }}</span>
                                    @endswitch
                                </x-ui.table.cell>
                                <x-ui.table.cell class="flex min-w-0 items-center gap-2 text-[12.5px]">
                                    <span @class(['size-1.5 shrink-0 rounded-full', 'bg-error' => $failed, 'bg-success' => ! $failed]) aria-hidden="true"></span>
                                    <span class="truncate text-neutral-700 dark:text-fg">{{ $failed ? 'Failed' : 'Done' }}</span>
                                </x-ui.table.cell>
                                <x-ui.table.actions>
                                    @if ($hasDetails || filled($entry['activity_id'] ?? null))
                                        <x-table.row-actions label="History actions">
                                            @if ($hasDetails)
                                                <x-table.row-action x-on:click="$dispatch('toggle-row')">Show details</x-table.row-action>
                                            @endif
                                            @if (filled($entry['activity_id'] ?? null) && $canUpdate)
                                                <x-table.row-action wire:click="showLog({{ (int) $entry['activity_id'] }})">Show log</x-table.row-action>
                                            @endif
                                        </x-table.row-actions>
                                    @endif
                                </x-ui.table.actions>
                                @if ($hasDetails)
                                    <x-slot:details>
                                        {{-- The box of the Recent activity details. --}}
                                        <div class="col-span-full min-w-0 pt-1 pb-4 pl-5" data-history-details>
                                            <div class="w-fit max-w-full min-w-[28rem] overflow-hidden rounded-lg border border-neutral-200 dark:border-white/[0.07]">
                                                @if ($failed)
                                                    <div class="border-b border-neutral-100 px-4 py-3 last:border-b-0 dark:border-white/[0.05]">
                                                        <p class="mb-1.5 text-[11px] font-medium text-neutral-500 dark:text-fg-dim">Error</p>
                                                        <p class="text-[12.5px] leading-6 text-error">{{ $entry['error'] }}</p>
                                                    </div>
                                                @endif
                                                @if (filled($entry['command']))
                                                    <div class="border-b border-neutral-100 px-4 py-3 last:border-b-0 dark:border-white/[0.05]">
                                                        <p class="mb-1.5 text-[11px] font-medium text-neutral-500 dark:text-fg-dim">Command</p>
                                                        <p class="font-mono text-[12.5px] leading-6 break-words text-neutral-800 dark:text-fg">{{ $entry['command'] }}</p>
                                                    </div>
                                                @endif
                                                @if ($entry['packages'] !== [])
                                                    <div class="border-b border-neutral-100 px-4 py-3 last:border-b-0 dark:border-white/[0.05]">
                                                        <p class="mb-1.5 text-[11px] font-medium text-neutral-500 dark:text-fg-dim">Packages</p>
                                                        <div class="grid grid-cols-[minmax(8rem,auto)_auto_minmax(0,1fr)] gap-x-4 gap-y-1 font-mono text-[12px] leading-5">
                                                            @foreach ($entry['packages'] as $change)
                                                                <span class="truncate text-neutral-900 dark:text-fg">{{ $change['package'] }}</span>
                                                                <span class="font-sans text-neutral-500 dark:text-fg-dim">{{ $actionWords[$change['action']] ?? $change['action'] }}</span>
                                                                <span class="truncate text-neutral-600 dark:text-fg-dim">{{ collect([$change['from'], $change['to']])->filter()->implode(' → ') ?: '—' }}</span>
                                                            @endforeach
                                                        </div>
                                                    </div>
                                                @endif
                                            </div>
                                        </div>
                                    </x-slot:details>
                                @endif
                            </x-ui.table.row>
                        @endforeach
                        <x-slot:footer>
                            <x-table-pagination :from="$history->firstItem() ?? 0" :to="$history->lastItem() ?? 0"
                                :total="$history->total()" :current-page="$history->currentPage()"
                                :last-page="$history->lastPage()" wire-target="previousPage,nextPage,historyPerPage"
                                previous-action="previousPage('historyPage')" next-action="nextPage('historyPage')">
                                <x-slot:pageSize>
                                    <x-page-size-select model="historyPerPage" livewire storage-key="coolify.page-size.server-update-history" />
                                </x-slot:pageSize>
                            </x-table-pagination>
                        </x-slot:footer>
                    </x-ui.table>
                @endif
            </x-ui.section>
        @endif

        @endif
    </div>
    </div>
</div>
