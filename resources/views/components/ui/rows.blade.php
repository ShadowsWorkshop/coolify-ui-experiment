{{--
    Rows split by hairlines. variant="kv": key/value rows (a <dl>: label column, value), e.g.
    server details. variant="list": list rows (a <ul>: title, muted line, actions at the right).
    `padded`: rows get side padding (in a flush section body).
    <x-ui.rows><x-ui.rows.row label="IP">10.0.0.2</x-ui.rows.row></x-ui.rows>
    <x-ui.rows variant="list"><x-ui.rows.row title="api" description="Running" href="…" /></x-ui.rows>
--}}
@props([
    'variant' => 'kv',
    'padded' => false,
    // Label column width (kv), e.g. "9rem".
    'labelWidth' => null,
])

@php
    $tag = $variant === 'kv' ? 'dl' : 'ul';
@endphp

<{{ $tag }} data-variant="{{ $variant }}" @if ($padded) data-padded @endif
    @if ($labelWidth) style="--ui-rows-label: {{ $labelWidth }}" @endif
    {{ $attributes->class(['ui-rows']) }}>
    {{ $slot }}
</{{ $tag }}>
