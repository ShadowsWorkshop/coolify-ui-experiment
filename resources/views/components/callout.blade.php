{{-- Renders x-ui.notice (callout). Docs: docs/ui/foundations.md#notice. --}}
@props([
    'type' => 'warning', // warning | danger | info | success
    'title' => 'Warning',
    'class' => '',
    'dismissible' => false,
    'onDismiss' => null,
])

<x-ui.notice :tone="$type === 'danger' ? 'error' : $type" :title="$title" :dismissible="$dismissible" :on-dismiss="$onDismiss"
    {{ $attributes->class([$class]) }}>{{ $slot }}</x-ui.notice>
