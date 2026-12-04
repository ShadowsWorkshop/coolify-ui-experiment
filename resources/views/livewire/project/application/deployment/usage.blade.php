{{-- Resource usage (UX experiment): what the deployment itself used on its server (its helper container, the build
     steps of Docker and the work of the Docker daemon), two samples each second
     (App\Services\DeploymentUsageSampler, App\Support\DeploymentUsage). A lane per metric on the time axis of Timing
     (the same label column, track and --axis), so a step is right above what it used. The browser draws the lanes
     and moves them every frame while the deployment runs (resources/js/deployment-usage.js): the server gives the
     samples (data-usage) and the frame, and the lanes are not touched by a refresh (wire:ignore).
     From show.blade.php: $usage, $axisEnd, $tick, $pct, $fmt, $running, $deployment_uuid. --}}
@php
    $usageServer = $usage['server'];
    $memoryTotal = $usage['payload']['total'] ?? null;
    $cpus = $usageServer['cpus'] ?? null;
    $bytes = fn (float $value): string => $value >= 1073741824
        ? rtrim(rtrim(number_format($value / 1073741824, 1, '.', ''), '0'), '.').' GB'
        : round($value / 1048576).' MB';
    $capacity = collect([
        $cpus ? $cpus.' '.Str::plural('CPU', $cpus) : null,
        $memoryTotal ? $bytes($memoryTotal).' memory' : null,
    ])->filter()->join(' · ');
    $usageInfo = 'CPU and memory that this deployment used on the server: its helper container, the build steps of Docker and the work of the Docker daemon (pull, unpack and export of image layers). Other applications on the server are not part of it. Two samples each second. The time axis is the axis of Timing: each step is above what it used. Move the pointer over the chart for the values, and click to open the log of that step.';
