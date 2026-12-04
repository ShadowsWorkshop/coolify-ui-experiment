{{-- DNS menu: check all DNS, Domain Connect (Cloud only + key) and/or generic Type/Name/Value records. --}}
@php
    $domainConnectAvailable = $this->domainConnectAvailable();
    $dnsAuthResource = property_exists($this, 'application') ? $this->application : $this->service;
@endphp

<x-ui.menu hover :size="$size ?? 'md'" label="DNS" panel-class="w-56! min-w-56!">
    <x-slot:trigger>
        <x-ui.button :size="$size ?? 'md'" tooltip="DNS checks and records for this server">
            <x-reicon name="globe" class="size-3.5" />
            DNS
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2"
                stroke="currentColor" class="size-3.5 shrink-0 opacity-60" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="m8 9 4-4 4 4m0 6-4 4-4-4" />
            </svg>
        </x-ui.button>
    </x-slot:trigger>
    @if ($showCheckAllDns ?? false)
        <x-ui.menu.item icon="refresh" wire:click="checkAllDns" wire:loading.attr="disabled"
            wire:target="checkAllDns,checkDomainDns">
            Check all DNS
        </x-ui.menu.item>
    @endif
    @if ($domainConnectAvailable)
        <x-ui.menu.item icon="globe" wire:click="openCloudflareAutoconfigureModal">
            Cloudflare
        </x-ui.menu.item>
    @endif
    <x-ui.menu.item icon="documentation" wire:click="openManualDnsRecords">
        Manual records
    </x-ui.menu.item>
</x-ui.menu>

@if ($showCloudflareAutoconfigureModal && $domainConnectAvailable)
    <div x-data="{ modalOpen: @entangle('showCloudflareAutoconfigureModal') }">
        <x-ui.dialog.panel show="modalOpen" close="modalOpen = false; $wire.closeCloudflareAutoconfigureModal()"
            title="Configure DNS on Cloudflare" size="md" body-class="flex flex-col gap-4">
            @php
                $cloudflareHosts = $this->allDomainHostnames();
            @endphp
            <p class="text-sm leading-6 text-neutral-600 dark:text-fg-dim">
                Opens Cloudflare Domain Connect for every domain on this resource, with A records
                prefilled to this server’s IP. Authorize each change in Cloudflare.
            </p>

            <div>
                <p class="mb-1.5 text-sm font-medium text-black dark:text-white">Domains</p>
                <ul
                    class="max-h-40 space-y-1 overflow-y-auto rounded-md border border-neutral-200 bg-neutral-50 px-3 py-2 font-mono text-[13px] text-black dark:border-coolgray-300 dark:bg-coolgray-100 dark:text-fg">
                    @foreach ($cloudflareHosts as $host)
                        <li>{{ $host }}</li>
                    @endforeach
                </ul>
            </div>

            <x-forms.input label="Server IP (A record target)"
                value="{{ $this->publicServerIpForDomainConnect() ?: 'Unavailable' }}" readonly
                helper="This IP is taken from the destination server." />

            <x-slot:footer>
                <x-forms.button type="button" wire:click="closeCloudflareAutoconfigureModal">
                    Cancel
                </x-forms.button>
                <x-forms.button type="button" wire:click="applyCloudflareAutoconfigure"
                    isHighlighted>
                    Open Cloudflare
                    <x-external-link class="size-3 opacity-70" />
                </x-forms.button>
            </x-slot:footer>
        </x-ui.dialog.panel>
    </div>
@endif

{{-- Always mounted so open/close is Alpine-only (no Livewire round-trip). --}}
@php
    $dnsHints = $this->dnsRecordHints();
    $dnsCopyText = $this->dnsRecordsCopyText();
