{{-- The small "View all" link of <x-ui.section.heading> (wire:navigate when enabled). --}}
@props([
    'href',
    'label' => 'View all',
    'icon' => null,
])

<a href="{{ $href }}" {{ wireNavigate() }}
    {{ $attributes->class('ui-section-link group inline-flex shrink-0 items-center gap-0.5 text-[11px] text-neutral-500 hover:text-black hover:underline dark:text-fg-faint dark:hover:text-fg') }}>
    {{ $label }}
    @if ($icon)
        <x-reicon :name="$icon" class="size-3 transition-transform duration-150 ease-out group-hover:translate-x-0.5" />
    @endif
</a>
