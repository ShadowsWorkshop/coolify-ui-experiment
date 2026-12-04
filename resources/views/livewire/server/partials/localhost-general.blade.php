                <form wire:submit.prevent="submit" class="application-settings-form flex flex-col gap-6">
                    <x-unsaved-bar action="submit" targets="name,description,serverTimezone" />
                    <x-ui.section id="server-identity-section" title="Identity"
                        info="The icon, name and description Coolify shows for this server.">

                        @include('livewire.server.partials.force-disabled-callout')

                        @if ($this->limaStartCommand)
                            <x-ui.notice tone="info" title="Start this Lima VM locally" class="mb-4">
                                <x-ui.code.block :code="$this->limaStartCommand" class="mt-2" />
                            </x-ui.notice>
                        @endif

                        {{-- 3 columns on wide screens: Name | Description (2), then Icon. --}}
                        <div class="grid gap-x-4 gap-y-6 sm:grid-cols-2 lg:grid-cols-3">
                            <x-forms.input canGate="update" :canResource="$server" id="name" label="Name"
                                required :disabled="$isValidating" />
                            <div class="lg:col-span-2">
                                <x-forms.input canGate="update" :canResource="$server" id="description"
                                    label="Description" :disabled="$isValidating" />
                            </div>
                            <livewire:server.icon :server="$server" :key="'server-icon-'.$server->uuid" />
                        </div>
                    </x-ui.section>

                    <x-ui.section id="server-configuration-section" title="Configuration"
                        info="How Coolify runs this server: its timezone, its role and its mode.">
                        <div class="grid gap-x-4 gap-y-6 sm:grid-cols-2 lg:grid-cols-3">
                            <x-ui.field label="Server timezone">
                                <x-slot:labelSuffix><x-ui.tooltip label="About Server timezone" align="start"><x-slot:content>The timezone of the server. Coolify uses it for backups, cron jobs and the times it shows.</x-slot:content></x-ui.tooltip></x-slot:labelSuffix>
                                <x-forms.listbox searchable id="serverTimezone"
                                    searchPlaceholder="Search timezones" searchEmptyText="No matching timezone"
                                    :options="collect($this->timezoneCountries)->map(fn ($country, $timezone) => ['value' => $timezone, 'label' => $timezone, 'country' => $country])->values()->all()" :disabled="$isValidating" canGate="update" :canResource="$server" />
                            </x-ui.field>
                            @include('livewire.server.partials.server-role-field')
                            @include('livewire.server.partials.server-mode-field')
                        </div>
                    </x-ui.section>

                    <x-ui.section id="server-information-section" title="System information"
                        info="Operating system, hardware and software versions, read from the server. Refresh to read them again.">
                        <x-slot:actions>
                            @if (filled($collectedAt = data_get($server->server_metadata, 'collected_at')))
                                <span class="text-xs text-neutral-500 dark:text-fg-dim">Updated
                                    {{ \Illuminate\Support\Carbon::parse($collectedAt)->diffForHumans() }}</span>
                            @endif
                            <x-ui.button size="sm" square label="{{ $server->server_metadata ? 'Refresh details' : 'Fetch server details' }}" wire:click="refreshServerMetadata" wire:loading.attr="disabled" wire:target="refreshServerMetadata" :disabled="! $server->isFunctional()" :tooltip="$server->isFunctional() ? null : 'Validate the connection first.'"><x-reicon name="refresh" variant="duotone" class="size-4" wire:loading.class="animate-spin" wire:target="refreshServerMetadata" /></x-ui.button>
                        </x-slot:actions>
                        @include('livewire.server.partials.server-details', ['server' => $server])
                    </x-ui.section>

                </form>
