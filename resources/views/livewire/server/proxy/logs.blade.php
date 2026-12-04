<div>
    <x-slot:title>
        Proxy Logs | Coolify
    </x-slot>
    <livewire:server.navbar :server="$server" />
    <div
        class="server-settings-workspace application-settings-workspace mt-4 grid w-full max-w-none min-w-0 gap-8 lg:mt-0 xl:grid-cols-[210px_minmax(0,1fr)] xl:gap-8">
        <x-server.sidebar :server="$server" activeMenu="proxy" activeSubMenu="logs" />
        <div class="application-settings-form w-full">
            <x-ui.section title="Proxy logs"
                info="Search, filter, follow, copy, or download recent output from the Coolify proxy container."
                class="logs-settings-section">
                <x-slot:actions>
                    <div id="proxy-log-actions" class="contents" wire:ignore></div>
                </x-slot:actions>
                <div class="settings-log-panel">
                    <livewire:project.shared.get-logs :server="$server" container="coolify-proxy"
                        displayName="Coolify Proxy" :collapsible="false" actions-target="#proxy-log-actions" />
                </div>
            </x-ui.section>
        </div>
    </div>
</div>