@endphp
<x-ui.section class="dep-pa-card dep-usage-card" title="Resource usage" :info="$usageInfo">
    <x-slot:actions>
        @if ($usage['state'] === 'chart')
            <span class="dep-pa-sum">
                @if ($running)
                    <span class="dep-usage-live"><i aria-hidden="true"></i>Live</span>
                @endif
                @if ($usageServer)
                    @if ($running)<span class="dep-pa-sep" aria-hidden="true">·</span>@endif
                    <span>on <b>{{ $usageServer['name'] }}</b></span>
                    @if ($capacity !== '')
                        <span class="dep-pa-sep" aria-hidden="true">·</span>{{ $capacity }}
                    @endif
                @endif
            </span>
        @endif
    </x-slot:actions>

    @if ($usage['state'] === 'chart')
        @if ($usage['memoryPressure'] !== null && ! $running)
            <x-ui.notice tone="warning" title="The memory of the server was almost full" class="mb-4">
                The whole server used {{ round($usage['memoryPressure']) }}% of its memory during this deployment.
                A deployment that needs more memory can fail or make the server slow. Add memory or swap to the server, or use a build server.
            </x-ui.notice>
        @endif
        <div class="dep-pa dep-pa-frame dep-usage" style="--axis: {{ $axisEnd }}; --tick-ms: {{ $tick }}" x-data="depUsage"
            data-uuid="{{ $deployment_uuid }}" data-usage="{{ json_encode($usage['payload']) }}">
            <div class="dep-pa-row is-head">
                <span class="dep-pa-k">This deployment</span>
                <span class="dep-pa-track">
                    @for ($t = $tick; $t < $axisEnd; $t += $tick)
                        <span class="dep-pa-tick" style="left: {{ $pct($t) }}">{{ $fmt($t) }}</span>
                    @endfor
                </span>
            </div>
            <div class="dep-usage-body" wire:ignore x-on:pointermove="move($event)" x-on:pointerleave="leave()"
                x-on:click="hover?.step && openStep(hover.step.key)">
                @foreach (['cpu' => 'CPU', 'memory' => 'Memory'] as $key => $name)
                    <div class="dep-pa-row dep-usage-row dep-usage--{{ $key }}" data-lane="{{ $key }}">
                        <span class="dep-pa-k dep-usage-k">
                            <span class="dep-usage-name"><i aria-hidden="true"></i>{{ $name }}</span>
                            <span class="dep-usage-stat"><b data-u="main">-</b><span data-u="main-label"></span></span>
                            <span class="dep-usage-sub" data-u="sub"></span>
                        </span>
                        <span class="dep-pa-track dep-usage-track">
                            <span class="dep-usage-plot" data-u="plot">
                                <span class="dep-usage-scale" aria-hidden="true">
                                    <i style="top: 0"><em data-u="y-top"></em></i>
                                    <i style="top: 50%"><em data-u="y-mid"></em></i>
                                    <i style="top: 100%"></i>
                                </span>
                                <svg class="dep-usage-svg" role="img" aria-label="{{ $name }} that the deployment used over time">
                                    <defs>
                                        <linearGradient id="dep-usage-fill-{{ $key }}" x1="0" y1="0" x2="0" y2="1">
                                            <stop offset="0" class="dep-usage-stop-top"></stop>
                                            <stop offset="1" class="dep-usage-stop-bottom"></stop>
                                        </linearGradient>
                                    </defs>
                                    <path data-u="area" fill="url(#dep-usage-fill-{{ $key }})"></path>
                                    <path class="dep-usage-line" data-u="line"></path>
                                </svg>
                                <span class="dep-usage-peak" data-u="peak" hidden><em></em></span>
                                <span class="dep-usage-head" data-u="head" hidden aria-hidden="true"></span>
                                <span class="dep-usage-marker" x-cloak x-show="hover && hover.{{ $key }}"
                                    x-bind:style="hover && hover.{{ $key }} ? `left: ${hover.left}; top: ${hover.{{ $key }}.top}` : ''" aria-hidden="true"></span>
                            </span>
                        </span>
                    </div>
                @endforeach
                {{-- Over both lanes (in the track column): the step under the pointer, the time line and the values. --}}
                <div class="dep-pa-marks dep-usage-marks" aria-hidden="true">
                    <span class="dep-usage-band" x-cloak x-show="hover && hover.step" x-bind:style="hover && hover.step ? `left: ${hover.step.left}; width: ${hover.step.width}` : ''"></span>
                    <span class="dep-usage-cross" x-cloak x-show="hover" x-bind:style="hover ? `left: ${hover.left}` : ''"></span>
                    <div class="ui-area-chart-tooltip dep-usage-tip" x-cloak x-show="hover" x-bind:data-flip="hover && hover.flip ? '' : null"
                        x-bind:style="hover ? `left: ${hover.left}` : ''">
                        <span class="ui-area-chart-tooltip-time"><b x-text="hover?.time"></b><span x-show="hover?.step" x-text="' · ' + (hover?.step?.label ?? '')"></span></span>
                        <span class="ui-area-chart-tooltip-row" x-show="hover?.cpu">
                            <span class="ui-area-chart-dot dep-usage-dot--cpu"></span>
                            <span class="ui-area-chart-tooltip-name">CPU</span>
                            <b x-text="hover?.cpu?.text"></b>
                            <span class="ui-area-chart-tooltip-amount" x-text="hover?.cpu?.amount"></span>
                        </span>
                        <span class="ui-area-chart-tooltip-row" x-show="hover?.memory">
                            <span class="ui-area-chart-dot dep-usage-dot--memory"></span>
                            <span class="ui-area-chart-tooltip-name">Memory</span>
                            <b x-text="hover?.memory?.text"></b>
                            <span class="ui-area-chart-tooltip-amount" x-text="hover?.memory?.amount"></span>
                        </span>
                    </div>
                </div>
            </div>
        </div>
    @else
        <x-ui.empty size="sm" icon="cpu" title="No usage recorded"
            description="Coolify measures what a deployment uses while it runs. This deployment ran before that, or the server did not answer." />
    @endif
</x-ui.section>
