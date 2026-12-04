{{--
    One tab of <x-ui.tabs>. With `href`: a link (aria-current="page" when `active`). With
    `model`: an in-page tab button for the Alpine property `model` (role="tab", roving tabindex).
    `count`: a small number after the label; `dot`: a status dot (`dot-label` for screen readers).
--}}
@props([
    'value' => null,
    'href' => null,
    'model' => null,
    'active' => false,
    'count' => null,
    'dot' => false,
    'dotLabel' => null,
    'disabled' => false,
    'navigate' => true,
])

@php
    $key = \Illuminate\Support\Str::slug((string) $model.'-'.(string) $value);
@endphp

@if ($href)
    <a href="{{ $disabled ? '#' : $href }}" @if ($navigate && ! $disabled) {{ wireNavigate() }} @endif
        @if ($active) aria-current="page" @endif @if ($disabled) aria-disabled="true" tabindex="-1" @endif
        {{ $attributes->class(['ui-tab']) }}>
@else
    <button type="button" role="tab" id="ui-tab-{{ $key }}" aria-controls="ui-tabpanel-{{ $key }}" @disabled($disabled)
        @if ($model)
            :aria-selected="({{ $model }} === @js($value)).toString()"
            :tabindex="{{ $model }} === @js($value) ? 0 : -1"
            x-on:click="{{ $model }} = @js($value)"
        @else
            aria-selected="{{ $active ? 'true' : 'false' }}" tabindex="{{ $active ? 0 : -1 }}"
        @endif
        {{ $attributes->class(['ui-tab']) }}>
@endif
    <span>{{ $slot }}</span>
    @if ($dot)
        <span class="ui-tab-dot" @if ($dotLabel) role="img" aria-label="{{ $dotLabel }}" @else aria-hidden="true" @endif></span>
    @endif
    @if ($count !== null)
        <span class="ui-tab-count">{{ $count }}</span>
    @endif
@if ($href)
    </a>
@else
    </button>
@endif
