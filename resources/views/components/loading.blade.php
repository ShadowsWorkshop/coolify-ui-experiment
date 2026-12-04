{{-- Renders x-ui.progress (spinner). Docs: docs/ui/foundations.md#progress. --}}
@props(['text' => null, 'compact' => false])

<x-ui.progress variant="spinner" :size="$compact ? 'xs' : 'md'" :text="$text" {{ $attributes }} />
