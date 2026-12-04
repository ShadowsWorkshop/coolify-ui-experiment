<div class="w-full">
    @if ($limit_reached)
        <x-limit-reached name="servers" />
    @else
        @php
            $privateKeyOptions = $private_keys
                ->map(fn ($key) => ['value' => $key->id, 'label' => $key->name])
                ->values()
                ->all();
        @endphp

        <form wire:submit="submit">
            <x-ui.section title="Connect a server"
                description="Add an existing Linux server using its SSH connection details.">
                <x-slot:actions>
                    <x-ui.button type="submit" variant="primary">
                        Continue
                        <x-ui.icon name="arrow-right" :size="14" />
                    </x-ui.button>
                </x-slot:actions>

                <div class="mb-5">
                    <x-forms.input id="ip" label="IP address or domain" required
                        helper="For example 127.0.0.1 or server.example.com." />
                </div>

                <div class="mb-5">
                    <div class="flex items-end gap-3">
                        <div class="min-w-0 flex-1">
                            <x-forms.listbox id="private_key_id" label="Private key"
                                placeholder="Select a private key" :options="$privateKeyOptions" />
                        </div>
                        @can('create', App\Models\PrivateKey::class)
                            <x-ui.menu hover label="New key" class="shrink-0" panel-class="w-52">
                                <x-slot:trigger>
                                    <x-ui.button>
                                        <x-ui.icon name="plus" :size="14" />
                                        New key
                                        <x-ui.icon name="chevron-down" :size="12" class="opacity-55" />
                                    </x-ui.button>
                                </x-slot:trigger>
                                <x-ui.menu.item icon="keys" wire:click="generatePrivateKey('ed25519')">
                                    Generate ED25519
                                </x-ui.menu.item>
                                <x-ui.menu.item icon="keys" wire:click="generatePrivateKey('rsa')">
                                    Generate RSA
                                </x-ui.menu.item>
                                <x-modal-input title="Add Private Key Manually">
                                    <x-slot:content>
                                        <x-ui.menu.item icon="plus">Add manually</x-ui.menu.item>
                                    </x-slot:content>
                                    <livewire:security.private-key.create :modal_mode="true" from="server" />
                                </x-modal-input>
                            </x-ui.menu>
                        @endcan
                    </div>
                </div>

                <div class="grid gap-4 border-t border-neutral-200 pt-4 lg:grid-cols-2 dark:border-white/[0.08]">
                    <x-forms.input id="name" label="Name" required />
                    <x-forms.input id="description" label="Description" />
                </div>

                <x-ui.disclosure title="Advanced settings" class="mt-5 border-t border-neutral-200 pt-4 dark:border-white/[0.08]"
                    content-class="flex flex-col gap-4">
                    <div class="grid gap-4 lg:grid-cols-2">
                        <x-forms.input id="user" label="User" required
                            helper="Non-root SSH users are experimental." />
                        <x-forms.input type="number" id="port" label="Port" required />
                    </div>
                    <x-forms.listbox id="server_role"
                        helper="Choose whether this server runs deployments, application builds, or both. GitHub Actions runners need the Builds only or the Deployments and builds role."
                        label="Server role" :options="[
                            ['value' => 'deployment', 'label' => 'Deployments only', 'description' => 'Runs your resources. Images are built on a build server.'],
                            ['value' => 'build', 'label' => 'Builds only', 'description' => 'Builds images for other servers and runs GitHub Actions runners.'],
                            ['value' => 'both', 'label' => 'Deployments and builds', 'description' => 'Builds and runs your resources on this server. Can also run GitHub Actions runners.'],
                        ]" />
                </x-ui.disclosure>
            </x-ui.section>
            @include('livewire.server.new.partials.image-scanning')
        </form>
    @endif
</div>
