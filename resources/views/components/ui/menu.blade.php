{{--
    Dropdown menu opened by a button (web library Menu): role="menu" with
    <x-ui.menu.item>, <x-ui.menu.heading> and <x-ui.menu.separator>. Danger items go last,
    in the `danger` slot (red, under a separator).
    Keyboard: ↓ / ↑ on the trigger open it on the first / last item; in the menu ↓ ↑ Home End
    move, a letter jumps to the next item that starts with it, Esc closes and focuses the
    trigger, Tab closes. A click on an item closes it (data-keep-open on the item keeps it).
    `hover`: the dropdown button. A mouse on the trigger also opens it (120ms), it stays open
    while the pointer is on the trigger or the panel and closes 250ms after it leaves both.
    Click, Enter / Space / ↓ and touch work as without `hover`; a click pins a hover-opened menu.
    <x-ui.menu label="Actions">
        <x-slot:trigger><button type="button" class="icon-button" aria-label="Actions">…</button></x-slot:trigger>
        <x-ui.menu.item icon="edit" wire:click="edit">Edit</x-ui.menu.item>
        <x-slot:danger><x-ui.menu.item wire:click="delete">Delete</x-ui.menu.item></x-slot:danger>
    </x-ui.menu>
--}}
@props([
    'align' => 'end',
    'label' => null,
    'panelClass' => '',
    'hover' => false,
    // md | sm (a menu in a section header: 12.5px items in 28px rows, as the header selects and filters).
    'size' => 'md',
])

<div x-data="uiMenu({ align: @js($align), hover: @js((bool) $hover) })" {{ $attributes->class(['ui-menu relative inline-flex'])->merge(['data-size' => $size === 'sm' ? 'sm' : null]) }}
    x-on:keydown.escape="onEscape($event)" x-on:keydown.escape.window="byHover && close()" x-on:click.outside="close()"
    x-on:pointerenter="onPointerEnter($event)" x-on:pointerleave="onPointerLeave($event)"
    x-on:resize.window="place()" x-on:scroll.window.capture="place()">
    <span class="contents" x-ref="trigger" x-on:click="onTriggerClick($event)" x-on:keydown="onTriggerKeydown($event)"
        x-effect="$refs.trigger.querySelector('button, a, [tabindex]')?.setAttribute('aria-expanded', open ? 'true' : 'false')"
        x-init="$el.querySelector('button, a, [tabindex]')?.setAttribute('aria-haspopup', 'menu')">
        {{ $trigger }}
    </span>
    <div x-ref="panel" x-show="open" x-cloak role="menu" tabindex="-1"
        @if ($label) aria-label="{{ $label }}" @endif
        :style="panelStyle" :data-up="up ? '' : null"
        x-on:keydown="onPanelKeydown($event)" x-on:click="onPanelClick($event)"
        x-transition:enter="transition ease-out duration-150"
        x-transition:enter-start="opacity-0 -translate-y-1 scale-[0.98]" x-transition:enter-end="opacity-100 translate-y-0 scale-100"
        x-transition:leave="transition ease-in duration-100"
        x-transition:leave-start="opacity-100 translate-y-0 scale-100" x-transition:leave-end="opacity-0 -translate-y-1 scale-[0.98]"
        @class(['ui-floating ui-menu-panel', $panelClass])>
        {{ $slot }}
        @if (isset($danger) && $danger->isNotEmpty())
            @if ($slot->isNotEmpty())
                <div class="ui-menu-separator" role="separator"></div>
            @endif
            <div class="row-actions-danger contents">
                {{ $danger }}
            </div>
        @endif
    </div>
</div>
