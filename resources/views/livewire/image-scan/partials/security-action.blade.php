{{-- One action of the Security main card: its button (confirmation first) or its copy text. $withSentence adds the
     sentence for the other actions; the primary action's sentence is part of the image sentence. $keyPrefix (the
     image row) keeps keys unique when two images have the same action. --}}
@php
    $button = $action['button'];
@endphp

<div wire:key="security-action-{{ ($keyPrefix ?? '') !== '' ? $keyPrefix.'-' : '' }}{{ $action['key'] }}"
    @class(['flex min-w-0 flex-col gap-2', 'sm:flex-row sm:items-center sm:justify-between sm:gap-4' => $withSentence])>
    @if ($withSentence)
        <p class="min-w-0 text-[13px] leading-5 text-neutral-800 dark:text-fg">{{ $action['sentence'] }}</p>
    @endif

    @if ($button !== null)
        <div class="shrink-0">
            <x-modal-confirmation :title="$button['title']" :buttonTitle="$button['label']" :submitAction="$button['submit']"
                :actions="$button['actions']" :warningMessage="e($button['warning'])" :confirmWithText="false"
                :confirmWithPassword="false" :step2ButtonText="$button['label']">
                <x-slot:trigger>
                    @if ($primary)
                        <x-forms.button isHighlighted >{{ $button['label'] }}</x-forms.button>
                    @else
                        <x-ui.button >{{ $button['label'] }}</x-ui.button>
                    @endif
                </x-slot:trigger>
            </x-modal-confirmation>
        </div>
    @elseif (filled($action['copy']))
        <div class="flex min-w-0 shrink-0 items-center gap-1">
            <x-ui.code class="max-w-full truncate" :title="$action['copy']">{{ $action['copy'] }}</x-ui.code>
            <x-ui.clipboard :value="$action['copy']" :label="'Copy '.$action['copy']" />
        </div>
    @endif
</div>
