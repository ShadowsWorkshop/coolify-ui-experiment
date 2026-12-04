{{--
    The overlay of a dialog: scrim and island, teleported to <body>. It uses the open state of
    the Alpine scope around it (`show`, a property name), so old modals keep their own x-data.
    <x-ui.dialog> wraps it with its own state; use the panel directly only for that.
    Slot `nav`: a sidebar at the left, full height (sections of a big form: <x-ui.dialog.nav-item>); the header,
    body and footer are the column at its right, and the panel has a fixed height.
    Esc (top dialog only), a scrim click and × run `close`. Focus stays inside (x-trap); on
    open it goes to [data-autofocus], else the first body field, else the first footer button.
--}}
@props([
    // Alpine property that holds the open state.
    'show' => 'open',
    // JS that closes the dialog. Default: sets `show` to false.
    'close' => null,
    'title' => null,
    'description' => null,
    // sm | md | lg | xl | full | auto (no width: pass it in panelClass).
    'size' => 'md',
    // center | left | right (a side sheet).
    'placement' => 'center',
    'closeOnEscape' => true,
    'closeOnBackdrop' => true,
    'closeButton' => true,
    // Body without padding and own scroll (e.g. a log view that fills the dialog).
    'flush' => false,
    // Move the focus into the body on open (see above).
    'autofocus' => true,
    'id' => null,
    'panelClass' => '',
    'bodyClass' => '',
    'headerClass' => '',
])

@php
    $close ??= $show.' = false';
    $uid = $id ?: 'ui-dialog-'.\Illuminate\Support\Str::random(8);
    $hasHeader = filled($title) || isset($header);
    $side = in_array($placement, ['left', 'right'], true);
    $enterFrom = match ($placement) {
        'left' => '-translate-x-4 opacity-0',
        'right' => 'translate-x-4 opacity-0',
        default => 'opacity-0 scale-95',
    };
    $enterTo = $side ? 'translate-x-0 opacity-100' : 'opacity-100 scale-100';
@endphp

<template x-teleport="body">
    <div x-show="{{ $show }}" x-cloak class="ui-dialog" data-placement="{{ $placement }}"
        @if ($closeOnEscape) x-on:keydown.escape.window="if ({{ $show }} && window.uiDialog?.isTop($refs.uiDialogPanel) !== false) { {{ $close }} }" @endif>
        <div x-show="{{ $show }}" class="ui-dialog-scrim" aria-hidden="true"
            x-transition:enter="transition-opacity ease-out duration-200" x-transition:enter-start="opacity-0"
            x-transition:enter-end="opacity-100" x-transition:leave="transition-opacity ease-in duration-150"
            x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"></div>
        <div class="ui-dialog-frame" @if ($closeOnBackdrop) x-on:click.self="{{ $close }}" @endif>
            <div x-show="{{ $show }}" x-ref="uiDialogPanel" x-trap.inert.noscroll="{{ $show }}"
                x-effect="window.uiDialog?.track($el, {{ $show }})"
                @if ($autofocus) x-init="$watch(@js($show), (value) => value && $nextTick(() => window.uiDialog?.focus($el)))" @endif
                x-transition:enter="transition ease-out duration-200"
                x-transition:enter-start="{{ $enterFrom }}" x-transition:enter-end="{{ $enterTo }}"
                x-transition:leave="transition ease-in duration-150"
                x-transition:leave-start="{{ $enterTo }}" x-transition:leave-end="{{ $enterFrom }}"
                role="dialog" aria-modal="true"
                @if ($hasHeader) aria-labelledby="{{ $uid }}-title" @endif
                @if (filled($description)) aria-describedby="{{ $uid }}-description" @endif
                data-size="{{ $size }}" @isset($nav) data-nav @endisset style="box-shadow: 0 0 0 1px var(--coollabs-hairline), var(--shadow-modal)"
                {{ $attributes->class(['application-settings-form application-settings-section ui-dialog-panel', $panelClass]) }}>
                @isset($nav)
                    <nav class="ui-dialog-nav" aria-label="Sections">{{ $nav }}</nav>
                @endisset
                @if ($hasHeader)
                    <header class="ui-dialog-header {{ $headerClass }}">
                        @isset($media)
                            {{ $media }}
                        @endisset
                        <div class="min-w-0 flex-1 py-0.5">
                            @isset($header)
                                {{ $header }}
                            @else
                                <h3 id="{{ $uid }}-title" class="ui-dialog-title">{{ $title }}</h3>
                            @endisset
                            @if (filled($description))
                                <p id="{{ $uid }}-description" class="ui-dialog-description">{{ $description }}</p>
                            @endif
                        </div>
                        @isset($actions)
                            <div class="ui-dialog-actions-header">{{ $actions }}</div>
                        @endisset
                        @if ($closeButton)
                            <button type="button" class="ui-dialog-close" x-on:click="{{ $close }}" aria-label="Close">
                                <x-reicon name="x" class="size-4" />
                            </button>
                        @endif
                    </header>
                @endif
                <div data-body @class(['application-settings-section-body ui-dialog-body', 'is-flush' => $flush, $bodyClass])>
                    {{ $slot }}
                </div>
                @isset($footer)
                    <footer class="ui-dialog-footer">
                        {{ $footer }}
                    </footer>
                @endisset
            </div>
        </div>
    </div>
</template>
