{{--
    On / off setting that applies at once. docs/ui/forms.md#switch
    Attributes (id, name, wire:model, x-model, wire:click, …) go on the <input type="checkbox" role="switch">.
    variant="inline" (default): track, then the text. variant="row": text left, track right, the row hovers.
--}}
@props([
    'label' => null,
    'description' => null,
    'helper' => null,
    'checked' => false,
    'disabled' => false,
    'variant' => 'inline',
])

<label class="ui-switch" data-variant="{{ $variant }}" @if ($disabled) data-disabled @endif
    @if ($attributes->has('id')) for="{{ $attributes->get('id') }}" @endif>
    <input type="checkbox" role="switch" {{ $attributes->class(['ui-switch-input']) }} @checked($checked)
        @disabled($disabled)>
    <span class="ui-switch-track" aria-hidden="true"><span class="ui-switch-thumb"></span></span>
    @if ($label || $description || $slot->isNotEmpty())
        <span class="ui-switch-text">
            @if ($label)
                <span class="flex items-center gap-1.5">{{ $label }}
                    @if ($helper)
                        <x-helper :helper="$helper" />
                    @endif
                </span>
            @endif
            {{ $slot }}
            @if ($description)
                <span class="ui-switch-description">{{ $description }}</span>
            @endif
        </span>
    @endif
</label>
