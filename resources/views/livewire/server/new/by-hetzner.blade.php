<div class="w-full">
    @if ($limit_reached)
        <x-limit-reached name="servers" />
    @elseif ($current_step === 1)
        <div class="flex flex-col gap-6">
            <x-server.provider-token-picker provider="hetzner" providerLabel="Hetzner"
                :tokens="$available_tokens" />
            <p class="text-[11px] text-neutral-500 dark:text-fg-faint">
                New to Hetzner?
                <a href="https://coolify.io/hetzner" target="_blank"
                    class="font-medium text-coollabs hover:underline dark:text-brand-light">Create an account</a>
                through Coolify's affiliate link.
            </p>
        </div>
    @elseif ($current_step === 2)
        <div wire:init="loadHetznerData">
            @if ($loading_data)
                <x-ui.section title="Loading Hetzner"
                    description="Fetching locations, server types, images, and account resources.">
                    <x-skeleton.form :fields="6" label="Loading Hetzner data" />
                </x-ui.section>
            @elseif ($provider_data_error)
                <x-ui.section title="Unable to load Hetzner"
                    description="The selected token could not access the provider API.">
                    <x-ui.notice tone="error" title="Provider request failed">
                        <pre class="mt-2 whitespace-pre-wrap break-words text-[11px]">{{ $provider_data_error }}</pre>
                    </x-ui.notice>
                    <div class="mt-4">
                        <x-ui.button :href="route('server.create.type', ['type' => 'hetzner'])" navigate>Select another token</x-ui.button>
                    </div>
                </x-ui.section>
            @else
                @php
                    $locationOptions = collect($locations)->map(fn ($location) => [
                        'value' => $location['name'],
                        'label' => $location['city'] . ' · ' . $location['country'],
                    ])->values()->all();
                    $serverTypeOptions = collect($this->availableServerTypes)->map(function ($type) {
                        $price = data_get($type, 'prices.0.price_monthly.gross');
                        $label = ($type['description'] ?? $type['name'])
                            . ' · ' . ($type['cores'] ?? '?') . ' vCPU'
                            . ' · ' . ($type['memory'] ?? '?') . ' GB RAM'
                            . ' · ' . ($type['disk'] ?? '?') . ' GB';
                        $label = $price ? $label . ' · €' . number_format($price, 2) . '/mo' : $label;
                        return [
                            'value' => $type['name'],
                            'label' => $type['out_of_stock'] ? $label . ' · Out of stock' : $label,
                            'disabled' => $type['out_of_stock'],
                        ];
                    })->values()->all();
                    $imageOptions = collect($this->availableImages)->map(fn ($image) => [
                        'value' => $image['id'],
                        'label' => ($image['description'] ?? $image['name'])
                            . (isset($image['architecture']) ? ' · ' . $image['architecture'] : ''),
                    ])->values()->all();
                    $privateKeyOptions = $private_keys->map(fn ($key) => [
                        'value' => $key->id,
                        'label' => $key->name,
                    ])->values()->all();
                    $scriptOptions = collect([
                        ['value' => '', 'label' => 'Start with an empty script'],
                        ...$saved_cloud_init_scripts->map(fn ($script) => [
                            'value' => $script->id,
                            'label' => $script->name,
                        ])->all(),
                    ])->all();
                @endphp

                <form wire:submit="submit" class="flex flex-col gap-6">
                    <x-ui.section title="Hetzner server"
                        description="Choose the location, hardware, operating system, and Coolify SSH key.">
                        <x-slot:actions>
                            <x-ui.button type="submit" variant="primary" :disabled="!$private_key_id">
                                Buy and create
                                @if ($this->selectedServerPrice)
                                    <span class="opacity-70">· {{ $this->selectedServerPrice }}/mo</span>
                                @endif
                            </x-ui.button>
                        </x-slot:actions>

                        <div class="grid gap-4 lg:grid-cols-2">
                            <div class="lg:col-span-2">
                                <x-forms.input id="server_name" label="Server name"
                                    helper="A friendly name shown in Coolify." />
                            </div>
                            <x-forms.listbox id="selected_location" label="Location" required live
                                placeholder="Select a location" :options="$locationOptions" />
                            <x-forms.listbox id="selected_server_type" label="Server type" required live
                                :disabled="!$selected_location" placeholder="Select a server type"
                                :options="$serverTypeOptions" />
                            <x-forms.listbox id="selected_image" label="Image" required
                                :disabled="!$selected_server_type" placeholder="Select an image"
                                :options="$imageOptions" />
                            @if ($private_keys->isEmpty())
                                <x-ui.field label="Private key" required>
                                    <x-ui.notice variant="row" tone="warning" title="A private key is required.">
                                        <x-slot:action>
                                            <x-modal-input title="New Private Key">
                                                <x-slot:content>
                                                    <x-ui.button size="sm">Create key</x-ui.button>
                                                </x-slot:content>
                                                <livewire:security.private-key.create :modal_mode="true" from="server" />
                                            </x-modal-input>
                                        </x-slot:action>
                                    </x-ui.notice>
                                </x-ui.field>
                            @else
                                <x-forms.listbox id="private_key_id" label="Private key" required
                                    placeholder="Select a private key" :options="$privateKeyOptions"
                                    helper="This key is added to the Hetzner server automatically." />
                            @endif
                        </div>
                    </x-ui.section>

                    <x-ui.section title="Advanced options"
                        description="Provider SSH keys, networking, backups, and cloud-init.">
                        @if (count($this->advancedHetznerOptionsSummary) > 0)
                            <div class="mb-4 flex flex-wrap gap-1.5">
                                @foreach ($this->advancedHetznerOptionsSummary as $summaryItem)
                                    <x-ui.badge variant="tag">{{ $summaryItem }}</x-ui.badge>
                                @endforeach
                            </div>
                        @endif

                        <div class="flex flex-col gap-4">
                            <x-forms.listbox label="Extra SSH keys" id="selectedHetznerSshKeyIds"
                                helper="Existing keys from the Hetzner account." multiple searchable
                                :disabled="count($hetznerSshKeys) === 0" searchPlaceholder="Search SSH keys…"
                                :placeholder="count($hetznerSshKeys) ? 'Select SSH keys' : 'No account keys found'"
                                :options="collect($hetznerSshKeys)->map(fn ($sshKey) => ['value' => $sshKey['id'], 'label' => $sshKey['name']])->values()->all()" />

                            <div class="grid gap-4 lg:grid-cols-2">
                                <x-forms.listbox label="Firewalls" id="selectedHetznerFirewallIds"
                                    multiple searchable :disabled="count($hetznerFirewalls) === 0"
                                    searchPlaceholder="Search firewalls…"
                                    :placeholder="count($hetznerFirewalls) ? 'Select firewalls' : 'No firewalls found'"
                                    :options="collect($hetznerFirewalls)->map(fn ($firewall) => ['value' => $firewall['id'], 'label' => $firewall['name']])->values()->all()" />
                                <x-forms.listbox label="Private networks" id="selectedHetznerNetworkIds"
                                    multiple searchable :disabled="count($this->availableNetworks) === 0"
                                    searchPlaceholder="Search networks…"
                                    :placeholder="count($this->availableNetworks) ? 'Select networks' : 'No compatible networks'"
                                    :options="collect($this->availableNetworks)->map(fn ($network) => [
                                        'value' => $network['id'],
                                        'label' => $network['name'],
                                        'description' => $network['ip_range'],
                                    ])->values()->all()" />
                            </div>

                            <div class="grid gap-3 lg:grid-cols-3">
                                <x-forms.checkbox id="enable_ipv4" label="Enable IPv4" fullWidth />
                                <x-forms.checkbox id="enable_ipv6" label="Enable IPv6" fullWidth />
                                <x-forms.checkbox id="enable_backups" label="Enable Hetzner backups" fullWidth
                                    helper="Adds 20% to the provider server price." />
                            </div>

                            <div class="border-t border-neutral-200 pt-4 dark:border-white/[0.08]">
                                @if (!$show_cloud_init_script && blank($cloud_init_script) && blank($selected_cloud_init_script_id))
                                    <x-ui.button wire:click="showCloudInitScript">
                                        <x-ui.icon name="plus" :size="14" />
                                        Add cloud-init script
                                    </x-ui.button>
                                @else
                                    <div class="flex flex-col gap-4">
                                        <div class="grid items-end gap-3 lg:grid-cols-[minmax(0,1fr)_auto]">
                                            <x-forms.listbox id="selected_cloud_init_script_id"
                                                label="Saved cloud-init script" live :options="$scriptOptions" />
                                            <x-ui.button
                                                wire:click="clearCloudInitScript">Clear</x-ui.button>
                                        </div>
                                        <x-forms.textarea id="cloud_init_script" label="Cloud-init script"
                                            rows="8" monospace />
                                        <div class="grid items-end gap-4 lg:grid-cols-2">
                                            <x-forms.checkbox id="save_cloud_init_script"
                                                label="Save this script for later" />
                                            @if ($save_cloud_init_script)
                                                <x-forms.input id="cloud_init_script_name" label="Saved script name" />
                                            @endif
                                        </div>
                                    </div>
                                @endif
                            </div>
                        </div>
                    </x-ui.section>
                    @include('livewire.server.new.partials.image-scanning')
                </form>
            @endif
        </div>
    @endif
</div>
