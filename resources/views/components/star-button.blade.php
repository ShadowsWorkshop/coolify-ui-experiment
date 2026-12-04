@props([
    // Alpine expression of the list item: an object with uuid, name and starred.
    'item',
])

{{-- Star toggle on a list card or row. It calls the list component's toggleStar(uuid) (server-side stars). --}}
<button type="button" {{ $attributes->class(['list-star']) }}
    :class="{ 'is-on': {{ $item }}.starred }"
    :aria-pressed="{{ $item }}.starred ? 'true' : 'false'"
    :title="{{ $item }}.starred ? 'Remove from favorites' : 'Add to favorites'"
    :aria-label="`${ {{ $item }}.starred ? 'Remove' : 'Add' } ${ {{ $item }}.name } ${ {{ $item }}.starred ? 'from' : 'to' } favorites`"
    x-on:click.prevent.stop="{{ $item }}.starred = await $wire.toggleStar({{ $item }}.uuid)">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"
        stroke-linejoin="round" aria-hidden="true">
        <path d="M12 3.5l2.6 5.3 5.9.9-4.3 4.1 1 5.8L12 16.9l-5.2 2.7 1-5.8-4.3-4.1 5.9-.9L12 3.5Z" />
    </svg>
</button>
