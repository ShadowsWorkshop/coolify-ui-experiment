{{--
    One row of <x-ui.command>: an icon tile (reicon `icon`, an `image` URL, or the `create` plus),
    the label (slot), a `badge` after it, a `hint` (quick command), a muted `meta` line and a
    chevron. A button, or a link with `href`.
--}}
@props([
    'icon' => null,
    'image' => null,
    'create' => false,
    'badge' => null,
    'hint' => null,
    'meta' => null,
    'href' => null,
])

@if ($href)
    <a href="{{ $href }}" {{ wireNavigate() }} {{ $attributes->class(['search-result-item command-palette-item']) }}>
@else
    <button type="button" {{ $attributes->class(['search-result-item command-palette-item']) }}>
@endif
    @if ($icon || $image || $create)
        <div @class(['command-palette-item-icon', 'is-create' => $create])>
            @if ($image)
                <img src="{{ $image }}" alt="">
            @elseif ($create)
                <svg class="size-3.5" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <path d="M6 12H18M12 18V6" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" />
                </svg>
            @else
                <x-reicon :name="$icon" class="size-4" />
            @endif
        </div>
    @endif
    <div class="command-palette-item-main">
        <div class="command-palette-item-title">
            <span class="command-palette-item-name">{{ $slot }}</span>
            @if ($badge)
                <span class="command-palette-type-badge">{{ $badge }}</span>
            @endif
            @if ($hint)
                <span class="command-palette-quickcommand">{{ $hint }}</span>
            @endif
        </div>
        @if ($meta)
            <div class="command-palette-item-meta">{{ $meta }}</div>
        @endif
    </div>
    <svg class="command-palette-item-chevron" viewBox="0 0 24 24" fill="none" aria-hidden="true">
        <path d="M9 5l7 7-7 7" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
    </svg>
@if ($href)
    </a>
@else
    </button>
@endif
