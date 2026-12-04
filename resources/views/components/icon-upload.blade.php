{{--
    Icon field of a General page (server, application): shows the icon, Browse… / Replace icon and Remove. The browser
    crops the image to a 256px square PNG and uploads it into the `icon` property of the page's Livewire component, which
    has uploadIcon() (returns true when saved) and removeIcon().
    <x-icon-upload :src="$server->icon_path ? server_icon_url($server) : null" :can-update="..." about="..." />
--}}
@props([
    // URL of the current icon; null: the glyph.
    'src' => null,
    'glyph' => 'servers',
    'canUpdate' => false,
    // The tooltip of the label: the file types and where the icon shows.
    'about' => 'JPG, PNG, or WebP. Coolify crops it to a square.',
    'fileLabel' => 'Icon file',
    // Its grid columns in the section.
    'span' => 'col-span-full',
])

<x-ui.field label="Icon" :class="$span" error-key="icon" x-data="{
    preview: null,
    processing: false,
    uploadError: null,
    async prepareIcon(event) {
        const file = event.target.files?.[0];
        event.target.value = '';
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
            const compressed = new File([blob], 'icon.png', { type: 'image/png' });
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
    {{-- Same info tooltip as the section titles (x-ui.section info); one line, so the slot stays empty. --}}
    <x-slot:labelSuffix><x-ui.tooltip label="About Icon" align="start"><x-slot:content>{{ $about }}</x-slot:content></x-ui.tooltip></x-slot:labelSuffix>
    <div class="flex items-center gap-4">
        <x-server-icon :src="$src" :glyph="$glyph" :size="64" x-show="!preview" />
        <img x-cloak x-show="preview" x-bind:src="preview" alt="" class="size-16 shrink-0 rounded-xl object-cover">
        <div class="flex min-w-0 flex-1 flex-col gap-2">
            @if ($canUpdate)
                <div class="flex flex-wrap gap-2">
                    <input x-ref="iconInput" type="file" x-on:change="prepareIcon($event)"
                        accept="image/jpeg,image/png,image/webp" class="hidden" aria-label="{{ $fileLabel }}">
                    <x-ui.button x-on:click="$refs.iconInput.click()" x-bind:disabled="processing">
                        <span x-text="processing ? 'Uploading…' : '{{ $src ? 'Replace icon' : 'Browse…' }}'">{{ $src ? 'Replace icon' : 'Browse…' }}</span>
                    </x-ui.button>
                    @if ($src)
                        <x-ui.button variant="danger" wire:click="removeIcon" x-on:click="preview = null"
                            x-bind:disabled="processing">Remove</x-ui.button>
                    @endif
                </div>
            @endif
            <p x-cloak x-show="uploadError" x-text="uploadError" class="text-xs text-red-500"></p>
        </div>
    </div>
</x-ui.field>
