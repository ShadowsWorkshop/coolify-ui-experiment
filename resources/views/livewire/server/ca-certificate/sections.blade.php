{{-- Security › CA certificate: (a) the certificate as System information cards (server › General): one taller card with
     the time to the expiry (years, months, days), and six X.509 facts; the state is a badge in the header; (b) the resources that use it, in the table
     of Recent activity; (c) how to use it in an app: pick the database (a column of cards with its logo) on the left,
     the mount and the connection setting to copy on the right (the preset cards and panel of Security › Login Guard, .f2b). --}}
@php
    $validUntil = $details['validUntil'] ?? $certificateValidUntil;
    $state = match (true) {
        ! $caCertificate => 'missing',
        $validUntil && now()->gt($validUntil) => 'expired',
        $validUntil && now()->addDays(30)->gt($validUntil) => 'expiring',
        default => 'valid',
    };
    $canUpdate = auth()->user()?->can('update', $server) ?? false;
    $issued = $details['validFrom'] ?? null;
    $containerPath = '/etc/ssl/certs/coolify-ca.crt';
    // The guide: per database its logo (the resource logo of the New resource page), the variable and the value. The host is a database of this server with SSL, when there is one.
    $hostOf = fn (array $types) => data_get(collect($signed)->first(fn ($row) => in_array($row['type'], $types, true)), 'host') ?: 'DB_HOST';
    $clients = [
        'postgres' => ['PostgreSQL', 'sslrootcert', 'postgres', 'DATABASE_URL', 'postgres://USER:PASSWORD@'.$hostOf(['PostgreSQL']).':5432/DB?sslmode=verify-full&sslrootcert='.$containerPath],
        'mysql' => ['MySQL', 'ssl-ca', 'mysql', 'DATABASE_URL', 'mysql://USER:PASSWORD@'.$hostOf(['MySQL']).':3306/DB?ssl-mode=VERIFY_IDENTITY&ssl-ca='.$containerPath],
        'mongodb' => ['MongoDB', 'tlsCAFile', 'mongodb', 'MONGODB_URI', 'mongodb://USER:PASSWORD@'.$hostOf(['MongoDB']).':27017/?directConnection=true&tls=true&tlsCAFile='.$containerPath],
        'redis' => ['Redis', 'cacert', 'redis', 'REDIS_URL', 'rediss://default:PASSWORD@'.$hostOf(['Redis', 'KeyDB', 'Dragonfly']).':6380/0?cacert='.$containerPath],
        'other' => ['Any app', 'SSL_CERT_FILE', 'docker-image', 'SSL_CERT_FILE', $containerPath."\n".'NODE_EXTRA_CA_CERTS='.$containerPath],
    ];
