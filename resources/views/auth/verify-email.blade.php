<x-layout-simple>
    <x-auth.shell title="Coolify" description="Verify your email address to activate your account.">
        <div class="flex flex-col gap-4">
            <x-ui.notice tone="info" icon="mail">
                We sent a verification link to your email address. Open it to continue to Coolify.
            </x-ui.notice>

            <livewire:verify-email />
        </div>

        <x-slot:footer>
            <span class="text-center">
                <span class="block sm:inline">Didn’t receive the email?</span>
                <span class="block sm:ml-1 sm:inline">Check your spam folder or resend it.</span>
            </span>
        </x-slot:footer>
    </x-auth.shell>
</x-layout-simple>
