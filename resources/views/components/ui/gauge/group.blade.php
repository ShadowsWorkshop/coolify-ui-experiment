{{-- A row of arc gauges: four columns, two below 900px. `off`: faded (no data). Put a <x-ui.gauge.note> last. --}}
@props(['off' => false])

<div @if ($off) data-off @endif {{ $attributes->class(['ui-gauges']) }}>
    {{ $slot }}
</div>
