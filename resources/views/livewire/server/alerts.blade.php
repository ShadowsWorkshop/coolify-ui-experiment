<div>
    <x-slot:title>
        {{ data_get_str($server, 'name')->limit(24) }} > Alerts | Coolify
    </x-slot>

    <livewire:server.navbar :server="$server" />

    <div
        class="server-settings-workspace application-settings-workspace mt-4 grid w-full max-w-none min-w-0 gap-8 lg:mt-0 xl:grid-cols-[210px_minmax(0,1fr)] xl:gap-8">
        <x-server.sidebar :server="$server" activeMenu="alerts" />
        <div class="flex w-full min-w-0 flex-col gap-6">
            <livewire:server.settings-section :server_uuid="$server->uuid" part="disk-alerts"
                :key="'server-disk-alerts-'.$server->uuid" />
        </div>
    </div>
</div>
