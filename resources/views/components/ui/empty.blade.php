{{--
    Empty state: "nothing here yet". Icon tile, title, description, more content, actions.
    Docs: docs/ui/foundations.md#empty.
    <x-ui.empty title="No servers" description="Add one to deploy." icon="servers">
        <x-slot:actions><x-ui.button variant="primary">Add server</x-ui.button></x-slot:actions>
    </x-ui.empty>
    One surface: standalone it is an island; in a section or a dialog it is one faint frame.
--}}
@props([
    'title',
    'description' => null,
    'icon' => null, // reicon name, or an `icon` slot with any markup
    'size' => 'base', // sm | base | lg
    'heading' => 'h2', // element of the title
    'dashed' => false, // dashed frame, e.g. a drop target
    'minimal' => false, // only the title as a short grey line, 4rem tall
])

@php
    $minHeight = match ($size) {
        'sm' => 'min-h-32',
        'lg' => 'min-h-96',
        default => 'min-h-40',
    };
    $iconSize = match ($size) {
        'sm' => 18,
        'lg' => 24,
        default => 20,
    };
    $hasIconSlot = $icon instanceof \Illuminate\View\ComponentSlot && ! $icon->isEmpty();
    $iconName = is_string($icon) && filled($icon) ? $icon : null;
    $hasActions = isset($actions) && ! $actions->isEmpty();
@endphp

@if ($minimal)
    <div {{ $attributes->merge(['class' => 'ui-empty-minimal', 'data-dashed' => $dashed ? '' : null]) }}>{{ $title }}</div>
@else
    <div {{ $attributes->merge(['class' => 'ui-empty empty-state w-full', 'data-size' => $size, 'data-dashed' => $dashed ? '' : null]) }}>
        <div class="empty-state-well {{ $minHeight }}">
            @if ($hasIconSlot || $iconName)
                <div class="ui-empty-icon" aria-hidden="true">
                    <span>
                        @if ($hasIconSlot)
                            {{ $icon }}
                        @else
                            <x-ui.icon :name="$iconName" :size="$iconSize" />
                        @endif
                    </span>
                </div>
            @endif

            <{{ $heading }} class="empty-state-title">{{ $title }}</{{ $heading }}>

            @if ($description)
                <p @class(['empty-state-description', 'text-[12px]' => $size === 'sm', 'text-[13px]' => $size !== 'sm'])>{{ $description }}</p>
            @endif

            {{ $slot }}

            @if ($hasActions)
                <div class="ui-empty-actions">{{ $actions }}</div>
            @endif
        </div>
    </div>
@endif
