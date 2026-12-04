{{-- Fields side by side (one column on small screens). A child with data-span="full" takes the whole row. docs/ui/forms.md#form --}}
@props(['columns' => 2])

<div {{ $attributes->class(['ui-form-row']) }} data-columns="{{ $columns }}">
    {{ $slot }}
</div>
