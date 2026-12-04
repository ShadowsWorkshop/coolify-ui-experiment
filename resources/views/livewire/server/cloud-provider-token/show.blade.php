<div>
    <x-slot:title>
        {{ data_get_str($server, 'name')->limit(10) }} > Cloud Token | Coolify
    </x-slot>

    <livewire:server.navbar :server="$server" />

    <div
        class="server-settings-workspace application-settings-workspace mt-4 grid w-full max-w-none min-w-0 gap-8 lg:mt-0 xl:grid-cols-[210px_minmax(0,1fr)] xl:gap-8">
        <x-server.sidebar :server="$server" activeMenu="cloud-provider-token" />

        <div class="application-settings-form w-full">
            @if ($server->hetzner_server_id || $server->vultr_instance_id || $server->digitalocean_droplet_id || $server->hostinger_virtual_machine_id)
                <x-ui.section id="server-cloud-token-section"
                    title="{{ $providerName }} token"
                    helper="Choose the cloud credential used to manage this server." flush>
                    <x-slot:actions>
                        <div class="flex items-center gap-2">
                            <x-forms.button canGate="update" :canResource="$server"
                                wire:click.prevent="validateToken">
                                <x-reicon name="refresh" class="size-3.5" />
                                Validate token
                            </x-forms.button>
                            @can('create', App\Models\CloudProviderToken::class)
                                <x-modal-input buttonTitle="+ Add" title="Add {{ $providerName }} Token">
                                    <livewire:security.cloud-provider-token-form :modal_mode="true"
                                        :provider="$provider" />
                                </x-modal-input>
                            @endcan
                        </div>
                    </x-slot:actions>

                    @if (count($cloudProviderTokens) > 0)
                        <x-ui.rows variant="list" padded>
                            @foreach ($cloudProviderTokens as $token)
                                <x-ui.rows.row>
                                    <x-slot:leading><x-ui.avatar :name="$token->name" icon="keys" shape="square" :size="36" /></x-slot:leading>
                                    <div class="flex flex-wrap items-center gap-2">
                                        <p class="ui-row-title">{{ $token->name }}</p>
                                        @if (data_get($server, 'cloudProviderToken.id') === $token->id)
                                            <x-status-badge status="Active" type="success" />
                                        @endif
                                    </div>
                                    <p class="ui-row-description mt-0.5">
                                        {{ $token->description ?: 'Created ' . $token->created_at->diffForHumans() }}
                                    </p>
                                    @if (data_get($server, 'cloudProviderToken.id') !== $token->id)
                                        <x-slot:actions>
                                            <x-forms.button canGate="update" :canResource="$server"
                                                wire:click="setCloudProviderToken({{ $token->id }})">
                                                Use this token
                                            </x-forms.button>
                                        </x-slot:actions>
                                    @endif
                                </x-ui.rows.row>
                            @endforeach
                        </x-ui.rows>
                    @else
                        <x-ui.empty size="sm" title="No {{ $providerName }} tokens"
                            description="Add a token to manage this server through {{ $providerName }}."
                            icon="keys" />
                    @endif
                </x-ui.section>
            @else
                <x-ui.section title="Cloud token"
                    helper="Cloud credentials are available for servers created through a supported provider.">
                    <x-ui.empty size="sm" title="No cloud provider integration"
                        description="This server was not created through a supported cloud provider, so it does not require a managed cloud token."
                        icon="keys" />
                </x-ui.section>
            @endif
        </div>
    </div>
</div>
