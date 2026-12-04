<form class="space-y-4" wire:submit="submit">
    <div class="grid gap-4 md:grid-cols-2">
        <x-forms.input placeholder="Your project name" id="name" label="Name" required />
        <x-forms.input placeholder="A short project description" id="description" label="Description" />
    </div>

    <x-ui.notice tone="info">A production environment will be created automatically.</x-ui.notice>

    <footer class="flex justify-end border-t border-neutral-200 pt-4 dark:border-white/[0.08]">
        <x-forms.button type="submit"
            defaultClass="button button-highlighted">
            Create project
        </x-forms.button>
    </footer>
</form>
