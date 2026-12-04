{{--
    The shared tooltip layer: put it once in the layout (x-icon-tooltip does). It shows the label of
    every [data-tooltip] element and of icon-only buttons and links (aria-label or title).
    Docs: docs/ui/foundations.md#tooltip.
--}}
<div x-data="uiTooltipLayer" class="contents">
    <div x-ref="tooltip" id="ui-tooltip-layer" x-show="visible" x-cloak role="tooltip" x-text="text"
        x-transition:enter="transition-opacity ease-out duration-100"
        x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
        x-transition:leave="transition-opacity ease-in duration-75"
        x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
        :style="`left: ${x}px; top: ${y}px;`"
        :data-wrap="wrap ? '' : null"
        :class="[below ? '' : '-translate-y-full', positioned ? 'visible' : 'invisible']"
        class="ui-tooltip"></div>
</div>
