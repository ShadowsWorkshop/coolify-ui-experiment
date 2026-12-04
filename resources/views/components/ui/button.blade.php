{{--
    The one button. Docs: docs/ui/foundations.md#button.
    <x-ui.button variant="primary" type="submit">Save</x-ui.button>
    <x-ui.button variant="ghost" square label="Settings" href="/settings"><x-ui.icon name="settings" /></x-ui.button>
    Colors are the Coolify .button utilities; .ui-button adds sizes, square, ghost and loading.
--}}
@props([
    'variant' => 'default', // default | secondary | primary | danger | ghost | none
    'size' => 'md', // sm | md | lg
    'square' => false, // icon only; give it a label
    'label' => null, // aria-label and tooltip (icon-only buttons need one)
    'href' => null, // renders an <a> with the same look
    'target' => null,
    'navigate' => false, // link: SPA navigation (wire:navigate when the instance enables it)
    'loading' => false, // busy: spinner over the content, disabled, aria-busy
    'loadingTarget' => null, // Livewire action: busy while it runs (wire:loading)
    'disabled' => false,
    'pressed' => null, // toggle state: aria-pressed
    'tooltip' => null, // tooltip text; also shows on a disabled button
    'danger' => false, // ghost only: red on hover
    'type' => 'button',
])

@php
    $variant = $variant === 'secondary' ? 'default' : $variant;
    $look = match ($variant) {
        'primary' => 'button button-highlighted',
        'danger' => 'button button-error',
        'ghost' => '',
        'none' => '',
        default => 'button',
    };
    $isDisabled = $disabled || $loading;
    $tip = filled($tooltip) ? $tooltip : null;
    // A disabled element gets no pointer or focus events: its wrapper carries the tooltip.
    $wrapTip = $tip && $isDisabled;

    $loadingAttributes = [];
    if (filled($loadingTarget)) {
        $loadingAttributes['wire:loading.attr'] = 'disabled';
        $loadingAttributes['wire:loading.class'] = 'is-loading';
        if (! $attributes->has('wire:target')) {
            $loadingAttributes['wire:target'] = $loadingTarget;
        }
    }

    $attrs = $attributes
        ->merge([
            'class' => trim('ui-button '.$look),
            'data-variant' => $variant,
            'data-size' => $size !== 'md' ? $size : null,
            'data-square' => $square ? '' : null,
            'data-danger' => $danger ? '' : null,
            'data-pressed' => $pressed === null ? null : ($pressed ? 'true' : 'false'),
            'aria-label' => $label,
            'aria-pressed' => $pressed === null ? null : ($pressed ? 'true' : 'false'),
            'aria-busy' => $loading ? 'true' : null,
            'data-tooltip' => (! $wrapTip && ($tip || ($label && $square))) ? ($tip ?? $label) : null,
        ])
        ->merge($loadingAttributes);
@endphp

{{--
    Plain PHP conditions (not @if) up to the root tag: Livewire wraps every @if
    in <!--[if BLOCK]> comments, and a Livewire view whose root is this button
    (for example star-toggle) would then have no root tag.
--}}
<?php if ($wrapTip): ?><span class="ui-button-tip" tabindex="0" data-tooltip="{{ $tip }}"<?php if (strlen($tip) > 40): ?> data-tooltip-wrap<?php endif; ?>><?php endif; ?><?php if (filled($href)): ?><a {{ $attrs->merge([
        'href' => $isDisabled ? null : $href,
        'target' => $target,
        'rel' => $target === '_blank' ? 'noopener noreferrer' : null,
        'role' => $isDisabled ? 'link' : null,
        'aria-disabled' => $isDisabled ? 'true' : null,
    ]) }}<?php if ($navigate && ! $isDisabled && $target !== '_blank'): ?> {{ wireNavigate() }}<?php endif; ?>><?php else: ?><button<?php if ($isDisabled): ?> disabled<?php endif; ?> {{ $attrs->merge(['type' => $type]) }}><?php endif; ?>
    {{ $slot }}
    @if ($loading || filled($loadingTarget))
        <span class="ui-button-spinner" aria-hidden="true">
            <x-ui.progress variant="spinner" size="sm" inline />
        </span>
    @endif
@if (filled($href))
    </a>
@else
    </button>
@endif
@if ($wrapTip)
    </span>
@endif
