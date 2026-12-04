<div>
    <x-slot:title>
        {{ data_get_str($server, 'name')->limit(10) }} > Login Guard | Coolify
    </x-slot>

    <livewire:server.navbar :server="$server" />

    @php
        $settings = $server->settings;
        $functional = $server->isFunctional();
        $checked = is_array($settings->exposure_check_result);
        $checkedAgo = $settings->exposure_checked_at?->diffForHumans();
        // Type => label, one line, glyph. The switcher is the one of Connection type (resources/css/ui/connection.css).
        $guards = [
            'none' => ['None', 'Nothing blocks password guessing', 'lock-open'],
            'fail2ban' => ['fail2ban', 'Bans an address after failed logins', 'hammer'],
            'external' => ['External firewall', 'A firewall in front of the server limits SSH', 'cloud'],
        ];
        $glyphs = collect($guards)->map(fn ($g) => \Illuminate\Support\Facades\Blade::render('<x-reicon name="'.$g[2].'" variant="duotone" />'));
        $guardRunning = $fail2ban['running'] && $fail2ban['jail'];
        $cell = 'min-w-0 truncate text-[12px] text-neutral-600 dark:text-fg-dim';
    @endphp

    <div
        class="server-settings-workspace application-settings-workspace mt-4 grid w-full max-w-none min-w-0 gap-8 lg:mt-0 xl:grid-cols-[210px_minmax(0,1fr)] xl:gap-8">
        <x-server.sidebar :server="$server" activeMenu="security" activeSubMenu="login-guard" />

        {{-- `mode`: the guard shown; `saved`: the guard of the server. A guard applies only with its button. --}}
        <div class="application-settings-form flex w-full min-w-0 flex-col gap-6" wire:init="checkIfStale"
            x-data="{
                saved: $wire.entangle('guard'),
                mode: @js($guard),
                labels: @js(collect($guards)->map(fn ($g) => $g[0])),
                glyphs: @js($glyphs),
                flapIndex: 0,
                flapAnim: null,
                flipping: false,
                others() { return Object.keys(this.labels).filter((key) => key !== this.mode) },
                flapType() { return this.others()[this.flapIndex % this.others().length] },
                flip(step) {
                    if (this.flipping) return;
                    this.flipping = true;
                    const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                    const count = this.others().length;
                    this.flapAnim = step > 0 ? 'out-next' : 'out-prev';
                    setTimeout(() => {
                        this.flapIndex = (this.flapIndex + step + count) % count;
                        this.flapAnim = step > 0 ? 'in-next' : 'in-prev';
                        setTimeout(() => { this.flapAnim = null; this.flipping = false; }, reduce ? 0 : 230);
                    }, reduce ? 0 : 130);
                },
            }" :data-mode="mode">

            <x-ui.section id="server-login-guard-section" title="Guard type"
                info="What stops someone from guessing SSH passwords on this server. With SSH keys only, or with a firewall that limits who reaches SSH, you do not need fail2ban.">
                {{-- The shown guard in a spotlight card; the others on the switch board on its right. --}}
                <div class="cxs">
                    @foreach ($guards as $key => [$label, $line])
                        <div class="cxs-spot" data-guard="{{ $key }}" x-show="mode === '{{ $key }}'" @if ($key !== $guard) x-cloak @endif>
                            <span class="cxm cxs-icon">{!! $glyphs[$key] !!}</span>
                            <div class="cxs-text">
                                <div class="cxs-name">
                                    {{ $label }}
                                </div>
                                <p>{{ $line }}</p>
                            </div>
                        </div>
                    @endforeach

                    <div class="cxf2">
                        <button type="button" class="cxf2-arrow" x-on:click="flip(-1)" aria-label="Previous guard"><svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m10 3.5-4.5 4.5 4.5 4.5"/></svg></button>
                        <button type="button" class="cxf2-board" x-on:click="mode = flapType(); flapIndex = 0" :aria-label="`Show ${labels[flapType()]}`">
                            <span class="cxf2-slide" :data-anim="flapAnim" :key="flapIndex">
                                <span class="cxm cxf2-icon" x-html="glyphs[flapType()]"></span>
                                <span class="cxf2-text"><span class="cxf2-small">Switch to</span>
                                    <b><span x-text="labels[flapType()]"></span></b></span>
                            </span>
                            <span class="cxf2-count" x-text="`${flapIndex % others().length + 1}/${others().length}`"></span>
                        </button>
                        <button type="button" class="cxf2-arrow" x-on:click="flip(1)" aria-label="Next guard"><svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m6 3.5 4.5 4.5L6 12.5"/></svg></button>
                    </div>
                </div>
            </x-ui.section>

            {{-- The configuration of the shown guard: one section each. --}}
            <x-ui.section id="server-login-guard-none" title="No guard" x-show="mode === 'none'" :x-cloak="$guard !== 'none'"
                info="Coolify does not protect SSH logins on this server.">
                <x-slot:actions>
                    <x-ui.button x-show="saved !== 'none'" x-cloak variant="primary" wire:click="apply('none')" loading-target="apply">Turn off Login Guard</x-ui.button>
                </x-slot:actions>
                <p class="text-[13px] text-neutral-600 dark:text-fg-dim">
                    Good when SSH accepts keys only: a key cannot be guessed. With password login on, Security › Overview warns you.
                    @if ($guard === 'fail2ban')
                        Coolify removes its fail2ban settings from the server; fail2ban stays installed with the defaults of the server.
                    @endif
                </p>
            </x-ui.section>

            {{-- The settings of fail2ban. Presets: four cards, a click sets the rule; the card whose values the rule has
                 now is marked (the accent as a thin edge and a check; the faces stay neutral). A preset needs no
                 fields: its card says its values. Custom opens one panel under the cards with the six values of the
                 rule as normal fields (a pointer at its top edge points at the Custom card), filled with the values of
                 the rule at that moment. Under them one row with the settings that are not part of a preset: Block on,
                 Firewall, and Never ban at half the width. CSS: "fail2ban rules" in
                 resources/css/ui/connection.css (.f2b). --}}
            @php
                $blockOptions = [
                    ['value' => 'ports', 'label' => 'The SSH port', 'description' => 'The address can still reach the other ports.'],
                    ['value' => 'all', 'label' => 'All ports', 'description' => 'Every TCP port of the server itself. Not the ports that Docker publishes.'],
                ];
                $firewallOptions = [
                    ['value' => 'auto', 'label' => 'Automatic', 'description' => 'nftables when the server has it, else iptables.'],
                    ['value' => 'nftables', 'label' => 'nftables'],
                    ['value' => 'iptables', 'label' => 'iptables'],
                ];
                $canEdit = auth()->user()?->can('update', $server) ?? false;
                // The choices of a time field, plus the saved value when it is not one of them.
                $times = function (array $pairs, int $current) {
                    $pairs += [$current => $current.' minutes'];
                    ksort($pairs);

                    return array_map(fn ($value, $label) => ['value' => $value, 'label' => $label], array_keys($pairs), $pairs);
                };
                $windowOptions = $times([5 => '5 minutes', 10 => '10 minutes', 30 => '30 minutes', 60 => '1 hour', 1440 => '1 day'], $findMinutes);
                $banOptions = $times([10 => '10 minutes', 60 => '1 hour', 1440 => '1 day', 10080 => '1 week'], $banMinutes);
                $growthOptions = [['value' => 'same', 'label' => 'Same each time'], ...collect(\App\Actions\Server\ConfigureLoginGuard::REPEAT_FACTORS)->map(fn ($f) => ['value' => (string) $f, 'label' => $f.'× longer'])->all()];
                $longestOptions = collect(\App\Actions\Server\ConfigureLoginGuard::REPEAT_MAX)->map(fn ($label, $minutes) => ['value' => (string) $minutes, 'label' => $label])->values()->all();
                $foreverOptions = collect(\App\Actions\Server\ConfigureLoginGuard::FOREVER_AFTER)->map(fn ($n) => ['value' => (string) $n, 'label' => $n === 0 ? 'Never' : 'After '.$n.' bans'])->all();
                // Preset => name, one line, icon.
                $presets = [
                    'relaxed' => ['Relaxed', '10 tries in 10 min. Ban 10 min, the same each time.', 'atom'],
                    'balanced' => ['Balanced', '5 tries in 10 min. Ban 1 h, 2× longer each time.', 'share-circle'],
                    'strict' => ['Strict', '3 tries in 10 min. Ban 1 d, 5× longer, forever after 3.', 'fire'],
                    'custom' => ['Custom', 'Set each value of the rule yourself.', 'pen'],
                ];
            @endphp
            <x-ui.section id="server-login-guard-fail2ban" title="fail2ban configuration" x-show="mode === 'fail2ban'" :x-cloak="$guard !== 'fail2ban'"
                info="fail2ban reads the SSH log and bans an address in the firewall after too many failed logins. Coolify installs it when it is missing (apt and dnf) and writes these settings to /etc/fail2ban/jail.d/coolify-sshd.local.">
                {{-- Only to turn fail2ban on. When it is on, a change shows the unsaved-changes bar: its Save applies the settings. --}}
                <x-slot:actions>
                    <x-ui.button x-show="saved !== 'fail2ban'" x-cloak type="submit" form="fail2ban-form" variant="primary" loading-target="apply" :disabled="! $functional"
                        :tooltip="$functional ? null : 'Coolify cannot reach this server.'">
                        {{ $fail2ban['installed'] ? 'Turn on fail2ban' : 'Install and turn on' }}
                    </x-ui.button>
                </x-slot:actions>

                <x-ui.form id="fail2ban-form" wire:submit="apply('fail2ban')"
                    x-data="{
                        maxRetry: $wire.entangle('maxRetry'),
                        findMinutes: $wire.entangle('findMinutes'),
                        banMinutes: $wire.entangle('banMinutes'),
                        growth: $wire.entangle('growth'),
                        repeatMax: $wire.entangle('repeatMax'),
                        foreverAfter: $wire.entangle('foreverAfter'),
                        // True after a click on Custom, also while the values are those of a preset.
                        custom: false,
                        presets: {
                            relaxed: { maxRetry: 10, findMinutes: 10, banMinutes: 10, growth: 'same', foreverAfter: '0' },
                            balanced: { maxRetry: 5, findMinutes: 10, banMinutes: 60, growth: '2', repeatMax: '10080', foreverAfter: '0' },
                            strict: { maxRetry: 3, findMinutes: 10, banMinutes: 1440, growth: '5', repeatMax: '43200', foreverAfter: '3' },
                        },
                        preset(name) { Object.assign(this, this.presets[name]); this.custom = false },
                        // True when the form is not what the server has ($wire.savedSettings): the unsaved-changes bar.
                        dirty() {
                            const saved = $wire.savedSettings;
                            return ['maxRetry', 'findMinutes', 'banMinutes', 'growth', 'repeatMax', 'foreverAfter'].some((key) => String(this[key]) !== String(saved[key]))
                                || ['firewall', 'block'].some((key) => String($wire[key]) !== String(saved[key]))
                                || JSON.stringify($wire.ignore) !== JSON.stringify(saved.ignore);
                        },
                        // The preset whose values the rule has now, else custom.
                        active() {
                            if (this.custom) return 'custom';
                            return Object.keys(this.presets).find((name) => Object.entries(this.presets[name]).every(([key, value]) => String(this[key]) === String(value))) ?? 'custom';
                        },
                    }">
                    @if ($guard === 'fail2ban')
                        <x-unsaved-bar action="save" dirty="dirty()" />
                    @endif
                    <div class="f2b">
                        <x-ui.field label="Presets" group>
                        <div class="f2b-presets">
                            @foreach ($presets as $key => [$name, $line, $icon])
                                {{-- As the card of the Login Guard type above: an icon tile, the name, one line. --}}
                                <button type="button" class="f2b-preset" data-preset="{{ $key }}" :aria-pressed="active() === '{{ $key }}' ? 'true' : 'false'"
                                    x-on:click="{{ $key === 'custom' ? "custom = true; \$nextTick(() => \$refs.values.querySelector('input, button')?.focus())" : "preset('{$key}')" }}"
                                    @disabled(! $canEdit)>
                                    <span class="cxm f2b-tile" aria-hidden="true"><x-reicon :name="$icon" variant="duotone" /></span>
                                    <span class="f2b-text"><b>{{ $name }}</b><span>{{ $line }}</span></span>
                                    <span class="f2b-check" aria-hidden="true"><svg viewBox="0 0 12 12" fill="none"><path d="m2.6 6.2 2.2 2.2 4.6-4.8" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
                                </button>
                            @endforeach
                        </div>
                        </x-ui.field>

                        {{-- The values of the rule, only for Custom. In a wrapper: the panel has a pointer above its
                             edge, and a collapse clips what is outside its box. --}}
                        <div x-show="active() === 'custom'" x-collapse.duration.200ms x-cloak data-f2b-custom>
                        <div class="f2b-values" x-ref="values" role="group" aria-label="Values of the rule">
                            <x-forms.input canGate="update" :canResource="$server" type="number" id="maxRetry" label="Failed logins" min="1" max="20" required />
                            <x-ui.field label="Within" error-key="findMinutes">
                                <x-ui.select id="findMinutes" canGate="update" :canResource="$server" :options="$windowOptions" />
                            </x-ui.field>
                            <x-ui.field label="Ban for" error-key="banMinutes">
                                <x-ui.select id="banMinutes" canGate="update" :canResource="$server" :options="$banOptions" />
                            </x-ui.field>
                            <x-ui.field label="Repeat bans" error-key="growth">
                                <x-slot:labelSuffix><x-ui.tooltip label="About Repeat bans" align="start"><x-slot:content>The ban time when the same address is banned again: the same, or longer each time.</x-slot:content></x-ui.tooltip></x-slot:labelSuffix>
                                <x-ui.select id="growth" canGate="update" :canResource="$server" :options="$growthOptions" />
                            </x-ui.field>
                            <x-ui.field label="Longest ban" error-key="repeatMax" x-bind:inert="growth === 'same'" x-bind:class="growth === 'same' ? 'opacity-50' : ''">
                                <x-slot:labelSuffix><x-ui.tooltip label="About Longest ban" align="start"><x-slot:content>A repeat ban does not grow past this.</x-slot:content></x-ui.tooltip></x-slot:labelSuffix>
                                <x-ui.select id="repeatMax" canGate="update" :canResource="$server" :options="$longestOptions" />
                            </x-ui.field>
                            <x-ui.field label="Ban forever" error-key="foreverAfter">
                                <x-slot:labelSuffix><x-ui.tooltip label="About Ban forever" align="start"><x-slot:content>After this number of bans in 30 days, the address is banned on all ports until you unban it.</x-slot:content></x-ui.tooltip></x-slot:labelSuffix>
                                <x-ui.select id="foreverAfter" canGate="update" :canResource="$server" :options="$foreverOptions" />
                            </x-ui.field>
                        </div>
                        </div>
                    </div>

                    <x-ui.form.row columns="4">
                        <x-ui.field label="Block on" error-key="block">
                            <x-slot:labelSuffix><x-ui.tooltip label="About Block on" align="start"><x-slot:content>The ports that a banned address cannot reach. Ports that Docker publishes are forwarded past these rules, so a ban does not close them.</x-slot:content></x-ui.tooltip></x-slot:labelSuffix>
                            <x-ui.select id="block" canGate="update" :canResource="$server" :options="$blockOptions" />
                        </x-ui.field>
                        <x-ui.field label="Firewall" error-key="firewall">
                            <x-slot:labelSuffix><x-ui.tooltip label="About Firewall" align="start"><x-slot:content>The firewall tool that fail2ban uses to block an address. It must be on the server.</x-slot:content></x-ui.tooltip></x-slot:labelSuffix>
                            <x-ui.select id="firewall" canGate="update" :canResource="$server" :options="$firewallOptions" />
                        </x-ui.field>
                        <x-ui.field label="Never ban" error-key="ignore" class="sm:col-span-2" x-on:keydown.enter.stop>
                            <x-slot:labelSuffix><x-ui.tooltip label="About Never ban" align="start"><x-slot:content>Addresses or networks that fail2ban never bans, for example 203.0.113.5 or 10.0.0.0/8. Press Enter after each one. Coolify and the server itself are always in this list.</x-slot:content></x-ui.tooltip></x-slot:labelSuffix>
                            <x-ui.tag-input id="ignore" class="f2b-never" wire:model="ignore" :value="$ignore" aria-label="Never ban" placeholder="Add an address"
                                :invalid="$errors->has('ignore') || $errors->has('ignore.*')" :disabled="! $canEdit" />
                            @foreach ($errors->get('ignore.*') as $messages)
                                <p class="text-[12px] text-error">{{ $messages[0] }}</p>
                            @endforeach
                        </x-ui.field>
                    </x-ui.form.row>
                </x-ui.form>
            </x-ui.section>

            {{-- The addresses that fail2ban blocks now, in every jail. The shared table and pager, as Recent activity of the
                 server Overview; a row opens for the log line that led to the ban. Always there with fail2ban, so the
                 place of the bans is clear before the first one. --}}
            @php
                // The dialog opens when fail2ban runs; its button needs a server that Coolify can reach.
                $canBan = $guard === 'fail2ban' && $guardRunning;
                $jailOptions = collect($fail2ban['jails'] ?: ['sshd'])->map(fn ($name) => ['value' => $name, 'label' => $name])->all();
                $banTimes = [
                    ['value' => 'jail', 'label' => 'The ban time of the jail', 'description' => 'For the sshd jail of Coolify: '.$banMinutes.' minutes.'],
                    ...collect(\App\Actions\Server\ManageFail2banBan::DURATIONS)->map(fn ($label, $seconds) => ['value' => (string) $seconds, 'label' => $label])->values()->all(),
                ];
                // "58m", "6d 21h": the two largest units.
                $left = function (int $seconds): string {
                    $d = intdiv($seconds, 86400); $h = intdiv($seconds % 86400, 3600); $m = intdiv($seconds % 3600, 60);

                    return match (true) { $d > 0 => $d.'d '.$h.'h', $h > 0 => $h.'h '.$m.'m', $m > 0 => $m.'m', default => '<1m' };
                };
            @endphp
            <x-ui.section id="server-login-guard-banned" title="Banned addresses" x-show="mode === 'fail2ban'" :x-cloak="$guard !== 'fail2ban'"
                info="Addresses that fail2ban blocks now, the newest ban first. Trigger: Automatic after failed logins, Manual when someone banned the address by hand. A ban ends by itself after its time. Open a row for the log line that led to the ban.">
                <x-slot:actions>
                    @if ($guard === 'fail2ban' && $checked)
                        <span class="text-xs text-neutral-500 dark:text-fg-dim">
                            Checked {{ $checkedAgo }}
                        </span>
                    @endif
                    @if ($functional && $guard === 'fail2ban')
                        <x-ui.button size="sm" wire:click="check" loading-target="check">
                            <x-reicon name="refresh" class="size-3.5" />
                            Check now
                        </x-ui.button>
                    @endif
                    {{-- Ban by hand: the address, the jail, the time, and what to do with its open sessions. --}}
                    <x-ui.dialog id="ban-address" title="Ban an address" size="md" wire-open="banOpen"
                        description="fail2ban blocks the address in the firewall of the server at once.">
                        <x-slot:trigger>
                            <x-ui.button size="sm" :disabled="! $canBan" :tooltip="$canBan ? null : 'Turn on fail2ban first.'">
                                <x-reicon name="hammer" class="size-3.5" />
                                Ban address
                            </x-ui.button>
                        </x-slot:trigger>
                        <form wire:submit="ban" id="ban-address-form" class="flex flex-col gap-4" x-on:keydown.enter.stop>
                            <x-forms.input id="banAddress" label="Address or network" placeholder="203.0.113.5 or 203.0.113.0/24" required
                                helper="One IP address, or a network in CIDR form. The address of Coolify and the server itself cannot be banned." />
                            <div class="grid gap-4 sm:grid-cols-2">
                                <x-ui.field label="Jail" error-key="banJail">
                                    <x-slot:labelSuffix><x-ui.tooltip label="About Jail" align="start"><x-slot:content>The fail2ban jail that holds the ban. A jail blocks its own ports: sshd blocks the SSH port.</x-slot:content></x-ui.tooltip></x-slot:labelSuffix>
                                    <x-ui.select id="banJail" :options="$jailOptions" />
                                </x-ui.field>
                                <x-ui.field label="Ban for" error-key="banFor">
                                    <x-ui.select id="banFor" :options="$banTimes" />
                                </x-ui.field>
                            </div>
                            <x-forms.checkbox id="banEndSessions" label="End its SSH sessions now"
                                helper="A ban stops new connections. Open SSH sessions from the address stay open until you end them." />
                        </form>
                        <x-slot:footer>
                            <x-ui.button x-on:click="open = false">Cancel</x-ui.button>
                            <x-ui.button variant="danger" type="submit" form="ban-address-form" loading-target="ban" :disabled="! $functional"
                                :tooltip="$functional ? null : 'Coolify cannot reach this server.'">Ban address</x-ui.button>
                        </x-slot:footer>
                    </x-ui.dialog>
                </x-slot:actions>
                <x-ui.table label="Banned addresses" columns="minmax(10rem,1.4fr) minmax(6rem,1fr) minmax(5rem,0.8fr) minmax(4.5rem,0.8fr) minmax(6rem,1fr) minmax(7rem,1.2fr) 2.75rem" class="transition-opacity"
                    wire:loading.class="opacity-50 pointer-events-none" wire:target="unban,allow,ban,check,previousPage,nextPage,perPage">
                    <x-slot:head>
                        <x-ui.table.th class="pl-5">Address</x-ui.table.th>
                        <x-ui.table.th>Trigger</x-ui.table.th>
                        <x-ui.table.th>Failures</x-ui.table.th>
                        <x-ui.table.th>Bans</x-ui.table.th>
                        <x-ui.table.th>Banned</x-ui.table.th>
                        <x-ui.table.th>Time left</x-ui.table.th>
                        <x-ui.table.th align="right"><span class="sr-only">Actions</span></x-ui.table.th>
                    </x-slot:head>
                    @forelse ($banned as $ban)
                        @php
                            $since = $ban['since'] ? \Illuminate\Support\Carbon::parse($ban['since']) : null;
                            $until = $ban['until'] ? \Illuminate\Support\Carbon::parse($ban['until']) : null;
                            $total = $since && $until ? max(1, $since->diffInSeconds($until)) : null;
                            $remaining = $until ? max(0, (int) now()->diffInSeconds($until, false)) : null;
                            $match = $ban['match'];
                            // fail2ban stores no failed login for a ban by hand (banip).
                            $manual = $ban['failures'] === 0;
                            // The share of the ban that is left, and its tone: the tones of x-ui.meter (green, amber when
                            // 30 % or less is left, red when 10 % or less is left). A ban without an end stays full.
                            $share = $ban['permanent'] ? 100 : ($remaining === null ? null : min(100, round($remaining / $total * 100)));
                            $tone = match (true) { $share === null => null, $share <= 10 => 'error', $share <= 30 => 'warning', default => 'success' };
                            $text = $ban['permanent'] ? 'Until unbanned' : ($remaining === null ? null : $left($remaining));
                        @endphp
                        <x-ui.table.row wire:key="ban-{{ $ban['jail'] }}-{{ $ban['ip'] }}" data-banned="{{ $ban['ip'] }}" x-on:toggle-row="open = ! open">
                            <x-ui.table.cell class="relative flex min-w-0 items-center pl-5">
                                @if ($match)
                                    <x-reicon name="chevron-down" ::class="open ? 'opacity-70' : '-rotate-90 opacity-30'" class="absolute top-1/2 left-0 size-3 -translate-y-1/2 transition" />
                                @endif
                                <span class="truncate font-mono text-[12.5px] font-medium text-neutral-950 dark:text-fg">{{ $ban['ip'] }}</span>
                            </x-ui.table.cell>
                            <x-ui.table.cell class="flex min-w-0 items-center" data-trigger="{{ $ban['failures'] === null ? 'unknown' : ($manual ? 'manual' : 'automatic') }}">
                                @if ($ban['failures'] === null)
                                    <span class="text-neutral-500 dark:text-fg-dim">—</span>
                                @else
                                    <x-ui.badge variant="tag" :tone="$manual ? 'info' : 'neutral'">{{ $manual ? 'Manual' : 'Automatic' }}</x-ui.badge>
                                @endif
                            </x-ui.table.cell>
                            <x-ui.table.cell class="tabular-nums text-neutral-800 dark:text-fg" title="Failed logins before the ban">{{ $ban['failures'] ?: '—' }}</x-ui.table.cell>
                            <x-ui.table.cell class="flex min-w-0 items-center" title="How often fail2ban banned this address (as far as it remembers)">
                                @if (($ban['count'] ?? 1) > 1)
                                    <x-ui.badge variant="tag" tone="error">{{ $ban['count'] }}×</x-ui.badge>
                                @else
                                    <span class="tabular-nums text-neutral-600 dark:text-fg-dim">{{ $ban['count'] === null ? '—' : '1×' }}</span>
                                @endif
                            </x-ui.table.cell>
                            <x-ui.table.cell :class="$cell" title="{{ $since?->toDayDateTimeString() }}">{{ $since?->diffForHumans(short: true) ?? '—' }}</x-ui.table.cell>
                            <x-ui.table.cell class="min-w-0" title="{{ $until?->toDayDateTimeString() }}">
                                @if ($share === null)
                                    <span class="text-neutral-500 dark:text-fg-dim">—</span>
                                @else
                                    <span class="block tabular-nums text-neutral-800 dark:text-fg">{{ $text }}</span>
                                    <span class="mt-1 flex h-1 overflow-hidden rounded-full bg-neutral-200 dark:bg-white/[0.08]" role="img" data-time-left="{{ $tone }}"
                                        aria-label="{{ $ban['permanent'] ? 'The ban has no end' : $text.' of the ban left' }}">
                                        <span class="h-full rounded-full" style="width: {{ $share }}%; background: var(--ui-{{ $tone }})"></span>
                                    </span>
                                @endif
                            </x-ui.table.cell>
                            <x-ui.table.actions>
                                <x-table.row-actions label="Ban actions">
                                    <x-table.row-action wire:click="unban('{{ $ban['ip'] }}', '{{ $ban['jail'] }}')" :disabled="! $functional">Unban</x-table.row-action>
                                    @if ($guard === 'fail2ban' && ! str_contains($ban['ip'], '/'))
                                        <x-table.row-action wire:click="allow('{{ $ban['ip'] }}', '{{ $ban['jail'] }}')" :disabled="! $functional">Add to never ban</x-table.row-action>
                                    @endif
                                    <x-table.row-action x-on:click="navigator.clipboard?.writeText({{ \Illuminate\Support\Js::from($ban['ip']) }}); window.toast('Address copied.', { type: 'success' })">Copy address</x-table.row-action>
                                    @if ($match)
                                        {{-- The menu has its own `open`: the row opens through an event. --}}
                                        <x-table.row-action x-on:click="$dispatch('toggle-row')">Show last match</x-table.row-action>
                                    @endif
                                </x-table.row-actions>
                            </x-ui.table.actions>
                            @if ($match)
                                <x-slot:details>
                                    {{-- The box of the Recent activity details. --}}
                                    <div class="col-span-full min-w-0 pt-1 pb-4 pl-5" data-ban-details>
                                        <div class="w-fit max-w-full min-w-[28rem] overflow-hidden rounded-lg border border-neutral-200 dark:border-white/[0.07]">
                                            <div class="border-b border-neutral-100 px-4 py-3 last:border-b-0 dark:border-white/[0.05]">
                                                <p class="mb-1.5 text-[11px] font-medium text-neutral-500 dark:text-fg-dim">Last match</p>
                                                <p class="font-mono text-[12.5px] leading-6 break-words text-neutral-800 dark:text-fg">{{ $match }}</p>
                                            </div>
                                        </div>
                                    </div>
                                </x-slot:details>
                            @endif
                        </x-ui.table.row>
                    @empty
                        <x-ui.table.empty :text="match (true) {
                            $guard !== 'fail2ban' => 'fail2ban is not on. Banned addresses show here after you turn it on.',
                            ! $guardRunning => 'fail2ban does not run on the server.',
                            default => 'No address is banned now.',
                        }" />
                    @endforelse
                    <x-slot:footer>
                        <x-table-pagination :from="$banned->firstItem() ?? 0" :to="$banned->lastItem() ?? 0"
                            :total="$banned->total()" :current-page="$banned->currentPage()"
                            :last-page="$banned->lastPage()" wire-target="previousPage,nextPage,perPage"
                            previous-action="previousPage" next-action="nextPage">
                            <x-slot:pageSize>
                                <x-page-size-select model="perPage" livewire storage-key="coolify.page-size.server-banned-addresses" />
                            </x-slot:pageSize>
                        </x-table-pagination>
                    </x-slot:footer>
                </x-ui.table>
            </x-ui.section>

            <x-ui.section id="server-login-guard-external" title="External firewall" x-show="mode === 'external'" :x-cloak="$guard !== 'external'"
                info="Something outside this server limits who can reach SSH: a firewall of your cloud provider, an IP allow list, a VPN or a tunnel.">
                <x-slot:actions>
                    <x-ui.button x-show="saved !== 'external'" x-cloak variant="primary" wire:click="apply('external')" loading-target="apply">Use external firewall</x-ui.button>
                </x-slot:actions>
                <p class="text-[13px] text-neutral-600 dark:text-fg-dim">
                    Coolify cannot see such a firewall, so you tell it here. Coolify then stops its warnings about SSH password login on this server. It changes nothing on the server.
                    @if ($guard === 'fail2ban')
                        Coolify removes its fail2ban settings from the server; fail2ban stays installed with the defaults of the server.
                    @endif
                </p>
            </x-ui.section>

            {{-- How someone can log in over SSH, read from the server (sshd -T). Coolify only reads these. --}}
            <x-ui.section id="server-ssh-login-section" title="SSH login"
                info="The login settings of the SSH server, read with sshd -T, and the failed logins in the system journal. Change them in the SSH configuration of the server; Coolify only reads them.">
                <x-slot:actions>
                    @if ($checked)
                        <span class="text-xs text-neutral-500 dark:text-fg-dim">Checked {{ $checkedAgo }}</span>
                    @endif
                    @if ($functional)
                        <x-ui.button size="sm" wire:click="check" loading-target="check">
                            <x-reicon name="refresh" class="size-3.5" />
                            Check now
                        </x-ui.button>
                    @endif
                </x-slot:actions>
                @if ($ssh === null)
                    <p class="text-[13px] text-neutral-500 dark:text-fg-dim">
                        {{ $functional ? ($checked ? 'Coolify could not read the SSH settings of this server.' : 'Not checked yet.') : 'Coolify cannot reach this server, so it cannot read the SSH settings.' }}
                    </p>
                @else
                    @php
                        $failed = $ssh['failed_logins'];
                        $rootChip = match ($ssh['root']) {
                            'yes' => 'root allowed',
                            'no' => 'no root',
                            'forced-commands-only' => 'root: forced commands',
                            default => 'root: key only',
                        };
                        $passes = $ssh['password'] ? ($ssh['root'] === 'yes' ? 'logs in, also as root' : 'logs in') : null;
                    @endphp
                    {{--
                        The SSH login as a circuit, as the host key on the Connection page (same parts, .hk in
                        resources/css/ui/connection.css; .hk-login adds the gate). Top lane: someone who logs in, the SSH
                        key, the server (green while key login is on). Second lane (dashed): a password leaves, meets
                        the "Password login" gate and reaches the server (amber; red when root can use it) or stops.
                        Coolify only reads these settings, so the gate is a state, not a control.
                    --}}
                    <div class="hk-wrap">
                        <div class="hk hk-login" data-state="{{ $ssh['keys'] ? 'match' : 'off' }}" data-mode="{{ $ssh['password'] ? 'warn' : 'enforce' }}"
                            data-password="{{ $ssh['password'] ? ($ssh['root'] === 'yes' ? 'root' : 'on') : 'off' }}">
                            <span class="cxm hk-tile" data-side="sent" title="Someone who logs in">
                                <x-reicon name="profile" variant="duotone" />
                                <span class="sr-only">Someone who logs in</span>
                            </span>
                            <span class="hk-wire" data-side="sent" aria-hidden="true"></span>

                            <div class="hk-key" data-ssh-fact="keys">
                                <span class="hk-ring" title="{{ $ssh['keys'] ? 'Login with an SSH key is on' : 'Login with an SSH key is off' }}">
                                    @if ($ssh['keys'])
                                        <svg viewBox="0 0 12 12" fill="none" aria-hidden="true"><path d="m2.6 6.2 2.2 2.2 4.6-4.8" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                    @else
                                        <svg viewBox="0 0 12 12" fill="none" aria-hidden="true"><path d="M3 6h6" stroke="currentColor" stroke-width="1.9" stroke-linecap="round"/></svg>
                                    @endif
                                </span>
                                <span class="hk-login-name">{{ $ssh['keys'] ? 'SSH key' : 'SSH keys are off' }}</span>
                                <span class="hk-type" data-ssh-fact="port" title="The SSH port of the server">Port {{ implode(', ', $ssh['ports']) }}</span>
                                <span class="hk-type" data-ssh-fact="root" title="PermitRootLogin {{ $ssh['root'] }}">{{ $rootChip }}</span>
                            </div>

                            <span class="hk-wire" data-side="saved" aria-hidden="true"></span>
                            <span class="cxm hk-tile" data-side="saved" title="{{ $server->name }}">
                                @if (filled($server->icon_path))
                                    <img src="{{ route('server.icon', ['server_uuid' => $server->uuid]) }}" alt="" class="is-photo" />
                                @else
                                    <x-reicon name="servers" variant="duotone" />
                                @endif
                                <span class="sr-only">{{ $server->name }}</span>
                            </span>

                            <div class="hk-lane">
                                <span class="hk-lane-in">
                                    <span class="hk-lane-text" data-ssh-fact="failed">A password{{ $failed ? ' · '.number_format($failed).' failed in 24 h' : '' }}</span>
                                    <span class="hk-dash has-arrow" aria-hidden="true"></span>
                                </span>
                                <span class="hk-gate" data-ssh-fact="password" title="PasswordAuthentication {{ $ssh['password'] ? 'yes' : 'no' }}">
                                    <span class="hk-gate-dot" aria-hidden="true"></span>
                                    Password login <b>{{ $ssh['password'] ? 'On' : 'Off' }}</b>
                                </span>
                                <span class="hk-lane-out">
                                    <span class="hk-pass">
                                        <span class="hk-dash" aria-hidden="true"></span>
                                        <span class="hk-lane-text">{{ $passes }}</span>
                                        <span class="hk-dash is-tail" aria-hidden="true"></span>
                                    </span>
                                    <span class="hk-block">
                                        <span class="hk-stop" aria-hidden="true"><svg viewBox="0 0 12 12" fill="none"><path d="m3.5 3.5 5 5m0-5-5 5" stroke="currentColor" stroke-width="1.9" stroke-linecap="round"/></svg></span>
                                        <span class="hk-lane-text">is refused</span>
                                    </span>
                                </span>
                            </div>
                            @if ($guard === 'fail2ban' && $guardRunning)
                                <span class="hk-note" data-ssh-fact="guard">fail2ban bans an address after {{ $maxRetry }} failed logins in {{ $findMinutes }} minutes.</span>
                            @elseif ($failed === null)
                                <span class="hk-note">Failed logins are not known: this server has no system journal.</span>
                            @elseif ($failed === 0 && $ssh['password'])
                                <span class="hk-note">No failed logins in the last 24 hours.</span>
                            @endif
                        </div>
                    </div>
                @endif
            </x-ui.section>
        </div>
    </div>
</div>
