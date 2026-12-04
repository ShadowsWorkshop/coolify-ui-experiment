{{--
    Panel anchored to a trigger: any content (clone URLs, a picker, a warnings list).
    Web library Popover. Esc, a click outside or Tab out closes it; focus moves to the first
    control inside and back to the trigger on Esc. It follows the trigger on scroll and resize.
    The panel is position: fixed, so it escapes scrolling cards and tables.
    <x-ui.popover label="Clone" align="end" width="22rem">
        <x-slot:trigger><button type="button" class="button">Clone</button></x-slot:trigger>
        …content…
    </x-ui.popover>
    The trigger gets aria-haspopup / aria-expanded; Alpine `open`, `close()` work in the slot.
--}}
@props([
    'align' => 'start',
    // CSS width of the panel, e.g. "22rem". Default: its content (at least 13rem).
    'width' => null,
    // The menu's 4px padding. Off for content with its own padding.
    'padding' => true,
    'label' => null,
    'panelClass' => '',
])

<div x-data="uiPopover({ align: @js($align) })" {{ $attributes->class(['ui-popover relative inline-flex']) }}
    x-on:keydown.escape="onEscape($event)" x-on:focusout="onFocusOut($event)"
    x-on:click.outside="close()" x-on:resize.window="place()" x-on:scroll.window.capture="place()">
    <span class="contents" x-ref="trigger" x-on:click="toggle()"
        x-effect="$refs.trigger.querySelector('button, a, [tabindex]')?.setAttribute('aria-expanded', open ? 'true' : 'false')"
        x-init="$el.querySelector('button, a, [tabindex]')?.setAttribute('aria-haspopup', 'dialog')">
        {{ $trigger }}
    </span>
    <div x-ref="panel" x-show="open" x-cloak tabindex="-1" role="dialog"
        @if ($label) aria-label="{{ $label }}" @endif
        :style="panelStyle + @js($width ? 'width: '.$width.';' : '')" :data-up="up ? '' : null"
        x-transition:enter="transition ease-out duration-150"
        x-transition:enter-start="opacity-0 scale-[0.98]" x-transition:enter-end="opacity-100 scale-100"
        x-transition:leave="transition ease-in duration-100"
        x-transition:leave-start="opacity-100 scale-100" x-transition:leave-end="opacity-0 scale-[0.98]"
        @if ($padding) data-padding @endif
        @class(['ui-floating ui-popover-panel', $panelClass])>
        {{ $slot }}
    </div>
</div>
