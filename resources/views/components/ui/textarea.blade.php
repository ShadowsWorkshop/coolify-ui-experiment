{{--
    Multi-line text. docs/ui/forms.md#textarea
    Attributes (id, name, wire:model, rows, placeholder, x-*, …) go on the <textarea>.
    allowTab: Tab inserts two spaces. autosize: grows with the text. counter: "12 / 200" under it (needs maxlength).
    type="password": masked as a one-line password field until revealed.
--}}
@props([
    'type' => 'text',
    'value' => null,
    'invalid' => false,
    'readonly' => false,
    'disabled' => false,
    'required' => false,
    'autofocus' => false,
    'allowTab' => false,
    'spellcheck' => false,
    'monospace' => false,
    'autosize' => false,
    'counter' => false,
    'reveal' => true, // password: show/hide button
    'controlClass' => 'input scrollbar',
    'maskClass' => 'input', // password: class of the masked one-line field
])

@php
    $control = $attributes->class([$controlClass, 'ui-textarea-control', 'font-mono' => $monospace])->merge(array_filter([
        'aria-invalid' => $invalid ? 'true' : null,
        'spellcheck' => $spellcheck ? null : 'false',
    ]));
    $maxlength = $attributes->get('maxlength');
    $count = $counter && filled($maxlength);
    $isPassword = $type === 'password';
    $count = $count && ! $isPassword;
    $init = implode(' ', array_filter([
        $autosize ? "const fit = () => { \$el.style.height = 'auto'; \$el.style.height = \$el.scrollHeight + 2 + 'px' }; fit(); \$el.addEventListener('input', fit);" : null,
        $count ? 'length = $el.value.length;' : null,
    ]));
@endphp

<div class="ui-textarea" @if ($isPassword) x-data="{ type: 'password' }" @success.window="type = 'password'"
    @elseif ($count || $autosize) x-data="{ length: 0 }" @endif>
    @if ($isPassword)
        <input x-cloak x-show="type === 'password'" value="{{ $value }}" type="password"
            {{ $attributes->except(['rows', 'cols', 'minlength', 'maxlength', 'spellcheck'])->class([$maskClass, 'input-with-password-toggle' => $reveal]) }}
            @required($required) @readonly($readonly) @disabled($disabled)
            @if ($attributes->has('placeholder')) aria-placeholder="{{ $attributes->get('placeholder') }}" @endif>
    @endif
    <textarea {{ $control }} @required($required) @readonly($readonly) @disabled($disabled)
        @if ($isPassword) x-cloak x-show="type !== 'password'" @endif
        @if ($allowTab) x-on:keydown.tab.prevent="$el.setRangeText('  ', $el.selectionStart, $el.selectionEnd, 'end'); $el.dispatchEvent(new Event('input', { bubbles: true }))" @endif
        @if ($init) x-init="{{ $init }}" @endif @if ($autosize) data-autosize @endif
        @if ($count) x-on:input="length = $el.value.length" @endif
        @if ($autofocus) x-ref="autofocusInput" autofocus @endif>{{ $value }}</textarea>
    @if ($isPassword && $reveal)
        <button type="button" x-on:click="type = type === 'password' ? 'text' : 'password'"
            class="password-toggle absolute top-0 right-0 z-10 flex h-(--ui-h-md) items-center pr-2 cursor-pointer text-neutral-500 hover:text-black dark:text-neutral-400 dark:hover:text-white"
            aria-label="Toggle password visibility" x-bind:aria-pressed="type === 'text'">
            <x-reicon name="eye" x-show="type === 'password'" class="size-[18px]" />
            <x-reicon name="eye-off2" x-cloak x-show="type === 'text'" class="size-[18px]" />
        </button>
    @endif
    @if ($count)
        <p class="ui-textarea-count" x-bind:data-over="length > {{ (int) $maxlength }} ? '' : null" aria-live="polite">
            <span x-text="length">{{ mb_strlen((string) $value) }}</span> / {{ (int) $maxlength }}
        </p>
    @endif
</div>
