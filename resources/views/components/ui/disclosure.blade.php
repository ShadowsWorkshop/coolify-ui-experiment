{{--
    A block that folds open from a header button (web library Collapsible).
    look="inline" (default): a quiet text toggle with a chevron; the body is an outlined box.
    look="card": an outlined card; the header row (title, description, meta) is the toggle,
    `actions` sit at the right, outside the toggle.
    `open`: the first state; `model`: an Alpine property of the scope around to bind instead.
    The chevron turns, aria-expanded / aria-controls link the toggle and the body.
    <x-ui.disclosure title="Advanced settings" :count="3">…</x-ui.disclosure>
--}}
@props([
    'title',
    'look' => 'inline',
    'open' => false,
    'model' => null,
    'description' => null,
    'count' => null,
    'id' => null,
    'contentClass' => '',
])

@php
    $uid = $id ?: 'ui-disclosure-'.\Illuminate\Support\Str::random(8);
    $state = $model ?? 'open';
@endphp

<div @if (! $model) x-data="{ open: @js((bool) $open) }" @endif :data-open="{{ $state }} ? '' : null"
    data-look="{{ $look }}" {{ $attributes->class(['ui-disclosure']) }}>
    @if ($look === 'card')
        <div class="ui-disclosure-head">
            @include('components.ui.disclosure.toggle')
            @isset($actions)
                <div class="flex shrink-0 items-center gap-2">{{ $actions }}</div>
            @endisset
        </div>
    @else
        @include('components.ui.disclosure.toggle')
    @endif
    <div id="{{ $uid }}-body" x-show="{{ $state }}" x-cloak x-collapse.duration.180ms role="region" aria-labelledby="{{ $uid }}-toggle">
        <div class="ui-disclosure-body {{ $contentClass }}">
            {{ $slot }}
        </div>
    </div>
</div>
