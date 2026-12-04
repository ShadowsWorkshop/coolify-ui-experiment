<div>
    <x-slot:title>
        {{ data_get_str($server, 'name')->limit(10) }} > Automation | Coolify
    </x-slot>

    <livewire:server.navbar :server="$server" />

    @php
        $canUpdate = auth()->user()?->can('update', $server) ?? false;
        // A switch that asks first clicks the hidden trigger of its dialog; turning off needs no dialog (but the updates).
        $updatesClick = "document.getElementById('automation-updates-trigger')?.click()";
        $rebootClick = $autoReboot ? '$wire.toggleAutoReboot()' : "document.getElementById('automation-reboot-trigger')?.click()";
        $dockerClick = $dockerUpdates ? '$wire.toggleDockerUpdates()' : "document.getElementById('automation-docker-trigger')?.click()";
        $systemClick = $systemInstall ? '$wire.toggleSystemUpdates()' : "document.getElementById('automation-system-trigger')?.click()";
    @endphp

    <div
        class="server-settings-workspace application-settings-workspace mt-4 grid w-full max-w-none min-w-0 gap-8 lg:mt-0 xl:grid-cols-[210px_minmax(0,1fr)] xl:gap-8">
        <x-server.sidebar :server="$server" activeMenu="security" activeSubMenu="automation" />

        <div class="application-settings-form flex w-full min-w-0 flex-col gap-6">
            @if ($canUpdate)
                <div class="hidden" aria-hidden="true" wire:key="automation-dialogs-{{ $autoSecurityUpdates ? 1 : 0 }}{{ $autoReboot ? 1 : 0 }}{{ $dockerUpdates ? 1 : 0 }}{{ $systemInstall ? 1 : 0 }}">
                    @if (! $systemInstall)
                        <x-modal-confirmation title="Install all updates automatically?"
                            submitAction="toggleSystemUpdates"
                            warningMessage="Updates run without you. A service of the server can restart for a short time during an update."
                            temporaryDisableTwoStepConfirmation :confirmWithText="false" :confirmWithPassword="false" :actions="[
                                \App\Livewire\Server\Security\Automation::SYSTEM_SCHEDULES[$systemWhen].', Coolify installs all package updates of the server: new versions and bug fixes.',
                                'It is the same update as Update all on the Updates page: you find its log in the History there.',
                                'The server is not rebooted.',
                            ]"
                            step2ButtonText="Turn on">
                            <x-slot:trigger><button type="button" id="automation-system-trigger">Turn on</button></x-slot:trigger>
                        </x-modal-confirmation>
                    @endif
                    @if ($supported)
                        @if ($autoSecurityUpdates)
                            <x-modal-confirmation title="Turn off automatic security updates?"
                                submitAction="toggleAutomaticSecurityUpdates"
                                warningMessage="Security fixes are then not installed automatically by Coolify."
                                temporaryDisableTwoStepConfirmation :confirmWithText="false" :confirmWithPassword="false" :actions="[
                                    'Coolify removes its configuration from the server, also the reboot after a kernel fix and the Docker choice.',
                                    'The server uses the default of the operating system again. Check it if you want no automatic updates at all.',
                                ]"
                                step2ButtonText="Turn off">
                                <x-slot:trigger><button type="button" id="automation-updates-trigger">Turn off</button></x-slot:trigger>
                            </x-modal-confirmation>
                        @else
                            <x-modal-confirmation title="Turn on automatic security updates?"
                                warningMessage="Updates run without you. Your resources can stop for a short time during an update. You can turn this off at any time."
                                submitAction="toggleAutomaticSecurityUpdates"
                                temporaryDisableTwoStepConfirmation :confirmWithText="false" :confirmWithPassword="false" :actions="[
                                    'Every night at '.$autoSecurityUpdatesTime.' (time zone of the server), the server installs security fixes without asking.',
                                    'Services that use an updated library (for example OpenSSL or glibc) can restart.',
                                    'A kernel fix waits for a reboot, unless you turn on Reboot after a kernel fix.',
                                    $canSkipDocker ? 'Fixes that restart Docker wait for you, unless you allow them.' : 'On this server, fixes for Docker from the operating system packages install with the others: Docker and all containers restart then.',
                                ]"
                                step2ButtonText="Turn on">
                                <x-slot:trigger><button type="button" id="automation-updates-trigger">Turn on</button></x-slot:trigger>
                            </x-modal-confirmation>
                        @endif
                        @if (! $autoReboot)
                            <x-modal-confirmation title="Reboot after a kernel fix?"
                                warningMessage="All containers on this server stop until the server is back, a few minutes."
                                submitAction="toggleAutoReboot"
                                temporaryDisableTwoStepConfirmation :confirmWithText="false" :confirmWithPassword="false" :actions="[
                                    'After the security fixes at '.$autoSecurityUpdatesTime.', the server reboots when one needs it (a new kernel or C library).',
                                    'The containers with a restart policy start again after the reboot.',
                                    'Without such a fix, nothing reboots.',
                                ]"
                                step2ButtonText="Turn on">
                                <x-slot:trigger><button type="button" id="automation-reboot-trigger">Turn on</button></x-slot:trigger>
                            </x-modal-confirmation>
                        @endif
                        @if (! $dockerUpdates && $canSkipDocker)
                            <x-modal-confirmation title="Allow fixes that restart Docker?"
                                warningMessage="Docker and all containers on this server restart during such an update."
                                submitAction="toggleDockerUpdates"
                                temporaryDisableTwoStepConfirmation :confirmWithText="false" :confirmWithPassword="false" :actions="[
                                    'Security fixes for Docker, containerd and runc from the operating system packages install with the other fixes.',
                                    'Docker from the Docker repository (docker-ce, as Coolify installs it) has no security fixes there and is not changed.',
                                ]"
                                step2ButtonText="Allow">
                                <x-slot:trigger><button type="button" id="automation-docker-trigger">Allow</button></x-slot:trigger>
                            </x-modal-confirmation>
                        @endif
                    @endif
                </div>
            @endif

            @php
                $ctl = fn (string $c) => ['c' => $c];
                $sec = $autoSecurityUpdates;
                $serverTile = filled($server->icon_path);
            @endphp

                {{--
                    The two policies as circuits, built like the host key and the SSH login (.uc in
                    resources/css/ui/connection.css): app-icon tiles at the ends, wires between, and nodes on the wires
                    that are their own controls. A path that runs is solid in the accent, with a light that moves to
                    the server; a path that does not run is dashed.
                    The first node of each says where it starts: the package repository, the security updates.
                    System updates: the package repository, Check, Install, the server.
                    Security responses: a published fix, Install, then three branches to the server: a kernel fix
                    (reboot), the other fixes (work at once), a Docker fix (restart Docker).
                --}}
                <x-ui.section id="server-automation-section" title="System updates"
                    info="All package updates of the operating system: new versions and bug fixes. Coolify checks on the schedule and tells your team; with Install on, it also installs them.">
                    <div class="uc-wrap uc-card">
                        <div class="uc" data-automation="system">
                            <div class="uc-node is-source" data-on>
                                <span class="uc-ring"><x-reicon name="box2" /></span>
                                <span class="uc-label"><b>Package repository</b><span>where new versions come from</span></span>
                            </div>
                            <span class="uc-wire" data-on></span>
                            <div class="uc-node" data-on>
                                <span class="uc-ring"><x-reicon name="search" /></span>
                                <span class="uc-label"><b>Check</b><span>for new versions</span></span>
                                <span class="uc-ctl">
                                    @include('livewire.server.security.partials.automation-control', $ctl('check-frequency'))
                                    @include('livewire.server.security.partials.automation-control', $ctl('check-time'))
                                </span>
                            </div>
                            <span class="uc-wire" @if ($systemInstall) data-on @endif></span>
                            <div class="uc-node" @if ($systemInstall) data-on @endif>
                                <span class="uc-ring"><x-reicon name="download" /></span>
                                <span class="uc-label"><b>Install</b><span>{{ $systemInstall ? 'all updates' : 'off · your team is told' }}</span></span>
                                <span class="uc-ctl">
                                    @if ($systemInstall)@include('livewire.server.security.partials.automation-control', $ctl('system-when'))@endif
                                    @include('livewire.server.security.partials.automation-control', $ctl('system-install'))
                                </span>
                            </div>
                            <span class="uc-wire" @if ($systemInstall) data-on @endif></span>
                            <span class="cxm uc-tile" title="{{ $server->name }}">
                                @if ($serverTile)<img src="{{ route('server.icon', ['server_uuid' => $server->uuid]) }}" alt="" class="is-photo" />@else<x-reicon name="servers" variant="duotone" />@endif
                            </span>
                        </div>
                    </div>
                </x-ui.section>

                @if (! $supported)
                <x-ui.section id="server-security-responses-section" title="Security responses">
                    <p class="text-[13px] text-neutral-500 dark:text-fg-dim" data-automation="unsupported">
                        {{ $packageManager ? 'This server uses '.$packageManager.': Coolify checks for updates, but cannot install security updates automatically.' : 'Check for updates once on the Updates page, so Coolify knows the package manager of this server.' }}
                    </p>
                </x-ui.section>
                @else
                <x-ui.section id="server-security-responses-section" title="Security responses"
                    info="What the server does when a fix for a known security hole comes out. Kernel fixes only work after a reboot. Fixes for Docker restart Docker and all containers.">
                    <div class="uc-wrap uc-card">
                        <div class="uc uc-fork" data-automation="security" data-on="{{ $sec ? 'on' : 'off' }}">
                            <div class="uc-node is-source uc-src" @if ($sec) data-on @endif>
                                <span class="uc-ring"><x-reicon name="shield-alert" /></span>
                                <span class="uc-label"><b>Security updates</b><span>published for your system</span></span>
                            </div>
                            <span class="uc-wire uc-w1" @if ($sec) data-on @endif></span>
                            <div class="uc-node uc-install" @if ($sec) data-on @endif>
                                <span class="uc-ring"><x-reicon name="shield-star" /></span>
                                <span class="uc-label"><b>Install</b><span>{{ $sec ? 'the same night' : 'off · fixes wait for you' }}</span></span>
                                <span class="uc-ctl">
                                    @include('livewire.server.security.partials.automation-control', $ctl('security-time'))
                                    @include('livewire.server.security.partials.automation-control', $ctl('security'))
                                </span>
                            </div>
                            <span class="uc-wire uc-w2" @if ($sec) data-on @endif></span>

                            {{-- The fork, the three branches, the merge. --}}
                            <span class="uc-split" @if ($sec) data-on @endif aria-hidden="true"></span>
                            @foreach ([
                                ['kernel', 1, 'restart', 'Kernel fix', $sec && $autoReboot, $autoReboot ? 'reboot right after' : 'installed · reboot by hand', 'reboot'],
                                ['other', 2, 'check-circle', 'Other fixes', $sec, 'work at once', null],
                                $canSkipDocker
                                    ? ['docker', 3, 'docker', 'Docker fix', $sec && $dockerUpdates, $dockerUpdates ? 'Docker restarts' : 'skipped · install by hand', 'docker']
                                    : ['docker', 3, 'docker', 'Docker fix', $sec, 'with the other fixes', null],
                            ] as [$key, $row, $icon, $name, $on, $line, $control])
                                <span class="uc-stub" style="grid-row: {{ $row }}" @if ($on) data-on @endif aria-hidden="true"></span>
                                <div class="uc-node uc-branch" style="grid-row: {{ $row }}" data-branch="{{ $key }}" @if ($on) data-on @endif>
                                    <span class="uc-ring"><x-reicon :name="$icon" /></span>
                                    <span class="uc-label"><b>{{ $name }}</b><span>{{ $line }}</span></span>
                                    @if ($control)
                                        <span class="uc-ctl">@include('livewire.server.security.partials.automation-control', $ctl($control))</span>
                                    @endif
                                </div>
                                <span class="uc-wire uc-out" style="grid-row: {{ $row }}" @if ($on) data-on @endif aria-hidden="true"></span>
                            @endforeach
                            <span class="uc-join" @if ($sec) data-on @endif aria-hidden="true"></span>
                            <span class="cxm uc-tile uc-dst" title="{{ $server->name }}">
                                @if ($serverTile)<img src="{{ route('server.icon', ['server_uuid' => $server->uuid]) }}" alt="" class="is-photo" />@else<x-reicon name="servers" variant="duotone" />@endif
                            </span>
                        </div>
                    </div>
                </x-ui.section>
            @endif

            @if ($frequency === 'custom')
                <form wire:submit="submit" class="flex max-w-md items-end gap-2" data-automation="cron">
                    <div class="min-w-0 flex-1">
                        <x-forms.input canGate="update" :canResource="$server" id="cron" placeholder="Cron, for example 0 4 * * 1" aria-label="Cron expression"
                            helper="A cron expression or a preset (daily, weekly, monthly), at most once per hour. Time zone of the server." />
                    </div>
                    @if ($canUpdate)
                        <x-ui.button type="submit" loading-target="submit">Save</x-ui.button>
                    @endif
                </form>
            @endif
        </div>
    </div>
</div>
