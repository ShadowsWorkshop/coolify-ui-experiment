{{--
    Label, helper, description and error around one control. docs/ui/forms.md#field
    <x-ui.field label="Domain" for="domain" helper="…" error-key="domain"><x-ui.input id="domain" … /></x-ui.field>
    `group`: the label names a group of controls (radio group, segmented, checkboxes): role="group" + aria-labelledby.
--}}
@props([
    'label' => null,
    'for' => null,
    'required' => false,
    'requiredWhen' => null, // Alpine expression: the field is required while it is true
    'helper' => null, // info icon next to the label (tooltip)
    'description' => null, // text under the control
    'error' => null, // error text; marks the field as invalid
    'errorKey' => null, // Livewire $errors key to read the error from
    'group' => false,
    'disabled' => false,
    'readonly' => false,
])

@php
    if ($error === null && $errorKey && $errorKey !== 'null' && isset($errors)) {
        $error = $errors->first($errorKey) ?: null;
    }
    $baseId = $for ?: 'ui-field-'.substr(md5(($label ?? '').($errorKey ?? '').spl_object_id($attributes)), 0, 8);
    $labelId = $baseId.'-label';
    // A trailing URL in a validation message becomes a "Set them here." link.
    $errorLink = null;
    if ($error && preg_match('/(https?:\/\/\S+)$/', $error, $errorLinkMatches)) {
        $errorLink = $errorLinkMatches[1];
    }
@endphp

<div {{ $attributes->class(['ui-field']) }} @if ($group) role="group" aria-labelledby="{{ $labelId }}" @endif
    @if ($disabled) data-disabled @endif @if ($readonly) data-readonly @endif @if ($error) data-invalid @endif>
    @if ($label || isset($labelSuffix))
        {{-- The helper is outside the <label>, so a tap on it does not reach the control. --}}
        <div class="ui-field-head">
            <{{ $group ? 'span' : 'label' }} id="{{ $labelId }}" @if (! $group && $for) for="{{ $for }}" @endif
                class="ui-field-label">{{ $label }}
                @if ($required)
                    <x-highlighted text="*" />
                @elseif ($requiredWhen)
                    <span x-cloak x-show="{{ $requiredWhen }}"><x-highlighted text="*" /></span>
                @endif
                @isset($labelSuffix)
                    {{ $labelSuffix }}
                @endisset
            </{{ $group ? 'span' : 'label' }}>
            @if ($helper)
                <x-helper :helper="$helper" />
            @endif
        </div>
    @endif
    {{ $slot }}
    @if (! $label && ! isset($labelSuffix) && $helper)
        <x-helper :helper="$helper" />
    @endif
    @if ($error)
        <p class="ui-field-error" id="{{ $baseId }}-error" role="alert">
            @if ($errorLink)
                {{ str($error)->beforeLast($errorLink)->trim() }}
                <a href="{{ $errorLink }}">Set them here.</a>
            @else
                {{ $error }}
            @endif
        </p>
    @elseif ($description)
        <p class="ui-field-description" id="{{ $baseId }}-description">{{ $description }}</p>
    @endif
</div>
