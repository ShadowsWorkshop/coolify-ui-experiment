{{-- "Request flow" of Proxy › Configuration: the way of a request through Traefik (TraefikFeatures::flow), drawn with
     the parts of the Route check of the Connection page (.rc in connection.css): the ends as tiles, each step as a gate
     on the wire with its name, an info icon and a short value at the right. All rows have the same height. The wire is
     lit for the flow the proxy runs with ($flowData['live']). $flowData: steps, settings, live, head. --}}
@php
    $flowSettings = $flowData['settings'];
    $more = collect($flowSettings['entrypoints'])->map(fn ($entry) => strtoupper($entry['protocol']).' port '.$entry['port'])
        ->when(\App\Support\TraefikCompose::dashboardWithUser($flowSettings), fn ($list) => $list->push($flowSettings['dashboard_access'] === 'domain'
            ? 'the dashboard on '.$flowSettings['dashboard_domain'] : 'the dashboard on port '.$flowSettings['dashboard_port']))->values();
    $live = $flowData['live'];
@endphp
<div class="rc tfw" data-traefik-flow="{{ $flowKey }}" @if ($live) data-live @endif>
    <div class="rc-head">
        <span class="cx-sum-dot" aria-hidden="true"></span>
        <b>Traefik {{ str_replace('traefik:', '', (string) $flowSettings['image']) }}</b>
        <span class="rc-head-meta">{{ $flowData['head'] }}</span>
    </div>

    <div class="rc-circuit">
        @foreach ($flowData['steps'] as $step)
            <div class="rc-row" wire:key="traefik-flow-{{ $flowKey }}-{{ $loop->index }}-{{ md5($step['title'].$step['value']) }}" data-traefik-step="{{ $step['title'] }}">
                <span class="rc-rail">
                    <span @class(['rc-wire is-in', 'is-none' => $loop->first]) @if ($live && ! $loop->first) data-on @endif style="--n:{{ $loop->index * 2 }}"></span>
                    @if ($step['kind'] === 'end')
                        <span class="cxm rc-tile">
                            @if ($loop->last && filled($server->icon_path))
                                <img src="{{ route('server.icon', ['server_uuid' => $server->uuid]) }}" alt="" class="is-photo" />
                            @else
                                <x-reicon :name="$step['icon']" variant="duotone" />
                            @endif
                        </span>
                    @else
                        <span class="rc-gate" data-state="{{ $live ? 'ok' : 'skip' }}" aria-hidden="true">@include('livewire.server.proxy.traefik-feature-icon', ['icon' => $step['icon'], 'logo' => $step['logo']])</span>
                    @endif
                    <span @class(['rc-wire', 'is-none' => $loop->last]) @if ($live && ! $loop->last) data-on @endif style="--n:{{ $loop->index * 2 + 1 }}"></span>
                </span>
                <div class="rc-main">
                    <div class="rc-line">
                        <span class="usage-row-label"><span>{{ $step['title'] }}</span><x-ui.tooltip label="About {{ $step['title'] }}" align="start"><x-slot:content>{{ $step['detail'] }}</x-slot:content></x-ui.tooltip></span>
                        @if ($step['value'] !== '')
                            <span class="usage-row-value"><span class="usage-row-limit">{{ $step['value'] }}</span></span>
                        @endif
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    @if ($more->isNotEmpty())
        <p class="cx-preview-note">Traefik also takes {{ $more->join(', ', ' and ') }}.</p>
    @endif
</div>
