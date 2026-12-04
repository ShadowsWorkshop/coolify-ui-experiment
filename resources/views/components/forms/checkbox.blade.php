{{-- Legacy API (App\View\Components\Forms\Checkbox) on <x-ui.checkbox variant="row">. docs/ui/forms.md#checkbox --}}
@props(['fullWidth' => false])

@php
    if ($instantSave) {
        $binding = [
            'wire:loading.attr' => 'disabled',
            'wire:click' => $instantSave === 'instantSave' || $instantSave == '1' ? 'instantSave' : $instantSave,
            'wire:model' => $modelBinding,
        ];
    } elseif ($domValue) {
        $binding = ['value' => $domValue];
    } else {
        $binding = [$live ? 'wire:model.live' : 'wire:model' => $value ?? $modelBinding];
    }
    $control = $attributes->merge(array_filter([...$binding, 'id' => $htmlId], fn ($attribute) => $attribute !== null));
@endphp

<x-ui.checkbox :attributes="$control" variant="row" html :label="$label" :helper="$label ? $helper : null"
    :checked="(bool) $checked" :disabled="$disabled" :full-width="$fullWidth" />
