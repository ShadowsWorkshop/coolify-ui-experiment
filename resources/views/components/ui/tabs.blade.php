{{--
    Tabs (web library Tabs). Two kinds:
    - Link tabs: items with `href` (page sections): a <nav> of links, the current one has
      aria-current="page". The browser moves between them (Tab key).
    - In-page tabs: `model` names an Alpine property of the scope around (e.g. x-data="{ tab: 'general' }");
      a role="tablist" of buttons; ← → Home End move and choose. Panels: <x-ui.tabs.panel model="tab" value="general">.
    Items: [['value' => 'general', 'label' => 'General', 'href' => …, 'count' => 3, 'dot' => true,
    'dotLabel' => 'Failed', 'disabled' => false]]. Or put <x-ui.tabs.tab> (or other links) in the slot.
    variant="fill" (default): the chosen tab has the coollabs tint; "underline": a 2px accent line.
    `scroll`: one row that scrolls sideways with arrow buttons; the active tab scrolls into view.
--}}
@props([
    'items' => [],
    // The current tab's value (link tabs and the first state of in-page tabs).
    'value' => null,
    'model' => null,
    'variant' => 'fill',
    'label' => 'Tabs',
    'scroll' => false,
    // A hairline under the row.
    'bordered' => false,
    'listClass' => '',
])

@php
    $items = collect($items);
    $isLinks = $model === null;
@endphp

@if ($scroll)
    <div {{ $attributes->class('resource-heading-tabs-scroller ui-tabs-scroller relative isolate min-w-0') }}
        x-data="uiTabsScroller" x-on:resize.window.debounce.50ms="update()">
        <div x-ref="list" x-on:scroll.passive="update()"
            @if (! $isLinks) role="tablist" aria-label="{{ $label }}" x-on:keydown="window.uiTabsKeydown($event)" @endif
            @class(['resource-heading-tabs ui-tabs flex w-full min-w-0 flex-nowrap! items-center gap-0.5 overflow-x-auto', $listClass])
            data-variant="{{ $variant }}"
            :data-overflow-start="canStart ? '' : null" :data-overflow-end="canEnd ? '' : null">
            @include('components.ui.tabs.items')
            {{ $slot }}
        </div>
        @foreach (['start' => 'M9.25 4.25L5.75 8L9.25 11.75', 'end' => 'M6.75 4.25L10.25 8L6.75 11.75'] as $dir => $path)
            <button type="button" class="resource-heading-tabs-control is-{{ $dir }}"
                aria-label="Scroll tabs {{ $dir === 'start' ? 'left' : 'right' }}"
                :aria-hidden="(! {{ $dir === 'start' ? 'canStart' : 'canEnd' }}).toString()"
                :tabindex="{{ $dir === 'start' ? 'canStart' : 'canEnd' }} ? 0 : -1"
                :class="{{ $dir === 'start' ? 'canStart' : 'canEnd' }} ? 'is-visible' : ''"
                x-on:click="scrollByDir(@js($dir))">
                <span class="resource-heading-tabs-control-icon" aria-hidden="true">
                    <svg viewBox="0 0 16 16" fill="none" class="size-3.5">
                        <path d="{{ $path }}" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                </span>
            </button>
        @endforeach
    </div>
@elseif ($isLinks)
    <nav aria-label="{{ $label }}" data-variant="{{ $variant }}" @if ($bordered) data-bordered @endif
        {{ $attributes->class(['ui-tabs', $listClass]) }}>
        @include('components.ui.tabs.items')
        {{ $slot }}
    </nav>
@else
    <div role="tablist" aria-label="{{ $label }}" x-on:keydown="window.uiTabsKeydown($event)"
        data-variant="{{ $variant }}" @if ($bordered) data-bordered @endif
        {{ $attributes->class(['ui-tabs', $listClass]) }}>
        @include('components.ui.tabs.items')
        {{ $slot }}
    </div>
@endif
