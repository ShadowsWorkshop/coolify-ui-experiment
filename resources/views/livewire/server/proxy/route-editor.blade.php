{{-- The form of a custom route (Livewire\Server\Proxy\RouteEditor): a dialog with a sidebar in the style of the main
     sidebar (x-ui.dialog slot nav). The sections follow what a person wants to do; the ones that do not fit the kind of
     route (send to addresses, redirect, TCP or UDP) hide. Fields have their label above, as on every page; groups in a
     section have a dashed line between them. "Flow preview" draws the route as the Route check of a server: from the
     visitors down to the addresses, one gate for each thing that Traefik does on the way (live, from the form). --}}
@use('App\Support\TraefikRoutes')
@php
    // key => [label, icon, line under the title, kinds: all | web (send and redirect) | forward | stream]
    $sections = [
        'route' => ['Route', 'globe', 'Where visitors come in and where they go.', 'all'],
        'domains' => ['Domains', 'link', 'More hostnames, www, and the HTTPS certificate.', 'web'],
        'paths' => ['Paths', 'layers', 'Send a part of the site, such as /api, to another address.', 'forward'],
        'protection' => ['Protection', 'lock', 'Who can open the route, and how much one visitor can send.', 'all'],
        'balancer' => ['Load balancer', 'servers', 'How Traefik shares the requests between the addresses.', 'multi'],
        'reliability' => ['Reliability', 'check-circle', 'What Traefik does when an address is slow or down.', 'forward'],
        'limits' => ['Limits', 'time-back', 'Large uploads and slow answers.', 'forward'],
        'headers' => ['Headers', 'code', 'Compression, security headers, CORS and your own headers.', 'forward'],
        'advanced' => ['Advanced', 'sliders', 'For special cases: the Host header, certificates of the address, priority.', 'web'],
        'flow' => ['Flow preview', 'network', 'The way of a request through Traefik, from the form as it is now.', 'all'],
        'config' => ['Configuration', 'file-content', 'What Coolify writes for this route.', 'all'],
    ];
    $kinds = [
        'forward' => ['Send to a service', 'An app on another server, a NAS, a container.', 'external-link'],
        'redirect' => ['Redirect', 'Send visitors to another URL.', 'arrow-right'],
        'stream' => ['TCP or UDP port', 'A database, MQTT, a game server.', 'network'],
    ];
    // key => [name, line, icon]: the algorithms of Traefik for more than one address.
    $strategies = [
        'wrr' => ['Round robin', 'Each address in turn, as often as its weight. Good for most apps.', 'refresh'],
        'p2c' => ['Least busy', 'Of two random addresses, the one with fewer open requests. For requests of very different length.', 'bolt'],
        'hrw' => ['Same visitor, same address', 'The address of the visitor picks the address, with the weights. No cookie needed.', 'profile'],
        'leasttime' => ['Fastest', 'The address that answers fastest now. For addresses on servers of different speed.', 'time-back'],
    ];
    $title = $routeId ? (($saved['host'] ?? '') ?: 'Port '.($saved['port'] ?? '')) : 'New route';
    $check = '<svg viewBox="0 0 12 12" fill="none"><path d="m2.6 6.2 2.2 2.2 4.6-4.8" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"/></svg>';
