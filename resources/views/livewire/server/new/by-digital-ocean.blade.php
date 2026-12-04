<div class="w-full">
    @if ($limit_reached)
        <x-limit-reached name="servers" />
    @elseif ($current_step === 1)
        <div class="flex flex-col gap-6">
            <x-server.provider-token-picker provider="digitalocean" providerLabel="DigitalOcean"
                routeType="digital-ocean" :tokens="$available_tokens" />
            <p class="text-[11px] text-neutral-500 dark:text-fg-faint">
                New to DigitalOcean?
                <a href="https://coolify.io/digitalocean" target="_blank"
                    class="font-medium text-coollabs hover:underline dark:text-brand-light">Create an account</a>
                through Coolify's referral link.
            </p>
        </div>
    @elseif ($current_step === 2)
        <div wire:init="loadDigitalOceanData">
            @if ($loading_data)
                <x-ui.section title="Loading DigitalOcean"
                    description="Fetching regions, sizes, images, and account resources.">
                    <x-skeleton.form :fields="6" label="Loading DigitalOcean data" />
                </x-ui.section>
            @elseif ($provider_data_error)
                <x-ui.section title="Unable to load DigitalOcean"
                    description="The selected token could not access the provider API.">
                    <x-ui.notice tone="error" title="Provider request failed">
                        <pre class="mt-2 whitespace-pre-wrap break-words text-[11px]">{{ $provider_data_error }}</pre>
                    </x-ui.notice>
                    <div class="mt-4">
                        <x-ui.button :href="route('server.create.type', ['type' => 'digital-ocean'])" navigate>Select another token</x-ui.button>
                    </div>
                </x-ui.section>
            @else
                @php
                    $regionOptions = collect($regions)->map(fn ($region) => [
                        'value' => $region['slug'],
                        'label' => $region['name'] ?? $region['slug'],
                    ])->values()->all();
                    $sizeOptions = collect($this->availableSizes)->map(function ($size) {
                        $label = $size['slug']
                            . ' · ' . ($size['memory'] ?? '?') . ' MB RAM'
                            . ' · ' . ($size['vcpus'] ?? '?') . ' vCPU'
                            . (isset($size['disk']) ? ' · ' . $size['disk'] . ' GB' : '');
                        return [
                            'value' => $size['slug'],
                            'label' => isset($size['price_monthly'])
                                ? $label . ' · $' . number_format((float) $size['price_monthly'], 2) . '/mo'
                                : $label,
                        ];
                    })->values()->all();
                    $imageOptions = collect($this->availableImages)->map(fn ($image) => [
                        'value' => $image['slug'] ?? $image['id'],
                        'label' => trim(($image['distribution'] ?? '') . ' ' . ($image['name'] ?? $image['slug'] ?? $image['id'])),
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
                    <x-ui.section title="DigitalOcean Droplet"
                        description="Choose the region, size, image, and Coolify SSH key.">
                        <x-slot:actions>
                            <x-ui.button type="submit" variant="primary" :disabled="!$private_key_id">
                                Buy and create
                                @if ($this->selectedDropletPrice)
                                    <span class="opacity-70">· {{ $this->selectedDropletPrice }}/mo</span>
                                @endif
                            </x-ui.button>
                        </x-slot:actions>

                        <div class="grid gap-4 lg:grid-cols-2">
                            <div class="lg:col-span-2">
                                <x-forms.input id="server_name" label="Server name"
                                    helper="A friendly name shown in Coolify." />
                            </div>
                            <x-forms.listbox id="selected_region" label="Region" required live
                                placeholder="Select a region" :options="$regionOptions" />
                            <x-forms.listbox id="selected_size" label="Size" required live
                                :disabled="!$selected_region" placeholder="Select a size"
                                :options="$sizeOptions" />
                            <x-forms.listbox id="selected_image" label="Image" required
                                :disabled="!$selected_size" placeholder="Select an image"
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
                                    helper="This key is added to the Droplet automatically." />
                            @endif
                        </div>
                    </x-ui.section>

                    <x-ui.section title="Advanced options"
                        description="Provider SSH keys, networking, monitoring, and cloud-init.">
                        @if (count($this->advancedDigitalOceanOptionsSummary) > 0)
                            <div class="mb-4 flex flex-wrap gap-1.5">
                                @foreach ($this->advancedDigitalOceanOptionsSummary as $summaryItem)
                                    <x-ui.badge variant="tag">{{ $summaryItem }}</x-ui.badge>
                                @endforeach
                            </div>
                        @endif

                        <div class="flex flex-col gap-4">
                            <x-forms.listbox label="Extra SSH keys" id="selectedDigitalOceanSshKeyIds"
                                helper="Existing keys from the DigitalOcean account." multiple searchable
                                :disabled="count($digitalOceanSshKeys) === 0" searchPlaceholder="Search SSH keys…"
                                :placeholder="count($digitalOceanSshKeys) ? 'Select SSH keys' : 'No account keys found'"
                                :options="collect($digitalOceanSshKeys)->map(fn ($sshKey) => ['value' => $sshKey['id'], 'label' => $sshKey['name'] ?? $sshKey['fingerprint']])->values()->all()" />

                            <div class="grid gap-3 lg:grid-cols-2">
                                <x-forms.checkbox id="enable_ipv6" label="Enable IPv6" fullWidth />
                                <x-forms.checkbox id="monitoring" label="Enable DigitalOcean monitoring"
                                    fullWidth />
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
