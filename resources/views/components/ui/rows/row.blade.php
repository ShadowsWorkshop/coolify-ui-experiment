{{--
    One row of <x-ui.rows>. Key/value: `label` and the value in the slot (`mono` for ids and
    paths). List: `title`, `description`, the slot under them, `actions` slot at the right;
    `href` makes the row a link. Use the matching variant: kv rows need `label`.
--}}
@props([
    'label' => null,
    'title' => null,
    'description' => null,
    'href' => null,
    'mono' => false,
])

@if ($label !== null)
    <div {{ $attributes->class(['ui-row']) }}>
        <dt class="ui-row-label">{{ $label }}</dt>
        <dd class="ui-row-value" @if ($mono) data-mono @endif>{{ $slot }}</dd>
        @isset($actions)
            <div class="ui-row-actions">{{ $actions }}</div>
        @endisset
    </div>
@else
    <li class="contents">
        @if ($href)
            <a href="{{ $href }}" {{ wireNavigate() }} {{ $attributes->class(['ui-row']) }}>
        @else
            <div {{ $attributes->class(['ui-row']) }}>
        @endif
            @isset($leading)
                <span class="shrink-0">{{ $leading }}</span>
            @endisset
            <div class="ui-row-main">
                @if (filled($title))
                    <div class="ui-row-title">{{ $title }}</div>
                @endif
                @if (filled($description))
                    <div class="ui-row-description">{{ $description }}</div>
                @endif
                {{ $slot }}
            </div>
            @isset($actions)
                <div class="ui-row-actions">{{ $actions }}</div>
            @endisset
        @if ($href)
            </a>
        @else
            </div>
        @endif
    </li>
@endif
