{{-- Renders x-ui.notice (bar). Docs: docs/ui/foundations.md#notice. --}}
@props(['closable' => true])
<x-ui.notice variant="bar" :closable="$closable" {{ $attributes }}>{{ $slot }}</x-ui.notice>
