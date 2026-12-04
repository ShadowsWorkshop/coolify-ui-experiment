{{--
    Terminal access of a server: a field in the Configuration section of its General page, a select like Server role.
    A change asks first (the server name and the password), then applies at once for every user.
--}}
@php
    $terminalOptions = [
        ['value' => 'on', 'label' => 'On', 'tone' => 'success', 'description' => 'Team admins can open a terminal on this server and its containers.'],
        ['value' => 'off', 'label' => 'Off', 'tone' => 'neutral', 'description' => 'No one can open a terminal from the dashboard, administrators included.'],
    ];
@endphp
<div data-terminal-access="{{ $isTerminalEnabled ? 'on' : 'off' }}">
    <x-ui.field label="Terminal access">
        <x-slot:labelSuffix><x-ui.tooltip label="About Terminal access" align="start"><x-slot:content>The terminal of the dashboard, for this server and its containers. Off blocks it for every user, administrators included. Only administrators and owners can change it.</x-slot:content></x-ui.tooltip></x-slot:labelSuffix>
        <x-ui.select canGate="update" :canResource="$server" id="terminalAccess" onChange="requestTerminalChange" :options="$terminalOptions" />
    </x-ui.field>

    {{-- On the body: this field is inside the form of the General page, and the dialog has its own fields. --}}
    @teleport('body')
    <div wire:key="terminal-access-change-{{ $isTerminalEnabled ? 'on' : 'off' }}">
        <x-modal-confirmation title="{{ $isTerminalEnabled ? 'Turn off terminal access?' : 'Turn on terminal access?' }}"
            temporaryDisableTwoStepConfirmation submitAction="toggleTerminal" :actions="[
                $isTerminalEnabled
                    ? 'No one can open a terminal on this server or its containers from the dashboard, administrators included.'
                    : 'Team admins can open a terminal on this server and its containers from the dashboard.',
                'The change applies at once, for every user.',
            ]" confirmationText="{{ $server->name }}" shortConfirmationLabel="Server Name"
            step3ButtonText="{{ $isTerminalEnabled ? 'Turn off terminal access' : 'Turn on terminal access' }}">
            <x-slot:trigger>
                <x-ui.button id="terminal-access-confirmation-trigger" class="hidden" aria-hidden="true" />
            </x-slot:trigger>
        </x-modal-confirmation>
    </div>
    @endteleport

    @script
        <script>
            $wire.on('open-terminal-access-confirmation', () => {
                document.getElementById('terminal-access-confirmation-trigger')?.click();
            });
        </script>
    @endscript
</div>
