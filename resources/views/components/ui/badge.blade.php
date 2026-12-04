{{--
    Badge: the one pill / tag / label. Docs: docs/ui/foundations.md#badge.
    <x-ui.badge tone="success">Running</x-ui.badge>   <x-ui.badge variant="tag" tone="accent">Beta</x-ui.badge>
    <x-ui.badge variant="text" tone="warning" spinning>Deploying</x-ui.badge>   <x-ui.badge variant="code">--privileged</x-ui.badge>
--}}
@props([
    'variant' => 'status', // status (tinted pill + dot) | tag | outline | text (dot + label) | code
    'tone' => 'neutral', // neutral | accent | success | warning | error | info
    'dot' => null, // status / tag: show the 6px dot (default: status only)
    'live' => false, // text: the dot's ring grows and fades
    'spinning' => false, // text: an arc turns around the dot
    'hollow' => false, // text: only a ring
    'icon' => null, // reicon name before the label instead of the dot
])

@php
    $showDot = in_array($variant, ['status', 'tag']) && ! $icon && ($dot ?? $variant === 'status');
@endphp

<{{ $variant === 'code' ? 'code' : 'span' }} {{ $attributes->merge(['class' => 'ui-badge', 'data-variant' => $variant, 'data-tone' => $tone]) }}>
    @if ($variant === 'text')
        <x-ui.badge.dot :tone="$tone" :live="$live" :spinning="$spinning" :hollow="$hollow" />
        <span class="truncate">{{ $slot }}</span>
    @else
        @if ($icon)
            <x-ui.icon :name="$icon" :size="12" class="-ml-0.5" />
        @elseif ($showDot)
            <i class="ui-badge-dot" aria-hidden="true"></i>
        @endif
        {{ $slot }}
    @endif
</{{ $variant === 'code' ? 'code' : 'span' }}>
