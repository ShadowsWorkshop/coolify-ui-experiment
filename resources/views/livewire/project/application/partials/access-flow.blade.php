{{--
    Application → General → Access: the traffic path. The internet (domains) →
    this application (the ports it listens on, ports published on the server) ←
    other containers (internal hostname, aliases, the shared network). The
    fields are the General form's own (wire:model), so the unsaved bar and Save
    handle them. Under the container width the boxes stack.
--}}
@php
    $accessDomainsUrl = route('project.application.domains', [
        'project_uuid' => $application->environment->project->uuid,
        'environment_uuid' => $application->environment->uuid,
        'application_uuid' => $application->uuid,
    ]);
    $accessDomains = collect(explode(',', (string) $fqdn))->map(fn ($domain) => trim($domain))->filter()->values();
    $accessShown = $accessDomains->take(4);
    $accessMore = $accessDomains->count() - $accessShown->count();
    $bareDomain = fn ($domain) => rtrim(preg_replace('#^https?://#i', '', $domain), '/');
    $accessNetwork = $application->destination->network;
    $onSwarm = $application->destination->server->isSwarm();
    $portsHelper = $isStatic || $buildPack === 'static'
        ? 'Static sites are served on port 80.'
        : ($application->settings->is_container_label_readonly_enabled === false
            ? 'Readonly labels are disabled. You can set the ports manually in the labels section.'
            : 'A comma separated list of ports your application uses. The first port will be used as default healthcheck port if nothing defined in the Healthcheck menu. Be sure to set this correctly.');
    $portsHelper .= "<br><br>You can also set a different internal port for each domain on the <a class='underline dark:text-white' href='{$accessDomainsUrl}'>Domains</a> page.";
    $portsLocked = $isStatic || $buildPack === 'static' || $application->settings->is_container_label_readonly_enabled === false;
    $accessNotes = [];
    if ($this->detectedPortInfo) {
        $accessNotes[] = match (true) {
            $this->detectedPortInfo['isEmpty'] => ['warn', 'The PORT variable is '.$this->detectedPortInfo['port'].', but no port is set here. Set it to '.$this->detectedPortInfo['port'].' so the proxy routes traffic.'],
            ! $this->detectedPortInfo['matches'] => ['warn', 'The PORT variable is '.$this->detectedPortInfo['port'].', which is not in this list. Make them match for proxy routing.'],
            default => ['info', 'The PORT variable ('.$this->detectedPortInfo['port'].') matches these ports.'],
        };
    }
    if ((empty($portsExposes) || $portsExposes === '0') && ! empty($fqdn)) {
        $accessNotes[] = ['info', 'No port is exposed, so the proxy and your domains cannot reach this app. That is normal for workers, bots, and scheduled tasks.'];
    }
@endphp

