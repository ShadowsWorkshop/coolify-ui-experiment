{{--
    Modal dialog: an island over a scrim (web library Dialog). Header (title, description,
    actions, ×), a body that scrolls, an optional footer (buttons right-aligned, primary last).
    placement="left" | "right": a side sheet (drawer) with the same parts.
    Open state: `open` (initial), `wire-open` (entangle a Livewire bool), the `trigger` slot
    (a click opens), or the window events `open-dialog` / `close-dialog` with { id }.
    <x-ui.dialog title="Edit domain" size="md">
        <x-slot:trigger><button class="button">Edit</button></x-slot:trigger>
        …fields…
        <x-slot:footer><button class="button" x-on:click="open = false">Cancel</button>…</x-slot:footer>
    </x-ui.dialog>
--}}
@props([
    'title' => null,
    'description' => null,
    'size' => 'md',
    'placement' => 'center',
    'open' => false,
    // Livewire bool property to entangle the open state with.
    'wireOpen' => null,
    // False: only the footer buttons close it (no Esc, scrim or ×).
    'dismissable' => true,
    // Livewire event sent when the dialog closes.
    'closeEvent' => null,
    'flush' => false,
    'id' => null,
    'panelClass' => '',
    'bodyClass' => '',
])

@php
    $uid = $id ?: 'ui-dialog-'.\Illuminate\Support\Str::random(8);
@endphp

<div x-data="{ open: @if ($wireOpen) $wire.entangle(@js($wireOpen)) @else @js((bool) $open) @endif }"
    @if ($closeEvent) x-init="$watch('open', (value) => { if (! value) { $wire.dispatch(@js($closeEvent)) } })" @endif
    x-on:open-dialog.window="if ($event.detail?.id === @js($uid)) open = true"
    x-on:close-dialog.window="if (! $event.detail?.id || $event.detail.id === @js($uid)) open = false"
    {{ $attributes->class(['ui-dialog-root contents']) }}>
    @isset($trigger)
        <span class="contents" x-on:click="open = true">{{ $trigger }}</span>
    @endisset
    <x-ui.dialog.panel :id="$uid" :title="$title" :description="$description" :size="$size" :placement="$placement"
        :close-on-escape="$dismissable" :close-on-backdrop="$dismissable" :close-button="$dismissable" :flush="$flush"
        :panel-class="$panelClass" :body-class="$bodyClass">
        @isset($media)
            <x-slot:media>{{ $media }}</x-slot:media>
        @endisset
        @isset($nav)
            <x-slot:nav>{{ $nav }}</x-slot:nav>
        @endisset
        @isset($header)
            <x-slot:header>{{ $header }}</x-slot:header>
        @endisset
        @isset($actions)
            <x-slot:actions>{{ $actions }}</x-slot:actions>
        @endisset
        {{ $slot }}
        @isset($footer)
            <x-slot:footer>{{ $footer }}</x-slot:footer>
        @endisset
    </x-ui.dialog.panel>
</div>
