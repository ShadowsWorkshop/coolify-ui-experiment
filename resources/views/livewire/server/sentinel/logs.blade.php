<div>
    <x-slot:title>
        Sentinel Logs | Coolify
    </x-slot>
    <livewire:server.navbar :server="$server" />
    <div
        class="server-settings-workspace application-settings-workspace mt-4 grid w-full max-w-none min-w-0 gap-8 lg:mt-0 xl:grid-cols-[210px_minmax(0,1fr)] xl:gap-8">
        <x-server.sidebar :server="$server" activeMenu="sentinel" activeSubMenu="logs" />
        <div class="application-settings-form w-full">
            <x-ui.section title="Sentinel logs"
                info="Search, filter, follow, copy, or download recent output from the Sentinel container."
                class="logs-settings-section">
                @if ($server->isSentinelEnabled())
                    @php
                        $sentinelStatus = $server->sentinelStatus();
                        [$sentinelStatusLabel, $sentinelStatusType] = match ($sentinelStatus) {
                            'waiting' => ['Waiting for first report', 'neutral'],
                            'in_sync' => ['In sync', 'success'],
                            default => ['Out of sync', 'warning'],
                        };
                    @endphp
                    <x-slot:actions>
                        <x-status-badge :status="$sentinelStatusLabel" :type="$sentinelStatusType"
                            class="logs-section-status-badge" />
                        <div id="sentinel-log-actions" class="contents" wire:ignore></div>
                    </x-slot:actions>
                    <div class="settings-log-panel">
                        <livewire:project.shared.get-logs :server="$server" container="coolify-sentinel"
                            displayName="Sentinel" :collapsible="false" actions-target="#sentinel-log-actions" />
                    </div>
                @else
                    <x-ui.empty size="sm" title="Sentinel is unavailable"
                        description="Sentinel does not run on build or Swarm servers."
                        icon="dashboard" />
                @endif
            </x-ui.section>
        </div>
    </div>
</div>
