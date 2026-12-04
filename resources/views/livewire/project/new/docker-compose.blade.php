<div class="mt-8 w-full lg:mt-3">
    <form wire:submit="submit">
        <x-ui.section title="Docker Compose" info="Create a multi-container service directly from a Compose file.">
            <x-slot:actions>
                <x-forms.button type="submit" wire:target="submit" isHighlighted>Create service</x-forms.button>
            </x-slot:actions>
                <x-forms.textarea useMonacoEditor monacoEditorLanguage="yaml" label="Docker Compose file"
                    rows="20" id="dockerComposeRaw" autofocus placeholder='services:
  app:
    image: nginx:alpine
    ports:
      - "80"
'></x-forms.textarea>
        </x-ui.section>
    </form>
</div>
