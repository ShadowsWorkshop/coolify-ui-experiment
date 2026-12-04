{{-- Renders x-ui.button (docs/ui/foundations.md#button). Props stay: see App\View\Components\Forms\Button. --}}
@php
    $wireClickValue = $attributes->whereStartsWith('wire:click')->first();
    $wireTargetValue = $attributes->get('wire:target');
    $hasExplicitWireTarget = $attributes->has('wire:target')
        && filled($wireTargetValue)
        && $wireTargetValue !== true
        && $wireTargetValue !== '1';

    $loadingTarget = null;
    if ($showLoadingIndicator) {
        if (filled($wireClickValue)) {
            $loadingTarget = trim((string) $wireClickValue);
        } elseif ($hasExplicitWireTarget) {
            $loadingTarget = trim((string) $wireTargetValue);
        }
    }

    // defaultClass picks the variant; a class that is not a .button look stays as it is.
    $classes = preg_split('/\s+/', trim($defaultClass), -1, PREG_SPLIT_NO_EMPTY);
    $isButtonLook = in_array('button', $classes, true);
    $variant = match (true) {
        ! $isButtonLook => 'none',
        $isError || in_array('button-error', $classes, true) => 'danger',
        $isHighlighted || in_array('button-highlighted', $classes, true) => 'primary',
        default => 'default',
    };
    $extraClass = implode(' ', array_diff($classes, ['button', 'button-error', 'button-highlighted']));

    $confirmName = isset($confirmAction) ? explode('(', $confirmAction)[0] : null;
    $extra = [];
    if (isset($confirm)) {
        $extra['x-on:click'] = "toggleConfirmModal('{$confirm}', '{$confirmName}')";
    }
    if ($confirmName) {
        $extra['x-on:'.$confirmName.'.window'] = '$wire.'.$confirmName;
    }

    $attributes = $attributes->merge(['type' => 'button'])->class([$extraClass])->merge($extra);
    $tip = $authDisabled || filled($tooltip) ? ($tooltip ?: 'You do not have permission to perform this action.') : null;
@endphp
<x-ui.button :variant="$variant" :disabled="$disabled" :loading-target="$loadingTarget" :tooltip="$tip"
    {{ $attributes }}>{{ $slot }}</x-ui.button>
