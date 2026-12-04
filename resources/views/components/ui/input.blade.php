{{--
    Text input. docs/ui/forms.md#input
    Attributes (id, name, wire:model, placeholder, x-*, …) go on the <input>.
    type="password" adds a show/hide button (reveal), `copy` a copy button, type="number" the −/+ stepper.
    `prefix` / `suffix` / `icon`: text or a leading icon inside the box ("https://", "MB").
    readonly: the locked look with a lock icon at the right (lock=false hides it).
--}}
@props([
    'type' => 'text',
    'value' => null,
    'prefix' => null,
    'suffix' => null,
    'icon' => null, // x-reicon name
    'reveal' => true, // password: show/hide button
    'copy' => false, // true, or a JS expression that returns the text to copy
    'stepper' => true, // number: −/+ buttons
    'lock' => true, // readonly: lock icon at the right
    'invalid' => false,
    'readonly' => false,
    'disabled' => false,
    'required' => false,
    'autofocus' => false,
    'loading' => false,
    'loadingText' => 'Loading...',
    'controlClass' => 'input', // the box utility (Coolify .input); legacy defaultClass
])

@php
    $isPassword = $type === 'password';
    $peek = $isPassword && $reveal;
    $isNumber = $type === 'number' && $stepper;
    $boxed = filled($prefix) || filled($suffix) || filled($icon);
    $showLock = $lock && $readonly && ! $isPassword && ! $isNumber && ! $copy;

    $copyExpression = null;
    if ($copy === true || $copy === 'true' || $copy === '1' || $copy === 1) {
        $copyExpression = "\$el.parentElement.querySelector('input').value";
    } elseif (is_string($copy) && $copy !== '' && $copy !== 'false' && $copy !== '0') {
        $copyExpression = $copy;
    }

    // Room for the buttons at the right. A class (not [type=password]) keeps the padding when Alpine
    // reveals the value as type=text; app.css sizes them and wins over settings-form padding.
    $room = array_filter([
        $peek ? 'input-with-password-toggle' : null,
        $isNumber ? 'input-with-stepper' : null,
        $copyExpression ? ($peek ? 'input-with-copy-and-peek' : 'input-with-copy-button') : null,
        $showLock ? 'ui-input-with-lock' : null,
    ]);

    $controlClasses = $boxed ? ['ui-input-control'] : [$controlClass, 'ui-input-control', ...$room];
    $control = $attributes->class($controlClasses)->merge(array_filter([
        'aria-invalid' => $invalid ? 'true' : null,
    ]));
@endphp

@if ($loading)
    <div class="{{ $controlClass }} ui-input-loading" aria-busy="true">
        <x-loading :text="$loadingText" />
    </div>
@else
    <div @class([
        'ui-input',
        $controlClass => $boxed,
        'ui-input-box' => $boxed,
        ...($boxed ? $room : []),
        ]) @if ($boxed && $readonly) data-readonly @endif @if ($boxed && $disabled) data-disabled @endif
        @if ($isPassword) x-data="{ type: 'password' }" @success.window="type = 'password'"
        @elseif ($isNumber) x-data="numberStepper" @endif
        @if ($boxed) x-on:click="$event.target === $el && $el.querySelector('input').focus()" @endif>
        @if ($icon)
            <x-reicon :name="$icon" class="ui-input-icon" />
        @endif
        @if (filled($prefix))
            <span class="ui-input-affix" data-side="prefix">{{ $prefix }}</span>
        @endif
        @if ($isPassword)
            <input value="{{ $value }}" type="password" x-bind:type="type"
                x-bind:class="{ 'truncate': type === 'text' && ! $el.disabled }"
                {{ $control }} @required($required) @readonly($readonly) @disabled($disabled)
                @if ($control->has('placeholder')) aria-placeholder="{{ $control->get('placeholder') }}" @endif
                @if ($autofocus) x-ref="autofocusInput" autofocus @endif>
        @else
            <input type="{{ $type }}" @if (filled($value)) value="{{ $value }}" @endif
                {{ $control }} @required($required) @readonly($readonly) @disabled($disabled)
                @if ($autofocus) x-ref="autofocusInput" autofocus @endif>
        @endif
        @if (filled($suffix))
            <span class="ui-input-affix" data-side="suffix">{{ $suffix }}</span>
        @endif
        @if ($peek)
            <button type="button" x-on:click="type = type === 'password' ? 'text' : 'password'"
                class="password-toggle flex absolute inset-y-0 right-0 z-10 items-center pr-2 cursor-pointer text-neutral-500 hover:text-black dark:text-neutral-400 dark:hover:text-white"
                aria-label="Toggle password visibility" x-bind:aria-pressed="type === 'text'">
                <x-reicon name="eye" x-show="type === 'password'" class="size-[18px]" />
                <x-reicon name="eye-off2" x-cloak x-show="type === 'text'" class="size-[18px]" />
            </button>
        @endif
        @if ($copyExpression)
            <x-copy-button :resolve="$copyExpression" label="Copy to clipboard"
                class="absolute top-1/2 z-10 -translate-y-1/2 {{ $peek ? 'right-8' : 'right-1' }}" />
        @endif
        @if ($isNumber)
            <div class="number-stepper">
                <button type="button" tabindex="-1" aria-label="Decrease" x-on:click="step(-1)"
                    @disabled($disabled || $readonly)>
                    <x-reicon name="minus" class="size-3.5" />
                </button>
                <button type="button" tabindex="-1" aria-label="Increase" x-on:click="step(1)"
                    @disabled($disabled || $readonly)>
                    <x-reicon name="plus" class="size-3.5" />
                </button>
            </div>
        @endif
        @if ($showLock)
            <x-reicon name="lock" class="ui-input-lock" />
        @endif
    </div>
@endif
