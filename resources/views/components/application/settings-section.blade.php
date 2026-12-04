{{-- Settings section island. Renders <x-ui.section> (docs/ui/overlays.md); props and slots are the same. --}}
@props([
    'title',
    'description' => null,
    'helper' => null,
    // Help text in an info icon next to the title.
    'info' => null,
    'flush' => false,
    // A collapsible card shows only its title row until the user opens it.
    'collapsible' => false,
    'open' => false,
])

{{-- The help text is an info icon next to the title (as the server pages), not text under it. --}}
<x-ui.section :title="$title" :info="$info ?? $description ?? $helper" :flush="$flush"
    :collapsible="$collapsible" :open="$open" :attributes="$attributes">
    {{ $slot }}
    @isset($badges)
        <x-slot:badges>{{ $badges }}</x-slot:badges>
    @endisset
    @isset($actions)
        <x-slot:actions>{{ $actions }}</x-slot:actions>
    @endisset
</x-ui.section>
