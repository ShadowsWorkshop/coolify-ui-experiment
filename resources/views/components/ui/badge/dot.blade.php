{{--
    Status dot (8px). Docs: docs/ui/foundations.md#badge.
    <x-ui.badge.dot tone="success" live label="Running" />
--}}
@props([
    'tone' => 'neutral',
    'halo' => false, // a soft ring (notice rows)
    'live' => false, // a ring that grows and fades (running)
    'hollow' => false, // only a ring (not checked, queued)
    'spinning' => false, // an arc turns around the dot (starting)
    'label' => null, // read by screen readers
])

<span {{ $attributes->merge([
    'class' => 'ui-status-dot',
    'data-tone' => $tone,
    'data-halo' => $halo ? '' : null,
    'data-live' => $live ? '' : null,
    'data-hollow' => $hollow ? '' : null,
    'data-spinning' => $spinning ? '' : null,
    'role' => $label ? 'img' : null,
    'aria-label' => $label,
    'aria-hidden' => $label ? null : 'true',
]) }}></span>
