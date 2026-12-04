{{-- Proxy › Configuration for Traefik (Livewire\Server\Proxy\TraefikConfiguration, App\Support\TraefikFeatures), in the
     layout of the Connection page (.cx-page of livewire/server/proxy.blade.php, with "Proxy type" above this part):
     left "Traefik configuration" (the fields that every server has; the floating bar saves them) and "Traefik features"
     (what is on or added, one block for each kind; "Add features" opens the dialog with every feature); right "Request
     flow" (traefik/flow: the way of a request with the saved settings, drawn as the Route check). One more dialog holds
     the form of a feature. The root is display: contents: its two parts are columns of the page grid. --}}
@use('App\Support\TraefikDnsProviders')
@use('App\Support\TraefikFeatures')
@use('App\Support\TraefikSettings')
@use('Illuminate\Support\Js')
@php
    $locked = ! $canUpdate;
    // The thing behind the open dialog: the one to show ("details"), or the one that the form changes.
    $currentId = match (true) {
        $editing === 'details' => $form['id'] ?? '',
        $editingKey !== null => $editing.':'.$editingKey,
        $editingIndex !== null => $editing.':'.$editingIndex,
        default => $editing,
    };
    $current = collect($rows)->firstWhere('id', $currentId);
    // A form that changes a row of a list (not a new one): Save, and the name of the row as its title.
    $changing = $current !== null && in_array($editing, ['port', 'flag', 'volume', 'publish', 'plugin'], true);
    $dialogs = [
        'details' => [$current['name'] ?? '', $current['value'] ?? ''],
        'ownproxy' => ['My own load balancer in front', 'Traefik takes the visitor address only from these addresses. From any other address it ignores the header, so a visitor cannot fake it.'],
        'port' => ['Another port', 'Traefik listens on the port and sends the traffic to the resource whose labels name it.'],
        'certificates' => [$editingIndex === null ? 'Another certificate authority' : 'Certificate resolver '.($current['name'] ?? ''), 'Who gives the certificates, and how Traefik proves that a domain is yours.'],
        'ratelimit' => ['Rate limit', 'The most requests a second that one visitor can send to your domains. More get the answer 429.'],
        'web' => [($editingKey === 'https' ? 'HTTPS' : 'HTTP').' port', 'The port of the server for '.($editingKey === 'https' ? 'https://' : 'http://').'. Inside Traefik it stays '.($editingKey === 'https' ? '443' : '80').'. Change it only when another program needs the port.'],
        'tls' => ['TLS versions', 'The versions of TLS that Traefik accepts for HTTPS. A browser that has none of them cannot connect.'],
        'hsts' => ['HSTS', 'Traefik tells browsers to use only https:// for your domains. A browser keeps this for the time you choose, also when you turn it off.'],
        'headers' => ['Security headers', 'Traefik adds these headers to every answer of every domain. A header without a value is removed from the answers.'],
        'buffering' => ['Buffers & limits', 'Empty: the default of Traefik.'],
        'timeouts' => ['Timeouts', 'Empty: the default of Traefik. Write a time as 30s, 5m or 1h.'],
        'plugin' => ['Plugin', 'Traefik downloads the plugin when it starts. Then use it as a middleware in a dynamic configuration file or in container labels.'],
        'flag' => ['Any Traefik option', 'A static option of Traefik as a start flag. Coolify adds it to the command as it is.'],
        'volume' => ['Folder or file', 'A folder or file of the server that Traefik can read.'],
        'dashboard' => ['Traefik dashboard', "Traefik's own page with its routers, services and middlewares. Only a user with the password can open it."],
        'publish' => ['Published port', 'A port of the Traefik container that the server publishes. For a port that takes traffic, use Another port.'],
        'env' => ['Environment variables', 'For a DNS provider or a plugin. Coolify keeps them encrypted.'],
        'page' => [TraefikFeatures::PAGES[$editingKey ?? ''][2] ?? '', TraefikFeatures::PAGES[$editingKey ?? ''][5] ?? ''],
    ];
    [$dialogTitle, $dialogText] = $dialogs[$editing] ?? ['', ''];
    if ($changing) {
        $dialogTitle = $current['name'];
    }
    $facts = $editing === 'details' && $current ? TraefikFeatures::facts($current['feature'], $saved) : null;
    $challenges = [
        'http' => ['HTTP-01', 'Over port 80. Works for most servers.', 'globe'],
        'tls' => ['TLS-ALPN-01', 'Over port 443, when port 80 is closed.', 'lock'],
        'dns' => ['DNS-01', 'A DNS record. For wildcards or a private server.', 'shield-star'],
    ];
    $galleryGroups = collect(TraefikFeatures::GALLERY)->map(fn ($group, $key) => ['key' => $key, 'name' => $group[0], 'icon' => $group[1], 'count' => collect($gallery)->where('group', $key)->count()])->when($mode !== 'managed', fn ($groups) => $groups->where('count', '>', 0))->values();
