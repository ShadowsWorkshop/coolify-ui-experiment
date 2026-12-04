{{-- Export menu of a vulnerability list. The Livewire component has copyList('markdown'|'ids') and
     downloadList('csv'|'json'), both for the rows that the list shows on all its pages. --}}
@props([
    'count',
    'noun' => 'finding',
    'withIds' => true,
    // Size of the trigger button, as the controls next to it (e.g. 'sm' in a table toolbar).
    'size' => 'md',
])

@php
    $countText = number_format($count).' '.str($noun)->plural($count);
    $copy = fn (string $format, string $done) => "close();
        if (! navigator.clipboard) {
            Livewire.dispatch('error', ['The clipboard needs HTTPS or localhost.']);
            return;
        }
        window.copyTextToClipboard(\$wire.copyList('{$format}'))
            .then(() => Livewire.dispatch('success', [".\Illuminate\Support\Js::from($done)."]))
            .catch(() => Livewire.dispatch('error', ['Could not copy the list.']))";
    $copyMarkdown = $copy('markdown', "Copied {$countText} as Markdown.");
    $copyIds = $copy('ids', "Copied the IDs of {$countText}.");
@endphp

<x-ui.menu hover :size="$size" label="Export" panel-class="w-64!">
    <x-slot:trigger>
        <x-ui.button :size="$size" :disabled="$count === 0">
            <x-reicon name="download" class="size-3.5" />
            Export
            <x-reicon name="chevron-down" class="size-3.5" />
        </x-ui.button>
    </x-slot:trigger>
    <p class="px-2 pb-1.5 pt-1 text-[11px] leading-4 text-neutral-500 dark:text-fg-faint">
        The {{ $countText }} in this list, from all pages.
    </p>
    <x-ui.menu.item x-on:click="{{ $copyMarkdown }}">Copy as Markdown table</x-ui.menu.item>
    @if ($withIds)
        <x-ui.menu.item x-on:click="{{ $copyIds }}">Copy IDs</x-ui.menu.item>
    @endif
    <x-ui.menu.separator />
    <x-ui.menu.item wire:click="downloadList('csv')">Download CSV</x-ui.menu.item>
    <x-ui.menu.item wire:click="downloadList('json')">Download JSON</x-ui.menu.item>
</x-ui.menu>
