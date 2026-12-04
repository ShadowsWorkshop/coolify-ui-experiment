{{--
    Server icon: the icon uploaded on the server General page (server_icon_url()), else the servers glyph
    on a neutral square tile (like x-ui.avatar shape="square" icon="servers"). Decorative: the name is next to it.
    Static: <x-server-icon :src="$server->icon_path ? server_icon_url($server) : null" />
    Alpine (rows in a <template x-for>): <x-server-icon bind="server.iconUrl" :size="28" />
--}}
@props([
    // Icon URL; null: the servers glyph.
    'src' => null,
    // Alpine expression of the icon URL (null or empty: the glyph). No x-data of its own.
    'bind' => null,
    'size' => 32, // 24 | 28 | 32 | 64
    // The reicon name without an icon (an application uses browser-code).
    'glyph' => 'servers',
])

<span {{ $attributes->merge([
    'class' => 'ui-avatar server-icon',
    'data-shape' => 'square',
    'aria-hidden' => 'true',
    'style' => "--ui-avatar-size: {$size}px; --ui-avatar-radius: ".($size <= 24 ? '6px' : ($size <= 28 ? '7px' : ($size <= 36 ? '8px' : '12px'))).';',
]) }}>
    @if (filled($bind))
        <img x-cloak x-show="{{ $bind }}" x-bind:src="{{ $bind }} || null" alt="" class="ui-avatar-image">
        <span x-show="!({{ $bind }})" class="ui-avatar-icon"><x-ui.icon :name="$glyph" :size="max(10, (int) round($size / 2))" /></span>
    @elseif (filled($src))
        <img src="{{ $src }}" alt="" class="ui-avatar-image">
    @else
        <span class="ui-avatar-icon"><x-ui.icon :name="$glyph" :size="max(10, (int) round($size / 2))" /></span>
    @endif
</span>
