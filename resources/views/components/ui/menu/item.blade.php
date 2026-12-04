{{--
    One item of <x-ui.menu>: a button, or a link with `href` (wire:navigate when enabled).
    `icon`: a reicon name before the label. `shortcut`: text at the right (display only).
    `checked` true/false: a checkable item (menuitemcheckbox; `radio` for one of a set), the
    check shows at the right. `danger`: red. `disabled`. `keep-open`: the menu stays open.
--}}
@props([
    'href' => null,
    'icon' => null,
    'shortcut' => null,
    'checked' => null,
    'radio' => false,
    'danger' => false,
    'disabled' => false,
    'keepOpen' => false,
    'navigate' => true,
])

@php
    $role = $checked === null ? 'menuitem' : ($radio ? 'menuitemradio' : 'menuitemcheckbox');
    $attributes = $attributes->class(['ui-menu-item listbox-option justify-start!'])->merge([
        'role' => $role,
        'tabindex' => '-1',
    ]);
@endphp

@if ($href && ! $disabled)
    <a href="{{ $href }}" @if ($navigate) {{ wireNavigate() }} @endif {{ $attributes }}
        @if ($danger) data-danger @endif @if ($keepOpen) data-keep-open @endif
        @if ($checked !== null && ! $attributes->has(':aria-checked') && ! $attributes->has('x-bind:aria-checked')) aria-checked="{{ $checked ? 'true' : 'false' }}" @endif>
@else
    <button type="button" {{ $attributes }} @disabled($disabled)
        @if ($danger) data-danger @endif @if ($keepOpen) data-keep-open @endif
        @if ($checked !== null && ! $attributes->has(':aria-checked') && ! $attributes->has('x-bind:aria-checked')) aria-checked="{{ $checked ? 'true' : 'false' }}" @endif>
@endif
    @if ($icon)
        <x-reicon :name="$icon" variant="duotone" class="ui-menu-icon" />
    @endif
    <span class="ui-menu-label">{{ $slot }}</span>
    @if ($shortcut)
        <span class="ui-menu-shortcut">{{ $shortcut }}</span>
    @endif
    @if ($checked !== null)
        @isset($check)
            {{ $check }}
        @else
            <x-reicon name="check" :class="'ui-menu-check'.($checked ? '' : ' invisible')" />
        @endisset
    @endif
@if ($href && ! $disabled)
    </a>
@else
    </button>
@endif
