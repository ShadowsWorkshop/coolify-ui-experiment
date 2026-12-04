{{--
    Markdown and rich text (docs/ui/data.md#markdown): the prose look for headings, lists, links,
    code, quotes and tables. `source`: Markdown text, rendered safe (raw HTML stripped, unsafe
    links dropped). Or put HTML you trust in the slot.
    <x-ui.markdown :source="$release->body" />
--}}
@props(['source' => null])

<div {{ $attributes->class(['ui-prose']) }}>
    @if ($source !== null)
        {!! \Illuminate\Support\Str::markdown((string) $source, ['html_input' => 'strip', 'allow_unsafe_links' => false]) !!}
    @else
        {{ $slot }}
    @endif
</div>