@endphp
<div
    x-data="{
        modalOpen: false,
        openDnsRecords() {
            this.modalOpen = true;
        },
        closeDnsRecords() {
            this.modalOpen = false;
        },
        async recheckDns() {
            this.modalOpen = true;
            try {
                await $wire.recheckDnsRecordsInModal();
            } finally {
                // Re-assert open after Livewire morph may re-init Alpine.
                this.modalOpen = true;
            }
        },
    }"
    @open-dns-records-modal.window="openDnsRecords()">
    <x-ui.dialog.panel show="modalOpen" close="closeDnsRecords()" title="DNS entries" size="lg"
        body-class="flex flex-col gap-4">
        <p class="text-sm leading-6 text-neutral-600 dark:text-fg-dim">
            Hosts that still need DNS at your provider (working domains are omitted). Create matching
            Type / Name / Value records so traffic reaches this server.
        </p>

        @if (blank($serverIp) && count($dnsHints) === 0)
            <x-callout type="warning" title="No server IP">
                Could not determine a public IP for this destination. Set the server IP (or instance public IPv4 for localhost) first.
            </x-callout>
        @elseif (count($dnsHints) === 0)
            <x-callout type="info" title="Nothing to configure">
                No pending DNS entries. All listed domains already resolve correctly, or no domains are configured yet.
                Use Recheck after changing DNS.
            </x-callout>
        @else
            @if (collect($dnsProviderProposals)->isNotEmpty() && collect($dnsHints)->contains(fn (array $record): bool => ! \App\Support\DnsRecordHints::isPublicAddress($record['value'])))
                <x-callout type="warning" title="No public IP">
                    {{ \App\Support\DnsRecordHints::NO_PUBLIC_ADDRESS_MESSAGE }}
                </x-callout>
            @endif
            <x-ui.table as="table" :collapse="false" min-width="32rem" label="DNS entries">
                <x-slot:head>
                    <x-ui.table.th>Type</x-ui.table.th>
                    <x-ui.table.th>Name</x-ui.table.th>
                    <x-ui.table.th>Value</x-ui.table.th>
                    <x-ui.table.th align="right"><span class="sr-only">Action</span></x-ui.table.th>
                </x-slot:head>
                @foreach ($dnsHints as $record)
                    <x-ui.table.row>
                        <x-ui.table.cell>{{ $record['type'] }}</x-ui.table.cell>
                        <x-ui.table.cell>
                            @include('livewire.project.shared.partials.dns-copy-cell', [
                                'text' => $record['name'],
                                'label' => 'Copy name',
                                'break' => true,
                            ])
                        </x-ui.table.cell>
                        <x-ui.table.cell>
                            @include('livewire.project.shared.partials.dns-copy-cell', [
                                'text' => $record['value'],
                                'label' => 'Copy value',
                                'break' => true,
                            ])
                        </x-ui.table.cell>
                        <x-ui.table.cell align="right">
                            @php($recordProviders = \App\Support\DnsRecordHints::isPublicAddress($record['value']) ? collect($dnsProviderProposals)->where('hostname', $record['name'])->where('managed', false) : collect())
                            @foreach ($recordProviders as $provider)
                                <x-forms.button type="button"
                                    wire:click="createManagedDnsRecord({{ \Illuminate\Support\Js::from($record['name']) }}, {{ $provider['zone_id'] }}, {{ \Illuminate\Support\Js::from($record['value']) }})"
                                    wire:target="createManagedDnsRecord"
                                    canGate="update" :canResource="$dnsAuthResource">
                                    Add with {{ $provider['credential'] }}
                                </x-forms.button>
                            @endforeach
                        </x-ui.table.cell>
                    </x-ui.table.row>
                @endforeach
            </x-ui.table>

            @if (filled($dnsCopyText))
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <p class="text-[12px] text-neutral-500 dark:text-fg-dim">
                        {{ count($dnsHints) }}
                        {{ count($dnsHints) === 1 ? 'entry' : 'entries' }}
                        · BIND zone format
                    </p>
                    <x-ui.button class="shrink-0" tooltip="Copy as BIND-compatible zone file" x-data="copyButton"
                        data-copy-text="{{ $dnsCopyText }}" x-on:click.prevent="copy($el.dataset.copyText)">
                        <span x-text="copied ? 'Copied' : 'Copy all'"></span>
                    </x-ui.button>
                </div>
            @endif
        @endif

        <x-slot:footer>
            <x-forms.button type="button" @click="recheckDns()" class="mr-auto"
                wire:target="recheckDnsRecordsInModal,checkAllDns,checkDomainDns"
                title="Recheck DNS">
                <x-reicon name="refresh" class="size-3.5" />
                Recheck
            </x-forms.button>
            <x-forms.button type="button" @click="closeDnsRecords()" isHighlighted>
                Done
            </x-forms.button>
        </x-slot:footer>
    </x-ui.dialog.panel>
</div>
