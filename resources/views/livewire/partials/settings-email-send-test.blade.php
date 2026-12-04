@php
    $inputId ??= 'testEmailAddress';
@endphp

@if (is_transactional_emails_enabled() && auth()->user()->isAdminFromSession())
    <x-modal-input title="Send Test Email">
        <x-slot:content>
            <x-ui.button>
                <x-ui.icon name="notifications" :size="14" />
                Send test
            </x-ui.button>
        </x-slot:content>
        <form wire:submit.prevent="sendTestEmail" class="application-settings-form flex flex-col gap-4">
            <x-forms.input wire:model="testEmailAddress" placeholder="test@example.com" :id="$inputId"
                label="Recipient" required />
            <x-forms.checkbox id="testUsesNotificationSender" label="Send from the notification sender" />
            <div class="flex justify-end border-t border-neutral-200 pt-4 dark:border-white/[0.08]">
                <x-ui.button type="submit" x-on:click="modalOpen=false">Send email</x-ui.button>
            </div>
        </form>
    </x-modal-input>
@else
    {{-- Always show the button, so that admins know a test is possible once a provider is saved. --}}
    <x-ui.button disabled
        :tooltip="is_transactional_emails_enabled() ? 'Only admins can send a test email.' : 'Save an email provider first.'">
        <x-ui.icon name="notifications" :size="14" />
        Send test
    </x-ui.button>
@endif
