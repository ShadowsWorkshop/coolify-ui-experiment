@php
    $settings = $server->settings;
    $disabled = (bool) $settings->is_ssh_host_key_check_disabled;
    // "SHA256:abc… (ssh-ed25519)" => the full hash, the part after "SHA256:" and the short key type.
    $parse = fn (string $fingerprint) => [
        'hash' => \Illuminate\Support\Str::before($fingerprint, ' ('),
        'body' => \Illuminate\Support\Str::of($fingerprint)->before(' (')->after('SHA256:')->toString(),
        'type' => \Illuminate\Support\Str::of($fingerprint)->between('(', ')')->replace(['ssh-', 'ecdsa-sha2-'], '')->upper()->toString(),
    ];
    $saved = isset($fingerprints[0]) ? $parse($fingerprints[0]) : null;
    $new = isset($pendingFingerprints[0]) ? $parse($pendingFingerprints[0]) : null;
    $moreKeys = max(count($fingerprints) - 1, 0);
    $off = $disabled || $mode === 'off';
    // match: the server sends the key that Coolify saved. changed: another key answered. off: no check. empty: no key yet.
    $state = $new ? 'changed' : ($off ? 'off' : ($saved ? 'match' : 'empty'));
    // The rule for another key. "Do not check" turns the check off (and a rule turns it on again), with a confirmation.
    $modes = [
        ['value' => 'warn', 'label' => 'Warn and connect', 'tone' => 'warning',
            'description' => $instanceMode === 'enforce' ? 'Not allowed on this instance.' : 'Connect and show a warning.',
            'disabled' => $instanceMode === 'enforce'],
        ['value' => 'enforce', 'label' => 'Refuse to connect', 'tone' => 'error', 'description' => 'Stop until you approve the new key.'],
        ['value' => 'off', 'label' => 'Do not check', 'tone' => 'neutral', 'description' => 'Connect to any key.'],
    ];
    // The second lane: what leaves the server.
    $laneIn = match ($state) {
        'changed' => 'Another key answered',
        'off' => 'Any key',
        default => 'Another key',
    };
@endphp

