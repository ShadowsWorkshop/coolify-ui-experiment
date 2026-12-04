<div>
    <x-slot:title>
        {{ data_get_str($server, 'name')->limit(10) }} > Security | Coolify
    </x-slot>

    <livewire:server.navbar :server="$server" />

    @php
        $route = ['server_uuid' => $server->uuid];
        $settings = $server->settings;
        $functional = $server->isFunctional();
        $result = $settings->exposure_check_result;
        $checked = is_array($result);
        $checkError = $settings->exposure_check_error;
        $checkedAgo = $settings->exposure_checked_at?->diffForHumans();
        // Small text cells and the main cell, as the Recent activity table of the server Overview.
        $cell = 'min-w-0 truncate text-[12px] text-neutral-600 dark:text-fg-dim';
    @endphp

    <div
        class="server-settings-workspace application-settings-workspace mt-4 grid w-full max-w-none min-w-0 gap-8 lg:mt-0 xl:grid-cols-[210px_minmax(0,1fr)] xl:gap-8">
        <x-server.sidebar :server="$server" activeMenu="security" activeSubMenu="overview" />

        {{-- Links sent before the sections moved (notifications) end with their section ID. --}}
        <div class="flex w-full min-w-0 flex-col gap-6" wire:init="checkExposureIfStale"
            x-data
            x-init="if (['#server-patching-overview-section', '#server-package-updates-section', '#server-held-updates-section'].includes(location.hash)) { window.location.replace(@js(route('server.security.patches', $route)) + location.hash) } else if (location.hash === '#server-host-key-section') { window.location.replace(@js(route('server.connection', $route)) + location.hash) } else if (location.hash === '#server-terminal-access-section') { window.location.replace(@js(route('server.general', $route)) + '#server-configuration-section') }">

            {{-- a. What to fix, as "Action required" of the server Overview (the same component and Ignored list). --}}
            <x-server.attention id="server-security-attention-section"
                info="What to fix about the security of this server, most urgent first. Ignore an item that does not apply, for example when a firewall in front of the server covers it."
                :items="$attention['items']" :ignored="$attention['ignored']" :can-update="true"
                storage-key="coolify.page-size.server-security-attention" empty-title="Nothing to fix"
                empty-testid="server-security-all-good" />

            {{-- b. SSH sessions: who is connected over SSH now, and how they logged in. The shared table and pager, as
                 Recent activity of the server Overview; a row opens below itself for its details and "Terminate". --}}
            @if ($checked)
                <x-ui.section id="server-ssh-sessions-section" title="SSH sessions"
                    info="Who is connected to this server over SSH now: read from the SSH server processes, the SSH log (how they logged in) and the authorized_keys files (the name of the key). Coolify keeps one connection open to run its commands.">
                    <x-slot:actions>
                        <span class="text-xs text-neutral-500 dark:text-fg-dim">Checked {{ $checkedAgo }}</span>
                        @if ($functional)
                            <x-ui.button size="sm" wire:click="checkExposure" loading-target="checkExposure">
                                <x-reicon name="refresh" class="size-3.5" />
                                Check now
                            </x-ui.button>
                        @endif
                    </x-slot:actions>

                    @if ($sessions->isEmpty())
                        <p class="text-[13px] text-neutral-500 dark:text-fg-dim">No SSH sessions found.</p>
                    @else
                        <x-ui.table label="SSH sessions" columns="minmax(9rem,1fr) minmax(9rem,1fr) minmax(10rem,1.1fr) 8rem 6rem 8rem 2.75rem" class="transition-opacity"
                            wire:loading.class="opacity-50 pointer-events-none" wire:target="previousPage,nextPage,sessionsPerPage,checkExposure,terminateSession">
                            <x-slot:head>
                                <x-ui.table.th class="pl-5">User</x-ui.table.th>
                                <x-ui.table.th>From</x-ui.table.th>
                                <x-ui.table.th>Authentication</x-ui.table.th>
                                <x-ui.table.th>Type</x-ui.table.th>
                                <x-ui.table.th>State</x-ui.table.th>
                                <x-ui.table.th>Connected</x-ui.table.th>
                                <x-ui.table.th align="right"><span class="sr-only">Actions</span></x-ui.table.th>
                            </x-slot:head>
                            @foreach ($sessions as $session)
                                @php
                                    $auth = $session['auth'];
                                    [$typeLabel, $typeIcon] = \App\Support\ServerExposure::SESSION_TYPES[$session['type']];
                                    $idle = $session['idle'];
                                    // "Active" while something runs or the terminal had input in the last minute.
                                    $idleLabel = match (true) {
                                        $idle === null => 'Idle',
                                        $idle < 60 => 'Active',
                                        $idle < 3600 => 'Idle '.intdiv($idle, 60).' min',
                                        $idle < 86400 => 'Idle '.intdiv($idle, 3600).' hr',
                                        default => 'Idle '.intdiv($idle, 86400).' d',
                                    };
                                    $canTerminate = ! $session['coolify'] && $session['pid'] > 0;
                                    $dialog = 'terminate-session-'.$session['pid'];
                                    $who = $session['user'].($session['from'] ? ' from '.$session['from'] : '');
                                @endphp
                                <x-ui.table.row wire:key="session-{{ $session['pid'] }}-{{ $session['since']?->timestamp }}"
                                    data-session="{{ $session['coolify'] ? 'coolify' : 'user' }}" data-auth="{{ $auth['state'] }}"
                                    x-on:toggle-row="open = ! open">
                                    {{-- The chevron sits in the 20px before the name, as in Recent activity. --}}
                                    <x-ui.table.cell class="relative flex min-w-0 items-center gap-2 pl-5">
                                        <x-reicon name="chevron-down" ::class="open ? 'opacity-70' : '-rotate-90 opacity-30'" class="absolute top-1/2 left-0 size-3 -translate-y-1/2 transition" />
                                        <span class="truncate font-medium text-neutral-950 dark:text-fg">{{ $session['user'] }}</span>
                                        @if ($session['coolify'])
                                            <x-ui.badge variant="tag" tone="accent">Coolify</x-ui.badge>
                                        @endif
                                    </x-ui.table.cell>
                                    <x-ui.table.cell class="min-w-0">
                                        <span @class(['block truncate tabular-nums', 'font-medium text-neutral-950 dark:text-fg' => $session['from'], 'text-neutral-500 dark:text-fg-dim' => ! $session['from']])>{{ $session['from'] ?? 'Unknown' }}</span>
                                        @if ($session['scope'])
                                            <span class="block truncate text-[12px] text-neutral-500 dark:text-fg-dim">{{ $session['scope'] }}</span>
                                        @endif
                                    </x-ui.table.cell>
                                    <x-ui.table.cell class="min-w-0">
                                        <span @class([
                                            'flex min-w-0 items-center gap-1.5',
                                            'text-warning' => $auth['state'] === 'password',
                                            'text-error' => $auth['state'] === 'unknown-key',
                                            'text-neutral-500 dark:text-fg-dim' => $auth['state'] === 'unknown',
                                            'text-neutral-950 dark:text-fg' => in_array($auth['state'], ['key', 'coolify'], true),
                                        ])>
                                            @if ($auth['state'] !== 'unknown')
                                                <x-reicon :name="$auth['state'] === 'password' ? 'alert-triangle' : 'keys'" class="size-4 shrink-0 opacity-80" />
                                            @endif
                                            <span @class(['truncate', 'font-medium' => $auth['state'] !== 'unknown']) title="{{ $auth['label'] }}">{{ $auth['label'] }}</span>
                                        </span>
                                        @if ($auth['fingerprint'])
                                            <span class="block truncate font-mono text-[11px] text-neutral-500 dark:text-fg-dim">{{ $auth['fingerprint'] }}</span>
                                        @endif
                                    </x-ui.table.cell>
                                    <x-ui.table.cell class="flex min-w-0 items-center gap-1.5 text-neutral-700 dark:text-fg">
                                        <x-reicon :name="$typeIcon" class="size-4 shrink-0 opacity-70" />
                                        <span class="truncate">{{ $typeLabel }}</span>
                                    </x-ui.table.cell>
                                    <x-ui.table.cell class="flex min-w-0 items-center gap-2 text-neutral-700 dark:text-fg">
                                        <span @class(['size-1.5 shrink-0 rounded-full', 'bg-success' => $idleLabel === 'Active', 'bg-neutral-400 dark:bg-white/30' => $idleLabel !== 'Active']) aria-hidden="true"></span>
                                        <span class="truncate">{{ $idleLabel }}</span>
                                    </x-ui.table.cell>
                                    <x-ui.table.cell :class="$cell" title="{{ $session['since']?->toDayDateTimeString() }}">{{ $session['since']?->diffForHumans(short: true) ?? '—' }}</x-ui.table.cell>
                                    <x-ui.table.actions>
                                        <x-table.row-actions label="Session actions">
                                            {{-- The menu has its own `open`: the row opens through an event. --}}
                                            <x-table.row-action x-on:click="$dispatch('toggle-row')">Show details</x-table.row-action>
                                            @if ($session['from'])
                                                <x-table.row-action x-on:click="navigator.clipboard?.writeText({{ \Illuminate\Support\Js::from($session['from']) }}); window.toast('Address copied.', { type: 'success' })">Copy address</x-table.row-action>
                                            @endif
                                            @if ($canTerminate && $functional)
                                                <x-table.row-action x-on:click="$dispatch('open-dialog', { id: {{ \Illuminate\Support\Js::from($dialog) }} })">Terminate session</x-table.row-action>
                                            @endif
                                        </x-table.row-actions>
                                    </x-ui.table.actions>
                                    <x-slot:details>
                                        {{-- The box of the Recent activity details: the facts, then one line with who, when and from where. --}}
                                        <div class="col-start-2 col-end-[-1] min-w-0 pt-1 pb-4" data-session-details>
                                            <div class="w-fit max-w-full min-w-[28rem] overflow-hidden rounded-lg border border-neutral-200 dark:border-white/[0.07]">
                                                <dl class="grid gap-x-4 gap-y-1.5 border-b border-neutral-100 px-4 py-3 text-[12px] last:border-b-0 dark:border-white/[0.05]" style="grid-template-columns: 6rem minmax(0, 1fr)">
                                                    @foreach (['PID' => $session['pid'] ?: '—', 'TTY' => $session['terminal'] ?? 'None', 'Client port' => $session['port'] ?? '—', 'Running' => $session['running'] ?? 'Nothing'] as $fact => $value)
                                                        <dt class="text-neutral-500 dark:text-fg-dim">{{ $fact }}</dt>
                                                        <dd class="font-mono break-words text-neutral-800 dark:text-fg">{{ $value }}</dd>
                                                    @endforeach
                                                    <dt class="text-neutral-500 dark:text-fg-dim">Login</dt>
                                                    <dd @class(['break-words', 'text-error' => $auth['state'] === 'unknown-key', 'text-warning' => $auth['state'] === 'password', 'text-neutral-800 dark:text-fg' => ! in_array($auth['state'], ['unknown-key', 'password'], true)])>
                                                        {{ match ($auth['state']) {
                                                            'coolify' => 'The key of Coolify. Coolify uses this connection to run its commands on the server.',
                                                            'key' => 'The key "'.$auth['label'].'" of an authorized_keys file.',
                                                            'unknown-key' => 'A key that is not in an authorized_keys file of the server (any more).',
                                                            'password' => 'A password, not a key.',
                                                            default => 'Not known: the SSH log has no line for this login.',
                                                        } }}
                                                    </dd>
                                                </dl>
                                                <div class="flex flex-wrap items-center gap-x-4 gap-y-1 bg-neutral-50 px-4 py-2 text-[11px] text-neutral-500 dark:bg-white/[0.02] dark:text-fg-dim">
                                                    <span class="inline-flex items-center gap-1.5"><x-reicon name="profile" class="size-4" />{{ $session['user'] }}</span>
                                                    <span class="inline-flex items-center gap-1.5"><x-reicon name="calendar" class="size-4" />{{ $session['since']?->toDayDateTimeString() }} UTC</span>
                                                    <span class="inline-flex items-center gap-1.5"><x-reicon name="network" class="size-4" />{{ $session['from'] ? 'From '.$session['from'] : 'Address not known' }}</span>
                                                    @if ($canTerminate && ! $functional)
                                                        <x-ui.button class="ml-auto" size="sm" variant="danger" disabled tooltip="Coolify cannot reach this server.">Terminate session</x-ui.button>
                                                    @elseif ($canTerminate)
                                                        <span class="ml-auto">
                                                            <x-ui.confirm :id="$dialog" tone="danger" title="Terminate this session?"
                                                                description="The SSH session of {{ $who }} ends at once. What runs in it stops. They can log in again." confirm-label="Terminate session"
                                                                action="terminateSession({{ $session['pid'] }})">
                                                                <x-slot:trigger>
                                                                    <x-ui.button size="sm" variant="danger">Terminate session</x-ui.button>
                                                                </x-slot:trigger>
                                                            </x-ui.confirm>
                                                        </span>
                                                    @endif
                                                </div>
                                            </div>
                                        </div>
                                    </x-slot:details>
                                </x-ui.table.row>
                            @endforeach
                            <x-slot:footer>
                                <x-table-pagination :from="$sessions->firstItem()" :to="$sessions->lastItem()"
                                    :total="$sessions->total()" :current-page="$sessions->currentPage()"
                                    :last-page="$sessions->lastPage()" wire-target="previousPage,nextPage,sessionsPerPage"
                                    previous-action="previousPage('sessionsPage')" next-action="nextPage('sessionsPage')">
                                    <x-slot:pageSize>
                                        <x-page-size-select model="sessionsPerPage" livewire storage-key="coolify.page-size.server-ssh-sessions" />
                                    </x-slot:pageSize>
                                </x-table-pagination>
                            </x-slot:footer>
                        </x-ui.table>
                    @endif
                </x-ui.section>
            @endif

            {{-- c. Open ports: what other machines can connect to, the risks first. The shared table and pager, as
                 Recent activity of the server Overview. --}}
            <x-ui.section id="server-open-ports-section" title="Open ports"
                info="The listening ports and the ports Docker publishes, read over SSH. A port open to all networks can be reached by any machine that can reach the server, unless a firewall in front of the server blocks it: Coolify cannot see such a firewall.">
                <x-slot:actions>
                    @if ($checked)
                        <span class="text-xs text-neutral-500 dark:text-fg-dim">
                            Checked {{ $checkedAgo }}
                        </span>
                    @endif
                    @if ($functional)
                        <x-ui.button size="sm" wire:click="checkExposure" loading-target="checkExposure">
                            <x-reicon name="refresh" class="size-3.5" />
                            Check now
                        </x-ui.button>
                    @endif
                </x-slot:actions>

                @if (! $checked && ! $functional)
                    <p class="text-[13px] text-neutral-500 dark:text-fg-dim" data-exposure-state="unreachable">Coolify cannot reach this server, so it cannot read the ports. Validate the connection first.</p>
                @elseif (! $checked && filled($checkError))
                    <p class="text-[13px] text-neutral-500 dark:text-fg-dim" data-exposure-state="failed">The check failed: {{ $checkError }}</p>
                @elseif (! $checked)
                    <x-ui.table label="Open ports" columns="7.5rem 7rem 8.5rem minmax(8rem,12rem) minmax(18rem,1fr)" :loading="true" :loading-rows="5">
                        <x-slot:head>
                            <x-ui.table.th class="pl-5">Port</x-ui.table.th>
                            <x-ui.table.th>Service</x-ui.table.th>
                            <x-ui.table.th>Reachable from</x-ui.table.th>
                            <x-ui.table.th>Used by</x-ui.table.th>
                            <x-ui.table.th>Note</x-ui.table.th>
                        </x-slot:head>
                    </x-ui.table>
                @elseif ($ports->isEmpty())
                    <p class="text-[13px] text-neutral-500 dark:text-fg-dim">No open ports found.</p>
                @else
                    @if (! ($result['has_ss'] ?? true))
                        <p class="mb-3 text-[13px] text-neutral-500 dark:text-fg-dim" data-exposure-state="docker-only">Only the ports that Docker publishes: the <code>ss</code> tool (package iproute2) is not on this server.</p>
                    @endif
                    <x-ui.table label="Open ports" columns="7.5rem 7rem 8.5rem minmax(8rem,12rem) minmax(18rem,1fr)" class="transition-opacity"
                        wire:loading.class="opacity-50 pointer-events-none" wire:target="previousPage,nextPage,portsPerPage,checkExposure">
                        <x-slot:head>
                            <x-ui.table.th class="pl-5">Port</x-ui.table.th>
                            <x-ui.table.th>Service</x-ui.table.th>
                            <x-ui.table.th>Reachable from</x-ui.table.th>
                            <x-ui.table.th>Used by</x-ui.table.th>
                            <x-ui.table.th>Note</x-ui.table.th>
                        </x-slot:head>
                        @foreach ($ports as $port)
                            @php
                                $risk = $port['state'] === 'fail';
                                $review = $port['state'] === 'warn';
                            @endphp
                            <x-ui.table.row wire:key="port-{{ $port['proto'] }}-{{ $port['port'] }}-{{ $port['scope'] }}" data-port="{{ $port['port'] }}" data-state="{{ $port['state'] }}">
                                {{-- The dot sits in the 20px before the number, so the numbers stay in one line. --}}
                                <x-ui.table.cell class="relative flex min-w-0 items-center gap-2 pl-5">
                                    @if ($risk || $review)
                                        <span @class(['absolute top-1/2 left-1 size-1.5 -translate-y-1/2 rounded-full', 'bg-error' => $risk, 'bg-warning' => $review]) aria-label="{{ $risk ? 'At risk' : 'To review' }}"></span>
                                    @endif
                                    <span @class(['font-medium tabular-nums', 'text-error' => $risk, 'text-neutral-950 dark:text-fg' => ! $risk])>{{ $port['port'] }}</span>
                                    <span class="text-[12px] text-neutral-500 uppercase dark:text-fg-dim">{{ $port['proto'] }}</span>
                                </x-ui.table.cell>
                                <x-ui.table.cell :class="$cell">{{ $port['service'] ?? '—' }}</x-ui.table.cell>
                                <x-ui.table.cell :class="$cell" title="{{ implode(', ', $port['addresses']) }}">
                                    {{ \App\Support\ServerExposure::SCOPES[$port['scope']] }}@if (in_array($port['scope'], ['public', 'private', 'vpn'], true)) <span class="opacity-70">({{ implode(', ', $port['addresses']) }})</span>@endif
                                </x-ui.table.cell>
                                <x-ui.table.cell class="flex min-w-0 items-center gap-1.5 text-[12px] text-neutral-700 dark:text-fg">
                                    <x-reicon :name="$port['docker'] ? 'docker' : 'cpu'" class="size-4 shrink-0 opacity-70" />
                                    @if ($port['href'])
                                        <a href="{{ $port['href'] }}" {{ wireNavigate() }} class="truncate underline decoration-neutral-300 underline-offset-2 hover:decoration-current dark:decoration-white/20">{{ $port['owner'] }}</a>
                                    @else
                                        <span class="truncate">{{ $port['owner'] ?? 'Unknown' }}</span>
                                    @endif
                                </x-ui.table.cell>
                                {{-- The note says what to do, so it wraps and is never cut. --}}
                                <x-ui.table.cell @class(['min-w-0 text-[12px] leading-snug', 'text-error' => $risk, 'text-neutral-600 dark:text-fg-dim' => ! $risk])>{{ $port['note'] }}</x-ui.table.cell>
                            </x-ui.table.row>
                        @endforeach
                        <x-slot:footer>
                            <x-table-pagination :from="$ports->firstItem()" :to="$ports->lastItem()"
                                :total="$ports->total()" :current-page="$ports->currentPage()"
                                :last-page="$ports->lastPage()" wire-target="previousPage,nextPage,portsPerPage"
                                previous-action="previousPage('portsPage')" next-action="nextPage('portsPage')">
                                <x-slot:pageSize>
                                    <x-page-size-select model="portsPerPage" livewire storage-key="coolify.page-size.server-open-ports" />
                                </x-slot:pageSize>
                            </x-table-pagination>
                        </x-slot:footer>
                    </x-ui.table>
                @endif
            </x-ui.section>
        </div>
    </div>
</div>
