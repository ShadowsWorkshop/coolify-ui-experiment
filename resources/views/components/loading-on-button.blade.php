{{-- Renders x-ui.progress (inline spinner). Docs: docs/ui/foundations.md#progress. --}}
@props(['text' => null])
<x-ui.progress variant="spinner" size="sm" inline :text="$text" {{ $attributes }} />
