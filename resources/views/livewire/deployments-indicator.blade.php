{{-- Rendered twice: in the desktop top bar and in the mobile top bar. `.visible` pauses
     polling for the copy hidden by the current breakpoint (a display:none element has no box). --}}
<div wire:poll.3000ms.visible x-data="{ expanded: false }" x-on:click.outside="expanded = false"
    x-on:keydown.escape.window="expanded = false" @class(['relative' => $variant === 'topbar'])>
    @if ($this->deploymentCount > 0 && ! $this->isOnlyCurrentApplicationDeploying)
        @php
            $deploymentLabel = $this->deploymentCount.' '.Str::plural('deployment', $this->deploymentCount);
        @endphp
        {{-- Deployment list: on desktop it opens below the button, aligned to its right edge.
             On mobile the root is not positioned, so the list anchors to the sticky top bar
             and spans its width. --}}
        <div x-show="expanded" x-cloak x-transition.opacity.duration.150ms
            @class([
                'surface-popover absolute top-full z-60 mt-2 overflow-hidden rounded-xl',
                'right-0 w-[22rem]' => $variant === 'topbar',
                'inset-x-4' => $variant === 'mobile',
            ])>
            <div class="max-h-96 space-y-1 overflow-y-auto p-2 scrollbar">
                @foreach ($this->deployments as $deployment)
                    @php
                        $deploymentStatus = $deployment->status === 'in_progress' ? 'In progress' : 'Queued';
                        $deploymentStatusType = $deployment->status === 'in_progress' ? 'warning' : 'neutral';
                        $projectName = $deployment->application?->environment?->project?->name;
                        $environmentName = $deployment->application?->environment?->name;
                        $environmentPath = collect([$projectName, $environmentName])->filter()->join(' / ');
                    @endphp
                    <a wire:key="indicator-deployment-{{ $deployment->id }}"
                        href="{{ $deployment->deployment_url }}" {{ wireNavigate() }}
                        class="flex items-start gap-3 rounded-lg border border-transparent p-3 transition-colors hover:border-neutral-200 hover:bg-neutral-50 hover:no-underline dark:border-coolgray-300 dark:hover:border-coolgray-400 dark:hover:bg-raised">
                        <div
                            class="mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-lg border border-neutral-200 bg-neutral-50 text-coollabs dark:border-coolgray-300 dark:bg-raised dark:text-brand-light">
                            @if ($deployment->status === 'in_progress')
                                <x-ui.progress variant="spinner" size="sm" inline />
                            @else
                                <x-reicon name="time-back" class="size-3.5 text-neutral-500 dark:text-fg-dim" />
                            @endif
                        </div>

                        <div class="min-w-0 flex-1">
                            <div class="flex items-start justify-between gap-2">
                                <p class="truncate text-[13px] font-semibold text-black dark:text-fg">
                                    {{ $deployment->application_name }}
                                </p>
                                <x-status-badge :status="$deploymentStatus" :type="$deploymentStatusType" :spinning="$deployment->status === 'in_progress'"
                                    class="shrink-0" />
                            </div>

                            @if ($environmentPath !== '')
                                <p class="mt-0.5 truncate text-[11px] text-neutral-500 dark:text-fg-faint">
                                    {{ $environmentPath }}
                                </p>
                            @endif

                            <p class="mt-0.5 truncate text-[11px] text-neutral-500 dark:text-fg-faint">
                                {{ $deployment->server_name ?: '-' }}
                                @if ($deployment->pull_request_id)
                                    <span class="px-1 text-neutral-300 dark:text-fg-faint">·</span>
                                    PR #{{ $deployment->pull_request_id }}
                                @endif
                            </p>
                        </div>
                    </a>
                @endforeach
            </div>
        </div>
        <x-ui.button variant="ghost" x-on:click="expanded = !expanded" :tooltip="$deploymentLabel"
            label="Active deployments" x-bind:aria-expanded="expanded.toString()"
            x-bind:class="expanded && 'bg-neutral-100 dark:bg-white/[0.03]'"
            class="h-9 gap-1.5 px-2 text-[13px] font-medium text-coollabs! dark:text-brand-light!">
            <x-ui.progress variant="spinner" size="sm" inline />
            <span>{{ $this->deploymentCount }}</span>
        </x-ui.button>
    @endif
</div>
