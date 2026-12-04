<div class="mt-8 w-full max-w-none lg:mt-3">
    <form wire:submit="submit">
        <x-ui.section title="Dockerfile" info="Create an application directly from a Dockerfile without connecting a Git repository." flush>
            <x-slot:actions>
                <x-forms.button type="submit" wire:target="submit" isHighlighted>Create application</x-forms.button>
            </x-slot:actions>
                <x-forms.textarea useMonacoEditor monacoEditorLanguage="dockerfile" rows="20"
                    id="dockerfile" autofocus placeholder='FROM nginx
EXPOSE 80
CMD ["nginx", "-g", "daemon off;"]
'></x-forms.textarea>
        </x-ui.section>
    </form>
</div>
