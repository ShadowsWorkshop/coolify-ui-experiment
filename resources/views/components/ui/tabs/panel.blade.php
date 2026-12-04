{{-- The panel of an in-page tab: shown while the Alpine property `model` equals `value`. --}}
@props(['model', 'value'])

@php
    $key = \Illuminate\Support\Str::slug((string) $model.'-'.(string) $value);
@endphp

<div role="tabpanel" id="ui-tabpanel-{{ $key }}" aria-labelledby="ui-tab-{{ $key }}" tabindex="0"
    x-show="{{ $model }} === @js($value)" {{ $attributes->class(['ui-tabpanel outline-none']) }}>
    {{ $slot }}
</div>
