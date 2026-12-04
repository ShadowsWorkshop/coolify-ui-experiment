{{--
    Avatar: a person's or team's picture; initials on the accent tint without one.
    Docs: docs/ui/foundations.md#avatar.
    <x-ui.avatar name="Ada Lovelace" />  <x-ui.avatar name="Coolify" src="/coolify-logo.svg" shape="square" :size="40" status="success" />
--}}
@props([
    'name',
    'src' => null,
    'size' => 32, // 16 | 20 | 24 | 28 | 32 | 36 | 40 | 48 | 64 | 96
    'shape' => 'round', // round: people; square: projects, resources, servers
    'status' => null, // tone of a presence dot
    'icon' => null, // reicon name on a neutral tile instead of initials
])

@php
    $initials = collect(preg_split('/[\s_-]+/', trim((string) $name)))
        ->filter()
        ->take(2)
        ->map(fn ($word) => mb_strtoupper(mb_substr($word, 0, 1)))
        ->join('');
    $radius = match (true) {
        $size <= 20 => '4px',
        $size <= 24 => '6px',
        $size <= 28 => '7px',
        $size <= 36 => '8px',
        $size <= 40 => '10px',
        $size <= 48 => '12px',
        default => round($size * 0.2).'px',
    };
@endphp

<span {{ $attributes->merge([
    'class' => 'ui-avatar',
    'data-shape' => $shape,
    'title' => $name,
    'style' => "--ui-avatar-size: {$size}px; --ui-avatar-radius: {$radius};",
]) }} @if ($src) x-data="{ failed: false }" @endif>
    @if ($src)
        <img src="{{ $src }}" alt="{{ $name }}" class="ui-avatar-image" x-show="!failed" x-on:error="failed = true" />
        <span role="img" aria-label="{{ $name }}" class="ui-avatar-initials" x-show="failed" x-cloak>{{ $initials }}</span>
    @elseif ($icon)
        <span role="img" aria-label="{{ $name }}" class="ui-avatar-icon"><x-ui.icon :name="$icon" :size="max(10, (int) round($size / 2))" /></span>
    @else
        <span role="img" aria-label="{{ $name }}" class="ui-avatar-initials">{{ $initials }}</span>
    @endif
    @if ($status)
        <span class="ui-avatar-status" data-tone="{{ $status }}" aria-hidden="true"></span>
    @endif
</span>
