{{--
    Tooltip. Docs: docs/ui/foundations.md#tooltip.
    Text: <x-ui.tooltip text="Restart">…trigger…</x-ui.tooltip> puts data-tooltip on a wrapper; the shared
    layer (x-ui.tooltip.layer, once in the layout) shows it. On a single element, set data-tooltip="…" yourself.
    Rich: <x-ui.tooltip label="More information"><x-slot:content>Text with <a href="…">links</a></x-slot:content></x-ui.tooltip>
    opens a popup the pointer can move into; without a trigger slot the trigger is an info icon.
    Around a disabled control (a button cannot hold one): <x-ui.tooltip as="div" label="…"><x-slot:content>…</x-slot:content><x-ui.select disabled … /></x-ui.tooltip>.
--}}
@props([
    'text' => null, // short label (text mode)
    'label' => 'More information', // rich mode: the trigger's accessible name
    'wrap' => false, // text mode: let a long sentence wrap
    'triggerClass' => '', // rich mode: extra classes on the trigger button
    'popupClass' => '', // rich mode: extra classes on the popup
    'align' => 'end', // rich mode: 'end' (popup ends at the trigger) or 'start' (popup starts at the trigger when it fits)
    'as' => 'button', // rich mode: 'div' = a full-width trigger around a (disabled) control, shown on hover and focus
])

@if (isset($content))
    <div x-data="uiTooltipRich" x-id="['ui-tooltip']" data-align="{{ $align }}" @pointerdown.window="closeWhenPointerIsOutside($event)"
        @keydown.window.escape="close" @resize.window="open && position()" @scroll.window="open && position()"
        {{ $attributes->merge(['class' => $as === 'div' ? 'relative flex w-full min-w-0' : 'relative inline-flex align-middle']) }}>
        @if ($as === 'div')
        <div x-ref="trigger" tabindex="0" class="ui-tooltip-block {{ $triggerClass }}" aria-label="{{ $label }}"
            :aria-describedby="open ? $id('ui-tooltip') : null" @mouseenter="show()" @mouseleave="hide" @focus="show()"
            @blur="closeWhenFocusLeaves()">
            {{ $slot }}
        </div>
        @else
        {{-- a button (not a div), so a label-for association does not steal the click on mobile --}}
        <button type="button" x-ref="trigger" data-icon-tooltip-ignore
            @class(['ui-tooltip-trigger', $triggerClass, 'size-3.5' => $slot->isEmpty()])
            aria-label="{{ $label }}" :aria-describedby="open ? $id('ui-tooltip') : null"
            @mouseenter="show()" @mouseleave="hide" @focus="show()" @blur="closeWhenFocusLeaves()"
            @click.prevent.stop="show()">
            @if ($slot->isEmpty())
                <x-ui.icon name="info-circle" :size="14" />
            @else
                {{ $slot }}
            @endif
        </button>
        @endif
        {{-- teleported, so a dropdown or another stacking context cannot hide it --}}
        <template x-teleport="body">
            <div x-ref="popup" x-show="open" x-cloak :id="$id('ui-tooltip')" wire:key="ui-tooltip-popup" role="tooltip"
                x-transition:enter="transition ease-out duration-100"
                x-transition:enter-start="opacity-0 translate-y-0.5"
                x-transition:enter-end="opacity-100 translate-y-0"
                x-transition:leave="transition ease-in duration-75"
                x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
                :style="style" class="ui-tooltip ui-tooltip-rich {{ $popupClass }}"
                @mouseenter="cancelHide()" @mouseleave="hide()" @focusout="closeWhenFocusLeaves()" @click.stop>
                {{ $content }}
            </div>
        </template>
    </div>
@else
    <span {{ $attributes->merge(['class' => 'inline-flex', 'data-tooltip' => $text, 'data-tooltip-wrap' => $wrap ? '' : null]) }}>{{ $slot }}</span>
@endif
