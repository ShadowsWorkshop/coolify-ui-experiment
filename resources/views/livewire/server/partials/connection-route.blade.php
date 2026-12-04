{{--
    Route check (resources/js/server-connection.js): a vertical circuit. The Direct type runs the real check, part
    by part (Server\Connection::routeCheckStep(), App\Support\ServerRouteCheck); the other types are a preview, and
    their checks pass with sample times. The "Check now" button is in the title row of the section
    (connection.blade.php). The validation button is in the top bar (livewire/server/navbar.blade.php). Coolify at the top, the server at
    the bottom, one row per check between them: a gate on the wire (the icon of the check in a ring that says its
    state: dashed, green, amber for a check that passed slowly, red), the name with an info icon that says what the
    check found, and its time, as the rows of Resource usage. Only steps that can fail on their own have a row. All
    rows have the same height, with a dashed line between them; a failed check opens its cause and fix under its
    line, and the checks after it say "Not reached".
    CSS: resources/css/ui/connection.css (.rc*).
--}}
@php
    // The glyph of each check, for its gate.
    $rcIcons = collect([
        'resolve' => 'globe', 'port' => 'link', 'ssh' => 'terminal', 'hostkey' => 'keys', 'auth' => 'profile',
        'access' => 'cloudflare', 'tunnel' => 'cloud', 'tailnet' => 'network', 'peer' => 'server-square', 'wg' => 'lock',
        'run' => 'code',
    ])->map(fn (string $icon) => \Illuminate\Support\Facades\Blade::render('<x-reicon name="'.$icon.'" variant="duotone" />'));
@endphp

<div class="rc" x-init="icons = @js($rcIcons)">
    <div class="rc-head">
        <span class="cx-sum-dot" aria-hidden="true"></span>
        <b x-text="statusText()"></b>
        {{-- Nothing for a failed check: the failed row says where and why. --}}
        <span class="rc-head-meta" x-show="statusMeta() !== ''" x-text="statusMeta()"></span>
    </div>

    <div class="rc-circuit">
        <div class="rc-row">
            <span class="rc-rail">
                <span class="rc-wire is-in is-none"></span>
                <span class="cxm rc-tile"><img src="/coolify-logo.svg" alt="" /></span>
                <span class="rc-wire" :data-on="reached(0) ? '' : null" style="--n:0"></span>
            </span>
            <div class="rc-main">
                <div class="rc-line"><span class="usage-row-label">Coolify</span></div>
            </div>
        </div>

        <template x-for="step in steps()" :key="mode + step.key">
            <div class="rc-row" :data-state="step.state">
                <span class="rc-rail">
                    <span class="rc-wire is-in" :data-on="step.state !== 'pending' ? '' : null" :style="`--n:${step.index * 2 + 1}`"></span>
                    <span class="rc-gate" :data-state="step.state" aria-hidden="true" x-html="icons[step.key]"></span>
                    <span class="rc-wire" :data-on="reached(step.index + 1) ? '' : null" :style="`--n:${step.index * 2 + 2}`"></span>
                </span>
                <div class="rc-main">
                    <div class="rc-line">
                        {{-- One line: whitespace in the default slot would hide the info icon of x-ui.tooltip. --}}
                        <span class="usage-row-label"><span x-text="step.title"></span><x-ui.tooltip label="About this check" align="start"><x-slot:content><span x-text="step.detail"></span></x-slot:content></x-ui.tooltip></span>
                        <span class="usage-row-value"><b class="usage-row-current" x-show="step.ms !== undefined" x-text="step.ms === 0 ? '<1' : step.ms"></b><span class="usage-row-limit" x-text="step.ms !== undefined ? ' ms' : step.note"></span></span>
                    </div>
                    {{-- Cause and fix, under the failed check --}}
                    <template x-if="failure() && failure().step === step.key && !running">
                        @include('livewire.server.partials.connection-diagnosis')
                    </template>
                </div>
            </div>
        </template>

        <div class="rc-row is-server" :data-state="serverState()">
            <span class="rc-rail">
                <span class="rc-wire is-in" :data-on="serverState() === 'ok' ? '' : null" :style="`--n:${steps().length * 2 + 1}`"></span>
                <span class="cxm rc-tile">
                    @if (filled($server->icon_path))
                        <img src="{{ route('server.icon', ['server_uuid' => $server->uuid]) }}" alt="" class="is-photo" />
                    @else
                        <x-reicon name="servers" variant="duotone" />
                    @endif
                </span>
                <span class="rc-wire is-none"></span>
            </span>
            <div class="rc-main">
                <div class="rc-line">
                    <span class="usage-row-label"><span>{{ $server->name }}</span></span>
                </div>
            </div>
        </div>
    </div>

    <p class="cx-preview-note">Preview: Tailscale, NetBird and WireGuard use sample data in this browser.</p>
</div>
