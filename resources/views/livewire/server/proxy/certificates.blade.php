@php
    $canUpdate = auth()->user()?->can('update', $server) ?? false;
    $cell = 'min-w-0 truncate text-[12px] text-neutral-600 dark:text-fg-dim';
    $date = fn (?string $at) => $at ? \Illuminate\Support\Carbon::parse($at)->toFormattedDateString() : 'Unknown';
    // A self-signed certificate names an organization of its own (often a placeholder): say what it is.
    $issuer = fn (array $certificate) => ($certificate['self_signed'] ?? false) ? 'Self-signed' : ($certificate['issuer'] ?? 'Unknown');
@endphp
{{-- Proxy › TLS certificates (Traefik): a. what to fix, b. the certificates of acme.json with the routes that use them,
     c. the acme.json backups. The tables are the grid of Recent activity; a row opens its details. --}}
<div class="flex w-full min-w-0 flex-col gap-6">
    @if ($server->hasPendingProxyConfiguration())
        <x-ui.notice variant="row" tone="warning" icon="refresh" title="Restart required"
            detail="Restart the proxy to apply TLS certificate changes." />
    @endif

    <x-server.attention id="server-proxy-certificates-attention-section"
        info="Certificates that expire soon or expired, and HTTPS domains that have no certificate yet."
        :items="$attention['items']" :ignored="$attention['ignored']" :can-update="$canUpdate"
        storage-key="coolify.page-size.server-proxy-certificates-attention" empty-title="Every certificate is fine"
        empty-testid="server-proxy-certificates-all-good" />

    <x-ui.section id="server-proxy-certificates-section" title="Certificates"
        info="The certificates in Traefik's acme.json, and the domains that use them. Traefik renews each certificate 30 days before it expires, also when no route uses it any more. Deleting a certificate removes it from acme.json; it does not revoke it.">
        <x-slot:actions>
            <span class="text-xs text-neutral-500 dark:text-fg-dim" title="{{ \Illuminate\Support\Carbon::parse($checkedAt)->toDayDateTimeString() }}">Checked {{ \Illuminate\Support\Carbon::parse($checkedAt)->diffForHumans() }}</span>
            @if ($counts['all'] > 0)
                <x-table.search pill placeholder="Search by domain or resource" loading-target="search" maxlength="100"
                    wire:model.live.debounce.300ms="search" />
                {{-- Show: one choice, as the header filters of Requests (an icon button; the choice in its tooltip). --}}
                <x-table.filter square title="Show" :active-count="$show === 'all' ? 0 : 1"
                    :active-text="$show === 'all' ? null : \App\Livewire\Server\Proxy\Certificates::SHOW[$show].' ('.$counts[$show].')'"
                    reset-action="$set('show', 'all')" reset-label="Show all" width="w-52!">
                    <span class="block px-2 pt-2 pb-1 text-[11px] font-medium text-neutral-500 dark:text-fg-dim">Show</span>
                    @foreach (collect(\App\Livewire\Server\Proxy\Certificates::SHOW)->except('all') as $showValue => $showLabel)
                        <button type="button" class="listbox-option" role="option" wire:key="certificate-show-{{ $showValue }}"
                            aria-selected="{{ $show === $showValue ? 'true' : 'false' }}" wire:click="$set('show', '{{ $showValue }}')" @click="close()"
                            data-proxy-certificate-show="{{ $showValue }}">
                            <span>{{ $showLabel }} <span class="text-neutral-500 tabular-nums dark:text-fg-dim">({{ $counts[$showValue] }})</span></span>
                            <x-ui.option-check />
                        </button>
                    @endforeach
                </x-table.filter>
            @endif
            {{-- Actions, as the CA certificate page: a hover menu; Delete unused last, in red, through its confirmation. --}}
            <x-ui.menu hover size="sm" label="Certificate actions" panel-class="min-w-40" data-proxy-certificate-actions>
                <x-slot:trigger>
                    <x-ui.button size="sm">Actions <x-reicon name="chevron-down" class="size-3.5" /></x-ui.button>
                </x-slot:trigger>
                <x-ui.menu.item icon="refresh" wire:click="refresh" data-proxy-certificate-action="refresh">Refresh</x-ui.menu.item>
                @if ($canUpdate && $unused->isNotEmpty())
                    <x-slot:danger>
                        <x-ui.menu.item icon="trash" x-on:click="document.querySelector('[data-proxy-delete-unused]').click()" data-proxy-certificate-action="delete-unused">Delete unused ({{ $unused->count() }})</x-ui.menu.item>
                    </x-slot:danger>
                @endif
            </x-ui.menu>
            @if ($canUpdate && $unused->isNotEmpty())
                <x-modal-confirmation title="Delete unused TLS certificates?" submitAction="deleteUnusedTraefikCertificates"
                    :actions="[
                        'Save the current acme.json as a backup that you can restore below.',
                        'Delete '.$unused->count().' '.Str::plural('certificate', $unused->count()).' that no route and no resource on this server uses: '.$unused->pluck('main_domain')->implode(', ').'.',
                    ]"
                    warningMessage="The proxy keeps using the certificates until you restart it. You can restore the backup below to undo this."
                    step2ButtonText="Delete certificates" :confirmWithPassword="false" :confirmWithText="false">
                    <x-slot:trigger>
                        <button type="button" class="hidden" data-proxy-delete-unused tabindex="-1" aria-hidden="true"></button>
                    </x-slot:trigger>
                </x-modal-confirmation>
            @endif
        </x-slot:actions>

        @if ($counts['all'] === 0)
            <x-ui.empty size="sm" icon="shield-star" title="No certificates yet"
                description="Traefik requests a certificate when an HTTPS domain of this server gets its first request." />
        @else
            @if ($shown->total() === 0)
                <x-ui.empty size="sm" title="No matching certificates" icon="search"
                    :description="trim($search) !== '' ? 'Try another domain or resource, or clear the search.' : 'No certificate of this kind.'" />
            @else
                <x-ui.table label="Certificates" columns="minmax(15rem,1.6fr) minmax(9rem,1fr) 8.5rem 8rem 8rem{{ $canUpdate ? ' 4.5rem' : '' }}" class="transition-opacity"
                    wire:loading.class="opacity-50 pointer-events-none" wire:target="show,search,previousPage,nextPage,perPage,refresh">
                    <x-slot:head>
                        <x-ui.table.th class="pl-5">Certificate</x-ui.table.th>
                        <x-ui.table.th>Used by</x-ui.table.th>
                        <x-ui.table.th>Days left</x-ui.table.th>
                        <x-ui.table.th>Expires</x-ui.table.th>
                        <x-ui.table.th>Status</x-ui.table.th>
                        @if ($canUpdate)
                            <x-ui.table.th align="right">Actions</x-ui.table.th>
                        @endif
                    </x-slot:head>
                    @foreach ($shown as $certificate)
                        @php
                            $names = [$certificate['main_domain'], ...$certificate['sans']];
                            $resources = collect($certificate['routes'])->pluck('resource')->filter()->unique('name')->values();
                            $facts = array_filter([
                                ['Names', implode(', ', $names)],
                                ['Issuer', $issuer($certificate)],
                                ['Valid', $date($certificate['issued_at'] ?? null).' to '.$date($certificate['expires_at'])],
                                ['Resolver', $certificate['resolver'].($certificate['store'] ? ' · store '.$certificate['store'] : '')],
                                $certificate['routes'] ? ['Used by', collect($certificate['routes'])->map(fn ($route) => $route['host'].($route['path'] === '/' ? '' : $route['path']).(isset($route['resource']['name']) ? ' → '.$route['resource']['name'] : ''))->implode(', ')] : null,
                            ]);
                        @endphp
                        <x-ui.table.row wire:key="proxy-certificate-{{ $certificate['id'] }}" data-proxy-certificate="{{ $certificate['main_domain'] }}" data-state="{{ $certificate['state']['filter'] }}">
                            <x-ui.table.cell class="relative flex min-w-0 flex-col justify-center pl-5">
                                <x-reicon name="chevron-down" ::class="open ? 'opacity-70' : '-rotate-90 opacity-30'" class="absolute top-1/2 left-0 size-3 -translate-y-1/2 transition" />
                                <span class="flex min-w-0 items-center gap-2">
                                    <span class="truncate font-medium text-neutral-950 dark:text-fg" title="{{ implode(', ', $names) }}">{{ $certificate['main_domain'] }}</span>
                                    <x-ui.badge variant="tag" class="shrink-0" title="{{ str_starts_with($certificate['main_domain'], '*.') ? 'It covers every subdomain of '.substr($certificate['main_domain'], 2).'.' : 'It covers only the names it lists.' }}">{{ str_starts_with($certificate['main_domain'], '*.') ? 'Wildcard' : 'Standalone' }}</x-ui.badge>
                                </span>
                                @if ($certificate['sans'])
                                    <span class="mt-0.5 truncate text-[11.5px] text-neutral-500 dark:text-fg-faint" title="{{ implode(', ', $certificate['sans']) }}">and {{ count($certificate['sans']) }} more: {{ implode(', ', $certificate['sans']) }}</span>
                                @endif
                            </x-ui.table.cell>
                            <x-ui.table.cell label="Used by" class="flex min-w-0 items-center gap-2">
                                @if ($resources->isNotEmpty())
                                    <span class="flex size-5 shrink-0 items-center justify-center overflow-hidden rounded"><x-resource-logo :resource="$resources[0]['resource']" icon-class="size-4" /></span>
                                    <span class="truncate text-[12.5px] text-neutral-800 dark:text-fg">{{ $resources[0]['name'] }}@if ($resources->count() > 1)<span class="text-neutral-500 dark:text-fg-dim"> and {{ $resources->count() - 1 }} more</span>@endif</span>
                                @elseif ($certificate['routes'])
                                    <span class="{{ $cell }}">{{ count($certificate['routes']) }} {{ Str::plural('route', count($certificate['routes'])) }}</span>
                                @elseif (($certificate['in_use'] ?? null) === false)
                                    <span class="{{ $cell }}">Nothing</span>
                                @else
                                    <span class="{{ $cell }}" title="A stopped resource of this server has this domain.">A stopped resource</span>
                                @endif
                            </x-ui.table.cell>
                            @php
                                // As n4-supervisor: the days left against 90 days (a Let's Encrypt certificate's life); red under 7, amber under 14.
                                $daysLeft = $certificate['days'];
                            @endphp
                            <x-ui.table.cell label="Days left" class="flex items-center">
                                <x-ui.meter :label="$daysLeft === null ? 'Days left' : max(0, $daysLeft).' of 90 days left'" :value="$daysLeft === null ? null : max(0, min(100, $daysLeft / 90 * 100))"
                                    :tone="$daysLeft === null ? null : ($daysLeft < 7 ? 'bad' : ($daysLeft < 14 ? 'warn' : ''))"
                                    :text="$daysLeft === null ? '—' : ($daysLeft < 0 ? 'Expired' : $daysLeft.' d')" />
                            </x-ui.table.cell>
                            <x-ui.table.cell label="Expires" class="{{ $cell }} text-[12.5px]! text-neutral-800! dark:text-fg!" title="{{ $certificate['expires_at'] ? \Illuminate\Support\Carbon::parse($certificate['expires_at'])->toDayDateTimeString().' UTC' : '' }}">{{ $date($certificate['expires_at']) }}</x-ui.table.cell>
                            <x-ui.table.cell label="Status" class="flex items-center">
                                <x-ui.badge variant="tag" dot :tone="$certificate['state']['tone']">{{ $certificate['state']['text'] }}</x-ui.badge>
                            </x-ui.table.cell>
                            @if ($canUpdate)
                                @php $routed = (bool) $certificate['routes']; @endphp
                                <x-ui.table.actions class="justify-end">
                                    <span class="flex items-center justify-end gap-0.5">
                                        @if ($routed)
                                            <x-modal-confirmation title="Renew the TLS certificate?"
                                                submitAction="renewTraefikCertificate('{{ $certificate['id'] }}')"
                                                :actions="[
                                                    'Save the current acme.json as a backup that you can restore below.',
                                                    'Remove the certificate for '.$certificate['main_domain'].' from acme.json.',
                                                    'Restart the proxy. Sites on this server are unavailable for a few seconds.',
                                                    'Traefik requests a new certificate at the next request to '.$certificate['main_domain'].'.',
                                                ]"
                                                warningMessage="Traefik renews a certificate by itself 30 days before it expires. Let's Encrypt allows 5 new certificates for the same names a week."
                                                step2ButtonText="Renew certificate" :confirmWithPassword="false" :confirmWithText="false">
                                                <x-slot:trigger>
                                                    <x-ui.button variant="ghost" square size="sm" :label="'Renew '.$certificate['main_domain']" tooltip="Renew" data-proxy-certificate-renew><x-reicon name="refresh" class="size-4" /></x-ui.button>
                                                </x-slot:trigger>
                                            </x-modal-confirmation>
                                        @else
                                            <x-ui.button variant="ghost" square size="sm" :label="'Renew '.$certificate['main_domain']" disabled
                                                tooltip="No route uses this domain, so Traefik would not request a new certificate."><x-reicon name="refresh" class="size-4" /></x-ui.button>
                                        @endif
                                        <x-modal-confirmation title="Delete the TLS certificate?"
                                            submitAction="deleteTraefikCertificate('{{ $certificate['id'] }}')"
                                            :actions="[
                                                'Save the current acme.json as a backup that you can restore below.',
                                                'Delete the certificate for '.$certificate['main_domain'].' from acme.json.',
                                            ]"
                                            warningMessage="The proxy keeps using the certificate until you restart it. If a route still uses the domain, Traefik requests a new certificate after the restart. You can restore the backup below to undo this."
                                            confirmationText="{{ $certificate['main_domain'] }}" confirmationLabel="Confirm by entering the domain" shortConfirmationLabel="Domain"
                                            step2ButtonText="Delete certificate" :confirmWithPassword="false" :confirmWithText="true">
                                            <x-slot:trigger>
                                                <x-ui.button variant="ghost" square size="sm" danger :label="'Delete '.$certificate['main_domain']" tooltip="Delete" data-proxy-certificate-delete><x-reicon name="trash" class="size-4" /></x-ui.button>
                                            </x-slot:trigger>
                                        </x-modal-confirmation>
                                    </span>
                                </x-ui.table.actions>
                            @endif
                            <x-slot:details>
                                <div class="col-start-1 col-end-[-1] min-w-0 pt-1 pb-4 pl-5" data-proxy-certificate-details>
                                    <div class="w-fit max-w-full min-w-[28rem] overflow-hidden rounded-lg border border-neutral-200 dark:border-white/[0.07]">
                                        <dl class="grid gap-x-4 gap-y-1.5 border-b border-neutral-100 px-4 py-3 text-[12px] last:border-b-0 dark:border-white/[0.05]" style="grid-template-columns: 9rem minmax(0, 1fr)">
                                            @foreach ($facts as [$factLabel, $factValue])
                                                <dt class="text-neutral-500 dark:text-fg-dim">{{ $factLabel }}</dt>
                                                <dd class="break-words text-neutral-800 dark:text-fg">{{ $factValue }}</dd>
                                            @endforeach
                                        </dl>
                                        <div class="flex flex-wrap items-center gap-x-4 gap-y-1 bg-neutral-50 px-4 py-2 text-[11px] text-neutral-500 dark:bg-white/[0.02] dark:text-fg-dim">
                                            <span class="inline-flex items-center gap-1.5"><x-reicon name="shield-star" class="size-4" />acme.json</span>
                                            @if ($resources->isNotEmpty() && $resources[0]['href'])
                                                <a href="{{ $resources[0]['href'] }}" {{ wireNavigate() }} class="font-medium text-neutral-800 hover:underline dark:text-fg">Open {{ $resources[0]['name'] }} →</a>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            </x-slot:details>
                        </x-ui.table.row>
                    @endforeach
                    <x-slot:footer>
                        <x-table-pagination :from="$shown->firstItem()" :to="$shown->lastItem()" :total="$shown->total()"
                            :current-page="$shown->currentPage()" :last-page="$shown->lastPage()" wire-target="previousPage,nextPage,perPage"
                            previous-action="previousPage" next-action="nextPage">
                            <x-slot:pageSize>
                                <x-page-size-select model="perPage" livewire storage-key="coolify.page-size.server-proxy-certificates" />
                            </x-slot:pageSize>
                        </x-table-pagination>
                    </x-slot:footer>
                </x-ui.table>
            @endif
        @endif
    </x-ui.section>

    @can('manageProxy', $server)
        <x-ui.section id="server-proxy-acme-backups-section" title="acme.json backups"
            info="Coolify saves a copy of acme.json before it changes the file, and keeps the last {{ \App\Actions\Proxy\ListTraefikAcmeBackups::KEEP }} copies. Restore one to undo a delete.">
            @if ($backups === [])
                <p class="text-[13px] text-neutral-500 dark:text-fg-dim" data-proxy-backups-empty>No backups yet. Coolify makes one when you delete a certificate or restore a backup.</p>
            @else
                <x-ui.table label="acme.json backups" columns="minmax(18rem,2fr) minmax(11rem,1fr) 6rem 4rem">
                    <x-slot:head>
                        <x-ui.table.th>Path</x-ui.table.th>
                        <x-ui.table.th>Created</x-ui.table.th>
                        <x-ui.table.th>Size</x-ui.table.th>
                        <x-ui.table.th align="right">Action</x-ui.table.th>
                    </x-slot:head>
                    @foreach ($backups as $backup)
                        @php $backupPath = $backupDirectory.'/'.$backup['name']; @endphp
                        <x-ui.table.row wire:key="proxy-acme-backup-{{ $backup['name'] }}" data-proxy-backup>
                            <x-ui.table.cell label="Path" class="flex min-w-0 items-center">
                                <x-ui.clipboard pill :value="$backupPath" label="Copy path" />
                            </x-ui.table.cell>
                            <x-ui.table.cell label="Created" class="{{ $cell }}" title="{{ $backup['created_at'] }}">{{ \Illuminate\Support\Carbon::parse($backup['created_at'])->format('M j, Y H:i') }} <span class="text-neutral-400 dark:text-fg-faint">· {{ \Illuminate\Support\Carbon::parse($backup['created_at'])->diffForHumans() }}</span></x-ui.table.cell>
                            <x-ui.table.cell label="Size" class="{{ $cell }} tabular-nums">{{ formatBytes($backup['size']) }}</x-ui.table.cell>
                            <x-ui.table.actions class="justify-end">
                                <x-modal-confirmation title="Restore the acme.json backup?"
                                    submitAction="restoreTraefikAcmeBackup('{{ $backup['name'] }}')"
                                    :checkboxes="[['id' => 'restartProxyAfterAcmeRestore', 'label' => 'Restart the proxy now. Sites on this server are unavailable for a few seconds.']]"
                                    :actions="['Save the current acme.json as a new backup.', 'Replace acme.json with the backup from '.$backup['created_at'].'.']"
                                    warningMessage="Until the proxy restarts, it keeps its loaded certificates and can write them back to acme.json. Certificates issued after this backup are removed from acme.json."
                                    step2ButtonText="Restore backup" :confirmWithPassword="false" :confirmWithText="false">
                                    <x-slot:trigger>
                                        <x-ui.button variant="ghost" square size="sm" label="Restore this backup" tooltip="Restore" data-proxy-backup-restore><x-reicon name="restart" class="size-4" /></x-ui.button>
                                    </x-slot:trigger>
                                </x-modal-confirmation>
                            </x-ui.table.actions>
                        </x-ui.table.row>
                    @endforeach
                </x-ui.table>
            @endif
        </x-ui.section>
    @endcan
</div>
