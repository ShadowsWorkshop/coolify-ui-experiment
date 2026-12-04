<div>
    <x-slot:title>
        {{ data_get_str($server, 'name')->limit(24) }} > Deployments | Coolify
    </x-slot>

    <livewire:server.navbar :server="$server" />

    <div
        class="server-settings-workspace application-settings-workspace mt-4 grid w-full max-w-none min-w-0 gap-8 lg:mt-0 xl:grid-cols-[210px_minmax(0,1fr)] xl:gap-8">
        <x-server.sidebar :server="$server" activeMenu="deployments" />
        <div class="flex w-full min-w-0 flex-col gap-6">
            <form wire:submit.prevent="submit" class="application-settings-form flex flex-col gap-6">
                <x-unsaved-bar action="submit" targets="baseDomains" />
                <x-ui.section id="server-deployments-section" title="Deployments"
                    info="The domains that new resources on this server use.">
                    <div class="grid gap-4 lg:grid-cols-2">
                        @if (!$isSwarmWorker && $serverRole !== 'build')
                            <x-ui.field label="Base domain" for="baseDomains" error-key="baseDomains"
                                helper="New resources get a generated subdomain on every base domain. The first one is the main address. With none, Coolify uses an sslip.io domain.">
                                <x-ui.tag-input id="baseDomains" wire:model="baseDomains" :value="$baseDomains" aria-label="Base domain"
                                    placeholder="Add a domain" :invalid="$errors->has('baseDomains') || $errors->has('baseDomains.*')"
                                    :disabled="$isValidating || ! auth()->user()?->can('update', $server)" />
                                @foreach ($errors->get('baseDomains.*') as $messages)
                                    <p class="text-[12px] text-error">{{ $messages[0] }}</p>
                                @endforeach
                            </x-ui.field>
                        @endif
                    </div>
                </x-ui.section>
            </form>

            {{-- Concurrent builds, deployment timeout, queue limit (were on the Advanced page). --}}
            <livewire:server.settings-section :server_uuid="$server->uuid" part="builds"
                :key="'server-builds-'.$server->uuid" />

            <livewire:server.recent-deployments :server="$server" :key="'server-recent-deployments-'.$server->uuid" />
        </div>
    </div>
</div>
