{{-- Banner at the bottom of the window. The panel is the opaque floating surface of the overlays (docs/ui/overlays.md). --}}
@props(['title' => 'Default title', 'description' => 'Default Description', 'buttonText' => 'Default Button Text'])
<div x-data="{
    bannerVisible: false,
    bannerVisibleAfter: 300
}" x-show="bannerVisible" x-transition:enter="transition ease-out duration-500"
    x-transition:enter-start="translate-y-full" x-transition:enter-end="translate-y-0"
    x-transition:leave="transition ease-in duration-300" x-transition:leave-start="translate-y-0"
    x-transition:leave-end="translate-y-full" x-init="setTimeout(() => { bannerVisible = true }, bannerVisibleAfter);"
    class="fixed bottom-0 right-0 w-full h-auto duration-300 ease-out sm:px-5 sm:pb-5 w-full z-999" x-cloak>
    @isset($customActions)
        {{ $customActions }}
    @else
        <div
            class="surface-popover mx-auto flex h-full w-full max-w-4xl flex-col justify-between rounded-lg p-4 lg:flex-row lg:items-center lg:p-5">
            <div
                class="flex h-full flex-col items-start pb-4 text-xs text-neutral-600 lg:flex-row lg:items-center lg:space-x-4 lg:pr-6 lg:pb-0 dark:text-fg-dim">
                @if (isset($icon))
                    <div class="hidden lg:block">
                        {{ $icon }}
                    </div>
                @endif

                <div class="pt-2 lg:pt-0">
                    <h4 class="mb-1 w-full text-sm font-semibold text-neutral-950 dark:text-fg">
                        {{ $title }}
                    </h4>
                    <p>{{ $description }}</p>
                </div>
            </div>
            <x-ui.button class="w-full lg:w-auto"
                x-on:click="bannerVisible=false;{{ $buttonText instanceof \Illuminate\View\ComponentSlot ? $buttonText->attributes->get('@click') : '' }}">
                {{ $buttonText }}
            </x-ui.button>
        </div>
    @endisset

</div>
