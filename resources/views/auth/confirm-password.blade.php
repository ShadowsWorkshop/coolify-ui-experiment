<x-layout-simple>
    <x-auth.shell title="Coolify" description="Confirm your password to continue to this secure area.">
        <div class="flex flex-col gap-4">
            @if (session('status'))
                <x-auth.alert type="success">{{ session('status') }}</x-auth.alert>
            @endif

            @if ($errors->any())
                <x-auth.alert type="error">
                    <div class="flex flex-col gap-1">
                        @foreach ($errors->all() as $error)
                            <p>{{ $error }}</p>
                        @endforeach
                    </div>
                </x-auth.alert>
            @endif

            <x-ui.notice tone="info">
                This is a secure area. Please confirm your password before continuing.
            </x-ui.notice>

            <form action="/user/confirm-password" method="POST" class="flex flex-col gap-4">
                @csrf
                <x-forms.input required type="password" :copyable="false" name="password" autocomplete="current-password" autofocus
                    label="{{ __('input.password') }}" />
                <x-forms.button class="w-full justify-center" type="submit" isHighlighted>
                    {{ __('auth.confirm_password') }}
                </x-forms.button>
            </form>

            @if ($can_confirm_with_passkey)
                <x-auth.passkey-verify options-route="passkey.confirm-options" submit-route="passkey.confirm"
                    label="Confirm with a passkey" />
            @endif
        </div>
    </x-auth.shell>
</x-layout-simple>
