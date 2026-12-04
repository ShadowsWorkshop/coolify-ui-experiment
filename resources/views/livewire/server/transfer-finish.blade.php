<div>
    @if ($finish && $openCount > 0)
        {{-- Not on the root element: Livewire starts a poll that a later render adds only on a new element. --}}
        <div wire:key="transfer-finish-poll" wire:init="refreshSteps" wire:poll.15s="refreshSteps" hidden></div>
    @endif
    @if ($finish)
        @php
            $doneCount = $totalCount - $openCount;
            $lastCheckedAt = data_get($finish, 'last_checked_at');
            $badges = [
                'action' => ['Needs action', 'warning'],
                'unchecked' => ['Cannot check', 'neutral'],
                'pending' => ['Not checked yet', 'neutral'],
            ];
        @endphp
        <x-ui.section class="mb-4" data-testid="transfer-finish" title="Finish the transfer"
            :description="$doneCount.' of '.$totalCount.' done.'.($openCount > 0 ? ' Coolify checks the open steps every 30 seconds.' : '')">
            <x-slot:actions>
                @if ($openCount > 0)
                    <span class="text-xs text-neutral-500 dark:text-fg-dim">
                        {{ $lastCheckedAt ? 'Checked '.\Illuminate\Support\Carbon::parse($lastCheckedAt)->format('H:i') : 'Checking…' }}
                    </span>
                    @can('update', $server)
                        <x-ui.button variant="ghost" square label="Check now" wire:click="checkAllNow" loading-target="checkAllNow">
                            <x-ui.icon name="refresh" :size="16" />
                        </x-ui.button>
                    @endcan
                @else
                    <x-forms.button isHighlighted wire:click="finishTransfer" canGate="update" :canResource="$server">
                        Finish the transfer
                    </x-forms.button>
                @endif
            </x-slot:actions>
            <x-ui.progress tone="success" size="sm" :value="$totalCount > 0 ? round($doneCount / $totalCount * 100) : 0"
                aria-label="Transfer progress" />

            @foreach ($openGroups as $group)
                <div @class(['mt-4' => ! $loop->first, 'mt-3' => $loop->first]) wire:key="transfer-group-{{ $loop->index }}-{{ $group['label'] }}">
                    <p class="text-xs font-medium text-neutral-500 dark:text-fg-dim">{{ $group['label'] }}</p>
                    <ul class="mt-1 flex flex-col divide-y divide-neutral-200 dark:divide-white/[0.06]">
                        @foreach ($group['items'] as $step)
                            @php
                                $fixLabel = $checklist->fixLabel($step);
                                $manualOnly = ! $checklist->canCheck($step);
                                [$link, $linkLabel] = $checklist->linkOf($step) ?? [null, null];
                                $external = $link && str_starts_with($link, 'http');
                                $hasMenu = ! $manualOnly || $link;
                                $hasDetails = filled($step['hint'] ?? null) || count($step['details'] ?? []) > 0 || filled($step['error'] ?? null);
                                [$badgeLabel, $badgeType] = $badges[$step['status']] ?? ['Not checked yet', 'neutral'];
                            @endphp
                            <li wire:key="transfer-step-{{ $step['key'] }}" class="py-2" x-data="{ details: false }">
                                <div class="flex items-center gap-3">
                                    <x-ui.badge.dot :tone="$badgeType" :label="$badgeLabel" title="{{ $badgeLabel }}" />
                                    <div class="min-w-0 flex-1">
                                        <p class="truncate text-sm text-neutral-950 dark:text-fg">{{ $step['label'] }}</p>
                                        <p class="truncate text-xs text-neutral-500 dark:text-fg-dim">
                                            {{ $step['message'] ?? $step['hint'] }}
                                            @if ($hasDetails)
                                                <x-ui.button variant="none" class="ml-1 underline" x-on:click="details = !details"
                                                    x-text="details ? 'Hide details' : 'Details'" />
                                            @endif
                                        </p>
                                    </div>
                                    @can('update', $server)
                                        <div class="flex shrink-0 items-center gap-1">
                                            @if ($hasMenu)
                                            <x-ui.menu label="Step actions" panel-class="w-40">
                                                <x-slot:trigger>
                                                    <x-ui.button variant="ghost" square label="More actions">
                                                        <x-ui.icon name="dots-horizontal" :size="16" />
                                                    </x-ui.button>
                                                </x-slot:trigger>
                                                @unless ($manualOnly)
                                                    <x-ui.menu.item wire:click="checkStep({{ \Illuminate\Support\Js::from($step['key']) }})">Check now</x-ui.menu.item>
                                                @endunless
                                                @if (! $manualOnly || $link)
                                                    <x-ui.menu.item wire:click="markStepDone({{ \Illuminate\Support\Js::from($step['key']) }})">Mark as done</x-ui.menu.item>
                                                @endif
                                                @if ($fixLabel && $link)
                                                    <x-ui.menu.item :href="$link" :navigate="! $external"
                                                        :target="$external ? '_blank' : null" :rel="$external ? 'noopener noreferrer' : null">{{ $linkLabel }}</x-ui.menu.item>
                                                @endif
                                            </x-ui.menu>
                                            @endif
                                            @if ($fixLabel)
                                                <x-forms.button wire:click="fixStep({{ \Illuminate\Support\Js::from($step['key']) }})">{{ $fixLabel }}</x-forms.button>
                                            @elseif ($link)
                                                <x-ui.button :href="$link" :target="$external ? '_blank' : null" :navigate="! $external">{{ $linkLabel }}</x-ui.button>
                                            @elseif ($manualOnly)
                                                <x-forms.button wire:click="markStepDone({{ \Illuminate\Support\Js::from($step['key']) }})">Mark as done</x-forms.button>
                                            @endif
                                        </div>
                                    @endcan
                                </div>
                                @if ($hasDetails)
                                    <div x-cloak x-show="details" class="mt-2 ml-1 flex flex-col gap-1.5 text-xs text-neutral-600 dark:text-fg-dim">
                                        @if (filled($step['hint'] ?? null) && filled($step['message'] ?? null))
                                            <p>{{ $step['hint'] }}</p>
                                        @endif
                                        @foreach ($step['details'] ?? [] as $detail)
                                            <div class="flex min-w-0 items-center gap-2" wire:key="transfer-detail-{{ $step['key'] }}-{{ $detail['label'] }}">
                                                <span class="shrink-0">{{ $detail['label'] }}</span>
                                                <x-ui.code class="min-w-0 truncate">{{ $detail['value'] }}</x-ui.code>
                                                <x-ui.clipboard :value="$detail['value']" />
                                            </div>
                                        @endforeach
                                        @if (filled($step['error'] ?? null))
                                            <p class="break-words">{{ $step['error'] }}</p>
                                        @endif
                                    </div>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endforeach

            @if ($doneCount > 0)
                <div class="mt-4" x-data="{ showDone: false }">
                    <x-ui.button variant="none" class="flex items-center gap-1 text-xs text-neutral-500 dark:text-fg-dim"
                        x-on:click="showDone = !showDone" x-bind:aria-expanded="showDone">
                        <x-reicon name="chevron-down" class="size-3 transition-transform" ::class="showDone ? '' : '-rotate-90'" />
                        {{ $doneCount }} {{ $doneCount === 1 ? 'step is' : 'steps are' }} OK or done
                    </x-ui.button>
                    <ul x-cloak x-show="showDone" class="mt-1 flex flex-col gap-1">
                        @foreach ($doneItems as $step)
                            <li wire:key="transfer-done-{{ $step['key'] }}" class="flex items-center gap-2 text-xs text-neutral-500 dark:text-fg-dim">
                                <x-reicon name="check-circle" class="size-3.5 text-success" />
                                <span class="text-neutral-700 dark:text-fg">{{ $step['label'] }}</span>
                                <span class="truncate">{{ $step['message'] }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if ($openCount > 0)
                @can('update', $server)
                    <div class="mt-4 flex justify-end">
                        <x-modal-confirmation title="Finish with open steps?" submitAction="finishTransfer"
                            :confirmWithText="false" :confirmWithPassword="false" step2ButtonText="Finish the transfer"
                            :warningMessage="'<strong>'.$openCount.' steps are not OK or done.</strong> Coolify does not check them again. Webhooks, DNS records, or runners can still point to the other instance.'"
                            :actions="collect($openGroups)->flatMap(fn ($group) => $group['items'])->map(fn ($step) => 'Skipped: '.$step['label'])->all()">
                            <x-slot:trigger>
                                <x-ui.button variant="none" class="text-xs text-neutral-500 underline dark:text-fg-dim">Finish with open steps…</x-ui.button>
                            </x-slot:trigger>
                        </x-modal-confirmation>
                    </div>
                @endcan
            @endif
        </x-ui.section>
    @endif
</div>
