<div class="application-settings-form">
    <x-application.settings-section title="Cloud tokens"
        description="Provider credentials used to provision cloud servers.">
        <x-slot:actions>
            @can('create', App\Models\CloudProviderToken::class)
                <x-modal-input title="New Cloud Token">
                    <x-slot:content>
                        <x-ui.button variant="primary">
                            <x-ui.icon name="plus" :size="14" />
                            New token
                        </x-ui.button>
                    </x-slot:content>
                    <livewire:security.cloud-provider-token-form :modal_mode="true" wire:key="new-cloud-provider-token" />
                </x-modal-input>
            @endcan
        </x-slot:actions>
        @if ($tokens->isEmpty())
            <x-empty title="No cloud tokens"
                description="Add a provider token to provision new cloud servers." icon-name="keys" size="sm" />
        @else
            <x-ui.table columns="minmax(0,1fr) 8rem minmax(0,1fr) 4.5rem" label="Cloud tokens">
                <x-slot:head>
                    <x-ui.table.th class="pl-11">Token</x-ui.table.th>
                    <x-ui.table.th align="center">Provider</x-ui.table.th>
                    <x-ui.table.th>Description</x-ui.table.th>
                    <x-ui.table.th align="right">Actions</x-ui.table.th>
                </x-slot:head>
                @foreach ($tokens as $savedToken)
                    <x-modal-input title="Edit Cloud Token" isFullWidth :wireIgnore="false" :contentClicks="false"
                        wire:key="cloud-token-{{ $savedToken->id }}"
                        class="border-b border-neutral-200 last:border-b-0 dark:border-white/[0.07]">
                        <x-slot:content>
                            <x-ui.table.row class="min-h-14 w-full text-left">
                                <x-ui.table.cell label="Token">
                                    <div class="flex min-w-0 items-center gap-3">
                                        <x-ui.avatar :name="$savedToken->name" icon="keys" shape="square" aria-hidden="true" />
                                        <h3 class="min-w-0 flex-1 truncate text-[13px]! leading-4! font-semibold! text-black dark:text-fg">
                                            {{ $savedToken->name }}
                                        </h3>
                                    </div>
                                </x-ui.table.cell>
                                <x-ui.table.cell label="Provider" align="center">
                                    <x-ui.badge variant="tag">
                                        {{ $savedToken->provider === 'digitalocean' ? 'DigitalOcean' : ucfirst($savedToken->provider) }}
                                    </x-ui.badge>
                                </x-ui.table.cell>
                                <x-ui.table.cell label="Description">
                                    <p class="truncate text-[12px] text-neutral-500 dark:text-fg-dim">{{ $savedToken->description ?: '-' }}</p>
                                </x-ui.table.cell>
                                <x-ui.table.actions>
                                    <x-ui.button variant="ghost" square size="sm" :label="'Edit '.$savedToken->name"
                                        x-on:click="modalOpen=true">
                                        <x-ui.icon name="settings" :size="14" />
                                    </x-ui.button>
                                </x-ui.table.actions>
                            </x-ui.table.row>
                        </x-slot:content>
                        <livewire:security.cloud-provider-token.show :cloud_token_uuid="$savedToken->uuid"
                            :modalMode="true" :key="'cloud-token-editor-'.$savedToken->uuid" />
                    </x-modal-input>
                @endforeach
            </x-ui.table>
        @endif
    </x-application.settings-section>

</div>
