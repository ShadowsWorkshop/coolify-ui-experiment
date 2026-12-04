{{-- A row of stats that wraps: big tiles (variant="stat") or fact tiles (variant="info"). --}}
@props(['variant' => 'stat'])

<div data-variant="{{ $variant }}" {{ $attributes->class(['ui-stats']) }}>
    {{ $slot }}
</div>
