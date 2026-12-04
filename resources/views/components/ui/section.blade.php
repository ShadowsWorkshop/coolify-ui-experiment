{{--
    Section island (web library Section; Coolify's settings section): one rounded surface with a
    title row (title, badges, description, actions) and a plain body. Nested in a section or a
    dialog it is flat content (no second box).
    `flush`: the body has no padding (a table or list fills it). Without a body only the
    title row shows. `collapsible`: the title is a toggle and the body folds (`open`: first
    state); the window event `open-settings-section` with { id } opens and scrolls to it.
    Slots: badges (after the title), actions (right), media (left of the title), default (body).
    <x-ui.section title="General" description="Name and description.">…</x-ui.section>
    <x-ui.section title="State" info="Help text in an info icon next to the title.">…</x-ui.section>
--}}
@props([
    'title',
    // Makes the title a link (wire:navigate), e.g. to the server of a per-server card.
    'href' => null,
    'description' => null,
    // Older name of `description`.
    'helper' => null,
    // Help text in an info icon next to the title (instead of text under it).
    'info' => null,
    'flush' => false,
    'collapsible' => false,
    'open' => false,
])

@php
    // The description (or the older helper prop) is shown as text under the title.
    $sectionDescription = $description ?? $helper;
    $bodyId = $collapsible ? ($attributes->get('id') ?: 'section-'.md5($title)).'-body' : null;
    // A card with nothing in its body shows only its title row.
    $hasBody = $collapsible || $slot->hasActualContent();
@endphp

<section {{ $attributes->merge(['class' => 'application-settings-section ui-section', 'data-settings-section-title' => $title]) }}
    @if ($collapsible) x-data="{ open: @js((bool) $open) }"
        x-on:open-settings-section.window="if ($event.detail?.id === $el.id) { open = true; $nextTick(() => $el.scrollIntoView({ behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'start' })) }" @endif>
    <header @if ($collapsible) :class="open || 'is-collapsed'" @elseif (! $hasBody) class="is-collapsed" @endif>
        <div @class(['min-w-0 py-0.5', 'flex flex-wrap items-baseline gap-x-2 gap-y-1' => isset($badges) && blank($info), 'flex flex-wrap items-center gap-x-2 gap-y-1' => filled($info), 'flex items-center gap-3' => isset($media) && ! isset($badges) && blank($info)])>
            @isset($media)
                <span class="ui-section-media">{{ $media }}</span>
            @endisset
            @if ($collapsible)
                <h3>
                    <button type="button" class="settings-section-toggle" x-on:click="open = ! open"
                        x-bind:aria-expanded="open ? 'true' : 'false'" aria-controls="{{ $bodyId }}">
                        <x-reicon name="chevron-down" class="size-3.5 shrink-0 transition-transform duration-150"
                            ::class="open ? 'rotate-0' : '-rotate-90'" />
                        <span>{{ $title }}</span>
                    </button>
                </h3>
            @elseif (filled($href))
                <h3 class="min-w-0 truncate"><a href="{{ $href }}" {{ wireNavigate() }} class="hover:underline">{{ $title }}</a></h3>
            @else
                <h3>{{ $title }}</h3>
            @endif
            {{-- One line: whitespace in the default slot would hide the info icon (x-ui.tooltip draws it only for an empty slot). --}}
            @if (filled($info))
                <x-ui.tooltip :label="'About '.$title" align="start" data-section-info><x-slot:content>{!! $info !!}</x-slot:content></x-ui.tooltip>
            @endif
            {{ $badges ?? '' }}
            @if (filled($sectionDescription))
                <p class="settings-section-description">{!! $sectionDescription !!}</p>
            @endif
        </div>
        @isset($actions)
            <div class="flex min-w-0 max-w-full flex-wrap items-center gap-2">
                {{ $actions }}
            </div>
        @endisset
    </header>
    @if ($hasBody)
        <div @if ($collapsible) id="{{ $bodyId }}" x-show="open" x-cloak @endif
            class="application-settings-section-body {{ $flush ? 'is-flush' : '' }}">
            {{ $slot }}
        </div>
    @endif
</section>
