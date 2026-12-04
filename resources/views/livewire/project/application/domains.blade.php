@php
    $hasRows = count($domainRows) > 0;
    $hasDnsChecksInProgress = collect($domainRows)->contains(fn ($row) => $row['dns_status'] === 'checking');
    $hasHttpsDomains = collect($domainRows)->contains(
        fn ($row) => ! ($row['is_suggested'] ?? false) && str_starts_with(strtolower($row['url']), 'https://')
    );
@endphp

<div id="application-domains-section" class="domains-overview-container flex flex-col gap-4"
    x-data="{
        domainSearch: '',
        modalOpen: @js($showEditDomainModal || $editDomainDnsFailed),
        editingServiceLabel: @js($editingService ?? ''),
        openEditDomain(index, domain, parts, service, indexing, redirect, inheritedPort) {
            if (index !== undefined) {
                $wire.set('editingIndex', index, false);
                $wire.set('editingDomain', domain, false);
                $wire.set('editingDomainParts', parts, false);
                $wire.set('editingDomainPartsChanged', false, false);
                $wire.set('editingService', service, false);
                $wire.set('editingIndexing', indexing, false);
                $wire.set('editingRedirect', redirect, false);
                $wire.set('editingOriginalRedirect', redirect, false);
                $wire.set('editingDomainWasRegenerated', false, false);
                $wire.set('editingGeneratedHost', null, false);
                $wire.set('editingInheritedPort', inheritedPort ?? null, false);
            }
            this.editingServiceLabel = service ?? $wire.editingService ?? '';
            this.modalOpen = true;
            this.$nextTick(() => document.getElementById('editingDomainParts-host')?.focus?.());
        },
        closeEditDomain(discardDraft = true) {
            this.modalOpen = false;
            this.editingServiceLabel = '';
            if (discardDraft) this.$wire.cancelEdit();
        },
        matchesDomainSearch(value) {
            return !this.domainSearch.trim() || value.toLowerCase().includes(this.domainSearch.trim().toLowerCase());
        },
        hasDomainSearchResults(values) {
            return values.some((value) => this.matchesDomainSearch(value));
        },
    }"
    @open-edit-domain.window="openEditDomain()"
    @edit-domain-saved.window="closeEditDomain(false)">
    @if ($hasDnsChecksInProgress)
        <div class="hidden" wire:poll.2000ms="pollDnsChecks" aria-hidden="true"></div>
    @endif

    {{-- Header island: title, description and the page controls. --}}
    <x-application.settings-section id="domains-section" title="Domains"
        description="Every address this app answers to, checked against DNS and routed to the right port."
        class="scroll-mt-28">
        <x-slot:actions>
            @if ($hasRows)
                <x-table.search pill placeholder="Search services or domains" x-model="domainSearch" />
            @endif
            <div class="flex flex-wrap items-center gap-2">
                @can('update', $application)
                    <div class="relative shrink-0">
                        @include('livewire.project.shared.cloudflare-autoconfigure', ['showCheckAllDns' => $hasRows, 'size' => 'sm'])
                    </div>
                    @unless ($labelsAreWritable)
                        @if (! $isCompose || count($composeServices) > 0)
                            <x-modal-input title="Add domain" :closeOutside="false" :wireIgnore="false"
                                canGate="update" :canResource="$application">
                                <x-slot:content>
                                    <x-ui.button variant="primary" size="sm">
                                        <x-reicon name="plus" class="size-3.5" />
                                        Add domain
                                    </x-ui.button>
                                </x-slot:content>
                                <form wire:submit="addDomain" class="application-settings-form flex flex-col gap-4">
                                    @if ($isCompose && count($composeServices) > 0)
                                        <x-forms.listbox canGate="update" :canResource="$application" label="Service" id="newDomainService" required
                                            :options="collect($composeServices)->map(fn ($serviceName) => [
                                                'value' => $serviceName,
                                                'label' => $serviceName,
                                            ])->values()->all()"
                                            :disabled="! auth()->user()->can('update', $application)" />
                                    @endif

                                    <x-forms.domain-input id="newDomainParts" errorId="newDomain" />

                                    @if ($addDomainDnsFailed)
                                        <x-callout type="danger" title="DNS is not pointing to the right IP">
                                            This domain does not currently resolve to this server.
                                            Traffic may not reach Coolify until you update DNS.
                                            Are you sure you want to add it anyway?
                                            @if (filled($addDomainDnsMessage))
                                                <div class="pt-2">{{ $addDomainDnsMessage }}</div>
                                            @endif
                                        </x-callout>
                                    @endif

                                    <div class="flex flex-wrap items-center justify-between gap-2 pt-2">
                                        <x-forms.button type="button" wire:click="generateDomain">
                                            Generate domain
                                        </x-forms.button>
                                        <div class="flex flex-wrap gap-2">
                                            @if ($addDomainDnsFailed)
                                                <x-forms.button type="button" wire:click="confirmAddDomainDespiteDns" isError>
                                                    Continue
                                                </x-forms.button>
                                            @else
                                                <x-forms.button type="submit" isHighlighted>
                                                    Save
                                                </x-forms.button>
                                            @endif
                                        </div>
                                    </div>
                                </form>
                            </x-modal-input>
                        @endif
                    @endunless
                @endcan
            </div>
        </x-slot:actions>
    </x-application.settings-section>

    @if ($labelsAreWritable)
        <x-callout type="warning" title="Domains managed via labels" class="mb-4">
            This application has Custom labels. Set its domains in the labels: Configuration › Features › Custom labels.
            @unless ($isCompose)
                <a class="mt-2 block font-medium underline"
                    href="{{ route('project.application.configuration', [
                        'project_uuid' => data_get($application, 'environment.project.uuid'),
                        'environment_uuid' => data_get($application, 'environment.uuid'),
                        'application_uuid' => $application->uuid,
                    ]) }}#features-section"
                    {{ wireNavigate() }}>
                    Go to Features
                </a>
            @endunless
        </x-callout>
    @endif

    @if ($isCompose && count($composeServices) === 0)
        <x-callout type="info" title="No services">
            No non-database services found in the Docker Compose file. Domains can only be assigned to application
            services.
        </x-callout>
    @endif

    @cannot('update', $application)
        <x-callout type="danger" title="Insufficient permissions">
            You don't have permission to manage domains. Contact your team administrator for access.
        </x-callout>
    @endcannot

    @php
        $indexedRows = collect($domainRows)->map(fn ($row, $index) => $row + ['_index' => $index]);
        $configuredRows = $indexedRows->reject(fn ($row) => (bool) ($row['is_suggested'] ?? false))->values();
        $suggestedRows = $indexedRows->filter(fn ($row) => (bool) ($row['is_suggested'] ?? false))->values();
        if ($isCompose) {
            $serviceOrder = collect($composeServices)
                ->filter(fn ($serviceName) => $configuredRows->contains('service', $serviceName))
                ->values()
                ->merge($configuredRows->pluck('service')->filter()->unique()->reject(fn ($name) => in_array($name, $composeServices, true)))
                ->values();
            $domainGroups = $serviceOrder->mapWithKeys(fn ($serviceName) => [$serviceName => $configuredRows->where('service', $serviceName)->values()]);
        } else {
            $domainGroups = $configuredRows->isEmpty() ? collect() : collect(['' => $configuredRows]);
        }
        // "2 domains, all with DNS pointing here." for each domains island.
        $dnsSummary = function ($rows) {
            $total = $rows->count();
            $ok = $rows->where('dns_status', 'ok')->count();
            $which = $ok === $total ? ($total === 1 ? 'its' : 'all') : ($ok ?: 'none');

            return $total.' '.\Illuminate\Support\Str::plural('domain', $total).', '.$which.' with DNS pointing here'.($ok ? '' : ' yet').'.';
        };
        $searchValuesFor = fn ($rows) => $rows->map(fn ($row) => trim(($row['service'] ?? '').' '.$row['url']))->values();
    @endphp

    @if ($isCompose && count($composeServices) === 0 && ! $hasRows)
        <x-application.settings-section id="domains-empty-section" title="No services available"
            description="No non-database services found in the Docker Compose file." />
    @elseif ($domainGroups->isEmpty())
        <x-application.settings-section id="domains-empty-section" title="No domains yet"
            :description="$isCompose ? 'Add a domain and choose which service receives it.' : 'Add a domain, or generate one from the server’s wildcard domain.'" />
    @else
        @foreach ($domainGroups as $serviceName => $rows)
            @php
                $groupKey = $isCompose ? $this->serviceRedirectWireKey($serviceName) : 'all';
            @endphp
            <x-application.settings-section :id="$isCompose ? 'application-compose-domain-group-'.$groupKey : 'domains-table-section'"
                wire:key="application-domain-group-{{ $groupKey }}"
                :title="$isCompose ? $serviceName : 'All domains'" :description="$dnsSummary($rows)"
                x-show="hasDomainSearchResults({{ \Illuminate\Support\Js::from($searchValuesFor($rows)) }})">
                <x-ui.table label="Domains" min-width="54rem" columns="minmax(13rem,1fr) 4.5rem 8.75rem 11rem 4.75rem 6.5rem 6.5rem">