@endphp
<div class="contents" data-traefik-configuration
    x-data="{
        norm(value) { return JSON.stringify(value, (key, v) => v === null || v === '' ? '' : (typeof v === 'number' || typeof v === 'boolean' ? String(v) : v)) },
        dirty() { return this.norm($wire.settings) !== this.norm($wire.saved) },
    }"
    x-on:traefik-added.window="$nextTick(() => { const card = [...$el.querySelectorAll('[data-traefik-box]')].find((el) => el.dataset.traefikBox === $event.detail.id); if (! card) return; card.classList.add('tff-new'); card.scrollIntoView({ block: 'nearest', behavior: 'smooth' }); setTimeout(() => card.classList.remove('tff-new'), 1800) })">
    @if ($mode !== 'managed')
        <div class="application-settings-form cx-main flex min-w-0 flex-col gap-6">
            <x-ui.section id="server-proxy-traefik-section" title="Traefik configuration" info="What Traefik does on this server: the version, the ports, the certificates and the protection.">
                <x-ui.notice variant="row" tone="accent" icon="edit" title="You manage docker-compose.yml yourself"
                    detail="The Traefik settings are off while you edit the file by hand. The error and maintenance pages still work. To use the rest again, set File management to Managed by Coolify." data-traefik-manual>
                    <x-slot:action>
                        <x-ui.button size="sm" :href="route('server.proxy.config', ['server_uuid' => $server->uuid]).'#server-proxy-static-section'" navigate>Open Config Files <x-reicon name="arrow-right" class="size-3.5" /></x-ui.button>
                    </x-slot:action>
                </x-ui.notice>
            </x-ui.section>
            @include('livewire.server.proxy.traefik.features')
        </div>
    @else
        <div class="application-settings-form cx-main flex min-w-0 flex-col gap-6">
            @unless ($locked)
                <x-unsaved-bar action="apply" dirty="dirty()" />
            @endunless

            {{-- a. The values that every server has, as "Direct configuration" of the Connection page: two columns, the
                 right one shared by two short fields. --}}
            <x-ui.section id="server-proxy-traefik-section" title="Traefik configuration"
                info="The version of Traefik and what Traefik writes in its own log. The web ports are in Traefik features › Ports. The proxy uses a change after a restart.">
                <div class="grid gap-4 sm:grid-cols-2" data-traefik-fields>
                    @foreach (array_keys($fields) as $fieldName)
                        @include('livewire.server.proxy.traefik.field', ['name' => $fieldName])
                    @endforeach
                </div>
            </x-ui.section>

            @include('livewire.server.proxy.traefik.features')
        </div>

        {{-- c. The flow of a request, as the Route check of the Connection page. --}}
        <aside class="cx-aside">
            {{-- The flow the proxy runs with; when a restart waits, a switch shows the flow after the restart. --}}
            <x-ui.section id="server-proxy-traefik-flow" title="Request flow"
                info="The way of a request through Traefik, from the visitor to your resources, with the settings the proxy runs with. When you saved changes that wait for a restart, switch to After restart to see them. The info icon of a step says what it does.">
                <div class="grid gap-4" x-data="{ flow: 'running' }" wire:key="traefik-flows-{{ md5(json_encode(array_keys($flows))) }}" data-traefik-flows>
                    @if (isset($flows['next']))
                        <x-ui.segmented aria-label="Which settings" x-model="flow" size="sm" class="tfw-switch"
                            :options="[['value' => 'running', 'label' => 'Running now'], ['value' => 'next', 'label' => 'After restart']]" data-traefik-flow-switch />
                    @endif
                    @foreach ($flows as $flowKey => $flowData)
                        <div x-show="flow === '{{ $flowKey }}'" @if ($flowKey !== 'running') x-cloak @endif>
                            @include('livewire.server.proxy.traefik.flow', ['flowKey' => $flowKey, 'flowData' => $flowData])
                        </div>
                    @endforeach
                </div>
            </x-ui.section>
        </aside>
    @endif

        {{-- d. "Add features": every feature as a card, by category, as an integrations page. A card that asks for
             values opens its form; the others turn on at once. --}}
        @unless ($locked)
            <div class="contents" x-data="{
                    group: '', q: '', show: 'new', busy: null,
                    cards: @js(collect($gallery)->map(fn ($card) => ['group' => $card['group'], 'text' => $card['text'], 'on' => $card['on']])->all()),
                    count(group) { return this.cards.filter((card) => card.group === group && (this.show === 'all' || ! card.on)).length },
                    names: @js(collect(TraefikFeatures::GALLERY)->map(fn ($group) => $group[0])->all()),
                    hit(index) { const card = this.cards[index]; const words = this.q.toLowerCase().trim().split(/\s+/).filter(Boolean); return (this.show === 'all' || ! card.on) && (this.group === '' || this.q.trim() !== '' || card.group === this.group) && words.every((word) => card.text.includes(word)) },
                    get none() { return ! this.cards.some((card, index) => this.hit(index)) },
                }" x-init="$watch('$wire.catalog', (open) => { busy = null; if (open) { q = ''; group = ''; show = 'new' } })" x-on:traefik-added.window="busy = null" x-on:error.window="busy = null" x-on:success.window="busy = null">
                <x-ui.dialog size="xl" panel-class="max-w-[56rem]! tfg-panel" wire-open="catalog" flush data-traefik-gallery>
                    <x-slot:nav>
                        <p class="ui-dialog-nav-title">Add features<small>What Traefik can do on this server</small></p>
                        <x-ui.dialog.nav-item icon="layers" label="All features" active="group === '' && q.trim() === ''" x-on:click="group = ''; q = ''" data-traefik-gallery-group="" />
                        @foreach ($galleryGroups as $galleryGroup)
                            <x-ui.dialog.nav-item :icon="$galleryGroup['icon']" :label="$galleryGroup['name']" active="group === '{{ $galleryGroup['key'] }}' && q.trim() === ''" x-on:click="group = '{{ $galleryGroup['key'] }}'; q = ''"
                                data-traefik-gallery-group="{{ $galleryGroup['key'] }}"><span class="tfg-count" x-text="count('{{ $galleryGroup['key'] }}')">{{ $galleryGroup['count'] }}</span></x-ui.dialog.nav-item>
                        @endforeach
                    </x-slot:nav>
                    <x-slot:header>
                        <h3 class="ui-dialog-title" x-text="q.trim() !== '' ? 'Search' : (group === '' ? 'All features' : names[group])">All features</h3>
                        <p class="ui-dialog-description">A feature with a plus turns on at once. The others ask for a few values first.</p>
                    </x-slot:header>
                    <div class="tfg" x-on:keydown.enter.stop>
                        <div class="tfg-bar">
                            <div class="min-w-0 flex-1"><x-table.search placeholder="Search: wildcard, postgres, plugin…" x-model="q" maxlength="60" data-traefik-search /></div>
                            <x-ui.segmented aria-label="Show" x-model="show" :options="[['value' => 'new', 'label' => 'Can be added'], ['value' => 'all', 'label' => 'All']]" data-traefik-gallery-show />
                        </div>
                        <div class="tfg-scroll">
                            <div class="tfg-grid">
                                @foreach ($gallery as $card)
                                    <button type="button" class="tfg-card" wire:key="traefik-gallery-{{ $card['key'] }}" x-show="hit({{ $loop->index }})" data-traefik-add="{{ $card['key'] }}"
                                        @if ($card['on']) data-on disabled @elseif ($card['disabled']) data-unavailable disabled title="{{ $card['disabled'] }}" @else wire:click="add('{{ $card['key'] }}')" wire:loading.attr="disabled" wire:target="add" x-on:click="busy = '{{ $card['key'] }}'" :data-busy="busy === '{{ $card['key'] }}' ? '' : null" @endif>
                                        <span class="tfg-top">
                                            <span class="cxm tfg-icon" aria-hidden="true">@include('livewire.server.proxy.traefik-feature-icon', ['icon' => $card['icon'], 'logo' => $card['logo']])</span>
                                            @if ($card['on'])
                                                <x-ui.badge variant="tag" dot tone="success" class="tfg-added">Added</x-ui.badge>
                                            @elseif (! $card['disabled'])
                                                <span class="tfg-state" aria-hidden="true"><x-reicon :name="$card['form'] ? 'arrow-right' : 'plus'" class="size-3.5 tfg-go" />
                                                    <svg class="tfg-spin size-3.5 animate-spin" viewBox="0 0 24 24" fill="none"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path></svg></span>
                                            @endif
                                        </span>
                                        <b>{{ $card['name'] }}</b>
                                        <span class="tfg-line">{{ $card['disabled'] ?? $card['line'] }}</span>
                                    </button>
                                @endforeach
                            </div>
                            <div class="tfg-none" x-show="none" x-cloak data-traefik-none>
                                <p x-show="q.trim() !== ''">Nothing matches <b x-text="q.trim()"></b>. Traefik has an option for almost everything: add it as a start option.</p>
                                <p x-show="q.trim() === ''">Everything here is on already. <button type="button" class="underline" x-on:click="show = 'all'">Show all</button></p>
                                @if ($mode === 'managed')
                                    <x-ui.button size="sm" wire:click="add('flag')">Add any Traefik option <x-reicon name="arrow-right" class="size-3.5" /></x-ui.button>
                                @endif
                            </div>
                        </div>
                    </div>
                </x-ui.dialog>
            </div>
        @endunless

        {{-- The form of a thing that you add, or how to use an added port. --}}
        <x-ui.dialog size="md" :panel-class="'tfd-panel '.($editing === 'page' ? 'max-w-[56rem]!' : 'max-w-[36rem]!')" wire-open="dialog" :title="$dialogTitle" :description="$dialogText" data-traefik-dialog>
            @if ($dialog)
                <div class="grid gap-4" wire:key="traefik-form-{{ $editing }}-{{ $editingKey ?? $editingIndex ?? ($form['id'] ?? 'new') }}" x-on:keydown.enter.stop>
                    @switch($editing)
                        @case('details')
                            @if ($current && $current['details'])
                                @include('livewire.server.proxy.traefik.labels', ['labels' => $current['details']])
                            @elseif ($current)
                                {{-- The page that reads it ("Proxy › Requests") is a link in the line. --}}
                                @php [$lineBefore, $lineAfter] = array_pad(explode($facts['link'][0] ?? "\0", TraefikFeatures::catalog()[$current['feature']][4] ?? '', 2), 2, null); @endphp
                                <p class="text-[13px] text-neutral-600 dark:text-fg-dim">{{ $lineBefore }}@if ($lineAfter !== null)<a class="font-medium text-neutral-800 underline underline-offset-2 dark:text-fg" href="{{ route($facts['link'][1], ['server_uuid' => $server->uuid]) }}" wire:navigate>{{ $facts['link'][0] }}</a>{{ $lineAfter }}@endif</p>
                                @if ($facts)
                                    <dl class="tfd-facts" data-traefik-facts>
                                        @foreach ($facts['rows'] as [$factLabel, $factValue])
                                            <div><dt>{{ $factLabel }}</dt><dd @class(['font-mono text-[12px]' => $facts['code'] ?? false])>{{ $factValue }}</dd></div>
                                        @endforeach
                                    </dl>
                                    @isset($facts['note'])
                                        <p class="text-[12.5px] text-neutral-500 dark:text-fg-dim">{{ $facts['note'] }}</p>
                                    @endisset
                                @endif
                            @endif
                            @break

                        @case('page')
                            @if ($pageNote)
                                <x-ui.notice variant="row" tone="warning" icon="alert-circle" :title="$pageNote[0]" :detail="$pageNote[1]" data-traefik-page-note>
                                    @if ($pageNote[2])
                                        <x-slot:action>
                                            <x-ui.button size="sm" :href="route('server.proxy.routing', ['server_uuid' => $server->uuid])" navigate>Open Routing <x-reicon name="arrow-right" variant="duotone" class="size-3.5" /></x-ui.button>
                                        </x-slot:action>
                                    @endif
                                </x-ui.notice>
                            @endif
                            @php $pageFile = TraefikFeatures::PAGES[$editingKey][0]; @endphp
                            <x-ui.files :files="[$pageFile => (string) ($form['html'] ?? '')]" :root="$pageRoot" :open="$pageFile" :tree="false" editable model="form.html" data-traefik-page-editor />
                            @if (array_key_exists($pageFile, \App\Models\Server::PROXY_PAGE_DEFAULT_HEADERS))
                                <x-ui.field label="Response headers" group>
                                    <div class="grid gap-2" data-traefik-page-headers>
                                        @include('livewire.server.proxy.traefik.header-rows')
                                    </div>
                                </x-ui.field>
                            @endif
                            @break

                        @case('ratelimit')
                            <div class="f2b">
                                <div class="f2b-presets tfc-rates" role="radiogroup" aria-label="Preset">
                                    @foreach (\App\Livewire\Server\Proxy\TraefikConfiguration::RATE_PRESETS as $presetKey => [$presetName, $presetLine, $presetIcon, $presetAverage, $presetBurst])
                                        <button type="button" class="f2b-preset" data-traefik-rate="{{ $presetKey }}" wire:click="$set('form.preset', '{{ $presetKey }}')"
                                            aria-pressed="{{ ($form['preset'] ?? 'normal') === $presetKey ? 'true' : 'false' }}">
                                            <span class="cxm f2b-tile" aria-hidden="true"><x-reicon :name="$presetIcon" variant="duotone" /></span>
                                            <span class="f2b-text"><b>{{ $presetName }}</b><span>{{ $presetAverage ? $presetAverage.' a second, bursts of '.$presetBurst : $presetLine }}</span></span>
                                            <span class="f2b-check" aria-hidden="true"><svg viewBox="0 0 12 12" fill="none"><path d="m2.6 6.2 2.2 2.2 4.6-4.8" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
                                        </button>
                                    @endforeach
                                </div>
                            </div>
                            @if (($form['preset'] ?? 'normal') === 'custom')
                                <div class="grid gap-4 sm:grid-cols-2">
                                    <x-forms.input type="number" id="form.average" label="Requests a second" min="1" max="100000" helper="For one visitor (one address), on average." />
                                    <x-forms.input type="number" id="form.burst" label="Burst" min="1" helper="How many requests one visitor can send at once before the limit acts." />
                                </div>
                            @endif
                            @break

                        @case('web')
                            <div class="grid gap-4 sm:grid-cols-2">
                                <x-forms.input type="number" id="form.host" label="Port of the server" min="1" max="65535" :placeholder="$editingKey === 'https' ? '443' : '80'" />
                            </div>
                            @break

                        @case('tls')
                            @php $tlsOptions = [['value' => '1.0', 'label' => 'TLS 1.0'], ['value' => '1.1', 'label' => 'TLS 1.1'], ['value' => '1.2', 'label' => 'TLS 1.2'], ['value' => '1.3', 'label' => 'TLS 1.3']]; @endphp
                            <div class="grid gap-4 sm:grid-cols-2">
                                <x-forms.listbox id="form.min" label="Oldest version" :options="$tlsOptions" helper="TLS 1.2 works for every browser of the last ten years. 1.0 and 1.1 are not safe: only for very old devices." />
                                <x-forms.listbox id="form.max" label="Newest version" :options="array_slice($tlsOptions, 2)" />
                            </div>
                            @break

                        @case('hsts')
                            @php $onOff = [['value' => 'on', 'label' => 'Yes'], ['value' => 'off', 'label' => 'No']]; @endphp
                            <div class="grid gap-4 sm:grid-cols-3">
                                <x-forms.listbox id="form.max_age" label="Browsers keep it for" :options="[['value' => '86400', 'label' => '1 day'], ['value' => '2592000', 'label' => '1 month'], ['value' => '15552000', 'label' => '6 months'], ['value' => '31536000', 'label' => '1 year'], ['value' => '63072000', 'label' => '2 years']]"
                                    helper="Start short when you test. Preload needs 1 year or more." />
                                <x-forms.listbox id="form.subdomains" label="Also subdomains" :options="$onOff" helper="Every subdomain must have HTTPS then." />
                                <x-forms.listbox id="form.preload" label="Preload" :options="$onOff" helper="Lets you put your domain on the preload list of browsers (hstspreload.org). Hard to undo." />
                            </div>
                            @break

                        @case('headers')
                            <div class="grid gap-2" data-traefik-headers>
                                @include('livewire.server.proxy.traefik.header-rows')
                            </div>
                            @php $usedHeaders = array_map('strtolower', array_column($form['rows'] ?? [], 'name')); @endphp
                            <x-ui.field label="Often used" group>
                                <div class="tfc-presets">
                                    @foreach (TraefikFeatures::COMMON_HEADERS as $headerName => $headerValue)
                                        @unless (in_array(strtolower($headerName), $usedHeaders, true))
                                            <button type="button" class="button tfc-preset" wire:click="addHeader('{{ $headerName }}')" title="{{ $headerValue === '' ? 'Removes the header from the answers' : $headerValue }}">{{ $headerValue === '' ? 'Hide '.$headerName : $headerName }}</button>
                                        @endunless
                                    @endforeach
                                </div>
                            </x-ui.field>
                            @break

                        @case('buffering')
                            <div class="grid gap-4 sm:grid-cols-3">
                                <x-forms.input type="number" id="form.max_body_mb" label="Largest upload (MB)" placeholder="No limit" min="1" helper="A larger request gets the answer 413. Traefik then reads every request and answer fully before it sends it on: streamed answers (Server-Sent Events, live downloads) wait until they are complete." />
                                <x-forms.input type="number" id="form.max_header_kb" label="Largest headers (KB)" placeholder="1024" min="1" helper="Request headers and cookies together. Larger gets the answer 431." />
                                <x-forms.input type="number" id="form.h2_streams" label="HTTP/2 streams" placeholder="250" min="1" helper="Requests at once on one HTTP/2 connection of a browser." />
                            </div>
                            @break

                        @case('ownproxy')
                            <x-ui.field label="Addresses of the load balancer" helper="An address or a network, for example 203.0.113.5 or 10.0.0.0/8. Press Enter after each one.">
                                <x-ui.tag-input id="traefik-trusted-ips" wire:model="form.trusted_ips" :value="$form['trusted_ips'] ?? []" aria-label="Addresses of the load balancer" placeholder="Add an address" />
                            </x-ui.field>
                            <div class="tfr-row">
                                <x-forms.listbox id="form.proxy_protocol" label="It sends the visitor address"
                                helper="Most load balancers add the X-Forwarded-For header. A TCP load balancer (for example of Hetzner or AWS) can send PROXY protocol: turn it on there too, or no request arrives."
                                :options="[['value' => 'off', 'label' => 'In the X-Forwarded-For header'], ['value' => 'on', 'label' => 'With PROXY protocol']]" />
                            </div>
                            @break

                        @case('port')
                            <div class="grid gap-4 sm:grid-cols-2">
                                <x-forms.input id="form.name" label="Name" placeholder="postgres" helper="The name of the entry point in the labels of a resource. Lowercase letters, digits and -." />
                                <x-forms.listbox id="form.protocol" label="Protocol" :options="[['value' => 'tcp', 'label' => 'TCP'], ['value' => 'udp', 'label' => 'UDP']]" />
                                <x-forms.input type="number" id="form.port" label="Port in Traefik" placeholder="5432" min="1" max="65535" helper="The port of the entry point inside the Traefik container." />
                                <x-forms.input type="number" id="form.host_port" label="Port of the server" placeholder="Same as in Traefik" min="1" max="65535" helper="The port that clients connect to. Empty: the same number." />
                            </div>
                            @break

                        @case('certificates')
                            @php $provider = $form['dns_provider'] ?? null; @endphp
                            <div class="grid gap-4 sm:grid-cols-2">
                                @if ($editingIndex === 0)
                                    <x-forms.input id="form.name" label="Name" readonly helper="Coolify uses this resolver for the domains of your resources." />
                                @else
                                    <x-forms.input id="form.name" label="Name" placeholder="staging" helper="A resource uses this resolver when its labels name it. Lowercase letters, digits, - and _." />
                                @endif
                                <x-forms.input type="email" id="form.email" label="Email" placeholder="you@example.com" helper="Optional. The authority warns this address before a certificate expires." />
                            </div>
                            <div @class(['grid gap-4', 'sm:grid-cols-2' => ($form['ca'] ?? null) === 'custom'])>
                                <x-forms.listbox id="form.ca" label="Certificate authority" live
                                    :options="collect(TraefikSettings::CAS)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values()->all()" />
                                @if (($form['ca'] ?? null) === 'custom')
                                    <x-forms.input id="form.ca_url" label="Address of the ACME server" placeholder="https://acme.example.com/directory" />
                                @endif
                            </div>
                            <div class="f2b">
                                <x-ui.field label="Challenge: how Traefik proves that a domain is yours" group>
                                    <div class="f2b-presets tfc-challenges">
                                        @foreach ($challenges as $value => [$challengeName, $challengeLine, $challengeIcon])
                                            <button type="button" class="f2b-preset" data-traefik-challenge="{{ $value }}" wire:click="$set('form.challenge', '{{ $value }}')"
                                                aria-pressed="{{ ($form['challenge'] ?? 'http') === $value ? 'true' : 'false' }}">
                                                <span class="cxm f2b-tile" aria-hidden="true"><x-reicon :name="$challengeIcon" variant="duotone" /></span>
                                                <span class="f2b-text"><b>{{ $challengeName }}</b><span>{{ $challengeLine }}</span></span>
                                                <span class="f2b-check" aria-hidden="true"><svg viewBox="0 0 12 12" fill="none"><path d="m2.6 6.2 2.2 2.2 4.6-4.8" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
                                            </button>
                                        @endforeach
                                    </div>
                                </x-ui.field>
                            </div>
                            @if (($form['challenge'] ?? 'http') === 'dns')
                                <div class="grid gap-4">
                                    <x-ui.select id="form.dns_provider" label="DNS provider" live searchable search-placeholder="Search {{ count(TraefikDnsProviders::ALL) }} providers…" placeholder="Choose where the DNS of your domain is…"
                                    :options="TraefikDnsProviders::options()" />
                                </div>
                                @if ($provider)
                                    <div class="grid gap-2" data-traefik-credentials wire:key="traefik-credentials-{{ $provider }}">
                                        @include('livewire.server.proxy.traefik-env-rows')
                                        <p class="text-[12px] text-neutral-500 dark:text-fg-dim">
                                            Coolify keeps the values encrypted. Empty fields use the default of the provider.
                                            <a class="underline" href="{{ TraefikDnsProviders::docsUrl($provider) }}" target="_blank" rel="noopener noreferrer">How to get them at {{ TraefikDnsProviders::ALL[$provider] }}</a>
                                        </p>
                                    </div>
                                @endif
                            @endif
                            @break

                        @case('timeouts')
                            <div class="tfr-row">
                                <x-forms.input id="form.read_timeout" label="Read" placeholder="60s" helper="The longest time for a full request, with its body. Make it longer for large uploads." />
                                <x-forms.input id="form.write_timeout" label="Write" placeholder="No limit" helper="The longest time for a full answer. Make it longer for large downloads." />
                                <x-forms.input id="form.idle_timeout" label="Idle" placeholder="180s" helper="How long a connection without traffic stays open." />
                            </div>
                            @break

                        @case('plugin')
                            <div class="tfr-row">
                                <x-forms.input id="form.name" label="Name" placeholder="crowdsec" helper="Your own short name for the plugin. The middleware uses it." />
                                <x-forms.input id="form.module" label="Module" placeholder="github.com/owner/plugin" />
                                <x-forms.input id="form.version" label="Version" placeholder="v1.0.0" />
                            </div>
                            <p class="text-[12px] text-neutral-500 dark:text-fg-dim">The page of a plugin on <a class="underline" href="https://plugins.traefik.io/plugins" target="_blank" rel="noopener noreferrer">plugins.traefik.io</a> shows its module and version.</p>
                            @break

                        @case('flag')
                            <div class="tfr-row">
                                <x-forms.input id="form.value" label="Option" placeholder="--ping=true" />
                            </div>
                            {{-- Often used options, without the ones this server has already. --}}
                            @php
                                $setOptions = collect($saved['flags'])->map(fn ($flag) => strtolower(explode('=', ltrim($flag, '-'), 2)[0]))->all();
                                $examples = collect(TraefikFeatures::FLAG_EXAMPLES)->reject(fn ($what, $flag) => in_array(strtolower(explode('=', ltrim($flag, '-'), 2)[0]), $setOptions, true));
                            @endphp
                            @if ($examples->isNotEmpty())
                                <x-ui.field label="Often used" group>
                                    <div class="grid gap-1" data-traefik-flag-examples>
                                        @foreach ($examples as $flag => $what)
                                            <button type="button" class="tfc-example" x-on:click="$wire.form.value = @js($flag)" title="{{ $flag }}"><span>{{ $what }}</span></button>
                                        @endforeach
                                    </div>
                                </x-ui.field>
                            @endif
                            <p class="text-[12px] text-neutral-500 dark:text-fg-dim"><a class="underline" href="{{ TraefikFeatures::FLAGS_URL }}" target="_blank" rel="noopener noreferrer">All options of Traefik</a></p>
                            @break

                        @case('volume')
                            <div class="tfr-row">
                                <x-forms.input id="form.source" label="Path on the server" placeholder="/data/certs" />
                                <x-forms.input id="form.target" label="Path in Traefik" placeholder="/certs" helper="Where Traefik sees it. Use this path in a start option or a dynamic file." />
                                <x-forms.listbox id="form.mode" label="Traefik can" :options="[['value' => 'ro', 'label' => 'Only read it'], ['value' => 'rw', 'label' => 'Read and write']]" />
                            </div>
                            @break

                        @case('publish')
                            <div class="tfr-row">
                                <x-forms.input type="number" id="form.host" label="Port of the server" placeholder="8443" min="1" max="65535" />
                                <x-forms.input type="number" id="form.container" label="Port of Traefik" placeholder="8443" min="1" max="65535" helper="The port inside the Traefik container. Mostly the same number." />
                                <x-forms.listbox id="form.protocol" label="Protocol" :options="[['value' => 'tcp', 'label' => 'TCP'], ['value' => 'udp', 'label' => 'UDP']]" />
                            </div>
                            @break

                        @case('dashboard')
                            <div class="grid gap-4 sm:grid-cols-2">
                                <x-forms.listbox id="form.access" label="Open it" live :options="[['value' => 'port', 'label' => 'On a port of the server'], ['value' => 'domain', 'label' => 'On a domain']]" />
                                @if (($form['access'] ?? 'port') === 'domain')
                                    <x-forms.input id="form.domain" label="Domain" placeholder="traefik.example.com" helper="Point its DNS record to this server. Traefik gets its certificate with the first resolver." />
                                @else
                                    <x-forms.input type="number" id="form.port" label="Port of the server" placeholder="8080" min="1" max="65535" helper="Open it in your firewall only for you." />
                                @endif
                            </div>
                            <div class="grid gap-4 sm:grid-cols-2">
                                <x-forms.input id="form.user" label="User" placeholder="admin" autocomplete="off" />
                                <x-forms.input type="password" id="form.password" label="Password" autocomplete="new-password"
                                    :placeholder="$saved['dashboard_auth'] ? 'Saved' : 'At least 8 characters'"
                                    :helper="($saved['dashboard_auth'] ? 'Type a new one to replace it. ' : '').'Coolify keeps only a bcrypt hash of it.'" />
                            </div>
                            @break

                        @case('env')
                            <div class="grid gap-2" data-traefik-env>
                                @include('livewire.server.proxy.traefik-env-rows')
                            </div>
                            @break
                    @endswitch
                    {{-- A resolver that needs container labels (DNS challenge, or not the first one): how to use it. --}}
                    @if (in_array($editing, ['certificates', 'port'], true) && $current && $current['details'])
                        <div class="tfc-how" data-traefik-how>
                            @include('livewire.server.proxy.traefik.labels', ['labels' => $current['details']])
                        </div>
                    @endif
                </div>
            @endif
            <x-slot:footer>
                @if ($current && $current['remove'] && ! $locked)
                    <x-ui.button variant="danger" class="mr-auto" wire:click="remove('{{ $current['feature'] }}', {{ Js::from($current['index']) }})" loading-target="remove" data-traefik-dialog-remove>{{ $current['index'] === null ? 'Turn off' : 'Remove' }}</x-ui.button>
                @endif
                @if ($editing === 'details')
                    <x-ui.button x-on:click="open = false">Close</x-ui.button>
                @else
                    <x-ui.button x-on:click="open = false">Cancel</x-ui.button>
                    @unless ($pageBlocked)
                        <x-ui.button variant="primary" wire:click="saveForm" loading-target="saveForm" data-traefik-save>{{ $editing === 'page' ? ($current ? 'Save' : 'Add') : ($changing || ($editing === 'certificates' && $editingIndex !== null) || ! in_array($editing, ['port', 'plugin', 'flag', 'volume', 'publish', 'certificates'], true) ? 'Save' : 'Add') }}</x-ui.button>
                    @endunless
                @endif
            </x-slot:footer>
        </x-ui.dialog>
</div>
