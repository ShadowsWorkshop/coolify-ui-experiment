{{--
    Section heading on the page (outside a card): a 14px title, an optional 11px muted
    subtitle, and an optional action. In a desktop section island (.section-island) the title
    is 16px and the subtitle 13px (app.css "Section islands"). `href`: a small "View all" link
    (`action-label`, `icon`); `actions` slot: a right-aligned control (with both, the link sits
    before the control, otherwise next to the title). `titleAction` slot: a small control
    (such as a + button) right after the title.
--}}
@props([
    'title',
    'subtitle' => null,
    'href' => null,
    'actionLabel' => 'View all',
    'icon' => null,
])

<div {{ $attributes->merge(['class' => 'section-heading ui-section-heading mb-3 min-w-0']) }}>
    <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
        <div class="flex min-w-0 items-baseline gap-2">
            <div class="flex min-w-0 items-center gap-1">
                <h2 class="min-w-0 truncate text-[length:var(--section-heading-size,14px)]! leading-[var(--section-heading-leading,1.25rem)]! font-semibold! text-black dark:text-fg">
                    {{ $title }}
                </h2>
                @isset($titleAction)
                    {{ $titleAction }}
                @endisset
            </div>
            @if (filled($href) && ! isset($actions))
                <x-ui.section.link :href="$href" :label="$actionLabel" :icon="$icon" />
            @endif
        </div>
        @isset($actions)
            <div class="ml-auto flex shrink-0 items-center gap-3">
                @if (filled($href))
                    <x-ui.section.link :href="$href" :label="$actionLabel" :icon="$icon" />
                @endif
                {{ $actions }}
            </div>
        @endisset
    </div>
    @if (filled($subtitle))
        <p class="mt-0.5 text-[11px] text-neutral-500 dark:text-fg-faint">{{ $subtitle }}</p>
    @endif
</div>
