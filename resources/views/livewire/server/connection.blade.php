<div @if ($isWaitingForConnectionCheck) wire:poll.3s="pollConnectionCheck" @endif>
    <x-slot:title>
        {{ data_get_str($server, 'name')->limit(24) }} > Connection | Coolify
    </x-slot>

    <livewire:server.navbar :server="$server" />

    <div
        class="server-settings-workspace application-settings-workspace mt-4 grid w-full max-w-none min-w-0 gap-8 lg:mt-0 xl:grid-cols-[210px_minmax(0,1fr)] xl:gap-8">
        <x-server.sidebar :server="$server" activeMenu="connection" />
        <div class="flex w-full min-w-0 flex-col gap-6">
            @if (filled($server->settings->ssh_host_key_pending))
                <x-ui.notice tone="danger" title="The SSH host key of this server changed">
                    The server sent a host key that does not match the key that Coolify trusts. Check it in the
                    <a href="#server-host-key-section" class="underline">Security</a> section.
                </x-ui.notice>
            @endif

            @php
                $locked = $isValidating || $server->isTransferredAway();
                $keyLocked = $isValidating || $server->isTransferredAway();
                $settings = $server->settings;
                $publicKey = $server->privateKey?->public_key;
                // Type => label, exposure (caption, level), glyph (white, on the type's tile).
                // Type => label, exposure level, glyph (brand logos in their colours, on a neutral tile).
                $cxTypes = [
                    'direct' => ['Direct', 'open', \Illuminate\Support\Facades\Blade::render('<x-reicon name="bolt" variant="duotone" />')],
                    'cloudflare' => ['Cloudflare Tunnel', 'closed', '<svg viewBox="0 0 256 116" xmlns="http://www.w3.org/2000/svg"><path fill="#FFF" d="m202.357 49.394-5.311-2.124C172.085 103.434 72.786 69.289 66.81 85.997c-.996 11.286 54.227 2.146 93.706 4.059 12.039.583 18.076 9.671 12.964 24.484l10.069.031c11.615-36.209 48.683-17.73 50.232-29.68-2.545-7.857-42.601 0-31.425-35.497Z"/><path fill="#F4811F" d="M176.332 108.348c1.593-5.31 1.062-10.622-1.593-13.809-2.656-3.187-6.374-5.31-11.154-5.842L71.17 87.634c-.531 0-1.062-.53-1.593-.53-.531-.532-.531-1.063 0-1.594.531-1.062 1.062-1.594 2.124-1.594l92.946-1.062c11.154-.53 22.839-9.56 27.087-20.182l5.312-13.809c0-.532.531-1.063 0-1.594C191.203 20.182 166.772 0 138.091 0 111.535 0 88.697 16.995 80.73 40.896c-5.311-3.718-11.684-5.843-19.12-5.31-12.747 1.061-22.838 11.683-24.432 24.43-.531 3.187 0 6.374.532 9.56C16.996 70.107 0 87.103 0 108.348c0 2.124 0 3.718.531 5.842 0 1.063 1.062 1.594 1.594 1.594h170.489c1.062 0 2.125-.53 2.125-1.594l1.593-5.842Z"/><path fill="#FAAD3F" d="M205.544 48.863h-2.656c-.531 0-1.062.53-1.593 1.062l-3.718 12.747c-1.593 5.31-1.062 10.623 1.594 13.809 2.655 3.187 6.373 5.31 11.153 5.843l19.652 1.062c.53 0 1.062.53 1.593.53.53.532.53 1.063 0 1.594-.531 1.063-1.062 1.594-2.125 1.594l-20.182 1.062c-11.154.53-22.838 9.56-27.087 20.182l-1.063 4.78c-.531.532 0 1.594 1.063 1.594h70.108c1.062 0 1.593-.531 1.593-1.593 1.062-4.25 2.124-9.03 2.124-13.81 0-27.618-22.838-50.456-50.456-50.456"/></svg>'],
                    'tailscale' => ['Tailscale', 'private', '<svg viewBox="0 0 24 24" fill="currentColor"><circle cx="5" cy="5" r="2.3" opacity=".35"/><circle cx="12" cy="5" r="2.3" opacity=".35"/><circle cx="19" cy="5" r="2.3" opacity=".35"/><circle cx="5" cy="12" r="2.3"/><circle cx="12" cy="12" r="2.3"/><circle cx="19" cy="12" r="2.3"/><circle cx="5" cy="19" r="2.3" opacity=".35"/><circle cx="12" cy="19" r="2.3"/><circle cx="19" cy="19" r="2.3" opacity=".35"/></svg>'],
                    'netbird' => ['NetBird', 'private', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0.02 69.9 512 372.2"><g transform="translate(-.385 1.9)"><path fill="#f68330" d="M364.3 68c-61.8 5.7-92.5 41.3-104.1 59.3l-5.2 9.1c-.4.8-.6 1.3-.6 1.3l-.1-.1L79.5 440.2h218L512.4 68z"/><path fill="#f68330" d="M297.5 440.2.4 125s336-90.2 368.7 191.4z"/><path fill="#f35e32" d="m253.5 138.9-91.2 157.9 135.2 143.4 71.6-124c-11.3-96.9-58.5-149.7-115.6-177.3"/></g></svg>'],
                    'wireguard' => ['WireGuard', 'udp', '<svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><circle cx="12" cy="12" r="11.6" fill="#fff"/><path fill="#88171A" d="M23.98 11.645S24.533 0 11.735 0C.418 0 .064 11.17.064 11.17S-1.6 24 11.997 24C25.04 24 23.98 11.645 23.98 11.645zM8.155 7.576c2.4-1.47 5.469-.571 6.618 1.638.218.419.246 1.063.108 1.503-.477 1.516-1.601 2.366-3.145 2.728.455-.39.817-.832.933-1.442a2.112 2.112 0 0 0-.364-1.677 2.14 2.14 0 0 0-2.465-.75c-.95.36-1.47 1.228-1.377 2.294.087.99.839 1.632 2.245 1.876-.21.111-.372.193-.53.281a5.113 5.113 0 0 0-1.644 1.43c-.143.192-.24.208-.458.075-2.827-1.729-3.009-6.067.078-7.956zM6.04 18.258c-.455.116-.895.286-1.359.438.227-1.532 2.021-2.943 3.539-2.782a3.91 3.91 0 0 0-.74 2.072c-.504.093-.98.155-1.44.272zM15.703 3.3c.448.017.898.01 1.347.02a2.324 2.324 0 0 1 .334.047 3.249 3.249 0 0 1-.34.434c-.16.15-.341.296-.573.069-.055-.055-.187-.042-.283-.044-.447-.005-.894-.02-1.34-.003a8.323 8.323 0 0 0-1.154.118c-.072.013-.178.25-.146.338.078.207.191.435.359.567.619.49 1.277.928 1.9 1.413.604.472 1.167.99 1.51 1.7.446.928.46 1.9.267 2.877-.322 1.63-1.147 2.98-2.483 3.962-.538.395-1.205.62-1.821.903-.543.25-1.1.465-1.644.712-.98.446-1.53 1.51-1.369 2.615.149 1.015 1.04 1.862 2.059 2.037 1.223.21 2.486-.586 2.785-1.83.336-1.397-.423-2.646-1.845-3.024l-.256-.066c.38-.17.708-.291 1.012-.458q.793-.437 1.558-.925c.15-.096.231-.096.36.014.977.846 1.56 1.898 1.724 3.187.27 2.135-.74 4.096-2.646 5.101-2.948 1.555-6.557-.215-7.208-3.484-.558-2.8 1.418-5.34 3.797-5.83 1.023-.211 1.958-.637 2.685-1.425.47-.508.697-.944.775-1.141a3.165 3.165 0 0 0 .217-1.158 2.71 2.71 0 0 0-.237-.992c-.248-.566-1.2-1.466-1.435-1.656l-2.24-1.754c-.079-.065-.168-.06-.36-.047-.23.016-.815.048-1.067-.018.204-.155.76-.38 1-.56-.726-.49-1.554-.314-2.315-.46.176-.328 1.046-.831 1.541-.888a7.323 7.323 0 0 0-.135-.822c-.03-.111-.154-.22-.263-.283-.262-.154-.541-.281-.843-.434a1.755 1.755 0 0 1 .906-.28 3.385 3.385 0 0 1 .908.088c.54.123.97.042 1.399-.324-.338-.136-.676-.26-1.003-.407a9.843 9.843 0 0 1-.942-.493c.85.118 1.671.437 2.54.32l.022-.118-2.018-.47c1.203-.11 2.323-.128 3.384.388.299.146.61.266.897.432.14.08.233.24.348.365.09.098.164.23.276.29.424.225.89.234 1.366.223l.01-.16c.479.15 1.017.702 1.017 1.105-.776 0-1.55-.003-2.325.004-.083 0-.165.061-.247.094.078.046.155.128.235.131z M14.703 2.153a.118.118 0 0 0-.016.19.179.179 0 0 0 .246.065c.075-.038.148-.078.238-.125-.072-.062-.13-.114-.19-.163-.106-.087-.193-.032-.278.033z"/></svg>'],
                ];
                $cxConfig = [
                    'uuid' => $server->uuid,
                    'serverName' => $server->name,
                    'keyName' => $server->privateKey?->name,
                    // As the status in the top bar: reachable, usable, not disabled, with an address.
                    'live' => (bool) $server->isFunctional(),
                    'publicKey' => $publicKey ? \Illuminate\Support\Str::limit($publicKey, 60) : null,
                    // The result of the last route check (the Direct type runs the real check).
                    'lastCheck' => \App\Support\ServerRouteCheck::last($server),
                    // The Cloudflare Tunnel: on or off, how it was set up, its SSH hostname and token.
                    'tunnel' => $this->cloudflareTunnelState(),
                ];
            @endphp
            {{--
                Connection page: sections on the left (connection type, its configuration, access, security, failure history), the
                route check on the right (a circuit of checks from Coolify to the server). Direct, Cloudflare Tunnel, the access
                fields and their route checks are real. PREVIEW: Tailscale, NetBird and WireGuard are sample data
                (resources/js/server-connection.js).
            --}}
            <div class="cx-page" x-data="serverConnection(@js($cxConfig))" :data-mode="mode" :data-result="result" :data-running="running ? '' : null">
                <div class="application-settings-form cx-main flex min-w-0 flex-col gap-6">
                <form wire:submit.prevent="submit" class="flex min-w-0 flex-col gap-6">
                    <x-unsaved-bar action="submit" targets="ip,user,port,connectionTimeout" />

                    <x-ui.section id="server-connection-section" title="Connection type"
                        info="How Coolify reaches this server. Direct uses the public SSH port; a tunnel or a private network lets you close it.">
                        {{-- The chosen type in a spotlight card; the others as switch buttons on its right. --}}
                        @php
                            $cxDesc = [
                                'direct' => 'Over the public SSH port',
                                'cloudflare' => 'The server dials out; no open port',
                                'tailscale' => 'Inside your private tailnet',
                                'netbird' => 'Inside your NetBird network',
                                'wireguard' => 'Encrypted tunnel, your own keys',
                            ];
                        @endphp
                        <div class="cxs" x-init="glyphs = @js(collect($cxTypes)->map(fn ($t) => $t[2]))">
                            @foreach ($cxTypes as $k => [$l, $lv, $g])
                                <div class="cxs-spot" data-type="{{ $k }}" x-show="mode === '{{ $k }}'" @if ($k !== 'direct') x-cloak @endif>
                                    <span class="cxm cxs-icon" data-cx-land="{{ $k }}">{!! $g !!}</span>
                                    <div class="cxs-text">
                                        <div class="cxs-name">{{ $l }}</div>
                                        <p>{{ $cxDesc[$k] }}</p>
                                    </div>
                                </div>
                            @endforeach

                            {{-- Split-flap: one other type on a small board; ‹ › slide to the next one, a click on the board takes it. --}}
                            <div class="cxf2">
                                <button type="button" class="cxf2-arrow" x-on:click="flip(-1)" aria-label="Previous type"><svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m10 3.5-4.5 4.5 4.5 4.5"/></svg></button>
                                <button type="button" class="cxf2-board" :data-type="flapType()" x-on:click="setMode(flapType())" :disabled="running || isSoon(flapType())" :data-soon="isSoon(flapType()) ? '' : null"
                                    :aria-label="isSoon(flapType()) ? `${label(flapType())}, coming soon` : `Switch to ${label(flapType())}`">
                                    <span class="cxf2-slide" :data-anim="flapAnim" :key="flapIndex">
                                        <span class="cxm cxf2-icon" x-html="glyphs[flapType()]"></span>
                                        <span class="cxf2-text"><span class="cxf2-small" x-text="isSoon(flapType()) ? 'Coming soon' : 'Switch to'">Switch to</span>
                                            <b><span x-text="label(flapType())"></span><span class="cxf2-soon" x-show="isSoon(flapType())">Soon</span></b></span>
                                    </span>
                                    <span class="cxf2-count" x-text="`${flapIndex % 4 + 1}/4`"></span>
                                </button>
                                <button type="button" class="cxf2-arrow" x-on:click="flip(1)" aria-label="Next type"><svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m6 3.5 4.5 4.5L6 12.5"/></svg></button>
                            </div>

                        </div>
                    </x-ui.section>

                    {{-- The configuration of the chosen type: one section each, only the chosen one shows. --}}
                    <x-ui.section id="server-connection-direct" title="Direct configuration" x-show="mode === 'direct'"
                        info="Coolify connects to the SSH port of the server over the internet.">
                        {{-- Two columns, as Access below, so that Address lines up with User: SSH port and Timeout share the right one. --}}
                        <div class="grid gap-4 sm:grid-cols-2">
                            <div data-cx-field="ip">
                                <x-forms.input canGate="update" :canResource="$server" type="password" id="ip" label="Address"
                                    helper="A hostname or IP address, without http:// or https://." required :disabled="$locked" />
                            </div>
                            <div class="grid grid-cols-2 gap-4">
                                <div data-cx-field="port">
                                    <x-forms.input canGate="update" :canResource="$server" type="number" id="port" label="SSH port" required :disabled="$locked" />
                                </div>
                                <div data-cx-field="timeout">
                                    <x-forms.input canGate="update" :canResource="$server" type="number" id="connectionTimeout" label="Timeout"
                                        helper="Seconds to wait before an SSH connection fails." min="1" max="300" required :disabled="$isValidating" />
                                </div>
                            </div>
                        </div>
                    </x-ui.section>
                    <x-ui.section id="server-connection-cloudflare" title="Cloudflare Tunnel configuration" x-show="mode === 'cloudflare'" x-cloak
                        info="cloudflared on the server dials out to Cloudflare; Coolify connects through the tunnel. No open port; works behind NAT.">
                        @include('livewire.server.partials.connection-cloudflare-setup')
                        {{-- TEMPORARILY hidden: Remove. @include('livewire.server.partials.connection-route-foot') --}}
                    </x-ui.section>
                    <x-ui.section id="server-connection-tailscale" title="Tailnet configuration" x-show="mode === 'tailscale'" x-cloak
                        info="Coolify and the server join your tailnet; SSH stays private.">
                        <div class="grid gap-4 sm:grid-cols-2">
                            <x-ui.field label="Auth key" helper="A reusable auth key from the Tailscale admin console. Coolify joins the tailnet with it."><x-ui.input type="password" x-model="settings.tailscale.authKey" placeholder="tskey-auth-…" /></x-ui.field>
                            <div data-cx-field="ts-address"><x-ui.field label="Tailnet address" helper="The MagicDNS name or the 100.x address of the server."><x-ui.input x-model="settings.tailscale.address" placeholder="legacy02.tail9a3f.ts.net" /></x-ui.field></div>
                        </div>
                        {{-- TEMPORARILY hidden: Remove. @include('livewire.server.partials.connection-route-foot') --}}
                    </x-ui.section>
                    <x-ui.section id="server-connection-netbird" title="NetBird configuration" x-show="mode === 'netbird'" x-cloak
                        info="Coolify and the server join your NetBird network, cloud or self-hosted.">
                        <div class="grid gap-4 sm:grid-cols-3">
                            <div data-cx-field="nb-setup"><x-ui.field label="Setup key"><x-ui.input type="password" x-model="settings.netbird.setupKey" placeholder="8C1F…" /></x-ui.field></div>
                            <x-ui.field label="Management URL"><x-ui.input x-model="settings.netbird.managementUrl" /></x-ui.field>
                            <x-ui.field label="Peer address"><x-ui.input x-model="settings.netbird.address" placeholder="legacy02.netbird.cloud" /></x-ui.field>
                        </div>
                        {{-- TEMPORARILY hidden: Remove. @include('livewire.server.partials.connection-route-foot') --}}
                    </x-ui.section>
                    <x-ui.section id="server-connection-wireguard" title="WireGuard configuration" x-show="mode === 'wireguard'" x-cloak
                        info="A WireGuard tunnel between Coolify and the server. You manage the keys and addresses.">
                        <div class="grid gap-4 sm:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_minmax(0,2fr)]">
                            <x-ui.field label="Coolify address"><x-ui.input x-model="settings.wireguard.interfaceAddress" /></x-ui.field>
                            <div data-cx-field="wg-endpoint"><x-ui.field label="Server endpoint"><x-ui.input x-model="settings.wireguard.endpoint" placeholder="203.0.113.7:51820" /></x-ui.field></div>
                            <x-ui.field label="Server public key"><x-ui.input x-model="settings.wireguard.serverPublicKey" placeholder="xTIBA5rboUvnH4htodjb6e697QjLERt1NAB4mZqp8Dg=" /></x-ui.field>
                        </div>
                        {{-- TEMPORARILY hidden: Remove. @include('livewire.server.partials.connection-route-foot') --}}
                    </x-ui.section>

                    {{-- Access: the same over every connection type. --}}
                    <x-ui.section id="server-connection-access" title="Access"
                        info="Who Coolify signs in as, over every connection type.">
                        <div class="grid gap-4 sm:grid-cols-2">
                            <div data-cx-field="user">
                                <x-forms.input canGate="update" :canResource="$server" id="user" label="User" required :disabled="$locked" />
                            </div>
                            {{-- The SSH key, and a button that copies its public key (for authorized_keys on the server). --}}
                            <div data-cx-field="key" class="flex items-end gap-2">
                                <div class="min-w-0 flex-1">
                                    <x-forms.listbox canGate="update" :canResource="$server" id="privateKeyId" label="SSH key"
                                        onChange="changePrivateKey" :options="$this->privateKeyOptions"
                                        helper="A new key connects at once; the server keeps its key when the new one fails. Add or generate keys in Keys & Tokens > Private Keys."
                                        emptyText="No private keys in this team." :disabled="$keyLocked" />
                                </div>
                                @if (filled($publicKey))
                                    {{-- A toast says it is copied (copyButton shows its own toast when the copy fails). --}}
                                    <x-ui.button class="shrink-0" x-data="copyButton"
                                        x-on:click="copy({{ Js::from($publicKey) }}).then(() => copied && window.toast('Copied to clipboard', { type: 'success' }))">
                                        <x-reicon name="copy" class="size-3.5" /> Copy public key
                                    </x-ui.button>
                                @endif
                            </div>
                        </div>
                    </x-ui.section>
                </form>

                {{-- Security: the SSH host key. Outside the form, so that its buttons do not submit the form. --}}
                @can('update', $server)
                    <livewire:server.security.host-key :server_uuid="$server->uuid" />
                @endcan

                    {{-- The failed checks and validations of this server. --}}
                    <livewire:server.connection-failures :server_uuid="$server->uuid" />
                </div>

                {{-- Route check: a circuit of checks from Coolify to the server. --}}
                <aside class="cx-aside">
                    <x-ui.section id="server-connection-check" title="Route check"
                        info="Coolify runs the steps of a connection one by one. A failed step says why and how to fix it.">
                        <x-slot:actions>
                            <x-ui.button size="sm" x-on:click="test()" x-bind:disabled="running">
                                <x-reicon name="refresh" class="size-3.5" x-bind:class="running && 'animate-spin'" />
                                <span x-text="result === 'unset' ? 'Set up and check' : 'Check now'">Check now</span>
                            </x-ui.button>
                        </x-slot:actions>
                        @include('livewire.server.partials.connection-route')
                    </x-ui.section>
                </aside>
            </div>
        </div>
    </div>
</div>
