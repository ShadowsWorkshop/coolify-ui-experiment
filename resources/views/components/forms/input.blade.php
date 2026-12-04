{{-- Legacy API (App\View\Components\Forms\Input) on <x-ui.field> + <x-ui.input>. docs/ui/forms.md#input --}}
@php
    // Copy affordance reads the live Livewire value. The bound property comes
    // either from the `id`-derived modelBinding or from a passthrough
    // `wire:model` attribute (used by read-only fields like DB URLs).
    $copyResolve = false;
    if ($copyable && $type === 'password') {
        // Copy the field as shown: it includes unsaved edits and works without Livewire.
        $copyResolve = "\$el.parentElement.querySelector('input').value";
    } elseif ($copyable) {
        $copyModel = $modelBinding !== 'null' ? $modelBinding : $attributes->get('wire:model');
        $copyResolve = $copyModel
            ? "\$wire.get('".$copyModel."')"
            : (string) \Illuminate\Support\Js::from($value);
    }

    $hasError = $modelBinding !== 'null' && isset($errors) && $errors->has($modelBinding);
    $control = $attributes->merge(array_filter([
        'autocomplete' => $autocomplete,
        'id' => $htmlId,
        'name' => $name,
        'wire:model' => $modelBinding !== 'null' ? $modelBinding : null,
        'wire:dirty.class' => $modelBinding !== 'null'
            ? '[box-shadow:inset_4px_0_0_#6b16ed,inset_0_0_0_2px_#e5e5e5] dark:[box-shadow:inset_4px_0_0_#fcd452,inset_0_0_0_2px_#242424]'
            : null,
        'wire:loading.attr' => 'disabled',
        'x-bind:required' => $requiredWhen,
        'aria-describedby' => $hasError ? $htmlId.'-error' : null,
    ], fn ($attribute) => $attribute !== null));
@endphp

<x-ui.field :class="$isMultiline ? 'flex-1' : 'w-full'" :label="$label" :for="$htmlId"
    :required="$required" :required-when="$requiredWhen" :helper="$helper" :error-key="$modelBinding"
    :disabled="$disabled" :readonly="$readonly">
    @isset($labelSuffix)
        <x-slot:labelSuffix>{{ $labelSuffix }}</x-slot:labelSuffix>
    @endisset
    <x-ui.input :attributes="$control" :type="$type" :value="$value" :required="$required" :readonly="$readonly"
        :disabled="$disabled" :autofocus="$autofocus" :reveal="$allowToPeak" :copy="$copyResolve"
        :invalid="$hasError" :lock="false" :loading="$loading" :loading-text="$loadingText"
        :control-class="$defaultClass" />
</x-ui.field>
