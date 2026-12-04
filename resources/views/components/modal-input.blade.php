{{-- Dialog with a trigger button and a form body. Renders <x-ui.dialog.panel> (docs/ui/overlays.md). --}}
@props([
    'title' => 'Are you sure?',
    'subtitle' => null,
    'buttonTitle' => 'Open Modal',
    'isErrorButton' => false,
    'isHighlightedButton' => false,
    'disabled' => false,
    'action' => 'delete',
    'content' => null,
    'closeOutside' => true,
    'isFullWidth' => false,
    'wireIgnore' => true,
    // Optional Livewire bool property to entangle open state (survives Livewire re-renders).
    'wireOpen' => null,
    // Livewire event sent when the modal closes. A modal inside another modal sets it to false.
    'closeEvent' => 'modalClosed',
    'contentClicks' => true,
    'isLarge' => false,
    'fixedHeight' => false,
])

<div x-data="{ modalOpen: @if ($wireOpen) $wire.entangle(@js($wireOpen)) @else false @endif }"
    @if ($closeEvent) x-init="$watch('modalOpen', value => { if (!value) { $wire.dispatch(@js($closeEvent)) } })" @endif
    :class="{ 'z-40': modalOpen }"
    {{ $attributes->class(['relative', $isFullWidth ? 'h-full w-full' : 'h-auto w-auto']) }}
    @close-modal.window="modalOpen=false" @if ($wireIgnore) wire:ignore @endif>
    @if ($content)
        <div @if ($contentClicks) @click="modalOpen=true" @endif @class(['h-full w-full' => $isFullWidth])>
            {{ $content }}
        </div>
    @else
        @if ($disabled)
            <x-forms.button isError disabled @class(['w-full' => $isFullWidth])>{{ $buttonTitle }}</x-forms.button>
        @elseif ($isErrorButton)
            <x-forms.button isError @click="modalOpen=true" @class(['w-full' => $isFullWidth])>{{ $buttonTitle }}</x-forms.button>
        @elseif ($isHighlightedButton)
            <x-forms.button isHighlighted @click="modalOpen=true" @class(['w-full' => $isFullWidth])>{{ $buttonTitle }}</x-forms.button>
        @else
            <x-forms.button @click="modalOpen=true" @class(['w-full' => $isFullWidth])>{{ $buttonTitle }}</x-forms.button>
        @endif
    @endif
    <x-ui.dialog.panel show="modalOpen" :title="$title" :description="$subtitle" size="auto"
        :close-on-backdrop="$closeOutside"
        :panel-class="$isLarge ? 'lg:w-[95vw]! lg:max-w-7xl!' : 'lg:w-auto lg:min-w-2xl lg:max-w-4xl'"
        :body-class="isset($headerActions) ? 'mt-2 sm:mt-0' : ''"
        :class="$fixedHeight ? 'sm:h-[40rem]' : ''">
        @isset($headerActions)
            <x-slot:actions>{{ $headerActions }}</x-slot:actions>
        @endisset
        {{ $slot }}
        @isset($footer)
            <x-slot:footer>{{ $footer }}</x-slot:footer>
        @endisset
    </x-ui.dialog.panel>
</div>
