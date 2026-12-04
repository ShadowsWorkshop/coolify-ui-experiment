<x-auth.shell title="Set a new password"
    description="Your password must be updated before you can continue to the dashboard.">
    <form class="flex flex-col gap-4" wire:submit="submit">
        <x-forms.input id="email" type="email" readonly label="Email" />
        <x-forms.input id="password" type="password" :copyable="false" autocomplete="new-password" autofocus label="New password"
            required />
        <x-forms.input id="password_confirmation" type="password" :copyable="false" autocomplete="new-password"
            label="Confirm new password" required />

        <x-ui.notice tone="info">
            Use at least 8 characters with uppercase, lowercase, number, and symbol.
        </x-ui.notice>

        <x-forms.button class="w-full justify-center" type="submit" isHighlighted>
            Reset password
        </x-forms.button>
    </form>
</x-auth.shell>
