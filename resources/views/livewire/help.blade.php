<div class="flex w-full flex-col gap-4">
    <x-ui.notice tone="info" icon="feedback" title="Tell us what you need">
        Share a problem, question, or idea. Include enough context for us to understand what happened.
    </x-ui.notice>

    <form wire:submit="submit" class="flex flex-col gap-4">
        <x-forms.input minlength="3" required id="subject" label="Subject"
            placeholder="A short summary of your feedback" autofocus />
        <x-forms.textarea minlength="10" maxlength="1000" required rows="8" id="description" label="Details"
            class="font-sans" spellcheck
            placeholder="What were you trying to do, what happened, and what would you like to see instead?" />

        <div
            class="flex flex-col-reverse items-stretch justify-between gap-3 border-t border-neutral-200 pt-4 sm:flex-row sm:items-center dark:border-white/[0.06]">
            <p class="text-xs text-neutral-500 dark:text-fg-faint">Replies are sent to your account email.</p>
            <x-forms.button class="justify-center sm:min-w-28" type="submit" isHighlighted>
                Send feedback
            </x-forms.button>
        </div>
    </form>
</div>
