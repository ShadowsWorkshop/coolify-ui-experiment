{{--
    Code block (docs/ui/data.md#code): a header with the title or language and a copy button,
    then the code in a scroll area. `lines`: line numbers (with `code`). `wrap`: long lines wrap.
    `language` yaml or env (with `code`): syntax colors (App\Support\CodeHighlight).
    <x-ui.code.block language="yaml" :code="$compose" lines />
--}}
@props([
    // The code. Or put it in the slot (already escaped).
    'code' => null,
    'language' => null,
    'title' => null,
    'copy' => true,
    'lines' => false,
    'wrap' => false,
    // Height limit of the scroll area, e.g. '24rem'.
    'maxHeight' => null,
])

@php
    $codeLines = $code !== null ? preg_split('/\R/', rtrim((string) $code, "\r\n")) : null;
    $head = filled($title ?? $language) || $copy;
    $numbered = $codeLines ? collect($codeLines)->map(fn ($l) => '<span class="ui-code-line">'.\App\Support\CodeHighlight::line($l, $language).'</span>')->implode("\n") : null;
@endphp

<figure @if ($wrap) data-wrap @endif @if ($lines && $codeLines) data-lines @endif
    @if ($maxHeight) style="--ui-code-max: {{ $maxHeight }}" @endif {{ $attributes->class(['ui-code-block']) }}>
    @if ($head)
        <figcaption class="ui-code-head">
            <span>{{ $title ?? $language }}</span>
            @if ($copy)
                <x-copy-button label="Copy code" resolve="$el.closest('.ui-code-block').querySelector('code').innerText" />
            @endif
        </figcaption>
    @endif
    <pre class="ui-code-pre" tabindex="0" @if ($language) data-language="{{ $language }}" @endif><code>{!! $numbered ?? $slot !!}</code></pre>
</figure>
