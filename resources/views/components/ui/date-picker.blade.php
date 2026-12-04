{{--
    Date field with a month calendar. docs/ui/forms.md#date-picker
    The value is an ISO date ("2026-10-06"), so there are no time zone shifts. Attributes (wire:model, x-model)
    go on the root (x-modelable). `name` adds a hidden input for plain forms.
    Keyboard in the calendar: arrows (day / week), Home / End (week), Page Up / Down (month, + Shift: year), Enter, Esc.
--}}
@props([
    'value' => null,
    'min' => null,
    'max' => null,
    'placeholder' => 'Pick a date',
    'name' => null,
    'id' => null,
    'clearable' => true,
    'disabled' => false,
    'invalid' => false,
    'align' => 'start', // start | end: panel edge under the trigger
])

@php
    $triggerId = $id ?? 'date-'.substr(md5(($value ?? '').spl_object_id($attributes)), 0, 8);
@endphp

<div {{ $attributes->class(['ui-date']) }}
    x-data="uiDatePicker({ value: @js($value), min: @js($min), max: @js($max) })" x-modelable="value"
    x-on:keydown.escape="open && hide()" x-on:click.outside="open && hide(false)">
    <button type="button" x-ref="trigger" id="{{ $triggerId }}" class="input ui-date-trigger"
        aria-haspopup="dialog" x-bind:aria-expanded="open ? 'true' : 'false'" aria-controls="{{ $triggerId }}-panel"
        x-bind:data-empty="value ? null : ''" @if (! $value) data-empty @endif x-on:click="show()"
        @disabled($disabled) @if ($invalid) aria-invalid="true" @endif
        @if ($attributes->has('aria-label')) aria-label="{{ $attributes->get('aria-label') }}" @endif>
        <x-reicon name="calendar" />
        <span class="ui-date-text" x-text="text || @js($placeholder)">{{ $value ?: $placeholder }}</span>
    </button>
    <div id="{{ $triggerId }}-panel" class="ui-popup ui-date-panel" role="dialog" aria-label="Choose a date"
        @if ($align === 'end') data-align="end" @endif x-show="open" x-cloak x-transition.opacity.duration.100ms>
        <div class="ui-date-nav">
            <button type="button" x-on:click="shiftMonth(-1)" aria-label="Previous month">
                <x-reicon name="chevron-down" class="size-3.5 rotate-90" />
            </button>
            <span x-text="month" aria-live="polite"></span>
            <button type="button" x-on:click="shiftMonth(1)" aria-label="Next month">
                <x-reicon name="chevron-down" class="size-3.5 -rotate-90" />
            </button>
        </div>
        <div class="ui-date-grid" role="grid" tabindex="0" x-ref="grid" x-on:keydown="keydown($event)"
            x-bind:aria-activedescendant="'{{ $triggerId }}-' + focus" aria-label="Calendar">
            <template x-for="(day, index) in weekdays" :key="index">
                <span class="ui-date-weekday" role="columnheader" x-text="day"></span>
            </template>
            <template x-for="day in days" :key="day">
                <button type="button" tabindex="-1" class="ui-date-day" role="gridcell" x-bind:id="'{{ $triggerId }}-' + day"
                    x-text="dayNumber(day)" x-bind:aria-label="label(day)"
                    x-bind:aria-selected="day === value ? 'true' : 'false'"
                    x-bind:data-outside="outside(day) ? '' : null" x-bind:data-today="day === today ? '' : null"
                    x-bind:data-focus="day === focus ? '' : null" x-bind:disabled="blocked(day)"
                    x-on:click="pick(day)"></button>
            </template>
        </div>
        <div class="ui-date-foot">
            <button type="button" x-on:click="pick(today)" x-bind:disabled="blocked(today)">Today</button>
            @if ($clearable)
                <button type="button" x-on:click="clear()">Clear</button>
            @endif
        </div>
    </div>
    @if ($name)
        <input type="hidden" name="{{ $name }}" value="{{ $value }}" x-bind:value="value">
    @endif
</div>
