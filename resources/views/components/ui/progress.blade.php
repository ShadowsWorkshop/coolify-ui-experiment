{{--
    Progress: a bar, a ring, an indeterminate bar or a spinner. Docs: docs/ui/foundations.md#progress.
    <x-ui.progress :value="65" label="Disk" value-text="6.5 GB of 10 GB" />
    <x-ui.progress variant="ring" :value="40" aria-label="Backup" />
    <x-ui.progress indeterminate label="Loading" />
    <x-ui.progress variant="spinner" text="Loading..." />
--}}
@props([
    'variant' => 'bar', // bar | ring | spinner
    'value' => 0,
    'max' => 100,
    'size' => 'md', // bar: sm | md | lg; spinner: xs (12px) | sm (14px) | md (16px) | lg (24px)
    'tone' => 'accent', // accent | success | warning | error | info | neutral
    'label' => null, // text above the bar, left; also the accessible name
    'valueText' => null, // text above the bar, right; true: the percent
    'indeterminate' => false, // bar: no value, a segment glides across
    'ring' => 44, // ring: size in px
    'text' => null, // spinner: text after it
    'inline' => false, // spinner: inside a button or text (inherits color and size)
])

@php
    $pct = $max > 0 ? min(100, max(0, ($value / $max) * 100)) : 0;
    $right = $valueText === true ? round($pct).' %' : ($valueText ?: null);
    $name = $label ?? $attributes->get('aria-label');
@endphp

@if ($variant === 'spinner')
    <span {{ $attributes->merge(['class' => 'ui-spinner', 'data-size' => $size !== 'md' ? $size : null, 'data-inline' => $inline ? '' : null])->merge($inline ? [] : ['role' => 'status', 'aria-live' => 'polite']) }}>
        <svg @class(["ui-spinner-icon animate-spin", "loading-indicator" => ! $inline]) viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <circle class="opacity-20" cx="12" cy="12" r="9" stroke="currentColor" stroke-width="2.5" />
            <path class="opacity-80" d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" />
        </svg>
        @if (filled($text))
            <span>{{ $text }}</span>
        @elseif (! $inline && $slot->isEmpty())
            <span class="sr-only">{{ $label ?? 'Loading' }}</span>
        @endif
        {{ $slot }}
    </span>
@elseif ($variant === 'ring')
    <span role="progressbar" aria-valuemin="0" aria-valuemax="{{ $max }}" aria-valuenow="{{ $value }}"
        aria-valuetext="{{ is_string($valueText) ? $valueText : round($pct).' %' }}"
        @if ($label) aria-label="{{ $label }}" @endif
        {{ $attributes->merge(['class' => 'ui-progress-ring', 'data-tone' => $tone, 'style' => "width: {$ring}px; height: {$ring}px;"]) }}>
        {{-- r = 15.9155: the circumference is 100, so the dash length is the percent. --}}
        <svg viewBox="0 0 36 36" aria-hidden="true">
            <circle class="ui-progress-ring-track" cx="18" cy="18" r="15.9155" fill="none" stroke-width="3.2" />
            <circle class="ui-progress-ring-fill" cx="18" cy="18" r="15.9155" fill="none" stroke-width="3.2"
                stroke-linecap="round" stroke-dasharray="{{ $pct }} 100" />
        </svg>
        <span class="ui-progress-ring-text">{{ is_string($valueText) ? $valueText : round($pct).'%' }}</span>
    </span>
@else
    <div {{ $attributes->except('aria-label')->merge(['class' => 'ui-progress', 'data-tone' => $tone, 'data-size' => $size !== 'md' ? $size : null, 'data-indeterminate' => $indeterminate ? '' : null]) }}>
        @if ($label || $right)
            <div class="ui-progress-head">
                <span class="ui-progress-label">{{ $label }}</span>
                @if ($right)
                    <span class="ui-progress-value">{{ $right }}</span>
                @endif
            </div>
        @endif
        <div class="ui-progress-bar" role="progressbar" @if ($name) aria-label="{{ $name }}" @endif
            @unless ($indeterminate) aria-valuemin="0" aria-valuemax="{{ $max }}" aria-valuenow="{{ $value }}" @endunless
            @if (is_string($valueText)) aria-valuetext="{{ $valueText }}" @endif>
            <div class="ui-progress-track">
                <div class="ui-progress-fill" @unless ($indeterminate) style="transform: translateX({{ $pct - 100 }}%)" @endunless></div>
            </div>
        </div>
    </div>
@endif
