@php
    $isSuggested = (bool) ($row['is_suggested'] ?? false);
    $dnsType = match ($row['dns_status']) {
        'ok' => 'success',
        'failed' => 'error',
        'skipped' => 'warning',
        default => 'neutral',
    };
    $dnsLabel = match ($row['dns_status']) {
        'ok' => 'DNS matches',
        'failed' => 'DNS mismatch',
        'skipped' => 'DNS skipped',
        'checking' => 'Checking DNS...',
        'pending' => 'Not checked',
        default => 'DNS unknown',
    };
    $publicUrl = getFqdnWithoutPort($row['url']);
    $faviconUrl = $isSuggested || $application->is_http_basic_auth_enabled ? null : \App\Support\DomainFavicon::url($publicUrl, $row['dns_status'] ?? null, $row['expected_ip'] ?? null);
    $rowDirection = $isCompose
        ? ($serviceRedirects[$this->serviceRedirectWireKey($row['service'])] ?? 'both')
        : $redirect;
    $isNoindexed = $application->isDomainNoindexed($row['url']);
    $domainKey = hash('sha256', $row['url'].'|'.($row['service'] ?? ''));
    $editingParts = \App\Support\DomainUrlParts::split($row['url']);
    if ($row['has_port_override'] ?? false) {
        $editingParts['port'] = (string) $row['internal_port'];
    }
    $isHttps = str_starts_with(strtolower($row['url']), 'https://');
    $isWwwHost = (bool) preg_match('/^(?:https?:\/\/)?www\./i', $row['url']);
    // Redirects that apply to this address: HTTP to HTTPS, and a www redirect only on the hosts it moves.
    $redirectChips = array_values(array_filter([
        $isHttps && $isForceHttpsEnabled ? ['HTTP → HTTPS', 'HTTP requests are redirected to HTTPS'] : null,
        $rowDirection === 'www' && ! $isWwwHost ? ['→ www', 'non-www is redirected to www'] : null,
        $rowDirection === 'non-www' && $isWwwHost ? ['→ non-www', 'www is redirected to non-www'] : null,
    ]));
@endphp

