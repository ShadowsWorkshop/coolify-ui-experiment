<div>
    <x-slot:title>
        {{ data_get_str($server, 'name')->limit(10) }} > Vulnerabilities | Coolify
    </x-slot>

    <livewire:server.navbar :server="$server" />

    <div
        class="server-settings-workspace application-settings-workspace mt-4 grid w-full max-w-none min-w-0 gap-8 lg:mt-0 xl:grid-cols-[210px_minmax(0,1fr)] xl:gap-8">
        <x-server.sidebar :server="$server" activeMenu="security" activeSubMenu="vulnerabilities" />

        <div class="application-settings-form flex w-full min-w-0 flex-col gap-6">
            {{-- The findings of the scans. The scanner (on or off, limits, rules) is on Security › Scanner. --}}
            <livewire:server.security.host-vulnerabilities :server_uuid="$server->uuid" :key="'host-vulnerabilities-'.$server->uuid" />
        </div>
    </div>
</div>
