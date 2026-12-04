@props(['message' => 'This feature uses the Coolify API.'])

@unless (instanceSettings()->is_api_enabled)
    <x-ui.notice tone="warning" title="API access is turned off" {{ $attributes }}>
        {{ $message }}
        @if (isInstanceAdmin())
            <div class="mt-2">
                <x-ui.button :href="route('settings.advanced')" :wire:navigate="wireNavigate() !== ''">Enable API access</x-ui.button>
            </div>
        @else
            Ask an instance admin to enable API access.
        @endif
    </x-ui.notice>
@endunless