<x-slot:head>
<x-ui.table.th>Domain</x-ui.table.th>
<x-ui.table.th>Protocol</x-ui.table.th>
<x-ui.table.th>DNS</x-ui.table.th>
<x-ui.table.th>Redirects</x-ui.table.th>
<x-ui.table.th>Port</x-ui.table.th>
<x-ui.table.th>Indexing</x-ui.table.th>
<x-ui.table.th align="right">Actions</x-ui.table.th>
</x-slot:head>
                    @foreach ($rows as $row)
                        @include('livewire.project.application.partials.domain-row', [
                            'index' => $row['_index'],
                            'row' => $row,
                            'application' => $application,
                            'labelsAreWritable' => $labelsAreWritable,
                            'isCompose' => $isCompose,
                        ])
                    @endforeach
                </x-ui.table>
            </x-application.settings-section>
        @endforeach
        <x-application.settings-section id="domains-no-match-section" title="No matching domains"
            description="Try a different search." x-cloak
            x-show="domainSearch.trim() && !hasDomainSearchResults({{ \Illuminate\Support\Js::from($searchValuesFor($indexedRows)) }})" />
    @endif

    @if ($suggestedRows->isNotEmpty())
        <x-application.settings-section id="domain-suggestions-section" title="Suggestions"
            :description="$suggestedRows->count().' '.\Illuminate\Support\Str::plural('address', $suggestedRows->count()).' Coolify found in your setup that '.($suggestedRows->count() === 1 ? 'is' : 'are').' not added yet.'" x-show="hasDomainSearchResults({{ \Illuminate\Support\Js::from($searchValuesFor($suggestedRows)) }})">
            <x-ui.table label="Suggested domains" min-width="40rem" columns="minmax(13rem,1fr) 4.5rem 10.5rem 8.75rem 8rem">
