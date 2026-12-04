{{--
    Row of <x-ui.table>. `href` (or an Alpine `x-bind:href`): the whole row is a link (grid tables; no
    buttons or links in it). `link` (+ `link-label`, or Alpine `x-bind:link` + `x-bind:link-label` for rows in
    a <template x-for>; `link-title` / `x-bind:link-title`: its hover text, e.g. a full name that can be cut): a link over the row that leaves the controls in the cells usable (star, actions):
    buttons, links, inputs, labels and [data-row-ignore] sit above it, so a click or Enter on them never opens
    the row. Cmd/Ctrl click opens a new tab, ↑ ↓ move between rows. `clickable`: a row with a click handler
    (wire:click, @click) gets focus, a pointer, and Enter / Space. `active`: the selected row.
    Slot `details` (grid tables): the row opens and closes a panel below itself on click, Enter or Space. The
    panel is the next element in the body (not a row), so resize, column hiding and ↑ ↓ keep working; inside the
    row, Alpine `open` tells the state (e.g. a chevron). The panel has the row's columns: start its content at
    a column with e.g. class="col-start-3 col-end-[-1]". A click in the actions cell (<x-ui.table.actions>) or in
    [data-row-ignore] does not open the row; a menu item opens it with an event: x-on:toggle-row="open = ! open" on
    the row and $dispatch('toggle-row') on the item (the menu has its own `open`).
--}}
@aware(['as' => 'grid'])
@props([
    'href' => null,
    'link' => null,
    'linkLabel' => null,
    'linkTitle' => null,
    'clickable' => false,
    'active' => false,
])

@php
    $expandable = isset($details) && $as !== 'table';
    $clickable = $clickable || $expandable;
    $classes = ['data-table-row' => $as !== 'table', 'ui-table-row', 'data-table-row-active' => $active];
    // Alpine row link: the overlay link takes the URL and the label from the row's data.
    $linkBind = $attributes->get('x-bind:link');
    $linkLabelBind = $attributes->get('x-bind:link-label');
    $linkTitleBind = $attributes->get('x-bind:link-title');
    $attributes = $attributes->except(['x-bind:link', 'x-bind:link-label', 'x-bind:link-title']);
@endphp

@if ($as === 'table')
    <tr @if ($clickable) tabindex="0" data-clickable x-on:keydown.enter.self.prevent="$el.click()"
        x-on:keydown.space.self.prevent="$el.click()" @endif @if ($active) aria-selected="true" @endif
        {{ $attributes->class($classes) }}>{{ $slot }}</tr>
@elseif ($href || $attributes->has('x-bind:href'))
    {{-- x-bind:href: a link row whose URL comes from Alpine (rows in a <template x-for>). --}}
    <a @if ($href) href="{{ $href }}" @endif {{ wireNavigate() }} role="row" @if ($active) aria-current="true" @endif
        {{ $attributes->class($classes) }}>{{ $slot }}</a>
@else
    <div role="row" @if ($clickable) tabindex="0" data-clickable x-on:keydown.enter.self.prevent="$el.click()"
        x-on:keydown.space.self.prevent="$el.click()" @endif @if ($active) aria-selected="true" @endif
        @if ($expandable) x-data="{ open: false }" x-on:click="if (! $event.target.closest('.ui-table-actions, [data-row-ignore]')) open = ! open" x-bind:aria-expanded="open ? 'true' : 'false'"
            x-effect="$el.nextElementSibling && ($el.nextElementSibling.hidden = ! open)" @endif
        {{ $attributes->class($classes) }}>@if ($link || $linkBind)<a @if ($link) href="{{ $link }}" @else x-bind:href="{{ $linkBind }}" @endif {{ wireNavigate() }} data-row-link class="ui-table-row-link" @if ($linkLabel) aria-label="{{ $linkLabel }}" @elseif ($linkLabelBind) x-bind:aria-label="{{ $linkLabelBind }}" @endif @if ($linkTitle) title="{{ $linkTitle }}" @elseif ($linkTitleBind) x-bind:title="{{ $linkTitleBind }}" @endif></a>@endif{{ $slot }}</div>
    @if ($expandable)
        {{-- wire:ignore.self: a Livewire update (a poll) keeps an open panel open; its content still updates. --}}
        <div class="ui-table-row-details" hidden wire:ignore.self @if ($attributes->has('wire:key')) wire:key="{{ $attributes->get('wire:key') }}-details" @endif>{{ $details }}</div>
    @endif
@endif
