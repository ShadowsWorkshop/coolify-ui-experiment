{{--
    "Are you sure?" dialog (web library ConfirmDialog). tone="danger": a warning tile in the
    header and a red confirm button. `confirm-text`: the user types this exact text before the
    confirm button enables (Enter confirms then). `checkboxes`: extra actions the user picks
    ([['id' => 'delete_volumes', 'label' => 'Delete volumes', 'checked' => true]]).
    On confirm it calls the Livewire method `action` (with the chosen checkbox ids, when there
    are checkboxes) and dispatches `confirmed` ({ selected }); it cannot close while that runs.
    For Coolify's delete flow with password step, use <x-modal-confirmation> (it renders this
    dialog's panel and parts).
    <x-ui.confirm tone="danger" title="Delete api?" description="…" confirm-text="api" action="delete">
        <x-slot:trigger><button class="button button-error">Delete</button></x-slot:trigger>
    </x-ui.confirm>
--}}
@props([
    'title',
    'description' => null,
    'tone' => 'primary',
    'confirmLabel' => 'Confirm',
    'cancelLabel' => 'Cancel',
    // Callout title over the description. Default with confirm-text: "This cannot be undone."
    'warning' => null,
    'confirmText' => null,
    'checkboxes' => [],
    // Livewire method to call on confirm.
    'action' => null,
    'open' => false,
    'wireOpen' => null,
    'id' => null,
])

@php
    $uid = $id ?: 'ui-confirm-'.\Illuminate\Support\Str::random(8);
    $warning ??= filled($confirmText) ? 'This cannot be undone.' : null;
    $selected = collect($checkboxes)->filter(fn ($c) => $c['checked'] ?? false)->pluck('id')->values()->all();
@endphp

<div x-data="{
        open: @if ($wireOpen) $wire.entangle(@js($wireOpen)) @else @js((bool) $open) @endif,
        busy: false,
        typed: '',
        confirmText: @js($confirmText),
        selected: @js($selected),
        initialSelected: @js($selected),
        get ready() { return ! this.confirmText || this.typed === this.confirmText },
        close() { if (! this.busy) this.open = false },
        async confirm() {
            if (! this.ready || this.busy) return;
            this.busy = true;
            try {
                @if ($action)
                    await $wire.call(@js($action) @if (! empty($checkboxes)), this.selected @endif);
                @endif
                this.$dispatch('confirmed', { selected: this.selected });
                this.open = false;
            } finally {
                this.busy = false;
            }
        },
    }"
    {{-- The typed text and the choices reset on every close, so the next open starts fresh. --}}
    x-init="$watch('open', (value) => { if (! value) { typed = ''; selected = [...initialSelected] } })"
    x-on:open-dialog.window="if ($event.detail?.id === @js($uid)) open = true"
    {{ $attributes->class(['ui-dialog-root contents']) }}>
    @isset($trigger)
        <span class="contents" x-on:click="open = true">{{ $trigger }}</span>
    @endisset
    <x-ui.dialog.panel :id="$uid" :title="$title" size="md" close="close()">
        @if ($tone === 'danger')
            <x-slot:media>
                <span class="ui-dialog-media" data-tone="danger"><x-reicon name="alert-triangle" class="size-4" /></span>
            </x-slot:media>
        @endif
        <div class="grid gap-4">
            @if (filled($warning))
                <x-callout :type="$tone === 'danger' ? 'danger' : 'warning'" :title="$warning">{{ $description }}</x-callout>
            @elseif (filled($description))
                <p class="text-[13px] text-neutral-600 dark:text-fg-dim">{{ $description }}</p>
            @endif
            {{ $slot }}
            @if (! empty($checkboxes))
                <div class="grid gap-1" role="group" aria-label="Actions">
                    @foreach ($checkboxes as $checkbox)
                        <x-ui.checkbox variant="row" full-width :label="$checkbox['label']" value="{{ $checkbox['id'] }}"
                            x-model="selected" x-bind:disabled="busy" />
                    @endforeach
                </div>
            @endif
            @if (filled($confirmText))
                <form x-on:submit.prevent="confirm()">
                    <label for="{{ $uid }}-typed" class="ui-confirm-label">Type “{{ $confirmText }}” to confirm</label>
                    <input id="{{ $uid }}-typed" type="text" class="input w-full" x-model="typed" x-bind:disabled="busy"
                        autocomplete="off" autocapitalize="off" spellcheck="false" placeholder="{{ $confirmText }}">
                </form>
            @endif
        </div>
        <x-slot:footer>
            <x-ui.button x-on:click="open = false" x-bind:disabled="busy">{{ $cancelLabel }}</x-ui.button>
            <x-ui.button :variant="$tone === 'danger' ? 'danger' : 'primary'" x-on:click="confirm()"
                x-bind:disabled="busy || ! ready">
                <span x-text="busy ? 'Working…' : @js($confirmLabel)">{{ $confirmLabel }}</span>
            </x-ui.button>
        </x-slot:footer>
    </x-ui.dialog.panel>
</div>
