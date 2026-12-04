<div x-data
    x-init="@if ($server->hetzner_server_id && $server->cloudProviderToken && !$hetznerServerStatus) $wire.checkHetznerServerStatus(); @endif @if ($server->vultr_instance_id && $server->cloudProviderToken) $wire.checkVultrInstanceStatus(); @endif @if ($server->digitalocean_droplet_id && $server->cloudProviderToken && !$digitalOceanDropletStatus) $wire.checkDigitalOceanDropletStatus(); @endif @if ($server->hostinger_virtual_machine_id && $server->cloudProviderToken && !$hostingerVirtualMachineStatus) $wire.checkHostingerVirtualMachineStatus(); @endif">
    <x-slot:title>
        {{ data_get_str($server, 'name')->limit(24) }} | Server | Coolify
    </x-slot>

    <livewire:server.navbar :server="$server" />

    <div
        class="server-settings-workspace application-settings-workspace mt-4 grid w-full max-w-none min-w-0 gap-8 lg:mt-0 xl:grid-cols-[210px_minmax(0,1fr)] xl:gap-8">
        <x-server.sidebar :server="$server" activeMenu="general" />
        <div class="w-full min-w-0">
            {{-- Outside the layout switch, so that the localhost server shows it too. --}}
            @if (filled($server->settings->ssh_host_key_pending))
                <x-ui.notice tone="danger" title="The SSH host key of this server changed" class="mb-4">
                    The server sent a host key that does not match the key that Coolify trusts. Check it on the
                    <a href="{{ route('server.connection', ['server_uuid' => $server->uuid]).'#server-host-key-section' }}" {{ wireNavigate() }}
                        class="underline">Connection</a> page.
                </x-ui.notice>
            @endif
            @if ($server->isLocalhost())
                @include('livewire.server.partials.localhost-general')
            @else
                @php
                    $provider = match (true) {
                        filled($server->hetzner_server_id) => 'Hetzner',
                        filled($server->digitalocean_droplet_id) => 'DigitalOcean',
                        filled($server->vultr_instance_id) => 'Vultr',
                        filled($server->hostinger_virtual_machine_id) => 'Hostinger',
                        default => null,
                    };
                    $providerStatus = match ($provider) {
                        'Hetzner' => $hetznerServerStatus,
                        'DigitalOcean' => $digitalOceanDropletStatus,
                        'Vultr' => $vultrInstanceStatus,
                        'Hostinger' => $hostingerVirtualMachineStatus,
                        default => null,
                    };
                    $canRefreshProvider = $provider && $server->cloudProviderToken && ! $server->isTransferredAway();
                    $providerStatusType = match (true) {
                        in_array($providerStatus, ['running', 'active']) => 'success',
                        in_array($providerStatus, ['starting', 'initializing', 'pending', 'new', 'initial', 'creating', 'unsuspending', 'recreating', 'restoring']) => 'warning',
                        in_array($providerStatus, ['off', 'stopped', 'suspended', 'archive', 'deleted', 'destroyed', 'error']) => 'error',
                        default => 'neutral',
                    };
                    $hasLinkableCloudProviders = (!$server->hetzner_server_id && $availableHetznerTokens->isNotEmpty())
                        || (!$server->vultr_instance_id && $availableVultrTokens->isNotEmpty())
                        || (!$server->digitalocean_droplet_id && $availableDigitalOceanTokens->isNotEmpty())
                        || (!$server->hostinger_virtual_machine_id && $availableHostingerTokens->isNotEmpty());
                    $hetznerMatch = $matchedHetznerServer
                        ? [
                            'name' => $matchedHetznerServer['name'] ?? 'Hetzner server',
                            'id' => $matchedHetznerServer['id'] ?? null,
                            'status' => $matchedHetznerServer['status'] ?? null,
                        ]
                        : null;
                    $digitalOceanMatch = $matchedDigitalOceanDroplet
                        ? [
                            'name' => $matchedDigitalOceanDroplet['name'] ?? 'DigitalOcean Droplet',
                            'id' => $matchedDigitalOceanDroplet['id'] ?? null,
                            'status' => $matchedDigitalOceanDroplet['status'] ?? null,
                        ]
                        : null;
                    $vultrMatch = $matchedVultrInstance
                        ? [
                            'name' => $matchedVultrInstance['label'] ?? $matchedVultrInstance['hostname'] ?? 'Vultr instance',
                            'id' => $matchedVultrInstance['id'] ?? null,
                            'status' => $matchedVultrInstance['status'] ?? null,
                        ]
                        : null;
                    $hostingerMatch = $matchedHostingerVirtualMachine
                        ? [
                            'name' => $matchedHostingerVirtualMachine['hostname'] ?? 'Hostinger VPS',
                            'id' => $matchedHostingerVirtualMachine['id'] ?? null,
                            'status' => $matchedHostingerVirtualMachine['state'] ?? null,
                        ]
                        : null;
                @endphp

                <form wire:submit.prevent="submit" class="application-settings-form flex flex-col gap-6">
                    {{-- Server role saves separately; keep dirty tracking on explicit-save fields. --}}
                    <x-unsaved-bar action="submit" targets="name,description,serverTimezone" />

                    <x-ui.section id="server-identity-section" title="Identity"
                        info="The icon, name and description Coolify shows for this server.">
                        <x-slot:actions>
                            @if ($hasLinkableCloudProviders)
                                <x-ui.popover label="Link provider" align="end" width="14rem">
                                    <x-slot:trigger>
                                        <x-ui.button>
                                            <x-ui.icon name="plus" :size="14" />
                                            Link provider
                                        </x-ui.button>
                                    </x-slot:trigger>
                                    @if (!$server->hetzner_server_id && $availableHetznerTokens->isNotEmpty())
                                        <x-server.provider-link-modal :server="$server" provider="hetzner"
                                            providerLabel="Hetzner" tokenModel="selectedHetznerTokenId"
                                            :tokens="$availableHetznerTokens" manualModel="manualHetznerServerId"
                                            manualLabel="Server ID" manualPlaceholder="12345678"
                                            searchByIdMethod="searchHetznerServerById"
                                            searchByIpMethod="searchHetznerServer" linkMethod="linkToHetzner"
                                            :searchError="$hetznerSearchError" :noMatch="$hetznerNoMatchFound"
                                            :matched="$hetznerMatch" />
                                    @endif
                                    @if (!$server->digitalocean_droplet_id && $availableDigitalOceanTokens->isNotEmpty())
                                        <x-server.provider-link-modal :server="$server" provider="digitalocean"
                                            providerLabel="DigitalOcean"
                                            tokenModel="selectedDigitalOceanTokenId"
                                            :tokens="$availableDigitalOceanTokens"
                                            manualModel="manualDigitalOceanDropletId"
                                            manualLabel="Droplet ID" manualPlaceholder="12345678"
                                            searchByIdMethod="searchDigitalOceanDropletById"
                                            searchByIpMethod="searchDigitalOceanDroplet"
                                            linkMethod="linkToDigitalOcean"
                                            :searchError="$digitalOceanSearchError"
                                            :noMatch="$digitalOceanNoMatchFound" :matched="$digitalOceanMatch" />
                                    @endif
                                    @if (!$server->vultr_instance_id && $availableVultrTokens->isNotEmpty())
                                        <x-server.provider-link-modal :server="$server" provider="vultr"
                                            providerLabel="Vultr" tokenModel="selectedVultrTokenId"
                                            :tokens="$availableVultrTokens" manualModel="manualVultrInstanceId"
                                            manualLabel="Instance ID" manualPlaceholder="6d4b…"
                                            searchByIdMethod="searchVultrInstanceById"
                                            searchByIpMethod="searchVultrInstance" linkMethod="linkToVultr"
                                            :searchError="$vultrSearchError" :noMatch="$vultrNoMatchFound"
                                            :matched="$vultrMatch" />
                                    @endif
                                    @if (!$server->hostinger_virtual_machine_id && $availableHostingerTokens->isNotEmpty())
                                        <x-server.provider-link-modal :server="$server" provider="hostinger"
                                            providerLabel="Hostinger" tokenModel="selectedHostingerTokenId"
                                            :tokens="$availableHostingerTokens"
                                            manualModel="manualHostingerVirtualMachineId"
                                            manualLabel="Virtual Machine ID" manualPlaceholder="17923"
                                            searchByIdMethod="searchHostingerVirtualMachineById"
                                            searchByIpMethod="searchHostingerVirtualMachine"
                                            linkMethod="linkToHostinger"
                                            :searchError="$hostingerSearchError" :noMatch="$hostingerNoMatchFound"
                                            :matched="$hostingerMatch" />
                                    @endif
                                </x-ui.popover>
                            @endif
                            @if ($server->isTransferredAway() && ! $server->isLocalhost())
                                @php
                                    $transferTarget = data_get($server->server_metadata, 'transfer.target_instance_url') ?: 'another Coolify instance';
                                    $transferredAt = data_get($server->server_metadata, 'transfer.transferred_at');
                                    $transferredAt = $transferredAt ? \Illuminate\Support\Carbon::parse($transferredAt)->toDayDateTimeString().' UTC' : 'the transfer';
                                @endphp
                                <x-modal-confirmation title="Take back a transferred server?"
                                    submitAction="enableManagement" :confirmWithPassword="false"
                                    temporaryDisableTwoStepConfirmation
                                    step2ButtonText="I understand, enable management"
                                    :confirmationText="$server->name"
                                    confirmationLabel="Enter the server name to take the server back."
                                    shortConfirmationLabel="Server name"
                                    :warningMessage="'<strong>Changes made on '.e($transferTarget).' after '.e($transferredAt).' are lost.</strong> This instance uses its copy of the settings and resources from the time of the transfer. Use this only when '.e($transferTarget).' is lost or cannot transfer the server back. Otherwise use Transfer back, which keeps those changes.'"
                                    :actions="[
                                        'This instance starts to run deployments, webhooks, scheduled tasks, backups, proxy updates, and monitoring for this server again.',
                                        'The server records that this instance owns it. The next time the other instance connects to the server, it stops managing it automatically.',
                                        'Sentinel on the server is reconfigured to send its data to this instance.',
                                        'This instance takes back its DNS records and shows the steps that finish the take back: webhooks, DNS, Sentinel, backups, and runners.',
                                    ]">
                                    <x-slot:trigger>
                                        <x-forms.button type="button" isError canGate="update" :canResource="$server">
                                            <x-reicon name="alert-triangle" class="size-3.5" />
                                            Enable management
                                        </x-forms.button>
                                    </x-slot:trigger>
                                </x-modal-confirmation>
                            @endif
                        </x-slot:actions>

                        @if ($server->isTransferredAway())
                            <x-ui.notice tone="danger" title="Transferred to another instance" class="mb-4">
                                This server was transferred to
                                <strong>{{ data_get($server->server_metadata, 'transfer.target_instance_url') ?: 'another Coolify instance' }}</strong>,
                                which manages it now. Use that instance. To undo the transfer, use
                                <a href="{{ route('server.transfer', ['server_uuid' => $server->uuid]) }}" {{ wireNavigate() }}
                                    class="underline">Transfer back</a>. Keep this archive until you are sure: it is the copy
                                that an undo uses.
                            </x-ui.notice>
                        @endif

                        <livewire:server.transfer-finish :server="$server" :key="'transfer-finish-'.$server->uuid" />

                        @if ($this->limaStartCommand)
                            <x-ui.notice tone="info" title="Start this Lima VM locally" class="mb-4">
                                <x-ui.code.block :code="$this->limaStartCommand" class="mt-2" />
                            </x-ui.notice>
                        @endif

                        @if ($server->isForceDisabled() && isCloud())
                            <x-ui.notice tone="danger" title="Server disabled" class="mb-4">
                                This server is disabled because the current plan server limit was exceeded.
                            </x-ui.notice>
                        @endif

                        @include('livewire.server.partials.force-disabled-callout')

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
                        info="How Coolify runs this server: its timezone, its role, its mode and the terminal of the dashboard.">
                        <div class="grid gap-x-4 gap-y-6 sm:grid-cols-2 lg:grid-cols-3">
                            <x-ui.field label="Server timezone">
                                <x-slot:labelSuffix><x-ui.tooltip label="About Server timezone" align="start"><x-slot:content>The timezone of the server. Coolify uses it for backups, cron jobs and the times it shows.</x-slot:content></x-ui.tooltip></x-slot:labelSuffix>
                                <x-forms.listbox searchable id="serverTimezone"
                                    searchPlaceholder="Search timezones" searchEmptyText="No matching timezone"
                                    :options="collect($this->timezoneCountries)->map(fn ($country, $timezone) => ['value' => $timezone, 'label' => $timezone, 'country' => $country])->values()->all()" :disabled="$isValidating" canGate="update" :canResource="$server" />
                            </x-ui.field>
                            @include('livewire.server.partials.server-role-field')
                            @include('livewire.server.partials.server-mode-field')
                            @can('update', $server)
                                <livewire:server.security.terminal-access :server_uuid="$server->uuid" :key="'terminal-access-'.$server->uuid" />
                            @endcan
                        </div>
                    </x-ui.section>

                    <x-ui.section id="server-information-section" title="System information"
                        info="Operating system, hardware and software versions, read from the server. Refresh to read them again.">
                        <x-slot:actions>
                            @if (filled($collectedAt = data_get($server->server_metadata, 'collected_at')))
                                <span class="text-xs text-neutral-500 dark:text-fg-dim">Updated
                                    {{ \Illuminate\Support\Carbon::parse($collectedAt)->diffForHumans() }}</span>
                            @endif
                            <x-ui.button size="sm" square label="{{ $server->server_metadata ? 'Refresh details' : 'Fetch server details' }}" wire:click="refreshServerMetadata" wire:loading.attr="disabled" wire:target="refreshServerMetadata" :disabled="! $server->isFunctional() && ! $canRefreshProvider" :tooltip="$server->isFunctional() || $canRefreshProvider ? null : 'Validate the connection first.'"><x-reicon name="refresh" variant="duotone" class="size-4" wire:loading.class="animate-spin" wire:target="refreshServerMetadata" /></x-ui.button>
                        </x-slot:actions>
                        @include('livewire.server.partials.server-details', ['server' => $server])
                    </x-ui.section>

                    @if ($provider)
                    <x-ui.section id="server-overview-section" title="Cloud server"
                        info="The cloud provider of this server and its power state.">
                        @if ($provider)
                            <x-slot:badges>
                                <x-status-badge :label="$provider . ($providerStatus ? ' · ' . ucfirst($providerStatus) : '')"
                                    :type="$providerStatusType" />
                            </x-slot:badges>
                        @endif
                        <x-slot:actions>
                            @if ($provider)
                                @if ($server->cloudProviderToken && ! $server->isTransferredAway())
                                    @if ($provider === 'Hetzner' && !$server->isFunctional() && $hetznerServerStatus === 'off')
                                        <x-forms.button type="button" wire:click.prevent="startHetznerServer" isHighlighted
                                            canGate="update" :canResource="$server">
                                            Power On
                                        </x-forms.button>
                                    @elseif ($provider === 'DigitalOcean' && $digitalOceanDropletStatus === 'off')
                                        <x-forms.button type="button" wire:click.prevent="startDigitalOceanDroplet"
                                            isHighlighted canGate="update" :canResource="$server">
                                            Power On
                                        </x-forms.button>
                                    @elseif ($provider === 'Vultr' && $vultrInstanceStatus === 'stopped')
                                        <x-forms.button type="button" wire:click.prevent="startVultrInstance" isHighlighted
                                            canGate="update" :canResource="$server">
                                            Power On
                                        </x-forms.button>
                                    @endif
                                @endif
                            @endif
                        </x-slot:actions>
                    </x-ui.section>
                    @endif

                </form>
            @endif
        </div>
    </div>

    <x-modal-confirmation title="Use this server for deployments and builds?"
        submitAction="confirmServerRoleChange" :confirmWithText="false" :confirmWithPassword="false"
        step2ButtonText="Enable deployments and builds"
        warningMessage="Builds can use a large amount of CPU and memory. During a build, deployed resources on this server can become slow or unreachable."
        :actions="['Enable builds on this deployment server.']">
        <x-slot:trigger>
            <x-ui.button id="server-role-confirmation-trigger" class="hidden" aria-hidden="true" />
        </x-slot:trigger>
    </x-modal-confirmation>

    @script
        <script>
            $wire.on('open-server-role-confirmation', () => {
                document.getElementById('server-role-confirmation-trigger')?.click();
            });
        </script>
    @endscript
</div>
