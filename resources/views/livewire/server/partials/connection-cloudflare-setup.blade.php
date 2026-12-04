{{--
    The body of "Cloudflare Tunnel configuration". On the left the way to set up the tunnel ("Set up with"), then the
    SSH hostname with the token of the way beside it: a Cloudflare API token of the team ("Create a new token" opens
    Integration tokens), or a saved tunnel token ("Paste a new token" saves one for the team). The Route check button
    "Set up and check" runs Connection::setUpCloudflareTunnel() (serverConnection().setUpTunnel()); its log opens in the
    dialog below. When the tunnel is on, the fields only show how it was set up. On the right "Who does what": a table of the three parts of a setup, with a check mark for
    who does it (You or Coolify).
    Sets settings.cloudflare (method: api | token | manual, hostname, tokenId, tunnelId, token) of serverConnection().
    CSS: "Cloudflare setup" in resources/css/ui/connection.css (.cfs, .cfx*).
--}}
@php
    $cfIcon = fn (string $name) => \Illuminate\Support\Facades\Blade::render('<x-reicon name="'.$name.'" variant="duotone" />');
    $cfMethods = [
        ['value' => 'api', 'label' => 'API token', 'icon' => 'cloudflare', 'description' => 'Coolify creates the tunnel and its DNS record, then runs cloudflared.'],
        ['value' => 'token', 'label' => 'Tunnel token', 'icon' => 'keys', 'description' => 'A tunnel you made in Cloudflare. Coolify runs cloudflared.'],
        ['value' => 'manual', 'label' => 'Self-managed', 'icon' => 'profile', 'description' => 'You run cloudflared. Coolify only connects through it.'],
    ];
    // The parts of a setup, and from which part Coolify takes over, per way.
    $cfSteps = [['Create tunnel', 'cloudflare'], ['Add DNS record', 'globe'], ['Run cloudflared', 'cloud']];
    $cfHandoff = ['api' => 0, 'token' => 2, 'manual' => 3];
    $cfState = $this->cloudflareTunnelState();
    $cfOn = $cfState['enabled'];
    $cfOptions = fn (string $provider) => $this->cloudflareTokens($provider)
        ->map(fn ($token) => ['value' => (string) $token->id, 'label' => $token->name])->all();
    // The team's Cloudflare API tokens, or a note that there are none; the last item opens Integration tokens.
    $cfTokenOptions = [
        ...($cfOptions('cloudflare') ?: [['value' => 'none', 'label' => 'No Cloudflare API tokens found', 'disabled' => true]]),
        ['value' => 'create', 'label' => 'Create a new token', 'icon' => 'plus'],
    ];
    // The team's saved tunnel tokens, or a note that there are none; the last item opens the field of a new token.
    $cfTunnelTokens = [
        ...($cfOptions('cloudflare_tunnel') ?: [['value' => 'none', 'label' => 'No saved tunnel tokens', 'disabled' => true]]),
        ['value' => 'new', 'label' => 'Paste a new token', 'icon' => 'plus'],
    ];
@endphp

