<div>
    <x-slot:title>{{ data_get_str($project, 'name')->limit(10) }} > Edit | Coolify</x-slot>
    <div class="w-full max-w-none">
        <header class="mb-5">
            <h1 class="truncate text-[24px]! leading-7! font-semibold! tracking-tight!">{{ $project->name }}</h1>
            <p class="mt-1 text-[13px] text-neutral-500 dark:text-fg-dim">Project settings</p>
        </header>

        <div class="flex flex-col gap-6">
        <form wire:submit="submit">
            <x-unsaved-bar action="submit" />
            <x-ui.section title="Project details" info="Icon, name, and description shown across the dashboard.">
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="sm:col-span-2" x-data="{
            preview: null,
            processing: false,
            uploadError: null,
            async prepareIcon(event) {
                const file = event.target.files?.[0];
                if (!file) return;
                this.processing = true;
                this.uploadError = null;

                try {
                    const image = await new Promise((resolve, reject) => {
                        const element = new Image();
                        element.onload = () => resolve(element);
                        element.onerror = reject;
                        element.src = URL.createObjectURL(file);
                    });
                    const cropSize = Math.min(image.naturalWidth, image.naturalHeight);
                    const canvas = document.createElement('canvas');
                    canvas.width = 256;
                    canvas.height = 256;
                    const context = canvas.getContext('2d');
                    context.drawImage(image, (image.naturalWidth - cropSize) / 2, (image.naturalHeight - cropSize) / 2, cropSize, cropSize, 0, 0, 256, 256);
                    const blob = await new Promise((resolve, reject) => canvas.toBlob(value => value ? resolve(value) : reject(new Error('PNG encoding failed')), 'image/png'));
                    const previewUrl = URL.createObjectURL(blob);
                    // PNG keeps the icon's transparency (rounded corners, padding).
                    const compressed = new File([blob], 'project-icon.png', { type: 'image/png' });
                    this.$wire.upload('icon', compressed, async () => {
                        const uploaded = await this.$wire.uploadIcon();
                        if (uploaded) {
                            if (this.preview) URL.revokeObjectURL(this.preview);
                            this.preview = previewUrl;
                        } else {
                            URL.revokeObjectURL(previewUrl);
                        }
                        this.processing = false;
                    }, () => {
                        URL.revokeObjectURL(previewUrl);
                        this.processing = false;
                        this.uploadError = 'The image could not be uploaded.';
                    });
                } catch (error) {
                    this.processing = false;
                    this.uploadError = 'The image could not be processed in this browser.';
                }
            },
        }">
                        <div class="mb-2 text-sm font-medium leading-4">Icon</div>
                        <div class="flex items-center gap-4">
                            <div class="flex size-16 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-neutral-200 text-neutral-700 dark:bg-white/[0.05] dark:text-fg">
                                <img x-cloak x-show="preview" :src="preview" alt="Project icon preview" class="h-full w-full object-cover">
                                @if ($project->icon_path)
                                    <img x-show="!preview" src="{{ project_icon_url($project) }}"
                                        alt="{{ $project->name }} icon" class="h-full w-full object-cover">
                                @else
                                    <x-reicon x-show="!preview" name="projects" class="size-6" />
                                @endif
                            </div>
                            <div class="flex min-w-0 flex-1 flex-col gap-2">
                                <div class="flex flex-wrap gap-2">
                                    <input x-ref="iconInput" type="file" x-on:change="prepareIcon($event)"
                                        accept="image/jpeg,image/png,image/webp" class="hidden">
                                    <x-forms.button type="button" x-on:click="$refs.iconInput.click()"
                                        x-bind:disabled="processing">
                                        <span x-text="processing ? 'Uploading…' : 'Browse…'"></span>
                                    </x-forms.button>
                                    @if ($project->icon_path)
                                        <x-forms.button type="button" wire:click="removeIcon" x-bind:disabled="processing"
                                            isError>Remove</x-forms.button>
                                    @endif
                                </div>
                                <p class="text-xs text-neutral-500 dark:text-fg-dim">JPG, PNG, or WebP. Shown in the projects list.</p>
                                <p x-cloak x-show="uploadError" x-text="uploadError" class="text-xs text-red-500"></p>
                                @error('icon')
                                    <p class="text-xs text-red-500">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>
                    </div>
                    <x-forms.input label="Name" id="name" />
                    <x-forms.input label="Description" id="description" />
                </div>
            </x-ui.section>
        </form>

        <x-ui.notice variant="row" tone="error" title="Delete project"
            detail="Empty the project before permanently deleting it.">
            <x-slot:action>
                <livewire:project.delete-project :disabled="! $project->isEmpty()" :project_id="$project->id" />
            </x-slot:action>
        </x-ui.notice>
        </div>
    </div>
</div>
