{{--
    Command palette look (style only; the global search keeps its own logic): the panel with a
    search field at the top and grouped result rows. Use the classes of Coolify's palette
    (.command-palette* in app.css), so both look the same.
    `placeholder`, `loading` (spinner in place of the search icon); the input gets the
    attributes in `input-attributes` (e.g. ['x-model' => 'query']). Slots: default (groups of
    <x-ui.command.group> with <x-ui.command.item>), `scope` (right end of the field), `empty`.
    Put it in an <x-ui.dialog.panel> or the global search's own overlay.
--}}
@props([
    'placeholder' => 'Search…',
    'loading' => false,
    'inputAttributes' => [],
    'label' => 'Commands',
])

<div {{ $attributes->class(['command-palette ui-command relative mx-auto']) }}>
    <div class="command-palette-header">
        <span @class(['command-palette-header-icon', 'is-loading' => $loading])>
            @if ($loading)
                <svg class="size-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                </svg>
            @else
                <x-reicon name="search" class="size-4" />
            @endif
        </span>
        <input type="text" class="command-palette-input" placeholder="{{ $placeholder }}" autocomplete="off"
            spellcheck="false" aria-label="{{ $label }}" {{ new \Illuminate\View\ComponentAttributeBag($inputAttributes) }} />
        @isset($scope)
            <div class="command-palette-scope" role="group" aria-label="Search scope">{{ $scope }}</div>
        @endisset
    </div>
    @if ($slot->hasActualContent() || isset($empty))
        <div class="command-palette-body relative">
            {{ $slot }}
            @isset($empty)
                <div class="command-palette-empty">{{ $empty }}</div>
            @endisset
        </div>
    @endif
</div>
