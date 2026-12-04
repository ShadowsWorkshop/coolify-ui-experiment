{{-- Split button: the main action and a caret that opens more actions. The caret is the
     dropdown button (<x-ui.menu hover>): hover, click or ↓ open the menu. Items are
     <x-ui.menu.item>; `open = false` in an item closes the menu. --}}
<div {{ $attributes->class(['split-action relative']) }}>
    <button type="button" {{ $main->attributes->class(['split-action-main']) }}>
        {{ $main }}
    </button>
    @if ($slot->hasActualContent())
        <x-ui.menu hover label="More actions" panel-class="xl:min-w-60 xl:max-w-96"
            x-effect="$dispatch('resource-actions-toggled', { open })">
            <x-slot:trigger>
                <button type="button" class="split-action-caret" aria-label="More actions">
                    <span class="inline-flex transition-transform" :class="open && 'rotate-180'">
                        <x-reicon name="chevron-down" class="size-3" />
                    </span>
                </button>
            </x-slot:trigger>
            {{ $slot }}
        </x-ui.menu>
    @endif
</div>
