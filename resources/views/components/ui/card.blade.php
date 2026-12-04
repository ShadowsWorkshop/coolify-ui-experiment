{{--
    Collection card (web library ResourceCard; Coolify .card-tile): an avatar tile, the name,
    a two-line description (the same height on every card), a footer with meta text and
    actions. The whole card is a link (`href`, wire:navigate); actions sit over it and show on
    hover or keyboard focus; `pinned` always shows. `compact`: one row. `dim`: offline or
    stopped (faded until hover). `value`: a big number at the top right (counts).
    Lay cards out with: <div class="grid grid-cols-[repeat(auto-fill,minmax(15.5rem,1fr))] gap-2">
    <x-ui.card name="Production" href="/project/1" description="Main stack" meta="3 resources" icon="cloud" />
--}}
@props([
    'name',
    'href' => null,
    'description' => null,
    'meta' => null,
    // A reicon name for the avatar tile; initials of `name` without it (or the `avatar` slot).
    'icon' => null,
    'value' => null,
    'compact' => false,
    'dim' => false,
    'external' => false,
    'navigate' => true,
])

@php
    $initials = collect(preg_split('/\s+/', trim($name)))->filter()->take(2)->map(fn ($w) => mb_substr($w, 0, 1))->implode('');
@endphp

<div {{ $attributes->class(['card-tile ui-card group']) }} @if ($compact) data-compact @endif @if ($dim) data-dim @endif>
    @if ($href)
        <a href="{{ $href }}" class="ui-card-link" aria-label="{{ $name }}"
            @if ($external) target="_blank" rel="noopener" @elseif ($navigate) {{ wireNavigate() }} @endif></a>
    @endif
    <div class="ui-card-top">
        <div class="flex min-w-0 items-center gap-2.5">
            <span class="ui-card-avatar" aria-hidden="true">
                @isset($avatar)
                    {{ $avatar }}
                @elseif ($icon)
                    <x-reicon :name="$icon" class="size-4" />
                @else
                    {{ $initials }}
                @endisset
            </span>
            @if ($compact)
                <span class="ui-card-name" @if ($description) title="{{ $description }}" @endif>{{ $name }}</span>
            @endif
        </div>
        @if ($value !== null && ! $compact)
            <span class="text-[22px] leading-7 font-semibold tabular-nums text-black dark:text-fg">{{ $value }}</span>
        @endif
    </div>
    @unless ($compact)
        <div class="mt-auto pt-5">
            <h3 class="ui-card-name">{{ $name }}</h3>
            @if (filled($description) || $slot->hasActualContent())
                <p class="ui-card-description">{{ $slot->hasActualContent() ? $slot : $description }}</p>
            @endif
        </div>
    @endunless
    @if (filled($meta) || isset($actions) || isset($pinned))
        <div class="ui-card-footer" @if (! $compact && blank($meta)) style="padding-top: 0.5rem" @endif>
            <span class="ui-card-meta">{{ $meta }}</span>
            <div class="flex items-center gap-1">
                @isset($actions)
                    <div class="ui-card-actions">{{ $actions }}</div>
                @endisset
                @isset($pinned)
                    <div class="relative z-1 flex items-center">{{ $pinned }}</div>
                @endisset
            </div>
        </div>
    @endif
</div>
