<div class="w-full">
    <x-slot:title>
        New Server | Coolify
    </x-slot>

    <div class="mb-5 flex min-h-9 flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <h1 class="min-w-0 text-[24px]! leading-7! font-semibold! tracking-tight!">New server</h1>
        <div class="flex flex-wrap items-center gap-2">
            @if ($selectedType)
                <x-ui.button :href="route('server.create')" navigate>
                    Change method
                </x-ui.button>
            @endif
        </div>
    </div>

    @if (!$selectedType)
        <div class="application-settings-form flex flex-col gap-6">
            <x-ui.section title="Add a server" description="Connect a server you already manage." flush>
                <div class="grid grid-cols-1 gap-3 p-3 sm:grid-cols-2 lg:grid-cols-4">
                    <x-ui.card name="IP address or domain" :href="route('server.create.type', ['type' => 'manual'])"
                        description="Connect an existing server over SSH." icon="servers" />
                </div>
            </x-ui.section>

            @can('viewAny', App\Models\CloudProviderToken::class)
                <x-ui.section title="Provision a server" description="Create a server with a cloud provider." flush>
                    <div class="grid grid-cols-1 gap-3 p-3 sm:grid-cols-2 lg:grid-cols-4">
                        <x-ui.card name="Hetzner" :href="route('server.create.type', ['type' => 'hetzner'])"
                            description="Provision from Hetzner Cloud.">
                            <x-slot:avatar><img src="{{ asset('svgs/hetzner.svg') }}" alt="" class="size-6"></x-slot:avatar>
                        </x-ui.card>
                        <x-ui.card name="Vultr" :href="route('server.create.type', ['type' => 'vultr'])"
                            description="Provision from Vultr Cloud.">
                            <x-slot:avatar><img src="https://www.vultr.com/media/logo_ondark.svg" alt=""
                                    class="size-6 object-cover object-left"></x-slot:avatar>
                        </x-ui.card>
                        <x-ui.card name="DigitalOcean" :href="route('server.create.type', ['type' => 'digital-ocean'])"
                            description="Provision a new Droplet.">
                            <x-slot:avatar><x-digital-ocean-icon class="size-6" /></x-slot:avatar>
                        </x-ui.card>
                        <x-ui.card name="Hostinger" :href="route('server.create.type', ['type' => 'hostinger'])"
                            description="Purchase and provision a new VPS.">
                            <x-slot:avatar><x-hostinger-icon class="size-6 text-[#673de6]" /></x-slot:avatar>
                        </x-ui.card>
                    </div>
                </x-ui.section>
            @endcan
        </div>
    @else
        <div class="application-settings-form">
            @if ($selectedType === 'hetzner')
                <livewire:server.new.by-hetzner :private_keys="$private_keys" :limit_reached="$limit_reached"
                    :selected-token-uuid="$selectedTokenUuid"
                    wire:key="new-server-hetzner-{{ $selectedTokenUuid ?? 'select' }}" />
            @elseif ($selectedType === 'vultr')
                <livewire:server.new.by-vultr :private_keys="$private_keys" :limit_reached="$limit_reached"
                    :selected-token-uuid="$selectedTokenUuid"
                    wire:key="new-server-vultr-{{ $selectedTokenUuid ?? 'select' }}" />
            @elseif ($selectedType === 'digital-ocean')
                <livewire:server.new.by-digital-ocean :private_keys="$private_keys" :limit_reached="$limit_reached"
                    :selected-token-uuid="$selectedTokenUuid"
                    wire:key="new-server-digital-ocean-{{ $selectedTokenUuid ?? 'select' }}" />
            @elseif ($selectedType === 'hostinger')
                <livewire:server.new.by-hostinger :private_keys="$private_keys" :limit_reached="$limit_reached"
                    :selected-token-uuid="$selectedTokenUuid"
                    wire:key="new-server-hostinger-{{ $selectedTokenUuid ?? 'select' }}" />
            @else
                <livewire:server.new.by-ip :private_keys="$private_keys" :limit_reached="$limit_reached"
                    key="new-server-manual" />
            @endif
        </div>
    @endif
</div>
