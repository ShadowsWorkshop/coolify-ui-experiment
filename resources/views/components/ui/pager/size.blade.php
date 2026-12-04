{{--
    Page size select of <x-ui.pager>: a small menu (10 / 25 / 50 / 100 and Custom…), the
    custom value is a number field (1–100). It sets the Alpine property `model` (and page = 1),
    or the Livewire property with `livewire`. `storage-key` keeps the choice in localStorage.
--}}
@props([
    'model',
    'livewire' => false,
    'options' => [10, 25, 50, 100],
    // The page size shown before a saved one is read; the first option when null.
    'selected' => null,
    'storageKey' => null,
    'disabled' => false,
])

<div {{ $attributes->class('ui-pager-size') }}
    x-data="{
        selectedPageSize: @js((int) ($selected ?? $options[0])),
        customPageSize: @js((int) ($selected ?? $options[0])),
        customizingPageSize: false,
        applyPageSize(value) {
            if (value === '' || value === null) {
                this.customizingPageSize = false;
                return;
            }
            if (Number(value) > 100) {
                window.toast?.('Maximum is 100 rows per page.', { type: 'warning' });
            }
            const pageSizeValue = Math.min(100, Math.max(1, Number(value) || 1));
            this.selectedPageSize = pageSizeValue;
            this.customPageSize = pageSizeValue;
            this.customizingPageSize = false;
            @if ($livewire)
                $wire.set(@js($model), pageSizeValue);
            @else
                {{-- Same size (the saved one on load): keep the page, e.g. the one that browser Back restores. --}}
                if ({{ $model }} !== pageSizeValue) {
                    {{ $model }} = pageSizeValue;
                    page = 1;
                }
            @endif
            @if (filled($storageKey))
                localStorage.setItem(@js($storageKey), pageSizeValue);
            @endif
        }
    }"
    x-init="
        @if (filled($storageKey))
            const savedPageSize = Number(localStorage.getItem(@js($storageKey)));
            if (savedPageSize >= 1 && savedPageSize <= 100) applyPageSize(savedPageSize);
        @endif
    ">
    <div x-show="!customizingPageSize" class="flex">
        <x-ui.menu align="start" label="Items per page" panel-class="min-w-24!">
            <x-slot:trigger>
                <button type="button" aria-label="Items per page" @disabled($disabled) class="ui-pager-size-trigger">
                    <span x-text="selectedPageSize"></span>
                    <span class="text-neutral-400 dark:text-fg-faint">/ page</span>
                    <x-reicon name="chevron-down" class="size-3.5 shrink-0 text-neutral-400 dark:text-fg-faint" />
                </button>
            </x-slot:trigger>
            @foreach ($options as $option)
                <x-ui.menu.item radio :checked="false" :disabled="$disabled"
                    x-bind:aria-checked="(selectedPageSize === {{ (int) $option }}).toString()"
                    x-on:click="applyPageSize({{ (int) $option }})">
                    {{ $option }}
                    <x-slot:check>
                        <x-reicon x-show="selectedPageSize === {{ (int) $option }}" name="check" class="ui-menu-check" />
                    </x-slot:check>
                </x-ui.menu.item>
            @endforeach
            <x-ui.menu.item :disabled="$disabled"
                x-on:click="customPageSize = ''; customizingPageSize = true; setTimeout(() => $el.closest('.ui-pager-size').querySelector('input').focus())">
                Custom…
            </x-ui.menu.item>
        </x-ui.menu>
    </div>
    <input x-cloak x-show="customizingPageSize" x-ref="customPageSize" x-model.number="customPageSize"
        x-on:keydown.enter.prevent="applyPageSize(customPageSize)" x-on:keydown.escape.prevent.stop="customizingPageSize = false"
        x-on:blur="if (customizingPageSize) applyPageSize(customPageSize)" type="number" min="1" max="100" placeholder="1–100" inputmode="numeric"
        aria-label="Custom items per page" @disabled($disabled) class="ui-pager-size-input" />
</div>
