{{--
    Drop zone and file list. docs/ui/forms.md#file-upload
    Attributes (id, name, wire:model, …) go on the <input type="file">, so Livewire uploads work as usual.
    Files that do not match `accept` or are larger than `maxSize` (bytes) are taken out before the upload, with a message.
    The server still validates: this is a quick check for the user.
--}}
@props([
    'accept' => null,
    'multiple' => false,
    'maxSize' => null,
    'hint' => null, // "JSON or .env, up to 1 MB"
    'disabled' => false,
    'invalid' => false,
])

<div {{ $attributes->only('class')->class(['ui-file']) }} x-data="uiFileUpload({ accept: @js($accept), maxSize: @js($maxSize), multiple: @js((bool) $multiple) })"
    x-on:change.capture="$event.target === $refs.input && check($event.target)">
    <label class="ui-file-drop" x-bind:data-over="over ? '' : null" @if ($disabled) data-disabled @endif
        @if ($invalid) data-invalid @endif x-on:dragenter.prevent="over = ! $refs.input.disabled"
        x-on:dragover.prevent x-on:dragleave="over = false" x-on:drop.prevent="drop($event)">
        <input type="file" x-ref="input" {{ $attributes->except('class')->class(['sr-only']) }}
            @if ($accept) accept="{{ $accept }}" @endif @if ($multiple) multiple @endif @disabled($disabled)
            @if ($invalid) aria-invalid="true" @endif>
        <x-reicon name="upload" />
        <span><strong>Click to upload</strong> or drop {{ $multiple ? 'files' : 'a file' }} here</span>
        @if ($hint)
            <span class="ui-file-hint">{{ $hint }}</span>
        @endif
    </label>
    <template x-for="message in refused" :key="message">
        <p class="ui-file-error" role="alert" x-text="message"></p>
    </template>
    <ul class="ui-file-list" x-show="files.length" x-cloak>
        <template x-for="(file, index) in files" :key="file.name + index">
            <li class="ui-file-item">
                <x-reicon name="file" />
                <span class="ui-file-name" x-text="file.name"></span>
                <span class="ui-file-size" x-text="size(file.size)"></span>
                <button type="button" class="ui-tag-remove" x-bind:aria-label="'Remove ' + file.name"
                    x-on:click="remove(index)" @disabled($disabled)>
                    <x-reicon name="x" />
                </button>
            </li>
        </template>
    </ul>
</div>
