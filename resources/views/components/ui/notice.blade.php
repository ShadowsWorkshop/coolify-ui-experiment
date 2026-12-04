{{--
    Notice: an info / success / warning / error message in the page. Docs: docs/ui/foundations.md#notice.
    callout (default): <x-ui.notice tone="warning" title="Warning">Text</x-ui.notice>
    row: <x-ui.notice variant="row" tone="accent" title="v4.6 is available" detail="…"><x-slot:action>…</x-slot:action></x-ui.notice>
    row with an icon instead of the dot: <x-ui.notice variant="row" tone="warning" icon="storages" title="Disk almost full" />
    verdict: <x-ui.notice variant="verdict" tone="success" title="Valid" detail="Expires in 62 days" />
    bar: a strip at the top of the page: <x-ui.notice variant="bar">Text and links</x-ui.notice>
--}}
@props([
    'variant' => 'callout', // callout | row | verdict | bar
    'tone' => 'info', // info | success | warning | error (danger is error) | accent
    'title' => null,
    'detail' => null, // row / verdict: the line after the title (or the slot)
    'icon' => null, // callout: reicon name (default: the tone's icon); row: an icon in the tone color instead of the dot
    'dismissible' => false, // callout: an × that runs `onDismiss` (an Alpine expression)
    'onDismiss' => null,
    'closable' => true, // bar: an × that hides it
])

@php
    $tone = $tone === 'danger' ? 'error' : $tone;
    $rowIcon = $icon;
    $icon ??= match ($tone) {
        'success' => 'check-circle',
        'warning' => 'alert-triangle',
        'error' => 'alert-circle',
        default => 'info-circle',
    };
    $hasAction = isset($action) && ! $action->isEmpty();
@endphp

@if ($variant === 'bar')
    <div x-data="{ visible: false }" x-show="visible" x-init="setTimeout(() => { visible = true }, 100)"
        x-transition:enter="transition ease-out duration-200" x-transition:enter-start="-translate-y-10"
        x-transition:enter-end="translate-y-0" x-transition:leave="transition ease-in duration-100"
        x-transition:leave-start="translate-y-0" x-transition:leave-end="-translate-y-10" x-cloak
        {{ $attributes->merge(['class' => 'ui-notice relative', 'data-variant' => 'bar', 'data-tone' => $tone]) }}>
        <div class="ui-notice-bar">
            {{ $slot }}
            @if ($closable)
                <x-ui.button variant="ghost" square size="sm" label="Close" class="ms-2 translate-x-1 rounded-full!" x-on:click="visible = false">
                    <x-ui.icon name="x" :size="14" />
                </x-ui.button>
            @endif
        </div>
    </div>
@elseif ($variant === 'row' || $variant === 'verdict')
    <div {{ $attributes->merge(['class' => 'ui-notice', 'data-variant' => $variant, 'data-tone' => $tone, 'role' => $variant === 'verdict' ? 'status' : null]) }}>
        @if ($variant === 'row' && filled($rowIcon))
            <x-ui.icon :name="$rowIcon" class="ui-notice-icon" />
        @else
            <x-ui.badge.dot :tone="$tone" halo />
        @endif
        <div class="ui-notice-text">
            <p class="ui-notice-title">{{ $title }}</p>
            @if (filled($detail) || ! $slot->isEmpty())
                <div class="ui-notice-content">{{ $detail }}{{ $slot }}</div>
            @endif
        </div>
        @if ($hasAction)
            <div class="ui-notice-action">{{ $action }}</div>
        @endif
    </div>
@else
    <div {{ $attributes->merge(['class' => 'ui-notice', 'data-variant' => 'callout', 'data-tone' => $tone, 'data-dismissible' => $dismissible && $onDismiss ? '' : null]) }}>
        <div class="ui-notice-body">
            <x-ui.icon :name="$icon" class="ui-notice-icon" />
            <div class="ui-notice-text">
                @if (filled($title))
                    <div class="ui-notice-title">{{ $title }}</div>
                @endif
                <div class="ui-notice-content">{{ $slot }}</div>
            </div>
            @if ($dismissible && $onDismiss)
                <x-ui.button variant="ghost" square size="sm" label="Dismiss" class="ui-notice-dismiss" x-on:click.stop="{{ $onDismiss }}">
                    <x-ui.icon name="x" :size="14" />
                </x-ui.button>
            @endif
        </div>
    </div>
@endif
