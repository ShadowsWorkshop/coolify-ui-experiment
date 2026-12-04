{{-- Dialog that shows a running process (logs) with its status. Renders <x-ui.dialog.panel> (docs/ui/overlays.md). --}}
@props([
    'closeWithX' => false,
    'mobileFullscreen' => false,
    'open' => false,
    'size' => 'lg',
])

@php
    $panelWidth = match ($size) {
        'md' => 'min-w-0 w-full max-w-2xl sm:min-w-[28rem]',
        'xl' => 'min-w-0 w-full max-w-5xl sm:min-w-[36rem] lg:min-w-[48rem]',
        default => 'min-w-0 w-full max-w-4xl sm:min-w-[32rem] lg:min-w-[42rem]',
    };
@endphp

{{-- Fixed shell size (min-h / h) so the empty “waiting for process” state does not collapse. --}}
{{-- `contents` so event-only shells (no trigger in the default slot) do not leave a
     ghost layout box above layer-2 tabs. Trigger buttons in the slot still flow
     into the parent as if unwrapped. --}}
<div x-data="{
        processDialogOpen: @js($open)
    }"
    x-init="$watch('processDialogOpen', value => {
        if (!value) {
            $dispatch('processDialogClosed')
        }
    })"
    {{ $attributes->merge(['class' => 'contents']) }}>
    {{ $slot }}
    <x-ui.dialog.panel show="processDialogOpen" id="process-dialog" size="auto" :autofocus="false"
        :close-on-escape="! $closeWithX" :close-on-backdrop="! $closeWithX"
        :class="\Illuminate\Support\Arr::toCssClasses([
            'process-dialog',
            'process-dialog-mobile-fullscreen' => $mobileFullscreen,
            $panelWidth,
            'min-h-[min(70dvh,28rem)] h-[min(85dvh,52rem)] max-h-[calc(100dvh-2rem)]',
        ])"
        body-class="process-dialog-body flex flex-col overflow-hidden p-3 sm:p-4">
        <x-slot:header>
            <div class="flex min-w-0 flex-1 items-center gap-2">
                <h3 id="process-dialog-title" class="min-w-0 truncate">
                    {{ $title }}
                </h3>
                <x-ui.progress variant="spinner" size="xs" class="process-dialog-status process-dialog-status-running text-accent!" />
                <span class="process-dialog-status process-dialog-status-finished items-center gap-1.5 text-xs text-neutral-500 dark:text-fg-dim" role="status">
                    <span class="size-2 rounded-full bg-success"></span>Finished
                </span>
                <span class="process-dialog-status process-dialog-status-failed items-center gap-1.5 text-xs text-neutral-500 dark:text-fg-dim" role="status">
                    <span class="size-2 rounded-full bg-error"></span>Failed
                </span>
            </div>
        </x-slot:header>
        {{ $content }}
    </x-ui.dialog.panel>
</div>
