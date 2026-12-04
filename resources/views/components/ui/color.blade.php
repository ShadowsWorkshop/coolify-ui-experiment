{{--
    Color field: a swatch and the hex code; the panel has preset swatches, a hex input and the browser's picker.
    docs/ui/forms.md#color. The value is a lowercase hex string ("#6b16ed"). Attributes (wire:model, x-model) go on the
    root (x-modelable). Keyboard in the panel: arrows move between swatches, Enter picks, Esc closes.
--}}
@props([
    'value' => null,
    'presets' => ['#6b16ed', '#8a4dff', '#2563eb', '#0891b2', '#16a34a', '#65a30d', '#ca8a04', '#ea580c',
        '#dc2626', '#db2777', '#9333ea', '#4f46e5', '#0f766e', '#525252', '#a3a3a3', '#171717'],
    'placeholder' => 'Pick a color',
    'name' => null,
    'id' => null,
    'disabled' => false,
    'invalid' => false,
])

@php
    $triggerId = $id ?? 'color-'.substr(md5(($value ?? '').spl_object_id($attributes)), 0, 8);
    $presets = array_values(array_map('strtolower', $presets));
@endphp

<div {{ $attributes->class(['ui-color']) }}
    x-data="uiColorPicker({ value: @js($value), presets: @js($presets) })" x-modelable="value"
    x-on:click.outside="open && hide(false)">
    <button type="button" x-ref="trigger" id="{{ $triggerId }}" class="input ui-date-trigger" x-on:click="show()"
        aria-haspopup="dialog" x-bind:aria-expanded="open ? 'true' : 'false'" aria-controls="{{ $triggerId }}-panel"
        x-bind:data-empty="value ? null : ''" @if (! $value) data-empty @endif @disabled($disabled)
        @if ($invalid) aria-invalid="true" @endif
        @if ($attributes->has('aria-label')) aria-label="{{ $attributes->get('aria-label') }}" @endif>
        <span class="ui-color-swatch" x-bind:style="value ? { background: value } : {}" x-bind:data-empty="value ? null : ''"
            @if ($value) style="background: {{ $value }}" @else data-empty @endif></span>
        <span class="ui-date-text font-mono" x-text="value || @js($placeholder)">{{ $value ?: $placeholder }}</span>
    </button>
    <div id="{{ $triggerId }}-panel" class="ui-popup ui-color-panel" role="dialog" aria-label="Choose a color"
        x-show="open" x-cloak x-transition.opacity.duration.100ms x-on:keydown.escape.prevent="hide()">
        <div class="ui-color-presets" x-ref="presets" role="listbox" aria-label="Preset colors"
            x-on:keydown="keydown($event)">
            <template x-for="(color, index) in presets" :key="color">
                <button type="button" class="ui-color-preset" role="option" x-bind:style="{ background: color }"
                    x-bind:aria-label="color" x-bind:title="color" x-bind:aria-selected="color === value ? 'true' : 'false'"
                    x-bind:tabindex="index === active ? 0 : -1" x-bind:data-active="color === value ? '' : null"
                    x-bind:class="isLight(color) ? 'text-black' : 'text-white'" x-on:click="pick(color)">
                    <x-reicon name="check" x-show="color === value" />
                </button>
            </template>
        </div>
        <div class="ui-color-row">
            <input type="text" class="input font-mono" x-model="draft" maxlength="7" spellcheck="false"
                aria-label="Hex color" placeholder="#000000" x-on:keydown.enter.prevent="commitDraft()"
                x-on:blur="commitDraft()">
            <label class="ui-color-native" title="Any color">
                <x-reicon name="paintbrush" class="size-4" />
                <input type="color" aria-label="Any color" x-bind:value="value || '#000000'"
                    x-on:input="pick($event.target.value, false)">
            </label>
        </div>
    </div>
    @if ($name)
        <input type="hidden" name="{{ $name }}" value="{{ $value }}" x-bind:value="value">
    @endif
</div>
