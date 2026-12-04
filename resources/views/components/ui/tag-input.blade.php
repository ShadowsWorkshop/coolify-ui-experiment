{{--
    Free text values as chips (domains, emails, labels). docs/ui/forms.md#tag-input
    Enter, comma or semicolon adds a tag; Backspace in the empty input removes the last one; a pasted list adds each item.
    `suggest`: options listed while typing (↑ ↓, Enter or Tab add, Esc clears). The value is an array of strings.
    Attributes (wire:model, x-model) go on the root (x-modelable). `name` adds hidden inputs name[] for plain forms.
--}}
@props([
    'value' => [],
    'suggest' => [], // list of ['value' => …, 'label' => ?string, 'detail' => ?string]
    'placeholder' => 'Add…',
    'name' => null,
    'id' => null,
    'max' => null,
    'disabled' => false,
    'invalid' => false,
])

@php
    $inputId = $id ?? 'tags-'.substr(md5(json_encode($value).spl_object_id($attributes)), 0, 8);
    $tags = array_values(is_array($value) ? $value : []);
@endphp

<div {{ $attributes->class(['ui-tag-input']) }}
    x-data="uiTagInput({ tags: @js($tags), suggest: @js(array_values($suggest)), max: @js($max) })" x-modelable="tags">
    <div class="chip-input" @if ($disabled) data-disabled @endif @if ($invalid) data-invalid @endif
        x-on:click="$event.target === $el && $refs.input.focus()">
        <template x-for="tag in tags" :key="tag">
            <span class="ui-tag" x-bind:title="labelOf(tag) !== tag ? tag : null">
                <span class="ui-tag-text" x-text="labelOf(tag)"></span>
                <button type="button" class="ui-tag-remove" x-bind:aria-label="'Remove ' + tag" x-on:click="remove(tag)"
                    @disabled($disabled)>
                    <x-reicon name="x" />
                </button>
            </span>
        </template>
        <input x-ref="input" id="{{ $inputId }}" type="text" x-model="text" autocomplete="off"
            x-bind:placeholder="tags.length ? '' : @js($placeholder)" placeholder="{{ $tags ? '' : $placeholder }}"
            x-on:keydown="keydown($event)" x-on:focus="focused = true" x-on:blur="blur()" x-on:paste="paste($event)"
            x-on:input="active = 0" @disabled($disabled) @if ($invalid) aria-invalid="true" @endif
            @if ($attributes->has('aria-label')) aria-label="{{ $attributes->get('aria-label') }}" @endif
            @if ($suggest) role="combobox" aria-autocomplete="list" aria-controls="{{ $inputId }}-list"
                x-bind:aria-expanded="matches.length > 0 ? 'true' : 'false'"
                x-bind:aria-activedescendant="matches.length ? '{{ $inputId }}-option-' + active : null" @endif>
    </div>
    @if ($suggest)
        <div id="{{ $inputId }}-list" role="listbox" class="ui-popup" x-show="matches.length" x-cloak>
            <template x-for="(option, index) in matches" :key="option.value">
                <div class="ui-popup-option" role="option" tabindex="-1" x-bind:id="'{{ $inputId }}-option-' + index"
                    x-bind:aria-selected="index === active ? 'true' : 'false'"
                    x-on:pointerdown.prevent="pick(option.value)" x-on:pointermove="active = index">
                    <span class="truncate" x-text="option.label ?? option.value"></span>
                    <span class="ui-popup-option-detail" x-show="option.detail" x-text="option.detail"></span>
                </div>
            </template>
        </div>
    @endif
    @if ($name)
        <template x-for="tag in tags" :key="tag">
            <input type="hidden" name="{{ $name }}[]" x-bind:value="tag">
        </template>
    @endif
</div>
