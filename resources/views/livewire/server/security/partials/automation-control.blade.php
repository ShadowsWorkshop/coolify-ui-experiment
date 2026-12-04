{{-- One control on a node of the Automation circuits (livewire/server/security/automation.blade.php). $c: the control. --}}
@switch($c)
    @case('check-frequency')
        <span class="inline-block w-36 align-middle"><x-ui.select id="frequency" onChange="saveFrequency" aria-label="How often" canGate="update" :canResource="$server" :options="$frequencyOptions" /></span>
        @break
    @case('check-time')
        @if ($frequency !== 'custom')
            <span class="inline-block w-24 align-middle"><x-ui.select id="checkTime" onChange="saveCheckTime" aria-label="Time of the check" canGate="update" :canResource="$server" :options="$checkTimeOptions" /></span>
        @endif
        @break
    @case('system-install')
        <x-ui.switch :checked="$systemInstall" :disabled="! $canUpdate" x-on:click.prevent="{{ $systemClick }}" aria-label="Install all updates automatically" />
        @break
    @case('system-when')
        <span class="inline-block w-52 align-middle"><x-ui.select id="systemWhen" onChange="saveSystemWhen" aria-label="When" canGate="update" :canResource="$server" :options="$systemWhenOptions" /></span>
        @break
    @case('security')
        <x-ui.switch :checked="$autoSecurityUpdates" :disabled="! $canUpdate" x-on:click.prevent="{{ $updatesClick }}" aria-label="Install security fixes automatically" />
        @break
    @case('security-time')
        <span class="inline-block w-24 align-middle"><x-ui.select id="autoSecurityUpdatesTime" onChange="saveTime" aria-label="Time" canGate="update" :canResource="$server" :options="$timeOptions" /></span>
        @break
    @case('reboot')
        <x-ui.switch :checked="$autoReboot" :disabled="! $canUpdate || ! $autoSecurityUpdates" x-on:click.prevent="{{ $rebootClick }}" aria-label="Reboot after a kernel fix" />
        @break
    @case('docker')
        <x-ui.switch :checked="$dockerUpdates" :disabled="! $canUpdate || ! $autoSecurityUpdates" x-on:click.prevent="{{ $dockerClick }}" aria-label="Allow fixes that restart Docker" />
        @break
@endswitch