@php $rowSearch = \Illuminate\Support\Js::from(($row['service'] ?? '').' '.$row['url']); @endphp
<x-ui.table.row wire:key="domain-row-{{ md5(($isSuggested ? 's:' : '') . $row['url'] . '|' . ($row['service'] ?? '')) }}" :x-show="'matchesDomainSearch('.$rowSearch.')'" @class(['domains-row-suggested' => $isSuggested])>
                <x-ui.table.cell label="Domain"  class="flex min-w-0 flex-col gap-1">
            <div class="flex min-w-0 items-center gap-2">
                @if ($isSuggested)
                    <span
                        class="min-w-0 text-[13px] text-black sm:truncate dark:text-white"
                        title="{{ $row['url'] }} (not configured yet)">
                        {{ $row['url'] }}
                    </span>
                @else
                    @if ($faviconUrl)
                        <span class="relative size-4 shrink-0" aria-hidden="true">
                            <x-reicon name="globe"
                                class="domain-favicon-fallback size-4 text-neutral-400 dark:text-fg-faint" />
                            <img src="{{ $faviconUrl }}" alt="" loading="lazy" decoding="async"
                                referrerpolicy="no-referrer"
                                x-init="if ($el.complete && $el.naturalWidth > 0) { $el.previousElementSibling.classList.add('hidden'); $el.classList.remove('invisible') }"
                                x-on:load="$el.previousElementSibling.classList.add('hidden'); $el.classList.remove('invisible')"
                                x-on:error="$el.remove()"
                                class="invisible absolute inset-0 size-4 rounded-sm" />
                        </span>
                    @endif
                    <a href="{{ $publicUrl }}" target="_blank" rel="noopener noreferrer"
                        class="min-w-0 flex-1 truncate text-[13px] text-black underline decoration-neutral-300 underline-offset-2 hover:decoration-coollabs dark:text-fg dark:decoration-white/20 dark:hover:decoration-brand-light"
                        title="{{ $publicUrl }}">
                        {{ preg_replace('#^https?://#i', '', $publicUrl) }}
                    </a>
                @endif
            </div>
            @if ($isSuggested && filled($row['dns_message']))
                <p class="text-[12px] leading-4 text-amber-700 sm:truncate dark:text-amber-400/90"
                    title="{{ $row['dns_message'] }}">
                    {{ $row['dns_message'] }}
                </p>
            @endif
        </x-ui.table.cell>

        <x-ui.table.cell label="Protocol" class="domain-protocol flex min-w-0 items-center gap-1.5 text-[12px]">{{ $isHttps ? 'HTTPS' : 'HTTP' }}</x-ui.table.cell>

        @if ($isSuggested)
            <x-ui.table.cell label="Why" class="flex min-w-0 items-center gap-1.5 text-[12px]">
                @if (! empty($row['suggestion_label']))
                    <span class="domain-chip is-warn">{{ $row['suggestion_label'] }}</span>
                @else
                    <span class="domain-chip">Suggested</span>
                @endif
            </x-ui.table.cell>
        @endif

        <x-ui.table.cell label="DNS"  class="flex min-w-0 items-center">
            @if ($row['dns_status'] === 'failed')
                <x-status-badge as="button" @click="$dispatch('open-dns-records-modal')" :status="$dnsLabel" :type="$dnsType"
                    title="View DNS records to fix" class="cursor-pointer hover:bg-neutral-200 dark:hover:bg-white/[0.025]" />
            @elseif ($row['dns_status'] === 'checking')
                <x-status-badge dynamic :title="$row['dns_message']">
                    <x-loading compact aria-label="Checking DNS" />
                    <span class="truncate">Checking DNS...</span>
                </x-status-badge>
            @else
                <x-status-badge :status="$dnsLabel" :type="$dnsType"
                    :title="$row['dns_status'] === 'ok' ? null : $row['dns_message']" />
            @endif
        </x-ui.table.cell>

        @unless ($isSuggested)
            <x-ui.table.cell label="Redirects" class="domain-chips flex min-w-0 items-center gap-1.5 text-[12px]" title="Redirects">
                @forelse ($redirectChips as [$chipText, $chipTitle])
                    <span class="domain-chip" title="{{ $chipTitle }}">{{ $chipText }}</span>
                @empty
                    <span class="domain-chip is-muted" title="No redirects">None</span>
                @endforelse
            </x-ui.table.cell>
            <x-ui.table.cell label="Port" class="flex min-w-0 items-center gap-1.5 text-[12px]"  
                title="{{ ($row['has_port_override'] ?? false) ? 'Custom internal port for this domain' : 'Inherited from the application or Compose service port' }}">
                @if (filled($row['internal_port'] ?? null))
                    <span aria-label="Internal port {{ $row['internal_port'] }}" class="font-mono text-[12px]">{{ $row['internal_port'] }}</span>
                    @if ($row['has_port_override'] ?? false)
                        <span class="domain-port-custom" aria-hidden="true"></span>
                    @endif
                @else
                    <span role="img" aria-label="No internal port" title="No internal port. Set Ports Exposes or a per-domain internal port so the proxy can route this domain." class="domain-chip is-error">
                        Missing
                    </span>
                @endif
            </x-ui.table.cell>
            <x-ui.table.cell label="Indexing" class="flex min-w-0 items-center gap-1.5 text-[12px]">
                <span role="img" aria-label="{{ $isNoindexed ? 'Search indexing blocked' : 'Search indexing allowed' }}"
                    title="{{ $isNoindexed ? 'Search engines are asked not to index this domain' : 'Search engines may index this domain' }}"
                    @class(['domain-chip', 'is-warn' => $isNoindexed, 'is-muted' => ! $isNoindexed])>
                    {{ $isNoindexed ? 'Noindex' : 'Indexable' }}
                </span>
            </x-ui.table.cell>
        @endunless

        

        <x-ui.table.actions>
            @can('update', $application)
                <x-ui.button variant="ghost" square label="Check DNS" class="shrink-0"
                    wire:click="checkDomainDns({{ $index }})" wire:loading.attr="disabled"
                    wire:target="checkDomainDns({{ $index }}),checkAllDns">
                    <x-reicon name="refresh" class="size-3.5" />
                </x-ui.button>
                @if ($isSuggested && ! $labelsAreWritable)
                    @if ($row['needs_force_add'] ?? false)
                        <x-forms.button wire:click="addSuggestedDomain({{ $index }})" isError class="h-7! px-2! text-[12px]!">
                            Continue
                        </x-forms.button>
                    @else
                        <x-forms.button wire:click="addSuggestedDomain({{ $index }})" isHighlighted class="h-7! shrink-0 px-2.5! text-[12px]!">
                            Add domain
                        </x-forms.button>
                    @endif
                @elseif (! $isSuggested && ! $labelsAreWritable)
                    <x-ui.button variant="ghost" square class="shrink-0"
                        x-on:click="openEditDomain({{ \Illuminate\Support\Js::from($index) }}, {{ \Illuminate\Support\Js::from($row['url']) }}, {{ \Illuminate\Support\Js::from($editingParts) }}, {{ \Illuminate\Support\Js::from($row['service']) }}, {{ \Illuminate\Support\Js::from($isNoindexed ? 'noindex' : 'index') }}, {{ \Illuminate\Support\Js::from($rowDirection) }}, {{ \Illuminate\Support\Js::from($row['inherited_port'] ?? null) }})"
                        label="Edit {{ $publicUrl }}" tooltip="Settings for {{ $publicUrl }}: address, port, indexing, www redirect">
                        <x-reicon name="settings" class="size-3.5" />
                    </x-ui.button>
                    <x-modal-confirmation title="Remove domain?" buttonTitle="Remove"
                        isErrorButton canGate="update" :canResource="$application"
                        submitAction="removeDomainByKey({{ $domainKey }})" :actions="[
                            'This domain will be removed from the application.',
                            'Redeploy or restart may be required for proxy changes.',
                        ]" :checkboxes="[['id' => 'deleteManagedDns', 'label' => 'Also delete the DNS record created by Coolify, if present.']]"
                        :confirmWithPassword="false" :confirmWithText="false" step2ButtonText="Remove domain">
                        <x-slot:trigger>
                            <x-ui.button variant="ghost" square danger class="domain-delete shrink-0"
                                label="Delete {{ $publicUrl }}">
                                <x-reicon name="trash" class="size-3.5" />
                            </x-ui.button>
                        </x-slot:trigger>
                    </x-modal-confirmation>
                @endif
            @endcan
        </x-ui.table.actions>
    </x-ui.table.row>