{{--
    Security (the SSH host key), drawn as a circuit. Top lane: the server, its key, Coolify (green while the server
    sends the key that Coolify saved). Second lane: another key leaves the server, meets the rule (the dropdown is
    the gate) and reaches Coolify ("warn") or stops at the gate ("enforce"). A changed key splits the key into the
    saved key and the new key.
    The actions sit on what they change: the reset icon on the saved key, "Trust" on the new key, "Do not check" in
    the dropdown. The circuit has a field title ("Host key"), as the Icon field of the General page.
    CSS: resources/css/ui/connection.css (.hk).
--}}
<x-ui.section id="server-host-key-section" title="Security"
    info="How Coolify makes sure that it talks to this server and not to another machine.">
    <x-ui.field label="Host key">
    {{-- Same info tooltip as the section titles; one line, so the slot stays empty. --}}
    <x-slot:labelSuffix><x-ui.tooltip label="About Host key" align="start"><x-slot:content>Every SSH server has a host key. Coolify saves it on the first connection and compares it on every connection after that. To compare it yourself, run <code>ssh-keygen -lf /etc/ssh/ssh_host_ed25519_key.pub</code> on the server.</x-slot:content></x-ui.tooltip></x-slot:labelSuffix>
    <div class="hk-wrap">
        {{-- The lane follows the dropdown at once. "Do not check", and a rule while the check is off, ask in a dialog
             first; the other rules save at once. A choice that is not saved goes back. --}}
        <div class="hk" data-state="{{ $state }}" data-mode="{{ $mode }}" wire:key="host-key-circuit-{{ $state }}-{{ $mode }}"
            x-data="{
                saved: @js($mode),
                mode: @js($mode),
                init() {
                    this.$watch('mode', (value) => this.choose(value));
                },
                choose(value) {
                    if (value === this.saved) return;
                    if (value === 'off') return this.$dispatch('host-key-ask', { dialog: 'off' });
                    if (this.saved === 'off') return this.$dispatch('host-key-ask', { dialog: 'on', mode: value });
                    this.$wire.setHostKeyCheckMode(value).then((result) => { if (result !== true) this.mode = this.saved; });
                },
            }" x-bind:data-mode="mode" x-on:host-key-ask-closed.window="mode = saved">
            {{-- The server's end: it sends its key. --}}
            <span class="cxm hk-tile" data-side="sent" title="{{ $server->name }}">
                @if (filled($server->icon_path))
                    <img src="{{ route('server.icon', ['server_uuid' => $server->uuid]) }}" alt="" class="is-photo" />
                @else
                    <x-reicon name="servers" variant="duotone" />
                @endif
                <span class="sr-only">{{ $server->name }} sends</span>
            </span>
            <span class="hk-wire" data-side="sent" aria-hidden="true"></span>

            {{-- The key between them --}}
            @if ($new)
                <div class="hk-key is-pair" wire:key="host-key-pending-{{ hash('sha256', $settings->ssh_host_key_pending) }}">
                    <span class="hk-ring" title="The keys are not the same">
                        <svg viewBox="0 0 12 12" fill="none" aria-hidden="true"><path d="M2.6 4.3h6.8M2.6 7.7h6.8M7.9 2.2 4.1 9.8" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>
                        <span class="sr-only">The keys are not the same</span>
                    </span>
                    @if ($saved)
                        <div class="hk-key-row" data-side="saved">
                            <span class="hk-tag">Saved</span>
                            <span class="hk-fp"><i>SHA256:</i>{{ $saved['body'] }}</span>
                            <x-ui.clipboard :value="$saved['hash']" label="Copy the saved fingerprint" />
                            <button type="button" class="icon-button hk-reset" title="Reset key" aria-label="Reset key" x-on:click="$dispatch('host-key-ask', { dialog: 'reset' })"><x-reicon name="refresh3" class="size-[13px]" /></button>
                        </div>
                    @endif
                    <div class="hk-key-row" data-side="new">
                        <span class="hk-tag">New</span>
                        <span class="hk-fp"><i>SHA256:</i>{{ $new['body'] }}</span>
                        @if ($new['type'] !== ($saved['type'] ?? $new['type']))
                            <span class="hk-type">{{ $new['type'] }}</span>
                        @endif
                        <x-ui.clipboard :value="$new['hash']" label="Copy the new fingerprint" />
                        @can('update', $server)
                            <button type="button" class="hk-trust" title="Trust new key" x-on:click="$dispatch('host-key-ask', { dialog: 'trust' })">Trust</button>
                        @endcan
                        @unless ($saved)
                            <button type="button" class="icon-button hk-reset" title="Reset key" aria-label="Reset key" x-on:click="$dispatch('host-key-ask', { dialog: 'reset' })"><x-reicon name="refresh3" class="size-[13px]" /></button>
                        @endunless
                    </div>
                </div>
            @elseif ($saved)
                <div class="hk-key">
                    <span class="hk-ring" title="{{ $off ? 'Not checked' : 'The server sends the key that Coolify saved' }}">
                        @if ($off)
                            <svg viewBox="0 0 12 12" fill="none" aria-hidden="true"><path d="M3 6h6" stroke="currentColor" stroke-width="1.9" stroke-linecap="round"/></svg>
                        @else
                            <svg viewBox="0 0 12 12" fill="none" aria-hidden="true"><path d="m2.6 6.2 2.2 2.2 4.6-4.8" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        @endif
                        <span class="sr-only">{{ $off ? 'Not checked' : 'The server sends the key that Coolify saved' }}</span>
                    </span>
                    <span class="hk-fp" title="{{ $saved['type'] }} host key"><i>SHA256:</i>{{ $saved['body'] }}</span>
                    <span class="hk-type" @if ($moreKeys) title="{{ implode("\n", array_slice($fingerprints, 1)) }}" @endif>{{ $saved['type'] }}@if ($moreKeys) +{{ $moreKeys }}@endif</span>
                    <x-ui.clipboard :value="$saved['hash']" label="Copy the fingerprint" />
                    <button type="button" class="icon-button hk-reset" title="Reset key" aria-label="Reset key" x-on:click="$dispatch('host-key-ask', { dialog: 'reset' })"><x-reicon name="refresh3" class="size-[13px]" /></button>
                </div>
            @else
                <div class="hk-key is-empty">
                    <span class="hk-ring" aria-hidden="true"></span>
                    <span class="hk-fp">The first connection saves the server's key here</span>
                </div>
            @endif

            {{-- Coolify's end: it compares the key with the one it saved. --}}
            <span class="hk-wire" data-side="saved" aria-hidden="true"></span>
            <span class="cxm hk-tile" data-side="saved" title="Coolify">
                <img src="/coolify-logo.svg" alt="" />
                <span class="sr-only">Coolify compares</span>
            </span>
            @if ($new)
                {{-- Coolify stands at the saved key (the top row): the lane rises to it. --}}
                <span class="hk-riser" aria-hidden="true"></span>
            @endif

            {{-- The second lane: another key leaves the server, meets the rule (the gate) and reaches Coolify, or stops. --}}
            <div class="hk-lane">
                <span class="hk-lane-in">
                    <span class="hk-lane-text">{{ $laneIn }}</span>
                    <span class="hk-dash has-arrow" aria-hidden="true"></span>
                </span>
                <div class="hk-select">
                    <x-ui.select label="When the host key changes" id="checkMode" :wire="false" :value="$mode" x-model="mode"
                        :disabled="$instanceMode === 'off'" :options="$modes" />
                </div>
                {{-- Both ends of the lane are in the page; the rule shows one (CSS, data-mode). --}}
                <span class="hk-lane-out">
                    <span class="hk-pass">
                        <span class="hk-dash" aria-hidden="true"></span>
                        <span class="hk-lane-text" x-text="mode === 'off' ? 'connects unchecked' : 'still connects'">{{ $mode === 'off' ? 'connects unchecked' : 'still connects' }}</span>
                        <span class="hk-dash is-tail" aria-hidden="true"></span>
                    </span>
                    <span class="hk-block">
                        <span class="hk-stop" aria-hidden="true"><svg viewBox="0 0 12 12" fill="none"><path d="m3.5 3.5 5 5m0-5-5 5" stroke="currentColor" stroke-width="1.9" stroke-linecap="round"/></svg></span>
                        <span class="hk-lane-text">does not connect</span>
                    </span>
                </span>
            </div>
            @if ($instanceMode === 'off')
                <span class="hk-note">The check is off for this instance.</span>
            @endif
        </div>

        {{-- The confirmation dialogs. The reset icon and the dropdown open them (host-key-ask). A dialog of the
             dropdown that closes without a change sends the dropdown back (host-key-ask-closed). --}}
        <div class="hidden" wire:key="host-key-dialogs">
            @if ($new)
                @can('update', $server)
                    {{-- Keyed by the new key: the dialog trusts the key that the page shows. --}}
                    <div wire:key="host-key-trust-{{ hash('sha256', $settings->ssh_host_key_pending) }}">
                        <x-modal-confirmation title="Trust the new host key?" temporaryDisableTwoStepConfirmation
                            buttonTitle="Trust new key"
                            submitAction="trustPendingKey('{{ hash('sha256', $settings->ssh_host_key_pending) }}')"
                            :actions="[
                                'Coolify trusts the new host key and stops trusting the old key.',
                                'Only do this after you compared the new key with the key on the server.',
                            ]" confirmationText="{{ $server->name }}"
                            shortConfirmationLabel="Server Name" step3ButtonText="Trust New Key"
                            x-on:host-key-ask.window="if ($event.detail.dialog === 'trust') modalOpen = true" />
                    </div>
                @endcan
            @endif
            <x-modal-confirmation title="Reset the host key?" temporaryDisableTwoStepConfirmation
                buttonTitle="Reset key" submitAction="resetHostKey" :actions="[
                    'Coolify removes the trusted key and the new key.',
                    'Coolify trusts the key that the server sends on the next connection.',
                ]" confirmationText="{{ $server->name }}" shortConfirmationLabel="Server Name"
                step3ButtonText="Reset Host Key"
                x-on:host-key-ask.window="if ($event.detail.dialog === 'reset') modalOpen = true" />
            <x-modal-confirmation title="Turn off the host key check?" temporaryDisableTwoStepConfirmation
                buttonTitle="Turn off check" submitAction="setHostKeyCheckDisabled(1)" :actions="[
                    'Coolify does not check the host key of this server.',
                    'Use this only for a server that changes its host key often, for example a load balancer address or a server that you rebuild often.',
                ]" confirmationText="{{ $server->name }}" shortConfirmationLabel="Server Name"
                step3ButtonText="Confirm"
                x-on:host-key-ask.window="if ($event.detail.dialog === 'off') modalOpen = true"
                x-init="$watch('modalOpen', function (open) { if (! open && ! submitting) $dispatch('host-key-ask-closed') })" />
            <x-modal-confirmation title="Turn on the host key check?" temporaryDisableTwoStepConfirmation
                buttonTitle="Turn on check" submitAction="setHostKeyCheckMode(warn)"
                :actions="['Coolify checks the host key of this server again.']"
                confirmationText="{{ $server->name }}" shortConfirmationLabel="Server Name"
                step3ButtonText="Confirm"
                x-on:host-key-ask.window="if ($event.detail.dialog === 'on') { submitAction = 'setHostKeyCheckMode(' + $event.detail.mode + ')'; modalOpen = true }"
                x-init="$watch('modalOpen', function (open) { if (! open && ! submitting) $dispatch('host-key-ask-closed') })" />
        </div>
    </div>
    </x-ui.field>
</x-ui.section>
