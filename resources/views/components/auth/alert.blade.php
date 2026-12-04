{{-- Auth page message. Renders x-ui.notice (callout). Docs: docs/ui/foundations.md#notice. --}}
@props([
    'type' => 'info', // info | success | warning | error
])

<x-ui.notice :tone="$type" {{ $attributes }}>{{ $slot }}</x-ui.notice>
