{{-- Overview of an application (App\Livewire\Project\Application\Overview), the same order as the server Overview:
     Action required, what runs, resource usage, recent deployments. --}}
@php
    $source = $runs['source'];
@endphp
<div class="flex w-full min-w-0 flex-col gap-6" data-testid="application-overview">
    <x-server.attention id="application-attention-section" :items="$items" :ignored="$ignored" :can-update="$canUpdate"
        info="What to fix on this application, most urgent first." storage-key="coolify.page-size.application-attention"
        empty-testid="application-all-good" />

    {{-- Live runtime: a ring with one part per container (replica) and the running count, the facts beside it (as the
         Resource usage gauges), then one panel per server with a tile per replica. Scaling adds panels, replicas add
         tiles. The containers are read live after the page shows (loadContainers()). --}}
    @php
        $total = count($containers);
        $running = collect($containers)->whereIn('tone', ['success', 'warning'])->count();
        $servers = collect($runs['servers'])->map(fn (array $server) => [
            ...$server,
            'containers' => collect($containers)->where('serverId', $server['id'])->values()->all(),
            'unreadable' => in_array($server['name'], $unreadable, true),
        ])->all();
        $domains = $runs['domains'];
        // Replicas (several containers on one server) and several servers (Scaling) do not go together.
        $replicaServer = collect($servers)->first(fn ($server) => count($server['containers']) > 1);
        $radius = 42;
        $circumference = 2 * M_PI * $radius;
        $part = $circumference / max(1, $total);
        $gap = $total > 1 ? 4 : 0;
        $toneVar = fn (string $tone) => match ($tone) { 'success' => 'var(--color-success)', 'warning' => 'var(--color-warning)', 'error' => 'var(--color-error)', default => 'var(--color-neutral-400)' };
        $toneRing = fn (string $tone) => match ($tone) { 'success' => 'border-success', 'warning' => 'border-warning', 'error' => 'border-error', default => 'border-neutral-300 dark:border-white/20' };
        $toneText = fn (string $tone) => match ($tone) { 'success' => 'text-success', 'warning' => 'text-orange-500 dark:text-warning', 'error' => 'text-error', default => 'text-neutral-500 dark:text-fg-dim' };
        $factRow = 'flex min-w-0 items-center gap-3 py-2.5';
        $factLabel = 'w-24 shrink-0 text-[13px] text-neutral-600 dark:text-fg-dim';
    @endphp
    <x-ui.section id="application-state-section" title="Live runtime"
        info="The containers of this application. It runs either as replicas (several containers on one server) or on several servers (one container on each, see Scaling), not both. The proxy sends the requests of the domains to the running containers.">
        <x-slot:actions>
            <x-ui.button size="sm" square label="Refresh" wire:click="loadContainers" wire:loading.attr="disabled" wire:target="loadContainers">
                <x-reicon name="refresh" variant="duotone" class="size-4" wire:loading.class="animate-spin" wire:target="loadContainers" />
            </x-ui.button>
            <x-ui.button size="sm" :href="route('project.application.servers', $routeParameters)" navigate>Scaling <x-reicon name="arrow-right" class="size-3.5" /></x-ui.button>
        </x-slot:actions>

        <div class="@container flex min-w-0 flex-col gap-4" wire:init="loadContainers">
            {{-- The ring and the facts. --}}
            <div class="grid min-w-0 items-center gap-6 @min-[40rem]:grid-cols-[9rem_minmax(0,1fr)]">
                <div class="relative mx-auto size-36" role="img" aria-label="{{ $containersLoaded ? $running.' of '.max($total, count($servers)).' running' : 'Reading containers' }}">
                    <svg viewBox="0 0 100 100" class="size-full -rotate-90">
                        <circle cx="50" cy="50" r="{{ $radius }}" fill="none" stroke-width="9" class="stroke-neutral-100 dark:stroke-white/[0.06]" />
                        @foreach ($containers as $index => $container)
                            <circle cx="50" cy="50" r="{{ $radius }}" fill="none" stroke-width="9"
                                style="stroke: {{ $toneVar($container['tone']) }};"
                                stroke-dasharray="{{ max(0.1, $part - $gap) }} {{ $circumference }}" stroke-dashoffset="{{ -$index * $part }}" />
                        @endforeach
                    </svg>
                    <span class="absolute inset-0 flex flex-col items-center justify-center">
                        @if ($containersLoaded)
                            {{-- Without containers: 0 of one per server (0/1). --}}
                            <span class="text-2xl font-semibold text-neutral-950 tabular-nums dark:text-fg">{{ $running }}<span class="text-base font-normal text-neutral-400 dark:text-fg-faint">/{{ max($total, count($servers)) }}</span></span>
                            <span class="text-[12px] text-neutral-500 dark:text-fg-dim">running</span>
                        @else
                            <x-reicon name="refresh" class="size-5 animate-spin text-neutral-400 dark:text-fg-faint" />
                        @endif
                    </span>
                </div>
                <div class="flex min-w-0 flex-col divide-y divide-neutral-200 dark:divide-white/[0.07]">
                    <div class="{{ $factRow }}">
                        <x-reicon :name="$runs['source']['icon']" class="size-4 shrink-0 text-neutral-400 dark:text-fg-faint" />
                        <span class="{{ $factLabel }}">{{ $runs['source']['name'] }}</span>
                        <a href="{{ $runs['source']['href'] }}" {{ wireNavigate() }} class="min-w-0 truncate text-[13px] font-semibold text-neutral-950 hover:underline dark:text-fg" title="{{ $runs['source']['title'] }}">{{ $runs['source']['title'] }}</a>
                        <span class="min-w-0 truncate text-[12px] text-neutral-500 dark:text-fg-dim">{{ collect($runs['source']['lines'])->join(' · ') }}</span>
                    </div>
                    <div class="{{ $factRow }}">
                        <x-reicon name="servers" class="size-4 shrink-0 text-neutral-400 dark:text-fg-faint" />
                        <span class="{{ $factLabel }}">{{ trans_choice('{1} Server|[2,*] Servers', count($servers)) }}</span>
                        <span class="text-[13px] font-semibold text-neutral-950 tabular-nums dark:text-fg">{{ count($servers) }}</span>
                        <span class="min-w-0 truncate text-[12px] text-neutral-500 dark:text-fg-dim">{{ collect($servers)->pluck('name')->join(', ') }}</span>
                    </div>
                    {{-- Scaling: replicas on one server, or one instance on each of several servers (never both). --}}
                    <div class="{{ $factRow }}" data-state-card="scaling">
                        <x-reicon name="rocket" class="size-4 shrink-0 text-neutral-400 dark:text-fg-faint" />
                        <span class="{{ $factLabel }}">Scaling</span>
                        {{-- Bold: the state and the server; the server is a link as the domains. --}}
                        <span class="min-w-0 truncate text-[13px] text-neutral-600 dark:text-fg-dim">
                            @if ($replicaServer)
                                <b class="font-semibold text-neutral-950 dark:text-fg">{{ count($replicaServer['containers']) }} replicas</b> on
                                <a href="{{ $replicaServer['href'] }}" {{ wireNavigate() }} class="font-semibold text-neutral-950 underline decoration-dotted decoration-neutral-400 underline-offset-[3px] dark:text-fg dark:decoration-white/30">{{ $replicaServer['name'] }}</a>
                            @elseif (count($servers) > 1)
                                <b class="font-semibold text-neutral-950 dark:text-fg">{{ count($servers) }} instances</b> on different servers
                            @else
                                <b class="font-semibold text-neutral-950 dark:text-fg">Not enabled</b> · one container on
                                <a href="{{ $servers[0]['href'] }}" {{ wireNavigate() }} class="font-semibold text-neutral-950 underline decoration-dotted decoration-neutral-400 underline-offset-[3px] dark:text-fg dark:decoration-white/30">{{ $servers[0]['name'] }}</a>
                            @endif
                        </span>
                    </div>
                    <div class="{{ $factRow }}" data-state-card="domains">
                        <x-reicon name="globe" class="size-4 shrink-0 text-neutral-400 dark:text-fg-faint" />
                        <span class="{{ $factLabel }}">{{ trans_choice('{0} Domains|{1} Domain|[2,*] Domains', count($domains)) }}</span>
                        <span class="text-[13px] font-semibold text-neutral-950 tabular-nums dark:text-fg">{{ count($domains) }}</span>
                        <span class="flex min-w-0 flex-1 items-center gap-3 overflow-hidden text-[12px]">
                            @forelse (array_slice($domains, 0, 3) as $domain)
                                <a href="{{ $domain['url'] }}" target="_blank" rel="noopener noreferrer" title="{{ $domain['url'] }}"
                                    class="min-w-0 truncate text-neutral-600 underline decoration-dotted decoration-neutral-400 underline-offset-[3px] hover:text-neutral-950 dark:text-fg-dim dark:decoration-white/30 dark:hover:text-fg">{{ $domain['host'] }}</a>
                            @empty
                                <span class="text-neutral-500 dark:text-fg-dim">Not reachable from the internet</span>
                            @endforelse
                            @if (count($domains) > 3)
                                <a href="{{ route('project.application.domains', $routeParameters) }}" {{ wireNavigate() }} class="shrink-0 text-neutral-500 hover:text-neutral-950 dark:text-fg-dim dark:hover:text-fg">+{{ count($domains) - 3 }} more</a>
                            @endif
                        </span>
                    </div>
                </div>
            </div>

            @foreach ($unreadable as $serverName)
                <x-ui.notice variant="row" tone="warning" title="The containers on {{ $serverName }} could not be read" detail="The server is not reachable. Its replicas are not shown." />
            @endforeach

            {{-- One panel per server, a tile per replica. --}}
            @foreach ($servers as $server)
                @continue($server['unreadable'])
                @php $up = collect($server['containers'])->whereIn('tone', ['success', 'warning'])->count(); @endphp
                <div class="min-w-0 rounded-xl border border-neutral-200 bg-neutral-50/60 dark:border-white/[0.07] dark:bg-white/[0.02]" wire:key="app-host-{{ $server['id'] }}" data-app-host="{{ $server['name'] }}">
                    <div class="flex min-w-0 items-center gap-2.5 px-3.5 py-3">
                        <x-server-icon :src="$server['icon']" :size="28" />
                        <span class="min-w-0">
                            <a href="{{ $server['href'] }}" {{ wireNavigate() }} class="block truncate text-[13px] font-semibold text-neutral-950 hover:underline dark:text-fg">{{ $server['name'] }}</a>
                            <span class="block text-[12px] text-neutral-500 dark:text-fg-dim">{{ ! $containersLoaded ? 'Reading containers…' : (count($server['containers']) === 0 ? 'No containers on this server. Deploy the application to start it.' : $up.' of '.count($server['containers']).' running') }}</span>
                        </span>
                        @if ($server['main'])<x-ui.badge variant="tag" class="ml-auto">Primary</x-ui.badge>@endif
                    </div>
                    @if ($containersLoaded && $server['containers'] !== [])
                        <div class="grid min-w-0 grid-cols-1 gap-2 px-3.5 pb-3 @min-[36rem]:grid-cols-2 @min-[56rem]:grid-cols-3">
                            @foreach ($server['containers'] as $container)
                                <div class="flex min-w-0 items-center gap-3 rounded-lg border border-neutral-200 bg-white px-3 py-2.5 dark:border-white/[0.07] dark:bg-white/[0.03]"
                                    wire:key="app-replica-{{ $container['key'] }}" data-app-container="{{ $container['name'] }}">
                                    <span class="flex size-8 shrink-0 items-center justify-center rounded-full border-2 text-neutral-600 dark:text-fg-dim {{ $toneRing($container['tone']) }}">
                                        <x-reicon name="box2" class="size-4" />
                                    </span>
                                    <span class="min-w-0 flex-1">
                                        <span class="flex min-w-0 items-baseline gap-1.5">
                                            <span class="text-[13px] font-semibold text-neutral-950 dark:text-fg">{{ count($server['containers']) > 1 ? 'Replica '.$loop->iteration : 'Container' }}</span>
                                            <span class="text-[12px] {{ $toneText($container['tone']) }}">{{ $container['label'] }}</span>
                                        </span>
                                        {{-- The IP on the destination network (others on hover), and how long it runs or since when it is stopped. --}}
                                        @php
                                            $up = in_array($container['tone'], ['success', 'warning'], true);
                                            $ips = $container['ips'] ?? [];
                                        @endphp
                                        <span class="block truncate text-[12px] text-neutral-500 tabular-nums dark:text-fg-dim" title="{{ $container['name'] }} · {{ $container['image'] }}{{ count($ips) > 1 ? ' · '.implode(', ', $ips) : '' }}">
                                            @if ($up){{ $ips[0] ?? 'No IP' }}{{ count($ips) > 1 ? ' +'.(count($ips) - 1) : '' }} · Up {{ \Illuminate\Support\Str::beforeLast($container['since'], ' ago') }}@else Stopped {{ $container['since'] }}@endif
                                        </span>
                                    </span>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
    </x-ui.section>

    <livewire:project.shared.metrics :resource="$application" overview chart-id="overview-metrics" :key="'application-usage-'.$application->uuid" />

    <livewire:server.recent-deployments :server="$application->destination->server" :application="$application"
        :key="'application-recent-deployments-'.$application->uuid" />
</div>