<x-slot:head>
<x-ui.table.th>Domain</x-ui.table.th>
<x-ui.table.th>Protocol</x-ui.table.th>
<x-ui.table.th>Why</x-ui.table.th>
<x-ui.table.th>DNS</x-ui.table.th>
<x-ui.table.th align="right">Actions</x-ui.table.th>
</x-slot:head>
                @foreach ($suggestedRows as $row)
                    @include('livewire.project.application.partials.domain-row', [
                        'index' => $row['_index'],
                        'row' => $row,
                        'application' => $application,
                        'labelsAreWritable' => $labelsAreWritable,
                        'isCompose' => $isCompose,
                    ])
                @endforeach
            </x-ui.table>
        </x-application.settings-section>
    @endif

    @if ($hasRows && ! $labelsAreWritable)
        <x-application.settings-section id="domain-redirects-section" title="Redirects"
            helper="Applies to all domains of this application.">
            <div class="grid gap-4 lg:grid-cols-2">
                @if ($hasHttpsDomains)
                    <x-forms.listbox canGate="update" :canResource="$application" id="isForceHttpsEnabled"
                        label="Redirect HTTP to HTTPS" onChange="updateForceHttps"
                        helper="Disable only when Cloudflare Tunnel or another proxy connects to Coolify over HTTP. Keep enabled when Cloudflare uses Full or Full (Strict) SSL."
                        :options="[
                            ['value' => true, 'label' => 'Enabled'],
                            ['value' => false, 'label' => 'Disabled'],
                        ]" :disabled="! auth()->user()->can('update', $application)" />
                @endif
                <x-forms.listbox canGate="update" :canResource="$application" id="isPermanentRedirectEnabled"
                    label="Redirect type" onChange="updatePermanentRedirect"
                    helper="Applies to the HTTP to HTTPS and www redirects. Permanent (301/308) is better for SEO, but browsers cache it. Use Temporary (302/307) while you test a redirect."
                    :options="[
                        ['value' => false, 'label' => 'Temporary'],
                        ['value' => true, 'label' => 'Permanent'],
                    ]" :disabled="! auth()->user()->can('update', $application)" />
            </div>
        </x-application.settings-section>
    @endif

    {{-- One dialog for address edits and automatically saved domain settings. --}}
    <x-ui.dialog.panel show="modalOpen" close="closeEditDomain()" title="Domain settings" size="auto"
        panel-class="flex max-h-[calc(100dvh-2rem)] w-full flex-col overflow-hidden lg:w-auto lg:min-w-2xl lg:max-w-4xl"
        body-class="relative flex min-h-0 flex-1 flex-col overflow-hidden">
                            <form wire:submit="updateDomain" class="flex min-h-0 flex-1 flex-col">
                                <div data-testid="domain-settings-scroll"
                                    class="flex min-h-0 flex-1 flex-col gap-4 overflow-y-auto overscroll-contain pb-4">
                                <div x-show="editingServiceLabel" x-cloak class="w-full">
                                    <x-ui.field label="Service">
                                        <x-ui.input readonly x-bind:value="editingServiceLabel" />
                                    </x-ui.field>
                                </div>

                                <x-forms.domain-input id="editingDomainParts" errorId="editingDomain"
                                    inheritedPortExpression="$wire.editingInheritedPort" />

                                @if ($editDomainDnsFailed)
                                    <x-callout type="danger" title="DNS is not pointing to the right IP">
                                        This domain does not currently resolve to this server.
                                        Traffic may not reach Coolify until you update DNS.
                                        Are you sure you want to save it anyway?
                                        @if (filled($editDomainDnsMessage))
                                            <div class="pt-2">{{ $editDomainDnsMessage }}</div>
                                        @endif
                                    </x-callout>
                                @endif

                                @unless ($labelsAreWritable)
                                    @can('update', $application)
                                        <div
                                            class="grid grid-cols-1 gap-4 border-t border-neutral-200 pt-4 sm:grid-cols-2 dark:border-white/10">
                                        <x-forms.listbox id="editingIndexing"
                                            htmlId="application-domain-indexing" label="Search engine indexing" portal
                                            :options="[
                                                ['value' => 'index', 'label' => 'Indexable'],
                                                ['value' => 'noindex', 'label' => 'Noindex'],
                                            ]" />
                                        <x-forms.listbox id="editingRedirect"
                                            htmlId="application-domain-direction" label="www redirect"
                                            :helper="$isCompose ? 'Applies to all domains for this Compose service.' : 'Applies to all domains for this application.'"
                                            portal
                                            :options="[
                                                ['value' => 'both', 'label' => 'No redirect'],
                                                ['value' => 'www', 'label' => 'Redirect to www'],
                                                ['value' => 'non-www', 'label' => 'Redirect to non-www'],
                                            ]" />
                                        </div>
                                    @endcan
                                @endunless
                                </div>

                                <div data-testid="domain-settings-footer"
                                    class="shrink-0 border-t border-neutral-200 pt-4 dark:border-white/10">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                    <x-forms.button type="button" wire:click="regenerateEditingDomain"
                                        wire:target="regenerateEditingDomain">
                                        Regenerate hostname
                                    </x-forms.button>
                                    @if ($editDomainDnsFailed)
                                        <x-forms.button type="button" isError wire:click="confirmUpdateDomainDespiteDns">
                                            Continue
                                        </x-forms.button>
                                    @else
                                        <x-forms.button type="submit" wire:target="updateDomain" isHighlighted>
                                            Save
                                        </x-forms.button>
                                    @endif
                                    </div>
                                </div>
                            </form>
    </x-ui.dialog.panel>

    <x-domain-conflict-modal :conflicts="$domainConflicts" :showModal="$showDomainConflictModal"
        confirmAction="confirmDomainUsage" />

    @if ($showPortWarningModal)
        <div x-data="{ modalOpen: true }" class="relative z-40">
            <x-ui.dialog.panel show="modalOpen" close="modalOpen = false; $wire.call('cancelUseUnknownPort')"
                title="Use a different port?" size="lg" :close-on-backdrop="false">
                            <x-callout type="warning" title="Unrecognized internal port" class="mb-4">
                                Port <strong>{{ $unrecognizedPort }}</strong> is not listed in Ports Exposes
                                and is not used by any application domain. The proxy will still route to it,
                                but the container may not be listening there.
                            </x-callout>

                            <div class="mt-4 flex flex-wrap justify-end gap-2 border-t border-neutral-200 pt-4 dark:border-white/[0.08]">
                                <x-forms.button type="button" canGate="update" :canResource="$application"
                                    @click="modalOpen = false; $wire.call('cancelUseUnknownPort')">
                                    Cancel
                                </x-forms.button>
                                <x-forms.button type="button" wire:click="confirmUseUnknownPort" canGate="update"
                                    :canResource="$application"
                                    @click="modalOpen = false" isError>
                                    Use this port anyway
                                </x-forms.button>
                            </div>
            </x-ui.dialog.panel>
        </div>
    @endif
    @include('livewire.project.shared.dns-provider-management')
</div>
