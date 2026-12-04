{{-- Section heading on the page. Renders <x-ui.section.heading> (docs/ui/overlays.md); props and slots are the same. --}}
@props([
    'title',
    'subtitle' => null,
    'href' => null,
    'actionLabel' => 'View all',
    'icon' => null,
])

<x-ui.section.heading :title="$title" :subtitle="$subtitle" :href="$href" :action-label="$actionLabel" :icon="$icon"
    :attributes="$attributes">
    @isset($titleAction)
        <x-slot:titleAction>{{ $titleAction }}</x-slot:titleAction>
    @endisset
    @isset($actions)
        <x-slot:actions>{{ $actions }}</x-slot:actions>
    @endisset
</x-ui.section.heading>