@endphp
<div x-data="{
        tab: 'route',
        resolver: @js($serverResolver),
        sections: @js(collect($sections)->map(fn ($section) => ['title' => $section[0], 'line' => $section[2], 'for' => $section[3]])->all()),
        init() { this.$watch('tab', (tab) => { if (tab === 'config') this.$wire.$refresh() }) },
        type() { return this.$wire.form.type },
        stream() { return ['tcp', 'udp'].includes(this.type()) },
        shows(key) {
            const kind = this.sections[key].for;
            if (kind === 'multi') return ['forward', 'tcp'].includes(this.type()) && (this.$wire.form.targets || []).length > 1;
            return kind === 'all' || (kind === 'web' && ! this.stream()) || (kind === 'stream' && this.stream()) || kind === this.type();
        },
        {{-- The weight of each address (Load balancer), in the order of the addresses. --}}
        weightOf(index) { const value = (this.$wire.form.weights || [])[index]; return value === undefined || value === '' ? 1 : Number(value) },
        setWeight(index, value) {
            const weights = (this.$wire.form.targets || []).map((target, i) => this.weightOf(i));
            weights[index] = Math.max(0, Math.min(1000, parseInt(value, 10) || 0));
            this.$wire.form.weights = weights;
        },
        share(index) {
            const total = (this.$wire.form.targets || []).reduce((sum, target, i) => sum + this.weightOf(i), 0);
            return total ? Math.round(this.weightOf(index) / total * 100) : 0;
        },
        strategies: @js(collect($strategies)->map(fn ($strategy) => $strategy[0])->all()),
        hostOf(url) { try { return new URL(url).host } catch (e) { return url } },
        {{-- The flow: rows from the visitors through a gate for each thing that Traefik does; then the addresses, or, with
             path rules, one branch for each rule and one for every other path. --}}
        plan() {
            const f = this.$wire.form, rows = [], stream = this.stream();
            const gate = (icon, title, value = '') => rows.push({ kind: 'gate', icon, title, value });
            rows.push({ kind: 'end', icon: 'globe', title: stream ? 'Clients' : 'Visitors', value: stream ? '' : 'on the internet' });
            if (stream) {
                gate('network', f.type.toUpperCase() + ' port ' + (f.port || '…'), f.type === 'tcp' ? ({ none: 'plain', terminate: 'TLS by Traefik', passthrough: 'TLS passed through' })[f.tls] : 'UDP');
                if (f.type === 'tcp' && f.tls !== 'none') gate('link', f.host || 'hostname', 'by hostname (SNI)');
            } else {
                const more = (f.aliases || []).length;
                gate('link', (f.host || 'hostname') + (more ? ' and ' + more + ' more' : ''), ({ https: 'HTTPS', both: 'HTTPS and HTTP', http: 'HTTP only' })[f.protocol]);
                if (f.www_redirect) gate('arrow-right', 'www.' + (f.host || 'hostname'), 'goes to the hostname');
                if (f.protocol !== 'http') gate('lock', 'Certificate', f.resolver === 'none' ? 'your own' : (f.resolver || this.resolver || 'none'));
                if (f.path) gate('layers', 'Only ' + f.path, f.type === 'forward' && f.strip_path ? 'sent without ' + f.path : 'the full path');
            }
            if (f.type !== 'udp' && (f.allow_ips || []).length) gate('shield-alert', 'Only from', f.allow_ips.length === 1 ? f.allow_ips[0] : f.allow_ips.length + ' addresses');
            if (! stream) {
                if (Number(f.rate_limit) > 0) gate('bolt', 'Rate limit', f.rate_limit + ' a second');
                const users = (this.$wire.users || []).filter((user) => user.name).length;
                if (this.$wire.access === 'password') gate('keys', 'Password', users + (users === 1 ? ' user' : ' users'));
                if (this.$wire.access === 'login') gate('profile', 'Login service', f.auth_url ? this.hostOf(f.auth_url) : 'no address yet');
            }
            if (f.type !== 'udp' && Number(f.max_inflight) > 0) gate('sliders', 'At the same time', f.max_inflight + (stream ? ' connections' : ' requests'));
            if (f.type === 'forward') {
                const headers = [f.security_headers ? 'security' : '', (f.cors_origins || []).length ? 'CORS' : '', ((f.request_headers || []).length + (f.response_headers || []).length) ? 'your own' : ''].filter(Boolean);
                if (headers.length) gate('code', 'Headers', headers.join(', '));
                if (f.compress) gate('filter', 'Compression', 'gzip, Brotli, Zstandard');
                if (Number(f.max_body_mb) > 0 || f.buffer) gate('upload', 'Uploads', (Number(f.max_body_mb) > 0 ? 'up to ' + f.max_body_mb + ' MB' : 'no limit') + (f.buffer ? ', read first' : ''));
                if (f.add_prefix) gate('layers', 'Prefix ' + f.add_prefix, 'put before each path');
                if (f.circuit_breaker) gate('refresh', 'Pause when many fail', '30 % or more');
                if (Number(f.retry) > 0) gate('refresh', 'Try again', f.retry + (Number(f.retry) === 1 ? ' time' : ' times'));
            }
            if (f.type === 'redirect') {
                rows.push({ kind: 'end', icon: 'arrow-right', title: f.to || 'The URL', value: f.permanent ? 'permanent' : 'temporary' });
                return { rows, branches: [] };
            }
            {{-- The addresses of the route: the load balancer and the health check before them when they apply. --}}
            const targets = f.targets || [], tail = [];
            if (f.type === 'forward' && f.health_path) tail.push({ kind: 'gate', icon: 'check-circle', title: 'Health check', value: f.health_path + ' every ' + (f.health_interval || 30) + ' s' });
            if (targets.length > 1 && f.type !== 'udp') tail.push({ kind: 'gate', icon: 'servers', title: 'Load balancer', value: f.type === 'tcp' ? 'by weight' : this.strategies[f.strategy || 'wrr'] + (f.sticky ? ', sticky' : '') });
            if (! targets.length) tail.push({ kind: 'end', icon: 'servers', title: 'No address yet', value: '' });
            targets.forEach((target, index) => tail.push({ kind: 'end', icon: 'servers', title: target, value: targets.length > 1 && f.type !== 'udp' ? this.share(index) + ' %' : '' }));
            if (f.type === 'forward' && f.fallback) tail.push({ kind: 'end', icon: 'servers', title: f.fallback, value: 'when every address is down' });
            const rules = f.type === 'forward' ? (f.paths || []).filter((rule) => rule.path || rule.target) : [];
            if (! rules.length) return { rows: [...rows, ...tail], branches: [] };
            const branches = rules.map((rule) => [
                { kind: 'gate', icon: 'layers', title: 'Path ' + (rule.path || '…'), value: rule.strip ? 'sent without ' + rule.path : 'the full path' },
                { kind: 'end', icon: 'servers', title: rule.target || 'No address yet', value: '' },
            ]);
            branches.push([{ kind: 'gate', icon: 'layers', title: 'Every other path', value: '' }, ...tail]);
            return { rows, branches };
        },
    }" x-on:route-editor-opened.window="tab = 'route'" x-effect="if (! shows(tab)) tab = 'route'" data-proxy-route-editor-root>
    <x-ui.dialog size="xl" panel-class="max-w-[60rem]!" wire-open="open" flush data-proxy-route-editor>
        <x-slot:nav>
            <p class="ui-dialog-nav-title">{{ $title }}<small>{{ $routeId ? 'Custom route' : 'A route to something outside Coolify' }}</small></p>
            @foreach ($sections as $key => [$label, $icon])
                <x-ui.dialog.nav-item :icon="$icon" :label="$label" active="tab === '{{ $key }}'" x-on:click="tab = '{{ $key }}'" x-show="shows('{{ $key }}')"
                    data-proxy-route-tab="{{ $key }}" />
            @endforeach
        </x-slot:nav>
        <x-slot:header>
            <h3 class="ui-dialog-title" x-text="sections[tab].title">Route</h3>
            <p class="ui-dialog-description" x-text="sections[tab].line"></p>
        </x-slot:header>

        @if ($open)
            <div class="h-full min-h-0 overflow-y-auto" wire:key="proxy-route-editor-{{ $routeId ?? 'new' }}" x-on:keydown.enter.stop data-proxy-route-form>
                {{-- Route --}}
                <div x-show="tab === 'route'" class="tfr-section">
                    <div class="tfr-group f2b">
                        <x-ui.field label="What the route does" group>
                            <div class="f2b-presets tfr-kinds">
                                @foreach ($kinds as $kindKey => [$kindName, $kindLine, $kindIcon])
                                    <button type="button" class="f2b-preset" data-proxy-route-kind="{{ $kindKey }}"
                                        x-on:click="$wire.form.type = {{ $kindKey === 'stream' ? "(stream() ? \$wire.form.type : 'tcp')" : "'{$kindKey}'" }}"
                                        x-bind:aria-pressed="{{ $kindKey === 'stream' ? 'stream()' : "type() === '{$kindKey}'" }} ? 'true' : 'false'">
                                        <span class="cxm f2b-tile" aria-hidden="true"><x-reicon :name="$kindIcon" variant="duotone" /></span>
                                        <span class="f2b-text"><b>{{ $kindName }}</b><span>{{ $kindLine }}</span></span>
                                        <span class="f2b-check" aria-hidden="true">{!! $check !!}</span>
                                    </button>
                                @endforeach
                            </div>
                        </x-ui.field>
                    </div>

                    {{-- Send to a service, or a redirect. --}}
                    <div class="tfr-group" x-show="! stream()">
                        <div class="tfr-row">
                            <x-forms.input id="form.host" label="Hostname" placeholder="nas.example.com" data-autofocus
                                helper="One hostname, for example nas.example.com: no https://, no port. Point its DNS record to this server. Add more hostnames on Domains." />
                            <x-ui.field label="Protocol" group helper="HTTPS: with a certificate; a visitor on http:// goes to https://. Both: http:// and https:// answer. HTTP only: no certificate, for a private network.">
                                <x-ui.segmented wire:model="form.protocol" :value="$form['protocol'] ?? 'https'" aria-label="Protocol"
                                    :options="[['value' => 'https', 'label' => 'HTTPS'], ['value' => 'both', 'label' => 'Both'], ['value' => 'http', 'label' => 'HTTP only']]" />
                            </x-ui.field>
                        </div>
                        <div x-show="type() === 'forward'">
                            <x-ui.field label="Addresses" x-on:keydown.enter.stop
                                helper="Where Traefik sends the requests: http:// or https://, a host and a port, for example http://192.168.1.20:5000. For a container on the coolify network, use its name. Press Enter after each one; with more than one, Traefik shares the requests (Reliability).">
                                <div class="flex items-start gap-2">
                                    <div class="min-w-0 flex-1"><x-ui.tag-input id="proxy-route-targets" wire:model="form.targets" :value="$form['targets'] ?? []" aria-label="Addresses" placeholder="http://192.168.1.20:5000" /></div>
                                    <x-ui.button wire:click="check" loading-target="check" data-proxy-route-check>Check target</x-ui.button>
                                </div>
                            </x-ui.field>
                        </div>
                        <div class="tfr-row" x-show="type() === 'redirect'" x-cloak>
                            <x-forms.input id="form.to" label="Redirect to" placeholder="https://new.example.com" helper="The path and the query stay: /a?b goes to this URL with /a?b." />
                            <x-ui.field label="Kind of redirect" group helper="Permanent (301, 308 for a POST): browsers and search engines remember the new address. Temporary (302, 307 for a POST): browsers ask again each time.">
                                <x-ui.segmented wire:model="form.permanent" :value="$form['permanent'] ?? true" aria-label="Kind of redirect"
                                    :options="[['value' => true, 'label' => 'Permanent'], ['value' => false, 'label' => 'Temporary']]" />
                            </x-ui.field>
                        </div>
                    </div>
                    <div class="tfr-group" x-show="! stream()">
                        <div class="tfr-row">
                            <x-forms.input id="form.path" label="Only this path" placeholder="Every path"
                                helper="Empty: the whole hostname. With /files, the route takes only the requests whose path starts with /files; the rest of the hostname can go elsewhere." />
                            <div x-show="type() === 'forward'">
                                <x-forms.listbox id="form.strip_path" label="The address gets"
                                    helper="Without the path: /files/a.txt arrives as /a.txt, for an app that does not know the prefix. Only with a path."
                                    :options="[['value' => false, 'label' => 'The full path'], ['value' => true, 'label' => 'The path without that part']]" />
                            </div>
                        </div>
                    </div>

                    {{-- A TCP or UDP port. --}}
                    <div class="tfr-group" x-show="stream()" x-cloak data-proxy-route-stream>
                        <div class="tfr-row">
                            <x-ui.field label="Protocol" group helper="TCP: databases, MQTT, SSH, most services. UDP: DNS, game servers, WireGuard.">
                                <x-ui.segmented wire:model="form.type" :value="$form['type'] ?? 'tcp'" aria-label="TCP or UDP"
                                    :options="[['value' => 'tcp', 'label' => 'TCP'], ['value' => 'udp', 'label' => 'UDP']]" />
                            </x-ui.field>
                            <x-forms.input type="number" id="form.port" label="Port" placeholder="5432" min="1" max="65535"
                                helper="The port of this server that clients connect to. A new port is added to Proxy › Configuration; the proxy opens it after a restart." />
                            <div x-show="type() === 'tcp'">
                                <x-ui.field label="Encryption" group helper="Plain: Traefik passes the bytes as they are. TLS by Traefik: clients connect with TLS and the hostname, Traefik gets the certificate. Passed through: the service has its own certificate; Traefik reads only the hostname.">
                                    <x-ui.segmented wire:model="form.tls" :value="$form['tls'] ?? 'none'" aria-label="Encryption"
                                        :options="[['value' => 'none', 'label' => 'Plain'], ['value' => 'terminate', 'label' => 'TLS by Traefik'], ['value' => 'passthrough', 'label' => 'Passed through']]" />
                                </x-ui.field>
                            </div>
                        </div>
                        <div x-show="type() === 'tcp' && $wire.form.tls !== 'none'">
                            <x-forms.input id="form.host" label="Hostname" placeholder="db.example.com"
                                helper="The name that clients use (SNI). With TLS, several TCP routes can share one port, also the HTTPS port, by hostname." />
                        </div>
                        <x-ui.field label="Addresses" x-on:keydown.enter.stop
                            helper="Where Traefik sends the connections: a host and a port, for example 192.168.1.20:5432 or postgres:5432. Press Enter after each one; with more than one, Traefik shares the connections.">
                            <div class="flex items-start gap-2">
                                <div class="min-w-0 flex-1"><x-ui.tag-input id="proxy-route-stream-targets" wire:model="form.targets" :value="$form['targets'] ?? []" aria-label="Addresses" placeholder="192.168.1.20:5432" /></div>
                                <span x-show="type() === 'tcp'"><x-ui.button wire:click="check" loading-target="check">Check target</x-ui.button></span>
                            </div>
                        </x-ui.field>
                        <p class="text-[12px] text-neutral-500 dark:text-fg-dim">Ports of the proxy now: {{ implode(', ', $ports) }}.</p>
                    </div>

                    @if ($checked !== null)
                        <div class="tfr-group grid gap-2" data-proxy-route-checked x-show="type() !== 'redirect'">
                            @forelse ($checked as $result)
                                <x-ui.notice variant="row" :tone="$result['up'] ? 'success' : 'warning'" :icon="$result['up'] ? 'check-circle' : 'alert-circle'"
                                    :title="$result['up'] ? $result['url'].' answers' : $result['url'].' does not answer'"
                                    :detail="$result['up'] ? 'Asked from inside the proxy container, as Traefik does.' : 'Nothing answered within 4 seconds from inside the proxy container. Check the address, the port and that it runs. You can save the route anyway.'" />
                            @empty
                                <x-ui.notice variant="row" tone="neutral" icon="info-circle" title="Nothing to check"
                                    detail="Add an address first, and press Enter. A UDP address cannot be checked: UDP has no connection to open." />
                            @endforelse
                        </div>
                    @endif
                </div>

                {{-- Domains --}}
                <div x-show="tab === 'domains'" x-cloak class="tfr-section">
                    <div class="tfr-group">
                        <x-ui.field label="Other hostnames" x-on:keydown.enter.stop helper="More hostnames that this route answers to, with the same options, for example an old domain. Press Enter after each one.">
                            <x-ui.tag-input id="proxy-route-aliases" wire:model="form.aliases" :value="$form['aliases'] ?? []" aria-label="Other hostnames" placeholder="files.example.com" />
                        </x-ui.field>
                        <x-forms.listbox id="form.www_redirect" label="www"
                            helper="Send www.&lt;hostname&gt; to the hostname with a permanent redirect; the path and the query stay. Point the DNS record of the www name to this server too."
                            :options="[['value' => false, 'label' => 'Leave www alone'], ['value' => true, 'label' => 'Send www to the hostname']]" />
                    </div>
                    <div class="tfr-group" x-show="$wire.form.protocol !== 'http'">
                        <p class="tfr-sub">Certificate</p>
                        <div class="tfr-row">
                            <x-forms.listbox id="form.resolver" label="Resolver" :options="$resolverOptions"
                                helper="The resolver that gets the certificate of the hostnames. None: Traefik uses a certificate that you gave it in a dynamic configuration file, or its default one." />
                            <x-forms.input id="form.tls_domain" label="One certificate for all subdomains of" placeholder="Only these hostnames"
                                helper="A domain such as example.com: Traefik gets one certificate for example.com and *.example.com. The resolver needs a DNS challenge (Proxy › Configuration › Wildcard certificates)." />
                        </div>
                        @if ($saved && ! TraefikRoutes::isStream($saved) && $saved['protocol'] !== 'http')
                            <p class="flex min-w-0 items-center gap-2 text-[12px]" data-proxy-route-coverage>
                                <span @class(['size-1.5 shrink-0 rounded-full', 'bg-success' => $certificate, 'bg-warning' => ! $certificate]) aria-hidden="true"></span>
                                <span class="truncate text-neutral-800 dark:text-fg">{{ $saved['host'] }}</span>
                                <span class="shrink-0 text-neutral-500 dark:text-fg-dim">{{ $certificate ? 'certificate '.$certificate['main_domain'].($certificate['expires_at'] ? ', until '.\Illuminate\Support\Carbon::parse($certificate['expires_at'])->toFormattedDateString() : '') : 'no certificate yet: Traefik asks for one at the first request' }}</span>
                            </p>
                        @endif
                    </div>
                </div>

                {{-- Paths --}}
                <div x-show="tab === 'paths'" x-cloak class="tfr-section">
                    <div class="tfr-group">
                        <x-ui.field label="Path rules" group helper="Requests whose path starts with the path of a rule go to its address; the rest goes to the addresses of the route. The longest match wins. A rule has the options of the route.">
                            <div class="grid gap-2" data-proxy-route-paths>
                                @if (($form['paths'] ?? []) === [])
                                    <p class="text-[13px] text-neutral-500 dark:text-fg-dim">No path rules: every path goes to the addresses of the route.</p>
                                @else
                                    <div class="hidden gap-3 text-[12px] text-neutral-500 sm:grid sm:grid-cols-[minmax(0,1fr)_minmax(0,1.5fr)_13rem_2rem] dark:text-fg-dim">
                                        <span>Path</span><span>Address</span><span>The address gets</span><span></span>
                                    </div>
                                @endif
                                @foreach ($form['paths'] ?? [] as $pathIndex => $pathRule)
                                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-[minmax(0,1fr)_minmax(0,1.5fr)_13rem_2rem] sm:items-start" wire:key="proxy-route-path-{{ $pathIndex }}">
                                        <x-forms.input id="form.paths.{{ $pathIndex }}.path" placeholder="/api" aria-label="Path of rule {{ $pathIndex + 1 }}" />
                                        <x-forms.input id="form.paths.{{ $pathIndex }}.target" placeholder="http://192.168.1.20:6001" aria-label="Address of rule {{ $pathIndex + 1 }}" />
                                        <x-forms.listbox id="form.paths.{{ $pathIndex }}.strip" aria-label="What the address of rule {{ $pathIndex + 1 }} gets"
                                            :options="[['value' => false, 'label' => 'The full path'], ['value' => true, 'label' => 'Without the path']]" />
                                        <x-ui.button variant="ghost" square danger :label="'Remove rule '.($pathIndex + 1)" tooltip="Remove" wire:click="removeRow('paths', {{ $pathIndex }})"><x-reicon name="trash" variant="duotone" class="size-3.5" /></x-ui.button>
                                    </div>
                                @endforeach
                                <div><x-ui.button size="sm" wire:click="addPath" :disabled="count($form['paths'] ?? []) >= TraefikRoutes::MAX_PATHS" data-proxy-route-add-path><x-reicon name="plus" variant="duotone" class="size-3.5" /> Add path</x-ui.button></div>
                            </div>
                        </x-ui.field>
                    </div>
                    <div class="tfr-group">
                        <div class="tfr-row">
                            <x-forms.input id="form.add_prefix" label="Put a path before each request" placeholder="Nothing"
                                helper="For an app that lives under a path: with /app, a request for /a.txt arrives at the address as /app/a.txt." />
                        </div>
                    </div>
                </div>

                {{-- Protection --}}
                <div x-show="tab === 'protection'" x-cloak class="tfr-section">
                    <div class="tfr-group f2b" x-show="! stream()">
                        <x-ui.field label="Who can open the route" group>
                            <div class="f2b-presets tfr-kinds">
                                @foreach (['everyone' => ['Everyone', 'No login.', 'globe'], 'password' => ['Password', 'The browser asks for a user and a password.', 'keys'], 'login' => ['Login service', 'Authentik, Authelia or your own (SSO).', 'shield-star']] as $accessKey => [$accessName, $accessLine, $accessIcon])
                                    <button type="button" class="f2b-preset" data-proxy-route-access="{{ $accessKey }}" x-on:click="$wire.access = '{{ $accessKey }}'"
                                        x-bind:aria-pressed="$wire.access === '{{ $accessKey }}' ? 'true' : 'false'">
                                        <span class="cxm f2b-tile" aria-hidden="true"><x-reicon :name="$accessIcon" variant="duotone" /></span>
                                        <span class="f2b-text"><b>{{ $accessName }}</b><span>{{ $accessLine }}</span></span>
                                        <span class="f2b-check" aria-hidden="true">{!! $check !!}</span>
                                    </button>
                                @endforeach
                            </div>
                        </x-ui.field>
                        <div x-show="$wire.access === 'password'" x-cloak>
                            <x-ui.field label="Users" group helper="Coolify keeps only a hash of a password and never shows it again.">
                                <div class="grid gap-2" data-proxy-route-users>
                                    @foreach ($users as $userIndex => $user)
                                        <div class="grid grid-cols-[minmax(0,1fr)_minmax(0,1fr)_2rem] items-start gap-3" wire:key="proxy-route-user-{{ $userIndex }}">
                                            <x-forms.input id="users.{{ $userIndex }}.name" placeholder="User name" aria-label="Name of user {{ $userIndex + 1 }}" />
                                            <x-forms.input type="password" id="users.{{ $userIndex }}.password" :placeholder="filled($user['hash'] ?? null) ? 'Saved. Type to replace it.' : 'Password'" aria-label="Password of user {{ $userIndex + 1 }}" />
                                            <x-ui.button variant="ghost" square danger :label="'Remove user '.($userIndex + 1)" tooltip="Remove" wire:click="removeRow('users', {{ $userIndex }})"><x-reicon name="trash" variant="duotone" class="size-3.5" /></x-ui.button>
                                        </div>
                                    @endforeach
                                    <div><x-ui.button size="sm" wire:click="addUser" data-proxy-route-add-user><x-reicon name="plus" variant="duotone" class="size-3.5" /> Add user</x-ui.button></div>
                                </div>
                            </x-ui.field>
                        </div>
                        <div class="grid gap-4" x-show="$wire.access === 'login'" x-cloak>
                            <x-forms.input id="form.auth_url" label="Address of the login service" placeholder="http://authelia:9091/api/authz/forward-auth"
                                helper="Traefik asks this address before each request (forward auth). A 2xx answer lets the request pass; any other answer goes to the visitor, for example a redirect to the login page." />
                            <div class="tfr-row">
                                <x-ui.field label="Headers for the app" x-on:keydown.enter.stop helper="Headers of the answer of the login service that the app gets, for example Remote-User or Remote-Email. Press Enter after each one.">
                                    <x-ui.tag-input id="proxy-route-auth-headers" wire:model="form.auth_headers" :value="$form['auth_headers'] ?? []" aria-label="Headers for the app" placeholder="Remote-User" />
                                </x-ui.field>
                                <x-forms.listbox id="form.auth_trust" label="Forwarded headers of the request" helper="Send the X-Forwarded-* headers of the request to the login service as they are. Only behind a proxy that you trust."
                                    :options="[['value' => false, 'label' => 'Set by Traefik'], ['value' => true, 'label' => 'Pass them on']]" />
                            </div>
                        </div>
                    </div>
                    <div class="tfr-group" x-show="type() !== 'udp'">
                        <x-ui.field label="Only from these addresses" x-on:keydown.enter.stop
                            :helper="'Only these addresses or networks can use the route, for example 203.0.113.5 or 10.0.0.0/8; the others get 403. Press Enter after each one. Empty: every address.'.($global['front'] !== 'none' ? ' Visitors come through '.($global['front'] === 'cloudflare' ? 'Cloudflare' : 'your load balancer').' (Proxy › Configuration): Coolify reads their real address.' : '')">
                            <x-ui.tag-input id="proxy-route-allow" wire:model="form.allow_ips" :value="$form['allow_ips'] ?? []" aria-label="Only from these addresses" placeholder="Add an address" />
                        </x-ui.field>
                    </div>
                    <div class="tfr-group" x-show="type() !== 'udp'">
                        <div x-show="! stream()">
                            @include('livewire.server.proxy.route-editor-preset', ['model' => 'form.rate_limit', 'label' => 'Requests a second from one visitor',
                                'helper' => 'More get 429; twice that is allowed for a short burst.'.($global['rate_limit'] ? ' Proxy › Configuration limits every visitor to '.$global['rate_limit'].' a second already; this limit can only be stricter.' : ''),
                                'presets' => [0 => 'No limit', 5 => '5', 20 => '20', 100 => '100'], 'unit' => 'a second', 'min' => 1, 'max' => 100000])
                        </div>
                        @include('livewire.server.proxy.route-editor-preset', ['model' => 'form.max_inflight', 'label' => 'At the same time',
                            'helper' => 'The most requests (TCP: connections) that the route handles at one moment; more wait or get 429. For a service that can do only a few things at once.',
                            'presets' => [0 => 'No limit', 10 => '10', 50 => '50', 200 => '200'], 'unit' => 'at once', 'min' => 1, 'max' => 1000000])
                    </div>
                    <p class="text-[13px] text-neutral-500 dark:text-fg-dim" x-show="type() === 'udp'" x-cloak>A UDP route has no access options: UDP has no connection to check.</p>
                </div>

                {{-- Load balancer: only with more than one address. --}}
                <div x-show="tab === 'balancer'" x-cloak class="tfr-section" data-proxy-route-balancer>
                    <div class="tfr-group f2b" x-show="type() === 'forward'">
                        <x-ui.field label="How Traefik picks an address" group>
                            <div class="f2b-presets tfr-strategies">
                                @foreach ($strategies as $strategyKey => [$strategyName, $strategyLine, $strategyIcon])
                                    <button type="button" class="f2b-preset" data-proxy-route-strategy="{{ $strategyKey }}" x-on:click="$wire.form.strategy = '{{ $strategyKey }}'"
                                        x-bind:aria-pressed="($wire.form.strategy || 'wrr') === '{{ $strategyKey }}' ? 'true' : 'false'">
                                        <span class="cxm f2b-tile" aria-hidden="true"><x-reicon :name="$strategyIcon" variant="duotone" /></span>
                                        <span class="f2b-text"><b>{{ $strategyName }}</b><span>{{ $strategyLine }}</span></span>
                                        <span class="f2b-check" aria-hidden="true">{!! $check !!}</span>
                                    </button>
                                @endforeach
                            </div>
                        </x-ui.field>
                    </div>
                    <div class="tfr-group">
                        <x-ui.field label="Weights" group
                            helper="An address with weight 2 gets twice the requests of an address with weight 1. 0: the address gets no requests (for example while you update it). Round robin and Same visitor use the weights.">
                            <div class="grid gap-2" data-proxy-route-weights>
                                <template x-for="(target, index) in ($wire.form.targets || [])" :key="'weight' + target">
                                    <div class="tfr-weight">
                                        <span class="cxm tfr-weight-mark" aria-hidden="true"><x-reicon name="servers" variant="duotone" /></span>
                                        <span class="tfr-weight-name" x-text="target" x-bind:title="target"></span>
                                        <span class="tfr-weight-bar" aria-hidden="true"><i x-bind:style="`width: ${share(index)}%`"></i></span>
                                        <span class="tfr-weight-share" x-text="share(index) + ' %'"></span>
                                        <div class="w-24"><x-ui.input type="number" min="0" max="1000" x-bind:value="weightOf(index)" x-on:input="setWeight(index, $event.target.value)" x-bind:aria-label="'Weight of ' + target" /></div>
                                    </div>
                                </template>
                            </div>
                        </x-ui.field>
                    </div>
                    <div class="tfr-group" x-show="type() === 'forward'">
                        <p class="tfr-sub">Keep a visitor on one address</p>
                        <div class="tfr-row">
                            <x-forms.listbox id="form.sticky" label="Sticky sessions"
                                helper="A cookie keeps a visitor on the same address, for apps that keep the login or a cart in memory. Off: each request can go to another address."
                                :options="[['value' => false, 'label' => 'Off'], ['value' => true, 'label' => 'On, with a cookie']]" />
                            <div x-show="$wire.form.sticky">
                                @include('livewire.server.proxy.route-editor-preset', ['model' => 'form.sticky_max_age', 'label' => 'Keep the cookie',
                                    'helper' => 'How long the visitor stays on the same address. Session: until the browser closes.', 'presets' => [0 => 'Session', 3600 => '1 hour', 86400 => '1 day', 2592000 => '30 days'], 'unit' => 'seconds', 'min' => 1, 'max' => 31536000])
                            </div>
                        </div>
                    </div>
                    <div class="tfr-group" x-show="type() === 'forward'">
                        <p class="tfr-sub">Take out an address that fails</p>
                        <div class="tfr-row">
                            @include('livewire.server.proxy.route-editor-preset', ['model' => 'form.passive_failures', 'label' => 'After failed requests',
                                'helper' => 'Traefik takes an address out when this many requests to it fail one after the other (no connection, or a 5xx answer), without a health check. Off: it keeps sending requests.',
                                'presets' => [0 => 'Off', 1 => '1', 3 => '3', 5 => '5'], 'unit' => 'requests', 'min' => 1, 'max' => 100])
                            <div x-show="Number($wire.form.passive_failures) > 0">
                                @include('livewire.server.proxy.route-editor-preset', ['model' => 'form.passive_window', 'label' => 'Within, and out for',
                                    'helper' => 'The failures must come within this time; then the address stays out for the same time.', 'presets' => [10 => '10 s', 30 => '30 s', 60 => '1 min'], 'unit' => 'seconds', 'min' => 1, 'max' => 3600])
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Reliability --}}
                <div x-show="tab === 'reliability'" x-cloak class="tfr-section">
                    <div class="tfr-group">
                        <p class="tfr-sub">Health check</p>
                        <div class="tfr-row">
                            <x-forms.input id="form.health_path" label="Path" placeholder="No health check"
                                helper="For example /health. Traefik asks each address for it and sends requests only to the ones that answer. Empty: no check." />
                            <x-forms.input type="number" id="form.health_interval" label="Every (s)" min="1" max="3600" helper="How often Traefik asks." />
                            <x-forms.input type="number" id="form.health_status" label="Healthy answer" min="0" max="599" placeholder="2xx or 3xx" helper="The status that counts as healthy, for example 200. 0: any 2xx or 3xx." />
                        </div>
                        <x-forms.input id="form.fallback" label="When every address is down, send to" placeholder="Nothing: visitors get 503"
                            helper="A fallback address, for example a status page or a copy of the app on another server. It needs a health check path." />
                    </div>
                    <div class="tfr-group">
                        <p class="tfr-sub">Failures</p>
                        <div class="tfr-row">
                            <x-forms.input type="number" id="form.retry" label="Try again" min="0" max="10" helper="How many more times Traefik tries (on the next address) when an address does not accept the connection. 0: no retry." />
                            <x-forms.listbox id="form.circuit_breaker" label="When many requests fail"
                                helper="Pause: while more than 30 % of the requests fail (no connection, or a 5xx answer), Traefik answers 503 at once for a moment, so a broken app can recover."
                                :options="[['value' => false, 'label' => 'Keep sending requests'], ['value' => true, 'label' => 'Pause for a moment']]" />
                        </div>
                    </div>
                </div>

                {{-- Limits --}}
                <div x-show="tab === 'limits'" x-cloak class="tfr-section">
                    <div class="tfr-group">
                        <p class="tfr-sub">Uploads</p>
                        @include('livewire.server.proxy.route-editor-preset', ['model' => 'form.max_body_mb', 'label' => 'Largest upload',
                            'helper' => 'A larger request body gets 413.', 'presets' => [0 => 'No limit', 10 => '10 MB', 100 => '100 MB', 1024 => '1 GB'], 'unit' => 'MB', 'min' => 1, 'max' => 102400])
                        <x-forms.listbox id="form.buffer" label="How uploads reach the address"
                            helper="Read first: Traefik takes the whole upload, then sends it on, so a slow visitor does not hold the app. Stream: the upload goes to the address as it arrives."
                            :options="[['value' => false, 'label' => 'Stream to the address'], ['value' => true, 'label' => 'Read first, then send']]" />
                    </div>
                    <div class="tfr-group">
                        <p class="tfr-sub">Waiting</p>
                        @include('livewire.server.proxy.route-editor-preset', ['model' => 'form.response_timeout', 'label' => 'Wait for an answer',
                            'helper' => 'How long Traefik waits for the first answer of the address; then the visitor gets 504.', 'presets' => [0 => 'No limit', 60 => '1 min', 300 => '5 min', 3600 => '1 hour'], 'unit' => 'seconds', 'min' => 1, 'max' => 86400])
                        @include('livewire.server.proxy.route-editor-preset', ['model' => 'form.connect_timeout', 'label' => 'Wait for a connection',
                            'helper' => 'How long Traefik tries to reach an address. Short: a stopped app fails fast.', 'presets' => [5 => '5 s', 10 => '10 s', 30 => '30 s (default)'], 'unit' => 'seconds', 'min' => 1, 'max' => 300])
                    </div>
                </div>

                {{-- Headers --}}
                <div x-show="tab === 'headers'" x-cloak class="tfr-section">
                    <div class="tfr-group">
                        <div class="tfr-row">
                            @if ($global['compress'])
                                <x-ui.field label="Compression"><p class="tfr-on">On for every request (Proxy › Configuration)</p></x-ui.field>
                            @else
                                <x-forms.listbox id="form.compress" label="Compression" helper="Smaller answers: gzip, Brotli or Zstandard, as the browser asks. Leave it off when the app compresses itself."
                                    :options="[['value' => false, 'label' => 'As the app sends them'], ['value' => true, 'label' => 'Compress the answers']]" />
                            @endif
                            @if ($global['security_headers'])
                                <x-ui.field label="Security headers"><p class="tfr-on">On for every request (Proxy › Configuration)</p></x-ui.field>
                            @else
                                <x-forms.listbox id="form.security_headers" label="Security headers" helper="HSTS for a year, no MIME sniffing, no framing by other sites, a strict referrer."
                                    :options="[['value' => false, 'label' => 'As the app sends them'], ['value' => true, 'label' => 'Add them']]" />
                            @endif
                        </div>
                    </div>
                    <div class="tfr-group">
                        <p class="tfr-sub">CORS</p>
                        <x-ui.field label="Sites that can call this route" x-on:keydown.enter.stop helper="Origins whose pages can call this hostname from the browser, for example https://app.example.com, or * for every site. Traefik answers the CORS checks itself. Press Enter after each one. Empty: no CORS headers.">
                            <x-ui.tag-input id="proxy-route-cors" wire:model="form.cors_origins" :value="$form['cors_origins'] ?? []" aria-label="Sites that can call this route" placeholder="https://app.example.com" />
                        </x-ui.field>
                        <div class="tfr-row" x-show="($wire.form.cors_origins || []).length">
                            <x-ui.field label="Methods" x-on:keydown.enter.stop helper="GET, HEAD, POST, PUT, PATCH, DELETE, OPTIONS. Empty: all but HEAD.">
                                <x-ui.tag-input id="proxy-route-cors-methods" wire:model="form.cors_methods" :value="$form['cors_methods'] ?? []" aria-label="Methods" placeholder="GET" />
                            </x-ui.field>
                            <x-forms.listbox id="form.cors_credentials" label="Cookies and login" helper="Allow: those sites can send the cookies and the login of the visitor. Not with the origin *."
                                :options="[['value' => false, 'label' => 'Do not send'], ['value' => true, 'label' => 'Allow']]" />
                        </div>
                    </div>
                    <div class="tfr-group">
                        <p class="tfr-sub">Your own headers</p>
                        @foreach (['request_headers' => ['To the app', 'Added to each request before it reaches the address. An empty value removes the header.', 'X-Api-Key'], 'response_headers' => ['To the visitor', 'Added to each answer before it reaches the visitor. An empty value removes the header.', 'X-Frame-Options']] as $headerKind => [$headerLabel, $headerHelp, $headerExample])
                            <x-ui.field :label="$headerLabel" group :helper="$headerHelp">
                                <div class="grid gap-2" data-proxy-route-headers="{{ $headerKind }}">
                                    @foreach ($form[$headerKind] ?? [] as $headerIndex => $header)
                                        <div class="grid grid-cols-[minmax(0,1fr)_minmax(0,1.2fr)_2rem] items-start gap-3" wire:key="proxy-route-{{ $headerKind }}-{{ $headerIndex }}">
                                            <x-forms.input id="form.{{ $headerKind }}.{{ $headerIndex }}.name" :placeholder="$headerExample" aria-label="Header name" />
                                            <x-forms.input id="form.{{ $headerKind }}.{{ $headerIndex }}.value" placeholder="Value" aria-label="Header value" />
                                            <x-ui.button variant="ghost" square danger label="Remove this header" tooltip="Remove" wire:click="removeRow('{{ $headerKind }}', {{ $headerIndex }})"><x-reicon name="trash" variant="duotone" class="size-3.5" /></x-ui.button>
                                        </div>
                                    @endforeach
                                    <div><x-ui.button size="sm" wire:click="addHeader('{{ $headerKind }}')"><x-reicon name="plus" variant="duotone" class="size-3.5" /> Add header</x-ui.button></div>
                                </div>
                            </x-ui.field>
                        @endforeach
                    </div>
                </div>

                {{-- Advanced --}}
                <div x-show="tab === 'advanced'" x-cloak class="tfr-section">
                    <div class="tfr-group" x-show="type() === 'forward'">
                        <div class="tfr-row">
                            <x-forms.listbox id="form.pass_host" label="Host header for the address"
                                helper="Most apps need the hostname of the visitor. Use the host of the address for a service that answers only to its own name."
                                :options="[['value' => true, 'label' => 'The hostname of the visitor'], ['value' => false, 'label' => 'The host of the address']]" />
                            <x-forms.listbox id="form.flush" label="Answers"
                                helper="Send at once: for live streams and server-sent events, Traefik passes each part of an answer as it arrives."
                                :options="[['value' => false, 'label' => 'Collect, then send'], ['value' => true, 'label' => 'Send each part at once']]" />
                        </div>
                    </div>
                    <div class="tfr-group" x-show="type() === 'forward'">
                        <p class="tfr-sub">An https:// address</p>
                        <div class="tfr-row">
                            <x-forms.listbox id="form.insecure" label="Its certificate"
                                helper="A device or an internal app often has a self-signed certificate. Traefik refuses it unless you accept any certificate."
                                :options="[['value' => false, 'label' => 'Check it'], ['value' => true, 'label' => 'Accept any certificate']]" />
                            <x-forms.input id="form.server_name" label="Name in its certificate" placeholder="The host of the address"
                                helper="For an address that you reach by IP: the name in its certificate (SNI), for example nas.lan." />
                            <x-forms.listbox id="form.http2" label="Protocol to it" helper="HTTP/1.1 only: for an old device that fails with HTTP/2."
                                :options="[['value' => true, 'label' => 'HTTP/2 when it can'], ['value' => false, 'label' => 'HTTP/1.1 only']]" />
                        </div>
                    </div>
                    <div class="tfr-group">
                        <p class="tfr-sub">Routing</p>
                        <div class="tfr-row">
                            <x-forms.input type="number" id="form.priority" label="Priority" min="0" max="100000"
                                helper="When two routes match a request, the higher priority wins. 0: Traefik decides (the longer rule wins)." />
                            <x-forms.input id="form.tls_options" label="TLS options" placeholder="Default"
                                helper="The name of TLS options from a dynamic configuration file, for example modern@file." />
                        </div>
                        <x-forms.input id="form.rule_extra" label="One more condition" placeholder="Method(`GET`) || Method(`HEAD`)"
                            helper="In the rule language of Traefik, added with AND. Examples: Method(`POST`), Header(`X-Api`, `1`), ClientIP(`10.0.0.0/8`), Query(`debug`, `1`), !PathPrefix(`/admin`)." />
                        <div class="tfr-row">
                            <x-ui.field label="Your own middlewares" x-on:keydown.enter.stop helper="Middlewares that exist already, for example my-auth@file from a dynamic configuration file, or a plugin. They run after the options of this form. Press Enter after each one.">
                                <x-ui.tag-input id="proxy-route-middlewares" wire:model="form.middlewares" :value="$form['middlewares'] ?? []" aria-label="Your own middlewares" placeholder="my-auth@file" />
                            </x-ui.field>
                            <x-ui.field label="Entry points" x-on:keydown.enter.stop helper="Empty: the web ports (http and https). To serve the route on a port of Proxy › Configuration, type the name of its entry point. Press Enter after each one.">
                                <x-ui.tag-input id="proxy-route-entry-points" wire:model="form.entry_points" :value="$form['entry_points'] ?? []" aria-label="Entry points" placeholder="http and https" />
                            </x-ui.field>
                        </div>
                    </div>
                </div>

                {{-- Flow preview: as the Route check of a server (partials/connection-route.blade.php, .rc*). --}}
                <div x-show="tab === 'flow'" x-cloak class="tfr-section" data-proxy-route-flow>
                    @include('livewire.server.proxy.flow-circuit')
                </div>

                {{-- Configuration --}}
                <div x-show="tab === 'config'" x-cloak class="tfr-section">
                    @if ($preview === '')
                        <p class="text-[13px] text-neutral-500 dark:text-fg-dim">A field is not right yet: the other sections show which one when you save. Here is the configuration then.</p>
                    @else
                        <p class="text-[12.5px] text-neutral-500 dark:text-fg-dim">
                            From the form as it is now{{ $savedPreview !== '' && $savedPreview !== $preview ? ', not saved yet' : '' }}{{ ($form['enabled'] ?? true) ? '' : ' (the route is off: this is not in the file now)' }}. Read-only: change the route with the other sections.
                        </p>
                        <x-ui.code.block language="yaml" :title="'dynamic/'.TraefikRoutes::FILE" :code="$preview" />
                    @endif
                </div>
            </div>
        @endif

        <x-slot:footer>
            <x-ui.button x-on:click="open = false">Cancel</x-ui.button>
            <x-ui.button variant="primary" wire:click="save" loading-target="save" data-proxy-route-save>{{ $routeId ? 'Save' : 'Create route' }}</x-ui.button>
        </x-slot:footer>
    </x-ui.dialog>
</div>
