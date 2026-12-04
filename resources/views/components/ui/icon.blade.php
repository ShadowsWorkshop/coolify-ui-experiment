{{--
    Icon: a glyph of the x-reicon set at a size in px. Docs: docs/ui/foundations.md#icon.
    <x-ui.icon name="trash" />  <x-ui.icon name="alert-triangle" :size="14" label="Warning" class="text-warning" />
    Decorative by default (aria-hidden); with `label` it is an image with that name.
    Style: the Appearance icon style (Outline / Duotone); 14px and smaller stays outline.
    `variant="outline"` or `variant="duotone"` fixes the style.
--}}
@props([
    'name',
    'size' => 16, // px
    'label' => null,
    'variant' => null,
])

@php
    $attributes = $attributes->merge([
        'class' => 'ui-icon',
        'style' => "width: {$size}px; height: {$size}px;",
        'role' => $label ? 'img' : null,
        'aria-label' => $label,
        'aria-hidden' => $label ? 'false' : null,
    ]);
    $variant ??= $size <= 14 ? 'outline' : null;
@endphp
<x-reicon :name="$name" :variant="$variant" {{ $attributes }} />
