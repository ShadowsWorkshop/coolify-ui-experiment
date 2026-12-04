{{-- The buttons of a form: at the end (default), the start, or split with align="between". docs/ui/forms.md#form --}}
@props(['align' => 'end'])

<div {{ $attributes->class(['ui-form-actions']) }} data-align="{{ $align }}">
    {{ $slot }}
</div>
