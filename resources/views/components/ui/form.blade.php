{{--
    Form layout: sections, rows with columns, and the actions. docs/ui/forms.md#form
    <x-ui.form wire:submit="save">
        <x-ui.form.row columns="2">…fields…</x-ui.form.row>
        <x-ui.form.actions><x-forms.button type="submit">Save</x-forms.button></x-ui.form.actions>
    </x-ui.form>
    Attributes (wire:submit, action, method, …) go on the <form>.
--}}
<form {{ $attributes->class(['ui-form']) }}>
    {{ $slot }}
</form>
