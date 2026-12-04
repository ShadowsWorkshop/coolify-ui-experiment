<div>
    <x-slot:title>
        {{ data_get_str($server, 'name')->limit(10) }} > Docker Cleanup | Coolify
    </x-slot>

    <livewire:server.navbar :server="$server" />

    <div
        class="server-settings-workspace application-settings-workspace mt-4 grid w-full max-w-none min-w-0 gap-8 lg:mt-0 xl:grid-cols-[210px_minmax(0,1fr)] xl:gap-8">
        <x-server.sidebar :server="$server" activeMenu="docker-cleanup" />

        <div class="application-settings-form flex w-full flex-col gap-6">
                @php $canRun = auth()->user()?->can('update', $server) ?? false; @endphp
                @if ($canRun)
                    {{-- The dialog of Run cleanup; the button in the top bar (and on small screens the one in the section) opens it. --}}
                    <div class="hidden" aria-hidden="true">
                        <x-modal-confirmation title="Run Docker cleanup now?" submitAction="manualCleanup"
                            :actions="[
                                'Deletes stopped Coolify containers, unused images, the build cache and old Coolify images.',
                                $deleteUnusedVolumes ? 'Deletes the volumes of stopped containers, with their data.' : 'Keeps the volumes.',
                                $deleteUnusedNetworks ? 'Deletes unused networks.' : 'Keeps unused networks.',
                            ]" :confirmWithText="false" :confirmWithPassword="false" step2ButtonText="Run cleanup">
                            <x-slot:trigger><button type="button" id="cleanup-run-trigger">Run cleanup</button></x-slot:trigger>
                        </x-modal-confirmation>
                    </div>
                    @teleport('#resource-action-hud-slot')
                        <div class="hidden items-center xl:flex">
                            <x-ui.button variant="primary" x-on:click="{{ \App\Livewire\Server\DockerCleanup::RUN_CLICK }}" data-cleanup-run>
                                <x-reicon name="broom" class="size-3.5" />
                                Run cleanup
                            </x-ui.button>
                        </div>
                    @endteleport
                @endif

                <x-server.attention id="docker-cleanup-attention-section" :items="$attentionItems" :ignored="$attentionIgnored"
                    :can-update="$canRun" info="What to fix about the Docker cleanup of this server."
                    storage-key="coolify.page-size.docker-cleanup-attention" empty-title="Cleanup runs as planned" empty-testid="docker-cleanup-all-good" />

                <x-ui.section id="docker-cleanup-overview-section" title="Automatic cleanup"
                    info="When Coolify cleans up this server by itself, and what each cleanup deletes. Run cleanup in the top bar starts one now.">
                    @if ($canRun)
                        <x-slot:actions>
                            <x-ui.button variant="primary" class="xl:hidden" x-on:click="{{ \App\Livewire\Server\DockerCleanup::RUN_CLICK }}">Run cleanup</x-ui.button>
                        </x-slot:actions>
                    @endif
                    @php
                        $canUpdate = $canRun;
                                                $thresholds = collect([50, 60, 70, 80, 90])->push((int) $dockerCleanupThreshold)->unique()->sort()->values();
                        $triggerOptions = collect([['value' => 'always', 'label' => 'Any disk usage']])
                            ->concat($thresholds->map(fn ($p) => ['value' => (string) $p, 'label' => 'Disk over '.$p.'%']))->all();
                        $trigger = $forceDockerCleanup ? 'always' : (string) (int) $dockerCleanupThreshold;
                        $scheduleOptions = collect(\App\Livewire\Server\DockerCleanup::SCHEDULES)->map(fn ($item, $key) => ['value' => $key, 'label' => $item[1]])->values()->all();
                        // Branches: [key, icon, name, line, on, property or null (always on)].
                        $branches = [
                            ['always', 'layers', 'Delete unused Docker data', 'stopped containers, images, cache', true, null],
                            ['volumes', 'database', 'Delete volumes', $deleteUnusedVolumes ? 'of stopped containers · data is lost' : 'off · data stays', $deleteUnusedVolumes, 'deleteUnusedVolumes'],
                            ['networks', 'destinations', 'Delete unused networks', $deleteUnusedNetworks ? 'that no container uses' : 'off', $deleteUnusedNetworks, 'deleteUnusedNetworks'],
                            ['images', 'time-back', 'Delete old app images', $disableApplicationImageRetention ? 'only the running one stays' : 'off · kept for rollback', $disableApplicationImageRetention, 'disableApplicationImageRetention'],
                        ];
                    @endphp
                    @if ($canUpdate && ! $deleteUnusedVolumes)
                        <div class="hidden" aria-hidden="true" wire:key="cleanup-volumes-dialog">
                            <x-modal-confirmation title="Delete volumes of stopped containers?"
                                submitAction="toggleOption('deleteUnusedVolumes')"
                                warningMessage="Databases and apps keep their data in volumes. A stopped database or app loses its data for good."
                                temporaryDisableTwoStepConfirmation :confirmWithText="false" :confirmWithPassword="false" :actions="[
                                    'Every cleanup deletes the volumes that no running container uses.',
                                    'Deleted volumes cannot be restored. Back up the data of stopped resources first.',
                                ]" step2ButtonText="Delete them">
                                <x-slot:trigger><button type="button" id="cleanup-volumes-trigger">Turn on</button></x-slot:trigger>
                            </x-modal-confirmation>
                        </div>
                    @endif
                    {{-- As Security › Automation: a circuit whose nodes are their own controls (.uc in connection.css). --}}
                    <div class="uc-wrap uc-card">
                        <div class="uc uc-fork dcl-fork" data-cleanup-circuit>
                            <div class="uc-node is-source uc-src" data-on>
                                <span class="uc-ring"><x-reicon name="docker" /></span>
                                <span class="uc-label"><b>Docker</b><span>on this server</span></span>
                            </div>
                            <span class="uc-wire uc-w1" data-on></span>
                            <div class="uc-node uc-install" data-on>
                                <span class="uc-ring"><x-reicon name="broom" /></span>
                                <span class="uc-label"><b>Clean up</b><span>{{ $forceDockerCleanup ? 'on schedule' : 'if the disk is full' }}</span></span>
                                <span class="uc-ctl">
                                    <span class="inline-block w-32 align-middle"><x-ui.select :id="'cleanup-schedule'" :wire="false" :value="$schedule" onChange="saveSchedule" :onChangeArgs="[]" aria-label="Schedule" :disabled="! $canUpdate" :options="$scheduleOptions" /></span>
                                    <span class="inline-block w-40 align-middle"><x-ui.select :id="'cleanup-trigger'" :wire="false" :value="$trigger" onChange="saveTrigger" :onChangeArgs="[]" aria-label="When it runs" :disabled="! $canUpdate" :options="$triggerOptions" /></span>
                                </span>
                            </div>
                            <span class="uc-wire uc-w2" data-on></span>
                            <span class="uc-split" data-on aria-hidden="true"></span>
                            @foreach ($branches as $row => [$key, $icon, $name, $line, $on, $property])
                                <span class="uc-stub" style="grid-row: {{ $row + 1 }}" @if ($on) data-on @endif aria-hidden="true"></span>
                                <div class="uc-node uc-branch" style="grid-row: {{ $row + 1 }}" data-branch="{{ $key }}" @if ($on) data-on @endif>
                                    <span class="uc-ring"><x-reicon :name="$icon" /></span>
                                    <span class="uc-label"><b>{{ $name }}</b><span>{{ $line }}</span></span>
                                    @if ($property)
                                        @php
                                            // Turning on the volumes asks first (data is lost); the other switches act at once.
                                            $switchClick = $property === 'deleteUnusedVolumes' && ! $on
                                                ? "document.getElementById('cleanup-volumes-trigger')?.click()"
                                                : "\$wire.toggleOption('".$property."')";
                                        @endphp
                                        <span class="uc-ctl">
                                            {{-- The key holds the state: a clicked checkbox ignores a new checked attribute, so Livewire replaces it. --}}
                                            <x-ui.switch :checked="$on" :disabled="! $canUpdate" aria-label="{{ $name }}" x-on:click.prevent="{{ $switchClick }}" wire:key="cleanup-switch-{{ $property }}-{{ $on ? 1 : 0 }}" />
                                        </span>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                    @if ($schedule === 'custom')
                        <form wire:submit="submit" class="mt-4 flex max-w-md items-end gap-2" data-cleanup-cron>
                            <div class="min-w-0 flex-1">
                                <x-forms.input canGate="update" :canResource="$server" id="dockerCleanupFrequency" placeholder="Cron, for example 0 3 * * *" aria-label="Cron expression"
                                    helper="A cron expression or a preset (hourly, daily, weekly, monthly). Time zone of the server." />
                            </div>
                            @if ($canUpdate)
                                <x-ui.button type="submit" loading-target="submit">Save</x-ui.button>
                            @endif
                        </form>
                    @endif
                </x-ui.section>

            <x-ui.section id="docker-cleanup-executions-section" title="Recent executions"
                info="The last 20 cleanups on this server, newest first. Open a row for the result and the output of each step.">
                <livewire:server.docker-cleanup-executions :server="$server" />
            </x-ui.section>
        </div>
    </div>
</div>