@endphp
<div class="flex w-full min-w-0 flex-col gap-6">
    {{-- a. The certificate and its life. --}}
    <x-ui.section id="server-ca-overview-section" title="CA certificate"
        info="The certificate authority (CA) of this server. Coolify signs the SSL certificate of each database on this server with it, and apps check those certificates with the CA file.">
        @if ($details)
            <x-slot:badges>
                <x-ui.badge :tone="['valid' => 'success', 'expiring' => 'warning', 'expired' => 'error', 'missing' => 'error'][$state]" data-ca-state>{{ ['valid' => 'Valid', 'expiring' => 'Expires soon', 'expired' => 'Expired', 'missing' => 'Missing'][$state] }}</x-ui.badge>
            </x-slot:badges>
        @endif
        {{-- All actions in one hover menu (as Download SBOM). Regenerate opens its confirmation dialog through the hidden
             trigger of x-modal-confirmation. --}}
        <x-slot:actions>
            @if ($caCertificate)
                <x-ui.menu hover label="Certificate actions" panel-class="min-w-60" data-ca-actions>
                    <x-slot:trigger>
                        <x-ui.button size="sm">Actions <x-reicon name="chevron-down" class="size-3.5" /></x-ui.button>
                    </x-slot:trigger>
                    <x-ui.menu.item icon="eye" wire:click="showPanel('view')" data-ca-action="view">View certificate</x-ui.menu.item>
                    <x-ui.menu.item icon="download" wire:click="downloadCertificate" data-ca-action="download">Download certificate</x-ui.menu.item>
                    @if ($canUpdate)
                        <x-ui.menu.item icon="upload" wire:click="showPanel('replace')" data-ca-action="replace">Replace with your own certificate</x-ui.menu.item>
                        <x-slot:danger>
                            <x-ui.menu.item icon="refresh" x-on:click="document.querySelector('[data-ca-regenerate]').click()" data-ca-action="regenerate">Regenerate certificate</x-ui.menu.item>
                        </x-slot:danger>
                    @endif
                </x-ui.menu>
            @endif
            @if ($canUpdate && $caCertificate)
                <x-modal-confirmation title="Regenerate the CA certificate?" buttonTitle="Regenerate" submitAction="regenerateCaCertificate" isErrorButton
                    :actions="[
                        'Coolify creates a new CA certificate, valid for 10 years, and writes it to '.$caPath.'.',
                        'The certificates of all databases on this server are signed again with the new CA.',
                        'Apps that use the old CA file cannot connect over SSL until you redeploy them.',
                    ]" :confirmationText="$caPath" shortConfirmationLabel="CA certificate path" step3ButtonText="Regenerate certificate">
                    <x-slot:trigger>
                        <button type="button" class="hidden" data-ca-regenerate tabindex="-1" aria-hidden="true"></button>
                    </x-slot:trigger>
                </x-modal-confirmation>
            @endif
        </x-slot:actions>

        @if (! $details)
            <x-ui.empty size="sm" icon="shield-star" title="No CA certificate yet"
                description="Coolify creates it when it installs Docker on this server, or when you regenerate it." />
        @else
            @php
                $box = 'rounded-xl border border-neutral-200 bg-neutral-50 p-3 dark:border-white/[0.07] dark:bg-white/[0.04]';
                // The time to the expiry (or since it) as three numbers. It starts at the first unit that is not zero: years, months, days;
                // under a year months, days, hours; under a month days, hours, minutes.
                $span = $validUntil ? now()->diff($validUntil) : null;
                $units = [[$span?->y ?? 0, 'year'], [$span?->m ?? 0, 'month'], [$span?->d ?? 0, 'day'], [$span?->h ?? 0, 'hour'], [$span?->i ?? 0, 'minute']];
                $from = $units[0][0] > 0 ? 0 : ($units[1][0] > 0 ? 1 : 2);
                $expiryText = $validUntil?->format('M j, Y, H:i').' UTC';
                // Mark (x-reicon), label, tooltip, value, dim unit, value to copy.
                $facts = [
                    ['shield-star', 'Subject', 'Who the certificate is for.', $details['name'], null, null],
                    ['keys', 'Public key', 'The key algorithm and size. Coolify keeps the private key and signs database certificates with it.', $details['key'], $details['bits'] ? ' · '.$details['bits'].' bit' : null, null],
                    ['pen', 'Signature', 'The algorithm of the signature on this certificate.', $details['signature'], $details['version'] ? ' · X.509 v'.$details['version'] : null, null],
                    ['calendar', 'Issued', 'The certificate is valid from this date. Self-signed: a root CA signs itself, no other CA signs it.', $issued?->format('M j, Y'), $details['selfSigned'] ? ' · self-signed' : null, null],
                    ['tags', 'Serial', 'The serial number of the certificate.', $details['serial'] ? implode(':', str_split($details['serial'], 2)) : null, null, null],
                    ['code', 'SHA-256', 'The fingerprint of the certificate. Compare it with the CA file in an app: openssl x509 -in '.$caPath.' -noout -fingerprint -sha256', $details['fingerprint'] ? Str::limit($details['fingerprint'], 23, '…') : null, null, $details['fingerprint']],
                ];
            @endphp
            {{-- The cards of System information: an icon chip, the label, the value under it. The first card is two rows tall. --}}
            <div class="grid min-w-0 grid-cols-1 gap-2 min-[1100px]:grid-cols-[minmax(12rem,0.85fr)_repeat(3,minmax(0,1fr))]" data-ca-life data-state="{{ $state }}">
                <div class="{{ $box }} flex min-w-0 flex-col justify-between gap-2.5 min-[1100px]:row-span-2" data-ca-time>
                    <span class="truncate text-[13px] font-medium text-neutral-950 dark:text-fg">{{ $state === 'expired' ? 'Expired' : 'Expires in' }}</span>
                    <div class="grid grid-cols-3 gap-1.5">
                        @foreach (array_slice($units, $from, 3) as [$count, $name])
                            <div class="rounded-lg bg-neutral-500/10 px-2 py-1.5 text-center">
                                <b @class(['block text-[20px] leading-tight font-bold tabular-nums', 'text-neutral-950 dark:text-fg' => $state === 'valid', 'text-warning' => $state === 'expiring', 'text-error' => $state === 'expired'])>{{ $count }}</b>
                                <span class="block text-[11px] text-neutral-500 dark:text-fg-dim">{{ Str::plural($name, $count) }}</span>
                            </div>
                        @endforeach
                    </div>
                    <span class="truncate text-[12px] text-neutral-500 dark:text-fg-dim" title="{{ $expiryText }}">{{ $state === 'expired' ? 'ago, on' : 'on' }} {{ $expiryText }}</span>
                </div>
                <dl class="contents">
                    @foreach ($facts as [$mark, $label, $tip, $value, $unit, $copy])
                        <div class="{{ $box }} flex min-w-0 items-center gap-3" data-ca-row="{{ Str::slug($label) }}" title="{{ $tip }}">
                            <span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-neutral-500/10 text-neutral-500 dark:text-fg-dim" aria-hidden="true">
                                <x-reicon :name="$mark" class="size-[18px]" />
                            </span>
                            <span class="min-w-0 flex-1">
                                <dt class="block truncate text-[13px] font-medium text-neutral-950 dark:text-fg">{{ $label }}</dt>
                                <dd class="mt-0.5 truncate text-[12px] text-neutral-500 dark:text-fg-dim">{{ $value ?? 'Not available' }}{{ $unit }}</dd>
                            </span>
                            @if ($copy)
                                <x-ui.clipboard :value="$copy" :label="'Copy: '.$label" />
                            @endif
                        </div>
                    @endforeach
                </dl>
            </div>

            {{-- The panel under the cards: the PEM text, or a field to use your own certificate. --}}
            @if ($panel === 'view')
                {{-- The PEM text keeps its 64-character lines (RFC 7468), so a copy is a valid certificate file. --}}
                <div class="mt-2 grid gap-3 rounded-xl border border-neutral-200 px-4 pt-3 pb-4 dark:border-white/[0.07]" data-ca-view>
                    <div class="flex items-center justify-between gap-3">
                        <div class="flex items-center gap-1.5 text-[13px] font-semibold text-neutral-950 dark:text-fg">
                            CA certificate
                            <x-ui.tooltip label="About the certificate text" align="start"><x-slot:content>The certificate in PEM format, as in {{ $caPath }}. PEM breaks the text into lines of 64 characters.</x-slot:content></x-ui.tooltip>
                        </div>
                        <x-ui.button size="sm" wire:click="closePanel">Close</x-ui.button>
                    </div>
                    <x-ui.code.block title="coolify-ca.crt" :code="$caCertificate->ssl_certificate" max-height="20rem" />
                </div>
            @elseif ($panel === 'replace' && $canUpdate)
                {{-- Paste the PEM text or read a file into the field (in the browser), then save. --}}
                <div class="mt-2 grid gap-3 rounded-xl border border-neutral-200 px-4 pt-3 pb-4 dark:border-white/[0.07]" data-ca-replace>
                    <div class="flex items-center justify-between gap-3">
                        <div class="flex items-center gap-1.5 text-[13px] font-semibold text-neutral-950 dark:text-fg">
                            Use your own CA certificate
                            <x-ui.tooltip label="About your own CA certificate" align="start"><x-slot:content>Paste the PEM text, or choose a .crt or .pem file. It must be made with the CA key of this server: Coolify signs the database certificates with that key.</x-slot:content></x-ui.tooltip>
                        </div>
                        <input type="file" accept=".crt,.pem,.cer,application/x-x509-ca-cert" class="sr-only" x-ref="caFile"
                            x-on:change="const file = $event.target.files[0]; if (file) { file.text().then((text) => $wire.set('certificateContent', text)) } $event.target.value = ''">
                        <x-ui.button size="sm" x-on:click="$refs.caFile.click()" data-ca-file><x-reicon name="upload" class="size-3.5" /> Choose file</x-ui.button>
                    </div>
                    <x-forms.textarea canGate="update" :canResource="$server" id="certificateContent" rows="10" placeholder="-----BEGIN CERTIFICATE-----" />
                    <div class="flex items-center justify-end gap-2">
                        <x-ui.button size="sm" wire:click="closePanel">Cancel</x-ui.button>
                        <x-modal-confirmation title="Use this CA certificate?" buttonTitle="Save certificate" submitAction="saveCaCertificate"
                            :actions="['Coolify writes your certificate to '.$caPath.'.', 'The certificates of all databases on this server are signed again.', 'Redeploy the apps that use the CA file.']"
                            :confirmationText="$caPath" shortConfirmationLabel="CA certificate path" step3ButtonText="Save certificate">
                            <x-slot:trigger>
                                <x-ui.button size="sm" variant="primary" data-ca-save>Save certificate</x-ui.button>
                            </x-slot:trigger>
                        </x-modal-confirmation>
                    </div>
                </div>
            @endif
        @endif
    </x-ui.section>

    {{-- b. Who uses it: the table of Recent activity (server Overview): framed, a row opens a details card, the pager. --}}
    <x-ui.section id="server-ca-users-section" title="Used by"
        info="The databases on this server with SSL (their certificate is signed by this CA), and the apps and services that mount the CA file to check those certificates. Click a row for details.">
        @if ($usedBy->total() === 0)
            <p class="text-[13px] text-neutral-500 dark:text-fg-dim" data-ca-users-empty>Nothing uses the CA yet. Turn on SSL in a database on this server, then mount the CA file in the apps that connect to it.</p>
        @else
            <x-ui.table label="Resources that use the CA certificate"
                columns="minmax(12rem,1.2fr) 9rem minmax(13rem,1.3fr) minmax(13rem,1.2fr)" class="transition-opacity"
                wire:loading.class="opacity-50 pointer-events-none" wire:target="previousPage,nextPage,perPage">
                <x-slot:head>
                    <x-ui.table.th class="pl-5">Resource</x-ui.table.th>
                    <x-ui.table.th>Type</x-ui.table.th>
                    <x-ui.table.th>Uses the CA for</x-ui.table.th>
                    <x-ui.table.th>Status</x-ui.table.th>
                </x-slot:head>
                @foreach ($usedBy as $row)
                    <x-ui.table.row wire:key="ca-user-{{ $row['key'] }}" data-ca-user="{{ $row['kind'] }}">
                        <x-ui.table.cell class="relative flex min-w-0 items-center gap-2 pl-5">
                            <x-reicon name="chevron-down" ::class="open ? 'opacity-70' : '-rotate-90 opacity-30'" class="absolute top-1/2 left-0 size-3 -translate-y-1/2 transition" />
                            <span class="flex size-5 shrink-0 items-center justify-center overflow-hidden rounded">@if ($row['resource'])<x-resource-logo :resource="$row['resource']" icon-class="size-4" />@else<x-reicon name="database" class="size-4 opacity-70" />@endif</span>
                            <span class="truncate font-medium text-neutral-950 dark:text-fg">{{ $row['name'] }}</span>
                        </x-ui.table.cell>
                        <x-ui.table.cell class="truncate text-[12px] text-neutral-600 dark:text-fg-dim">{{ $row['type'] }}</x-ui.table.cell>
                        <x-ui.table.cell class="truncate text-[12px] text-neutral-600 dark:text-fg-dim">{{ $row['use'] }}</x-ui.table.cell>
                        <x-ui.table.cell class="flex min-w-0 items-center gap-2 text-[12px] text-neutral-600 dark:text-fg-dim">
                            @if ($row['tone'])
                                <span @class(['size-1.5 shrink-0 rounded-full', 'bg-success' => $row['tone'] === 'success', 'bg-warning' => $row['tone'] === 'warning', 'bg-error' => $row['tone'] === 'error', 'bg-neutral-400' => $row['tone'] === 'neutral']) aria-hidden="true"></span>
                            @endif
                            <span @class(['truncate', 'text-error' => $row['tone'] === 'error'])>{{ $row['status'] }}</span>
                        </x-ui.table.cell>
                        <x-slot:details>
                            <div class="col-start-1 col-end-[-1] min-w-0 pt-1 pb-4 pl-5" data-ca-user-details>
                                <div class="w-fit max-w-full min-w-[28rem] overflow-hidden rounded-lg border border-neutral-200 dark:border-white/[0.07]">
                                    <dl class="grid gap-x-4 gap-y-1.5 border-b border-neutral-100 px-4 py-3 text-[12px] last:border-b-0 dark:border-white/[0.05]" style="grid-template-columns: 9rem minmax(0, 1fr)">
                                        @foreach ($row['facts'] as [$factLabel, $factValue])
                                            <dt class="text-neutral-500 dark:text-fg-dim">{{ $factLabel }}</dt>
                                            <dd class="break-words text-neutral-800 dark:text-fg">{{ $factValue }}</dd>
                                        @endforeach
                                    </dl>
                                    <div class="flex flex-wrap items-center gap-x-4 gap-y-1 bg-neutral-50 px-4 py-2 text-[11px] text-neutral-500 dark:bg-white/[0.02] dark:text-fg-dim">
                                        <span class="inline-flex items-center gap-1.5"><x-reicon :name="$row['kind'] === 'database' ? 'database' : 'browser-code'" class="size-4" />{{ $row['type'] }}</span>
                                        <span class="inline-flex items-center gap-1.5"><x-reicon name="servers" class="size-4" />{{ $server->name }}</span>
                                        @if ($row['href'])
                                            <a href="{{ $row['href'] }}" {{ wireNavigate() }} class="ml-auto font-medium text-neutral-800 hover:underline dark:text-fg">{{ $row['link'] }} →</a>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        </x-slot:details>
                    </x-ui.table.row>
                @endforeach
                <x-slot:footer>
                    <x-table-pagination :from="$usedBy->firstItem()" :to="$usedBy->lastItem()" :total="$usedBy->total()"
                        :current-page="$usedBy->currentPage()" :last-page="$usedBy->lastPage()" wire-target="previousPage,nextPage,perPage"
                        previous-action="previousPage" next-action="nextPage">
                        <x-slot:pageSize>
                            <x-page-size-select model="perPage" livewire storage-key="coolify.page-size.server-ca-users" />
                        </x-slot:pageSize>
                    </x-table-pagination>
                </x-slot:footer>
            </x-ui.table>
        @endif
    </x-ui.section>

    {{-- c. How to use it: the database (a column of cards with its logo) on the left, what to copy on the right. --}}
    <x-ui.section id="server-ca-guide-section" title="Use it in an app"
        info="An app checks the SSL certificate of a database with the CA file. Mount the file in the app, set the connection to use it, then redeploy the app.">
        <div class="f2b ca-guide" data-ca-guide x-data="{ client: 'postgres', order: @js(array_keys($clients)) }" :style="`--ca-at: ${order.indexOf(client)}`">
            <x-ui.field label="The app connects to" group>
                <div class="f2b-presets">
                    @foreach ($clients as $key => [$name, $option, $logo])
                        <button type="button" class="f2b-preset" data-client="{{ $key }}" x-on:click="client = '{{ $key }}'" :aria-pressed="client === '{{ $key }}' ? 'true' : 'false'">
                            <span class="f2b-tile ca-guide-logo" aria-hidden="true">
                                @if (is_file(public_path('svgs/resources/'.$logo.'-dark.svg')))
                                    <img src="{{ resource_logo_url($logo) }}" alt="" class="dark:hidden" /><img src="{{ resource_logo_url($logo.'-dark') }}" alt="" class="hidden dark:block" />
                                @else
                                    <img src="{{ resource_logo_url($logo) }}" alt="" />
                                @endif
                            </span>
                            <span class="f2b-text"><b>{{ $name }}</b><span>{{ $option }}</span></span>
                            <span class="f2b-check" aria-hidden="true"><svg viewBox="0 0 12 12" fill="none"><path d="m2.6 6.2 2.2 2.2 4.6-4.8" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
                        </button>
                    @endforeach
                </div>
            </x-ui.field>
            <x-ui.field label="Do this in the app" group>
            <div class="f2b-values">
                <div class="ca-guide-step">
                    <p class="ca-guide-title"><span>1</span> Mount the CA file in the app</p>
                    <p class="ca-guide-text">Open the app › Persistent storage › Add mount › Host file mount.</p>
                    <div class="grid gap-3 min-[900px]:grid-cols-2">
                        <x-forms.copy-input label="Host File Path" :text="$caPath" />
                        <x-forms.copy-input label="Destination Path" :text="$containerPath" />
                    </div>
                    <p class="ca-guide-text">Or, in a Docker Compose file, add the volume to the service:</p>
                    <x-ui.code.block language="yaml" title="docker-compose.yml" :code="'volumes:'.PHP_EOL.'  - '.$caPath.':'.$containerPath.':ro'" wrap />
                </div>
                <div class="ca-guide-step">
                    <p class="ca-guide-title"><span>2</span> Set the connection variable</p>
                    <p class="ca-guide-text">Open the app › Environment variables. Use your own user, password and database name. The host is the database's name on the Docker network.</p>
                    @foreach ($clients as $key => [$name, $option, $logo, $variable, $value])
                        <div x-show="client === '{{ $key }}'" @if ($key !== 'postgres') x-cloak @endif>
                            <x-ui.code.block language="env" :title="$name" :code="$variable.'='.$value" wrap />
                        </div>
                    @endforeach
                </div>
                <div class="ca-guide-step">
                    <p class="ca-guide-title"><span>3</span> Redeploy the app</p>
                    <p class="ca-guide-text">Redeploy it again after you regenerate or replace the CA certificate.</p>
                </div>
            </div>
            </x-ui.field>
        </div>
    </x-ui.section>
</div>