<div class="cfs cfx-setup" x-data="{ handoff: @js($cfHandoff), get from() { return this.handoff[settings.cloudflare.method]; } }">
    <div class="cfx-setup-main">
        {{-- "Set up with" on its own row, then the SSH hostname with the token of the way beside it. --}}
        <div class="cfx-fields">
            <x-ui.select htmlId="cf-method" label="Set up with" :wire="false" x-model="settings.cloudflare.method"
                :options="$cfMethods" :disabled="$cfOn"
                helper="Who creates the tunnel and runs cloudflared. Who does what shows each part." />
            <x-ui.field label="SSH hostname" class="cfx-host" data-cx-field="cf-hostname"
                helper="The public hostname that routes to SSH on this server, for example ssh.example.com. Coolify uses it as the address of the server.">
                <x-ui.input x-model="settings.cloudflare.hostname" placeholder="ssh.example.com" :disabled="$cfOn" />
            </x-ui.field>
            {{-- "Create a new token" goes to Integration tokens. --}}
            <div x-show="settings.cloudflare.method === 'api'"
                x-init="$watch('settings.cloudflare.tokenId', (value) => { if (value === 'create') { settings.cloudflare.tokenId = ''; Livewire.navigate(@js(route('security.integration-tokens'))); } })">
                <x-ui.select htmlId="cf-api-token" label="Cloudflare API token" :wire="false" x-model="settings.cloudflare.tokenId"
                    placeholder="Select a token" :options="$cfTokenOptions" :disabled="$cfOn"
                    helper="An integration token with the Cloudflare Tunnel capability: Account - Cloudflare Tunnel - Edit, Zone - DNS - Edit and Zone - Zone - Read." />
            </div>
            <div data-cx-field="cf-token" x-show="settings.cloudflare.method === 'token'" x-cloak>
                <x-ui.select htmlId="cf-tunnel-token" label="Tunnel token" :wire="false" x-model="settings.cloudflare.tunnelId"
                    placeholder="Select a tunnel token" :options="$cfTunnelTokens" :disabled="$cfOn"
                    helper="The token of a tunnel you made in Cloudflare. Pick a saved one, or paste a new one." />
            </div>
            <div class="cfx-new-token" x-show="settings.cloudflare.method === 'token' && settings.cloudflare.tunnelId === 'new'" x-cloak>
                <x-ui.field label="New tunnel token"
                    helper="From Cloudflare Zero Trust → Networks → Tunnels → your tunnel → the install command. Coolify saves it for this team under the SSH hostname, so that other servers can use the tunnel too.">
                    <x-ui.input type="password" x-model="settings.cloudflare.token" placeholder="eyJhIjoi…" />
                </x-ui.field>
            </div>
        </div>

        {{-- Notices as the "Action required" rows of the server Overview. --}}
        {{-- The API setup found a DNS record on the hostname: replace it only when the user says so. --}}
        <x-ui.notice variant="row" tone="warning" icon="globe" title="A DNS record already uses this hostname"
            x-show="cfConflict !== null" x-cloak>
            <span>It points to <code x-text="cfConflict"></code>. Replace it with the record of the tunnel?</span>
            <x-slot:action>
                <x-ui.button size="sm" variant="primary" x-on:click="replaceDnsRecord()" x-bind:disabled="running">Replace record</x-ui.button>
            </x-slot:action>
        </x-ui.notice>
        <x-ui.notice variant="row" tone="info" icon="cloud" title="You run cloudflared"
            detail="Route SSH hostname to SSH service on this server."
            x-show="! cfOn && settings.cloudflare.method === 'manual'" x-cloak>
            <x-slot:action>
                <x-ui.button size="sm" href="https://coolify.io/docs/knowledge-base/cloudflare/tunnels/server-ssh" target="_blank">
                    Documentation <x-reicon name="external-link" class="size-3.5" />
                </x-ui.button>
            </x-slot:action>
        </x-ui.notice>
        @if (! $cfOn && ! $server->isFunctional())
            <x-ui.notice variant="row" tone="accent" icon="bolt" title="Validate the server over Direct first"
                detail="Coolify installs cloudflared over SSH." x-show="settings.cloudflare.method !== 'manual'">
                <x-slot:action>
                    <x-ui.button size="sm" variant="primary" x-on:click="document.getElementById('server-validate-trigger')?.click()">
                        Validate server
                    </x-ui.button>
                </x-slot:action>
            </x-ui.notice>
        @endif
        {{-- The log of a setup or an update of cloudflared. --}}
        <x-process-dialog @cloudflare-tunnel-log.window="processDialogOpen = true" closeWithX size="xl">
            <x-slot:title>Cloudflare Tunnel log</x-slot:title>
            <x-slot:content>
                <livewire:activity-monitor fullHeight />
            </x-slot:content>
        </x-process-dialog>
    </div>

    {{-- Who does what: a check mark (no box, so it does not look like a control) in the column of who does each part;
         it moves when the way changes. --}}
    <aside class="cfx-setup-side">
        <x-ui.field label="Who does what"
            helper="The parts of a tunnel setup. The parts in the Coolify column are done for you; the parts in your column you do in Cloudflare or on the server.">
            <x-ui.table class="cfx-who" columns="minmax(0, 1fr) 4rem 4.5rem" label="Who does what" :collapse="false" :resizable="false">
                <x-slot:head>
                    <x-ui.table.th>Action</x-ui.table.th>
                    <x-ui.table.th align="center">You</x-ui.table.th>
                    <x-ui.table.th align="center">Coolify</x-ui.table.th>
                </x-slot:head>
                @foreach ($cfSteps as $index => [$stepName, $stepIcon])
                    <x-ui.table.row>
                        <x-ui.table.cell class="cfx-who-action">{!! $cfIcon($stepIcon) !!}{{ $stepName }}</x-ui.table.cell>
                        @foreach (['you' => 'You', 'coolify' => 'Coolify'] as $side => $sideLabel)
                            <x-ui.table.cell align="center">
                                <span class="cfx-who-mark" data-side="{{ $side }}" style="--i: {{ $index }}"
                                    x-show="({{ $index }} >= from) === {{ $side === 'coolify' ? 'true' : 'false' }}"
                                    x-transition:enter="cfx-who-in" x-transition:enter-start="cfx-who-out"
                                    x-transition:leave="cfx-who-off" x-transition:leave-end="cfx-who-out">
                                    <x-ui.icon name="check" :size="18" label="{{ $sideLabel }} does this" />
                                </span>
                            </x-ui.table.cell>
                        @endforeach
                    </x-ui.table.row>
                @endforeach
            </x-ui.table>
        </x-ui.field>
    </aside>
</div>
