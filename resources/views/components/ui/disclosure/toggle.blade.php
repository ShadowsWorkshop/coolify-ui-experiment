{{-- The toggle button of <x-ui.disclosure> (an include: it uses the parent's variables). --}}
<button type="button" id="{{ $uid }}-toggle" class="ui-disclosure-toggle" x-on:click="{{ $state }} = !{{ $state }}"
    :aria-expanded="({{ $state }} ? 'true' : 'false')" aria-controls="{{ $uid }}-body">
    <svg class="ui-disclosure-chevron" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
        <path fill-rule="evenodd"
            d="M7.21 14.77a.75.75 0 0 1 .02-1.06L11.168 10 7.23 6.29a.75.75 0 1 1 1.04-1.08l4.5 4.25a.75.75 0 0 1 0 1.08l-4.5 4.25a.75.75 0 0 1-1.06-.02Z"
            clip-rule="evenodd" />
    </svg>
    <span class="min-w-0">
        <span class="ui-disclosure-title">{{ $title }}</span>
        @if ($count !== null && $look !== 'card')
            <span class="ui-disclosure-count">({{ $count }})</span>
        @endif
        @if ($look === 'card' && filled($description))
            <span class="ui-disclosure-description">{{ $description }}</span>
        @endif
    </span>
    @if ($look === 'card' && (isset($meta) || $count !== null))
        <span class="ui-disclosure-meta">{{ $meta ?? $count }}</span>
    @endif
</button>
