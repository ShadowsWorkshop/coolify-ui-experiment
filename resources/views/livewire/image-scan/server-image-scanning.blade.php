<div>
    <x-slot:title>
        {{ data_get_str($server, 'name')->limit(10) }} > Scanner | Coolify
    </x-slot>

    <livewire:server.navbar :server="$server" />

    @php
        $costText = "Scans use up to {$cpuLimit} CPU and {$memoryLimit} of memory while they run, and about 1.2 GB of disk, plus temporary space for the Docker image it checks.";
        $pullState = match ($prepareState) {
            'pulling' => 'running',
            'updating_database', 'ready' => 'success',
            'failed' => in_array($failedStep, ['pulling', 'setup', 'connection'], true) ? 'error' : 'success',
            default => 'idle',
        };
        $databaseState = match ($prepareState) {
            'pulling' => 'pending',
            'updating_database' => 'running',
            'ready' => 'success',
            'failed' => $failedStep === 'updating_database' ? 'error' : 'pending',
            default => 'idle',
        };
        // The info icon of Scanner: what a scan costs. The database has its own row of details at the end.
        $scannerInfo = $costText;
    @endphp

    <div
        class="server-settings-workspace application-settings-workspace mt-4 grid w-full max-w-none min-w-0 gap-8 lg:mt-0 xl:grid-cols-[210px_minmax(0,1fr)] xl:gap-8">
        <x-server.sidebar :server="$server" activeMenu="security" activeSubMenu="scanner" />

        <div class="application-settings-form flex w-full min-w-0 flex-col gap-6">
            {{-- Security › Scanner: the scanner of this server (on or off, get scanner, limits, rules, delete data). The
                 findings are on Security › Vulnerabilities. --}}
            <x-application.settings-section id="server-image-scanning-section" title="Scanner" :info="$scannerInfo">
                @can('update', $server)
                    <x-slot:actions>
                        <div wire:key="image-scanning-change-{{ $enabled ? 'on' : 'off' }}">
                            <x-modal-confirmation
                                title="{{ $enabled ? 'Turn off the scanner?' : 'Turn on the scanner?' }}"
                                buttonTitle="{{ $enabled ? 'Disable Scanner' : 'Enable Scanner' }}"
                                submitAction="{{ $enabled ? 'disable' : 'enable' }}"
                                warningMessage="{{ $enabled ? 'Coolify stops checking the Docker images and the system of this server for vulnerabilities. You can turn it on again at any time.' : 'Scans run on this server and use its resources. You can turn it off again at any time.' }}"
                                temporaryDisableTwoStepConfirmation :confirmWithText="false"
                                :confirmWithPassword="false" :actions="$enabled
                                    ? ['Coolify stops checking the Docker images and the system packages of this server.', 'Scan results and scanner data on the server stay.']
                                    : [$costText]"
                                step2ButtonText="{{ $enabled ? 'Turn off the scanner' : 'Turn on the scanner' }}"
                                :isHighlightedButton="! $enabled" :isErrorButton="$enabled" />
                        </div>
                    </x-slot:actions>
                @endcan
                @php
                    $ready = $enabled && $prepareState === 'ready';
                    // The state of each node: on, run (working), error, or off (dashed).
                    $stepState = ! $enabled ? 'off' : match ($pullState) { 'running' => 'run', 'error' => 'error', 'success' => 'on', default => $ready ? 'on' : 'off' };
                    $dbState = ! $enabled ? 'off' : match ($databaseState) { 'running' => 'run', 'error' => 'error', 'success' => 'on', default => $ready ? 'on' : 'off' };
                    $stepLine = fn (string $tool) => match (true) {
                        $stepState === 'run' => 'downloading the scanner…',
                        $stepState === 'error' => 'scanner download failed',
                        default => $tool,
                    };
                    $cannotUpdate = auth()->user()->cannot('update', $server);
                    $canUpdate = ! $cannotUpdate;
                    $failure = match (true) {
                        $pullState === 'error' => match ($failedStep) {
                            'setup' => 'Coolify could not set up the scanner storage on the server. Check that the SSH user can run Docker commands.',
                            'connection' => 'Coolify could not connect to the server. Check that the server is reachable, then try again.',
                            default => 'Coolify could not download the scanner tools. Check that the server can reach ' . $registries . '.',
                        },
                        $databaseState === 'error' => 'Coolify could not download the vulnerability database.',
                        default => null,
                    };
                @endphp
                {{--
                    How a scan works, as a circuit like Security › Automation (.uc in resources/css/ui/connection.css):
                    this server → package list (Syft) → vulnerability check (Grype) → results on Security ›
                    Vulnerabilities. The vulnerability database (age, disk used) feeds the check from below.
                    The circuit sits in the card of the Resource usage graph (.uc-card). The limits are a row of fields
                    under it: CPU, memory, and the time of each of the two steps. Off: dashed; getting the scanner or the database: the node works; failed: red.
                --}}
                @if (! $enabled)
                    <p class="mb-4 text-[13px] text-neutral-600 dark:text-fg-dim" data-scanner-off>
                        Off. {{ $costText }}
                        @cannot('update', $server)
                            Ask a team admin to turn it on.
                        @endcannot
                    </p>
                @endif
                {{-- On, but the scanner is not on the server (never got, deleted, or failed): say why scans cannot run,
                     with the one action that fixes it. --}}
                @if ($enabled && ($prepareState === null || $failure))
                    <x-ui.notice variant="row" :tone="$failure ? 'error' : 'warning'" class="mb-4" data-scanner-missing
                        :title="$failure ? 'The scanner is not ready' : 'Scans cannot run yet'"
                        :detail="$failure ?? 'The scanner tools and the vulnerability database are not on this server. Download them to start scanning (about 1.2 GB).'">
                        @if ($canUpdate)
                            <x-slot:action>
                                <x-forms.button type="button" wire:click="prepareScanner" isHighlighted>{{ $failure ? 'Try again' : 'Download scanner tools' }}</x-forms.button>
                            </x-slot:action>
                        @endif
                    </x-ui.notice>
                @endif
                <div class="uc-wrap uc-card">
                    <div class="uc uc-scan" data-state="{{ $ready ? 'on' : ($enabled ? 'preparing' : 'off') }}">
                        <div class="uc-node is-source" @if ($enabled) data-on @endif>
                            <span class="uc-ring"><x-reicon name="box2" /></span>
                            <span class="uc-label"><b>This server</b><span>its Docker images and system</span></span>
                        </div>
                        <span class="uc-wire" @if ($stepState === 'on') data-on @endif></span>
                        <div class="uc-node" data-step="list" data-state="{{ $stepState }}" @if ($stepState === 'on') data-on @endif>
                            <span class="uc-ring">@if ($stepState === 'run')<x-ui.progress variant="spinner" size="sm" inline />@else<x-reicon name="unordered-list" />@endif</span>
                            <span class="uc-label"><b>Package list</b><span>{{ $stepLine('what is installed in each') }}</span></span>
                        </div>
                        <span class="uc-wire" @if ($stepState === 'on') data-on @endif></span>
                        <div class="uc-node uc-match" data-step="match" data-state="{{ $stepState }}" @if ($stepState === 'on') data-on @endif>
                            <span class="uc-ring">@if ($stepState === 'run')<x-ui.progress variant="spinner" size="sm" inline />@else<x-reicon name="shield-alert" />@endif</span>
                            <span class="uc-label"><b>Vulnerability check</b><span>{{ $stepLine('each package against the database') }}</span></span>
                        </div>
                        <span class="uc-wire" @if ($ready) data-on @endif></span>
                        <a class="uc-node is-source" href="{{ route('server.security.vulnerabilities', ['server_uuid' => $server->uuid]) }}" {{ wireNavigate() }} @if ($ready) data-on @endif>
                            <span class="uc-ring"><x-reicon name="file-content" /></span>
                            <span class="uc-label"><b>Results</b><span>open Vulnerabilities →</span></span>
                        </a>

                        {{-- The database feeds step 2. --}}
                        <div class="uc-node uc-feed" data-step="database" data-state="{{ $dbState }}" @if ($dbState === 'on') data-on @endif>
                            <span class="uc-ring">@if ($dbState === 'run')<x-ui.progress variant="spinner" size="sm" inline />@else<x-reicon name="database" />@endif</span>
                            <span class="uc-label"><b>Vulnerability database</b><span>{{ match ($dbState) {
                                'run' => 'downloading…',
                                'error' => 'could not download it',
                                'on' => $builtAt ? 'updated ' . $builtAt->diffForHumans() : 'updated every night',
                                default => 'updated every night',
                            } }}</span></span>
                        </div>
                    </div>
                </div>


                {{-- The limits of a scan: the resources it can use, and the time of each step of the circuit. --}}
                <div class="mt-5 border-t border-neutral-200 pt-5 dark:border-white/[0.07]" data-scanner-limits>
                    <x-application.settings-subsection id="image-scan-limits-section" title="Limits"
                        helper="What a scan can use on this server. Raise a limit when a scan stops because it took too long or ran out of memory. A new limit applies to the next scan."
                        first>
                        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                            <x-forms.listbox id="scannerCpus" label="CPU" onChange="$commit" :disabled="$cannotUpdate"
                                helper="CPUs that a scan can use. Values above the CPU count of this server are not listed."
                                :options="$cpuOptions" />
                            <x-forms.listbox id="scannerMemoryMb" label="Memory" onChange="$commit" :disabled="$cannotUpdate"
                                helper="Memory that a scan can use. Values above the memory of this server are not listed. The server must also have this much free memory when a scan runs."
                                :options="$memoryOptions" />
                            <x-forms.listbox id="scannerSyftTimeout" label="Package list time limit" onChange="$commit" :disabled="$cannotUpdate"
                                helper="How long the Package list step can run for one Docker image or for the system (Syft). Large Docker images need more time."
                                :options="$timeoutOptions" />
                            <x-forms.listbox id="scannerGrypeTimeout" label="Vulnerability check time limit" onChange="$commit" :disabled="$cannotUpdate"
                                helper="How long the Vulnerability check step can run for one Docker image or for the system (Grype)."
                                :options="$timeoutOptions" />
                        </div>
                    </x-application.settings-subsection>
                </div>

                <div class="mt-5 border-t border-neutral-200 pt-5 dark:border-white/[0.07]">
                    <livewire:image-scan.scan-settings scope-type="server" :scope-uuid="$server->uuid" :embedded="true"
                        :key="'server-image-scan-settings-'.$server->uuid" />
                </div>

                {{-- The vulnerability database and the scanner data on the server: one row of facts in the columns of
                     Limits, and the removal of the data. --}}
                <x-application.settings-subsection id="server-scanner-database-section" title="Vulnerability database"
                    helper="The list of known vulnerabilities that the Vulnerability check compares each package with. Coolify downloads a new one every day, then checks the Docker images and the system of this server again, so new vulnerabilities are found in packages that were checked before. The time is the server time. Tools: {{ $toolVersions }}.">
                    @if ($canUpdate && (! $enabled || $hasScannerData))
                        <x-slot:actions>
                            @if (! $enabled || $hasScannerData)
                            <x-modal-confirmation title="Delete scanner data?" buttonTitle="Delete scanner data"
                                isErrorButton submitAction="deleteScannerData" temporaryDisableTwoStepConfirmation
                                :confirmWithText="false" :confirmWithPassword="false" :actions="[
                                    'Coolify removes the stored package lists (SBOMs), the vulnerability database, and the scanner tools from this server.',
                                    'Scan results in Coolify stay. The next scan gets the scanner again.',
                                ]"
                                step2ButtonText="Delete scanner data" />
                            @endif
                        </x-slot:actions>
                    @endif
                    @php
                        // The database as a small circuit: the feed of known vulnerabilities → the daily download (its time and
                        // "Update now" are on the node) → the copy on this server (its age and disk use).
                        $stale = $dbState === 'on' && $builtAt && $builtAt->lt(now()->subDays(2));
                        // With the time dropdown the node reads as one sentence: "Download every day at [02:00]". Whether a
                        // copy is there is said by "On this server" and by the notice above the scan circuit.
                        $fetchLine = match (true) {
                            $dbState === 'run' => 'downloading…',
                            ! $enabled => 'off',
                            default => 'every day at',
                        };
                        $copyLine = $builtAt || $prepareState
                            ? collect([$stale ? 'out of date' : null, $builtAt ? 'updated ' . $builtAt->diffForHumans() : null, $diskUsed])->filter()->implode(' · ')
                            : 'nothing yet';
                        // Ready or failed: "Update now". Not on the server: "Download now" (gets the tools too).
                        $canUpdateNow = $canUpdate && $enabled && $dbState !== 'run' && $pullState !== 'running' && $pullState !== 'error';
                        $updateLabel = $builtAt ? 'Update now' : 'Download now';
                    @endphp
                    <div class="uc-wrap uc-card">
                        <div class="uc uc-dbflow" data-scanner-database data-state="{{ $stale ? 'stale' : $dbState }}">
                            <div class="uc-node is-source" @if ($enabled) data-on @endif>
                                <span class="uc-ring"><x-reicon name="globe" /></span>
                                <span class="uc-label"><b>Vulnerability feed</b><span>new vulnerabilities, every day</span></span>
                            </div>
                            <span class="uc-wire" @if ($dbState === 'on') data-on @endif></span>
                            <div class="uc-node" data-state="{{ $dbState }}" @if ($dbState === 'on') data-on @endif>
                                <span class="uc-ring">@if ($dbState === 'run')<x-ui.progress variant="spinner" size="sm" inline />@else<x-reicon name="download" />@endif</span>
                                {{-- On: one line, "Download every day at" before the time. --}}
                                <span @class(['uc-label', 'is-inline' => $fetchLine === 'every day at'])><b>Download</b><span>{{ $fetchLine }}</span></span>
                                <span class="uc-ctl">
                                    @if ($enabled && $dbState !== 'run')
                                        <span class="inline-block w-24 align-middle"><x-ui.select id="scannerUpdateTime" onChange="$commit" aria-label="Time of the daily download" canGate="update" :canResource="$server" :options="$updateTimeOptions" /></span>
                                    @endif
                                    @if ($canUpdateNow)
                                        <x-forms.button type="button" wire:click="{{ $builtAt ? 'updateDatabase' : 'prepareScanner' }}">{{ $updateLabel }}</x-forms.button>
                                    @endif
                                </span>
                            </div>
                            <span class="uc-wire" @if ($dbState === 'on') data-on @endif></span>
                            <div class="uc-node" data-state="{{ $stale ? 'stale' : ($builtAt ? 'on' : 'off') }}" @if ($builtAt && $enabled) data-on @endif>
                                <span class="uc-ring"><x-reicon name="database" /></span>
                                <span class="uc-label"><b>On this server</b><span>{{ $copyLine }}</span></span>
                            </div>
                        </div>
                    </div>
                </x-application.settings-subsection>
            </x-application.settings-section>


        </div>
    </div>
</div>
