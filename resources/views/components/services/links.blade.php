@php
    $linkItemClasses = 'ui-menu-item listbox-option justify-start! gap-2.5!';
@endphp

<x-ui.menu hover :align="$compact ? 'start' : 'end'" label="Service links" :class="$fullWidth ? 'w-full' : ''"
    :panel-class="'max-h-80! overflow-y-auto! ' . ($fullWidth ? 'min-w-0!' : ($compact ? 'w-max! min-w-60! max-w-[min(28rem,calc(100vw-2rem))]!' : 'min-w-60! max-w-96!'))"
    x-effect="$dispatch('resource-actions-toggled', { open })">
    <x-slot:trigger>
    <button type="button" title="Open service links"
        @class([
            'app-tab shrink-0 gap-1' => !$fullWidth && !$compact,
            'button w-full justify-between' => $fullWidth,
            'inline-flex h-6 shrink-0 items-center gap-1.5 rounded-full border border-neutral-200 bg-neutral-100 px-2 text-xs font-medium leading-none text-neutral-700 dark:border-white/[0.12] dark:bg-white/[0.035] dark:text-white' => $compact,
        ])>
        <span class="inline-flex items-center gap-2">
            @unless ($compact)
                <x-reicon name="external-link" class="size-3.5 shrink-0 opacity-70" />
            @endunless
            Links
        </span>
        <span class="inline-flex transition-transform" :class="open && 'rotate-180'">
            <x-reicon name="chevron-down" class="size-3 opacity-55" />
        </span>
    </button>
    </x-slot:trigger>
        @forelse ($links as $link)
            <a role="menuitem" tabindex="-1" class="{{ $linkItemClasses }}" target="_blank" href="{{ $link }}">
                <span class="min-w-0 truncate">{{ $link }}</span>
            </a>
        @empty
            <div class="listbox-option justify-start! cursor-default!">No links available</div>
        @endforelse
</x-ui.menu>
