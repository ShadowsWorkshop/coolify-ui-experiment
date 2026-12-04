<div>
    <x-slot:title>
        Integration Tokens | Coolify
    </x-slot>

    <x-security.settings-layout>
        <div class="application-settings-form">
            <x-application.settings-section title="Integration tokens"
                description="Credentials used by third-party integrations such as DNS providers and secret managers.">
                <x-slot:actions>
                    @can('create', App\Models\IntegrationToken::class)
                        <x-modal-input title="New Integration Token">
                            <x-slot:content>
                                <x-ui.button variant="primary">
                                    <x-ui.icon name="plus" :size="14" />
                                    New token
                                </x-ui.button>
                            </x-slot:content>
                            <livewire:security.integration-token-form :modal_mode="true"
                                wire:key="new-integration-token" />
                        </x-modal-input>
                    @endcan
                </x-slot:actions>

                @if ($tokens->isEmpty())
                    <x-empty title="No integration tokens"
                        description="Add a provider token to connect a third-party integration."
                        icon-name="keys" size="sm" />
                @else
                    <x-ui.table columns="minmax(0,1fr) 8rem minmax(0,1fr) 2rem" label="Integration tokens">
                        @foreach ($tokens as $savedToken)
                            <div wire:key="integration-token-{{ $savedToken->id }}"
                                class="border-b border-neutral-200 last:border-b-0 dark:border-white/[0.07]"
                                x-data="{
                                    visible: true,
                                    tokenName: @js($savedToken->name),
                                    tokenCapabilities: @js($savedToken->capabilities),
                                }"
                                x-show="visible"
                                x-on:integration-token-updated.window="
                                    if ($event.detail.uuid === @js($savedToken->uuid)) {
                                        tokenName = $event.detail.name;
                                        tokenCapabilities = $event.detail.capabilities;
                                    }
                                "
                                x-on:integration-token-deleted.window="
                                    if ($event.detail.uuid === @js($savedToken->uuid)) visible = false
                                ">
                            <x-modal-input title="Edit Integration Token" isFullWidth :wireIgnore="false"
                                :contentClicks="false">
                                <x-slot:content>
                                    <x-ui.table.row class="min-h-14 w-full text-left">
                                        <x-ui.table.cell label="Token">
                                            <h3 class="truncate text-[13px]! font-semibold! text-black dark:text-fg">
                                                <span x-text="tokenName"></span>
                                            </h3>
                                        </x-ui.table.cell>
                                        <x-ui.table.cell label="Provider" align="center" class="text-[12px] text-neutral-500 dark:text-fg-dim">
                                            {{ $savedToken->providerName() }}
                                        </x-ui.table.cell>
                                        <x-ui.table.cell label="Capabilities">
                                            <div class="flex flex-wrap items-center gap-1">
                                                <template x-for="capability in tokenCapabilities" x-bind:key="capability">
                                                    <x-ui.badge variant="tag" class="uppercase" x-text="capability"></x-ui.badge>
                                                </template>
                                                @if ($savedToken->provider === 'cloudflare')
                                                    @if ($savedToken->automaticDnsEnabled())
                                                        <x-ui.badge variant="tag" tone="success" class="uppercase">Auto DNS</x-ui.badge>
                                                    @endif
                                                    <span class="text-[11px] text-neutral-500 dark:text-fg-dim">
                                                        {{ $savedToken->dns_zones_count }} {{ Str::plural('zone', $savedToken->dns_zones_count) }}
                                                    </span>
                                                @endif
                                            </div>
                                        </x-ui.table.cell>
                                        <x-ui.table.actions>
                                            <x-ui.button variant="ghost" square size="sm"
                                                x-bind:aria-label="`Edit ${tokenName}`" x-on:click="modalOpen=true">
                                                <x-ui.icon name="settings" :size="14" />
                                            </x-ui.button>
                                        </x-ui.table.actions>
                                    </x-ui.table.row>
                                </x-slot:content>
                                <livewire:security.integration-token-editor
                                    :integration_token_uuid="$savedToken->uuid"
                                    :key="'integration-token-editor-'.$savedToken->uuid" />
                            </x-modal-input>
                            </div>
                        @endforeach
                    </x-ui.table>
                @endif
            </x-application.settings-section>
        </div>
    </x-security.settings-layout>
</div>
