{{-- A titled group of rows in <x-ui.command>. --}}
@props(['label' => null])

<div {{ $attributes->class(['command-palette-section']) }} role="group" @if ($label) aria-label="{{ $label }}" @endif>
    @if ($label)
        <div class="command-palette-group-label">{{ $label }}</div>
    @endif
    {{ $slot }}
</div>
