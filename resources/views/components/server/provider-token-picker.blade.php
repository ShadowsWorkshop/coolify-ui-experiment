@props([
    'provider',
    'providerLabel',
    'routeType' => null,
    'tokens',
])

<x-application.settings-section title="{{ $providerLabel }} account"
    description="Choose the cloud credential Coolify should use for this server." flush>
    @if ($tokens->isEmpty())
        <x-ui.empty title="No {{ $providerLabel }} tokens"
            description="Add an API token to continue provisioning." icon="keys" size="sm">
            <x-slot:actions>
                <x-modal-input title="Add {{ $providerLabel }} Token">
                    <x-slot:content>
                        <x-ui.button variant="primary">
                            <x-reicon name="plus" class="size-3.5" />
                            Add token
                        </x-ui.button>
                    </x-slot:content>
                    <livewire:security.cloud-provider-token-form :modal_mode="true" :provider="$provider"
                        wire:key="new-server-provider-token-{{ $provider }}" />
                </x-modal-input>
            </x-slot:actions>
        </x-ui.empty>
    @else
        <div class="grid grid-cols-1 gap-3 p-3 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ($tokens as $token)
                <x-ui.card wire:key="{{ $provider }}-token-{{ $token->id }}" icon="keys"
                    :name="$token->name ?? $providerLabel . ' token'"
                    :description="$token->description ?: 'Use this token to provision the server.'"
                    :href="route('server.create.token', ['type' => $routeType ?: $provider, 'token_uuid' => $token->uuid])" />
            @endforeach
        </div>
    @endif
</x-application.settings-section>