<div id="access-flow" class="flow-wrap">
    <div class="flow">
        {{-- The internet --}}
        <div class="flow-node">
            <div class="flow-node-head">
                <span class="flow-badge"><x-reicon name="globe" class="size-4" /></span>
                <div class="flow-titles">
                    <span class="flow-title">The internet</span>
                    <span class="flow-sub">{{ $accessDomains->isEmpty() ? 'Not public yet' : $accessDomains->count().' public '.Str::plural('domain', $accessDomains->count()) }}</span>
                </div>
            </div>
            <div class="flow-kv">
                <span class="flow-k">{{ $accessDomains->count() === 1 ? 'Domain' : 'Domains' }}</span>
                <div class="access-domains">
                    @foreach ($accessShown as $domain)
                        @php($secure = ! str_starts_with(strtolower($domain), 'http://'))
                        <a class="access-domain" href="{{ str_contains($domain, '://') ? $domain : 'https://'.$domain }}"
                            target="_blank" rel="noopener noreferrer" title="Open {{ $bareDomain($domain) }}">
                            <x-reicon :name="$secure ? 'lock' : 'lock-open'" @class(['size-3.5 shrink-0', 'is-http' => ! $secure]) />
                            <span class="sr-only">{{ $secure ? 'HTTPS' : 'HTTP, not encrypted' }}</span>
                            <span class="truncate">{{ $bareDomain($domain) }}</span>
                            <x-reicon name="eternal-link" class="access-out size-3.5 shrink-0" />
                        </a>
                    @endforeach
                    @if ($accessMore > 0)
                        <a class="access-more" href="{{ $accessDomainsUrl }}" {{ wireNavigate() }}
                            title="{{ $accessDomains->slice(4)->map($bareDomain)->implode("\n") }}">
                            {{ $accessMore }} more {{ Str::plural('domain', $accessMore) }}
                        </a>
                    @endif
                    @if ($accessDomains->isEmpty())
                        <span class="access-none">Add a domain to open it from a URL.</span>
                    @endif
                </div>
            </div>
            <div class="flow-foot">
                <a class="flow-go" href="{{ $accessDomainsUrl }}" {{ wireNavigate() }}>
                    {{ $accessDomains->isEmpty() ? 'Add a domain' : 'Manage domains' }}
                    <x-reicon name="arrow-right" class="size-3.5" />
                </a>
            </div>
        </div>

        <div class="flow-wire is-right" aria-hidden="true"></div>

        {{-- This application --}}
        <div class="flow-node is-app">
            <div class="flow-node-head">
                <span class="flow-badge"><x-reicon name="layers" class="size-4" /></span>
                <div class="flow-titles">
                    <span class="flow-title">This application</span>
                    <span class="flow-sub">Inside its container</span>
                </div>
            </div>
            <div class="flow-kv">
                <span class="flow-k">Listens on port <x-helper :helper="$portsHelper" /></span>
                <x-forms.input id="portsExposes" placeholder="e.g. 3000,3001" :readonly="$portsLocked"
                    aria-label="Ports the application listens on"
                    canGate="update" :canResource="$application" x-bind:disabled="!canUpdate" />
            </div>
            @unless ($onSwarm)
                <div class="flow-kv">
                    <span class="flow-k">Published on the server
                        <x-helper helper="A comma separated list of ports you would like to map to the host system. Useful when you do not want to use domains.<br><br><span class='inline-block font-bold dark:text-brand-light'>Format:</span> host:container<br><br><span class='inline-block font-bold dark:text-brand-light'>Example:</span> 3000:3000,3002:3002<br><br>Rolling update is not supported if you have a port mapped to the host." />
                    </span>
                    <x-forms.input id="portsMappings" placeholder="host:container, e.g. 8080:80"
                        aria-label="Ports published on the server" x-bind:disabled="!canUpdate" />
                </div>
            @endunless
            @if ($accessNotes)
                <div class="flow-notes">
                    @foreach ($accessNotes as [$tone, $text])
                        <div @class(['flow-note', 'is-warn' => $tone === 'warn'])>
                            <x-reicon :name="$tone === 'warn' ? 'alert-triangle' : 'info-circle'" class="size-3.5 shrink-0" />
                            <span>{{ $text }}</span>
                        </div>
                    @endforeach
                </div>
            @endif
            <div class="flow-foot"
                title="The proxy sends domain traffic to the first port, unless a domain sets its own on the Domains page.">
                <x-reicon name="info-circle" class="size-3.5 shrink-0" />
                <span class="truncate">Wrong port can make app unreachable.</span>
            </div>
        </div>

        <div class="flow-wire is-left" aria-hidden="true"></div>

        {{-- Other containers --}}
        <div class="flow-node">
            <div class="flow-node-head">
                <span class="flow-badge"><x-reicon name="network" class="size-4" /></span>
                <div class="flow-titles">
                    <span class="flow-title">Other containers</span>
                    <span class="flow-sub">On the {{ $accessNetwork }} network</span>
                </div>
            </div>
            <div class="flow-kv">
                <span class="flow-k">Hostname</span>
                <livewire:project.application.internal-access :application="$application"
                    :key="'application-internal-access-'.$application->id" />
            </div>
            @unless ($onSwarm)
                <div class="flow-kv">
                    <span class="flow-k">Also known as
                        <x-helper helper="A comma separated list of custom network aliases you would like to add for container in Docker network.<br><br><span class='inline-block font-bold dark:text-brand-light'>Example:</span><br>api.internal,api.local" />
                    </span>
                    <x-forms.input id="customNetworkAliases" placeholder="e.g. api.internal,api.local"
                        aria-label="Network aliases" wire:model="customNetworkAliases" x-bind:disabled="!canUpdate" />
                </div>
            @endunless
            <div class="flow-foot">
                <span>Shared network</span>
                <span class="access-net">
                    <span class="truncate" title="{{ $accessNetwork }}">{{ $accessNetwork }}</span>
                    <x-copy-button :value="$accessNetwork" label="Copy the network name" />
                </span>
            </div>
        </div>
    </div>
</div>
