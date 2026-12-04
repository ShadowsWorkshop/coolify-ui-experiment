{{--
    One section in the sidebar of a dialog (the `nav` slot of <x-ui.dialog>): the item of the main sidebar (menu-item,
    the accent fill when current). `active`: an Alpine expression that is true for the current section.
    docs/ui/overlays.md#dialog-with-a-sidebar
    <x-ui.dialog.nav-item icon="globe" label="Route" active="tab === 'route'" x-on:click="tab = 'route'" />
--}}
@props([
    'icon',
    'label',
    'active' => 'false',
])

<button type="button" {{ $attributes->class(['menu-item ui-dialog-nav-item text-left']) }}
    x-bind:class="{ 'menu-item-active': {{ $active }} }" x-bind:aria-current="{{ $active }} ? 'page' : null">
    <x-reicon :name="$icon" variant="duotone" class="menu-item-icon" />
    <span class="menu-item-label">{{ $label }}</span>
    {{ $slot }}
</button>
