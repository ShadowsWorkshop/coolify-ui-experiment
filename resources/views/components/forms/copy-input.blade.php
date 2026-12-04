@props(['text', 'label' => null])

{{-- Read-only value with a copy button, on <x-ui.field> + <x-ui.input>. docs/ui/forms.md#adopted-components --}}
<x-ui.field class="w-full" :label="$label">
    <x-ui.input :value="$text" readonly :lock="false" :copy="\Illuminate\Support\Js::from($text)->toHtml()"
        x-on:keydown.prevent="" x-on:paste.prevent="" x-on:cut.prevent="" x-on:drop.prevent="" x-on:focus="$event.target.select()" />
</x-ui.field>
