{{-- Host, port, and directory of an SFTP or FTPS storage (the serverParts property). --}}
<div class="grid gap-4 sm:grid-cols-[minmax(0,1fr)_8rem]">
    <x-ui.field label="Host" for="serverParts-host" required error-key="endpoint" class="min-w-0">
        <x-ui.input id="serverParts-host" wire:model="serverParts.host"
            placeholder="backup.example.com or 192.168.1.50" autocomplete="off" required
            :disabled="$disabled ?? false" :invalid="$errors->has('endpoint')" />
    </x-ui.field>
    <x-ui.field label="Port" for="serverParts-port" class="min-w-0">
        <x-ui.input id="serverParts-port" type="number" :stepper="false" wire:model="serverParts.port"
            placeholder="{{ $defaultPort }}" min="1" max="65535" inputmode="numeric"
            :disabled="$disabled ?? false" />
    </x-ui.field>
    <x-ui.field label="Directory" for="serverParts-path" class="min-w-0 sm:col-span-2"
        description="Absolute path from the root of the server, for example home/user/backups. Leave it empty to use the login directory.">
        <x-ui.input id="serverParts-path" wire:model="serverParts.path"
            placeholder="backups/coolify" autocomplete="off" :disabled="$disabled ?? false" />
    </x-ui.field>
</div>
