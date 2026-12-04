{{-- Legacy API (App\View\Components\Forms\Textarea) on <x-ui.field> + <x-ui.textarea>. docs/ui/forms.md#textarea --}}
@php
    $hasError = $modelBinding !== 'null' && isset($errors) && $errors->has($modelBinding);
    $dirtyClass = '[box-shadow:inset_4px_0_0_#6b16ed,inset_0_0_0_2px_#e5e5e5] dark:[box-shadow:inset_4px_0_0_#fcd452,inset_0_0_0_2px_#242424]';
    $model = $realtimeValidation ? ['wire:model.debounce.200ms' => $modelBinding] : ['wire:model' => $value ?? $modelBinding];
    $control = $attributes->merge(array_filter([
        'id' => $htmlId,
        'name' => $name,
        'placeholder' => $placeholder,
        'minlength' => $minlength,
        'maxlength' => $maxlength,
        ...$model,
        'wire:dirty.class' => $dirtyClass,
        'wire:loading.attr' => $type === 'password' ? 'disabled' : null,
        'aria-describedby' => $hasError ? $htmlId.'-error' : null,
    ], fn ($attribute) => $attribute !== null));
@endphp

<x-ui.field class="flex-1 form-control" :label="$label" :for="$htmlId" :required="$required" :helper="$helper"
    :error-key="$modelBinding" :disabled="$disabled" :readonly="$readonly">
    @if ($useMonacoEditor)
        @php $monacoRows = (int) $attributes->get('rows', 0); @endphp
        <div class="w-full" @if ($monacoRows > 0) style="--editor-height: {{ $monacoRows * 23 + 38 }}px" @endif>
            <x-forms.monaco-editor id="{{ $modelBinding }}" language="{{ $monacoEditorLanguage }}" name="{{ $name }}"
                name="{{ $modelBinding }}" model="{{ $value ?? $modelBinding }}" wire:model="{{ $value ?? $modelBinding }}"
                readonly="{{ $readonly || $disabled }}" label="dockerfile" autofocus="{{ $autofocus }}" />
        </div>
    @else
        <x-ui.textarea :attributes="$control" :type="$type" :required="$required" :readonly="$readonly"
            :disabled="$disabled" :autofocus="$autofocus" :allow-tab="$allowTab" :spellcheck="$spellcheck"
            :reveal="$allowToPeak" :invalid="$hasError" :control-class="$defaultClass"
            :mask-class="$defaultClassInput" />
    @endif
</x-ui.field>
