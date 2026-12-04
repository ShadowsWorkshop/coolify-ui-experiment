{{--
    Keyboard key. Docs: docs/ui/foundations.md#kbd.
    <x-ui.kbd>Esc</x-ui.kbd>   <x-ui.kbd :keys="['⌘', 'K']" />
--}}
@props([
    'keys' => null, // several keys of one shortcut
])

@if ($keys)
    <span {{ $attributes->merge(['class' => 'ui-kbd-group']) }}>
        @foreach ($keys as $key)
            <kbd class="ui-kbd">{{ $key }}</kbd>
        @endforeach
    </span>
@else
    <kbd {{ $attributes->merge(['class' => 'ui-kbd']) }}>{{ $slot }}</kbd>
@endif
