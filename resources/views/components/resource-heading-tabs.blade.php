{{--
    Scrollable resource tab strip with overflow arrows. Renders <x-ui.tabs scroll>
    (docs/ui/overlays.md): left/right buttons appear only when more tabs exist off-screen; on
    load and after wire:navigate the active tab is scrolled into view.
--}}
@props([
    'listClass' => '',
])

<x-ui.tabs scroll label="Resource sections" :list-class="$listClass" :attributes="$attributes">
    {{ $slot }}
</x-ui.tabs>
