{{--
    Loading placeholder with a shimmer. Give it the size of the real content.
    Docs: docs/ui/foundations.md#skeleton.
    <x-ui.skeleton class="h-5 w-32" />  <x-ui.skeleton circle class="size-8" />  <x-ui.skeleton :lines="3" />
--}}
@props([
    'lines' => null, // number of text lines (the last one is shorter)
    'circle' => false,
])

@if ($lines)
    <span aria-hidden="true" {{ $attributes->merge(['class' => 'ui-skeleton-lines']) }}>
        @for ($i = 0; $i < $lines; $i++)
            <span class="ui-skeleton"></span>
        @endfor
    </span>
@else
    <div aria-hidden="true" {{ $attributes->merge(['class' => 'ui-skeleton', 'data-circle' => $circle ? '' : null]) }}></div>
@endif
