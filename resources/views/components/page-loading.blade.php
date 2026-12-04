{{-- Renders x-ui.progress (spinner) with a text. Docs: docs/ui/foundations.md#progress. --}}
@props(['text' => 'Loading...'])
<x-ui.progress variant="spinner" :text="$text" {{ $attributes }} />
