<div class="flex w-full min-w-0 flex-col gap-6">
    @php $canUpdate = auth()->user()?->can('update', $server) ?? false; @endphp
        <x-ui.section id="server-traffic-analytics-settings-section" title="Collection"
            info="How Sentinel collects the traffic of this server: from the access log of the proxy, kept as hourly and then daily totals, with or without the visitor IPs and locations. A change restarts Sentinel.">
            <x-slot:actions>
                @if ($isTrafficAnalyticsEnabled)
                    <x-ui.dialog title="More settings" size="md" wire-open="moreOpen">
                        <x-slot:trigger><x-ui.button size="sm"><x-reicon name="settings" variant="duotone" class="size-4" /> More settings</x-ui.button></x-slot:trigger>
                        <form wire:submit.prevent="saveMore" id="traffic-more-settings" class="grid gap-4 sm:grid-cols-2">
                            <x-forms.input canGate="update" :canResource="$server" type="number" min="1" id="trafficTopn" label="Values kept per list" required
                                helper="The most values kept for each list (paths, countries, browsers). The rest counts as Other." />
                            <x-forms.input canGate="update" :canResource="$server" type="number" min="0" id="trafficSampleThreshold" label="Sample above" required
                                helper="Requests a second above which Sentinel counts a sample only. 0: count every request." />
                            <x-forms.input canGate="update" :canResource="$server" type="number" min="1" id="geoipRefreshDays" label="Location database update" required
                                helper="Days between checks for a new location database." />
                            <x-forms.input canGate="update" :canResource="$server" type="password" id="geoipMaxmindLicenseKey" label="MaxMind license key" placeholder="Optional"
                                helper="Downloads the GeoLite2 database for visitor locations. Empty: the default source." />
                        </form>
                        <x-slot:footer>
                            <x-ui.button x-on:click="open = false">Cancel</x-ui.button>
                            <x-ui.button variant="primary" type="submit" form="traffic-more-settings" loading-target="saveMore">Save</x-ui.button>
                        </x-slot:footer>
                    </x-ui.dialog>
                    <x-modal-confirmation title="Turn off traffic analytics?" submitAction="toggleTrafficAnalytics"
                        :actions="['Sentinel and the proxy restart. Your applications stop for a short time.']"
                        warningMessage="Traffic to your applications can stop while Sentinel and the proxy restart."
                        :confirmWithText="false" :confirmWithPassword="false" :ignoreWire="false" step2ButtonText="Turn off"
                        :disabled="! $canUpdate" :authDisabled="! $canUpdate">
                        <x-slot:trigger><x-ui.button size="sm">Turn off</x-ui.button></x-slot:trigger>
                    </x-modal-confirmation>
                @endif
            </x-slot:actions>

            @if ($outdatedCaddyImage)
                <x-server.caddy-image-outdated-callout :image="$outdatedCaddyImage" />
            @endif

            @if ($isTrafficAnalyticsEnabled)
                @if ($caddyRedeployNote)
                    <x-ui.notice tone="info" title="Redeploy to start logging" class="mb-4">{{ $caddyRedeployNote }}</x-ui.notice>
                @endif
                {{-- As Security › Automation: a circuit whose nodes are their own controls (.uc in connection.css). --}}
                <div class="uc-wrap uc-card">
                    <div class="uc mtr-flow" data-traffic-circuit>
                        <div class="uc-node is-source" data-on>
                            <span class="uc-ring"><x-reicon name="file" /></span>
                            <span class="uc-label"><b>Access log</b><span>of the proxy</span></span>
                        </div>
                        @foreach ([['trafficRetention1hDays', 'Hourly totals', 'kept for'], ['trafficRetention1dDays', 'Daily totals', 'kept for']] as [$property, $name, $line])
                            <span class="uc-wire" data-on></span>
                            <div class="uc-node" data-on>
                                <span class="uc-ring"><x-reicon name="database" /></span>
                                <span class="uc-label"><b>{{ $name }}</b><span>{{ $line }}</span></span>
                                <span class="uc-ctl"><span class="inline-block w-32 align-middle">
                                    <x-ui.select :id="'traffic-'.$property" :wire="false" :value="(string) (int) $this->{$property}" onChange="saveChoice" :onChangeArgs="[$property]"
                                        :aria-label="$name" :disabled="! $canUpdate" :options="$this->retentionOptions($property)" />
                                </span></span>
                            </div>
                        @endforeach
                        <span class="uc-wire" data-on></span>
                        <div class="uc-node" data-on>
                            <span class="uc-ring"><x-reicon name="teams" /></span>
                            <span class="uc-label"><b>Visitors</b><span>{{ $isGeoipEnabled ? 'IP and location' : 'IP only' }}</span></span>
                            <span class="uc-ctl">
                                <span class="inline-block w-28 align-middle">
                                    <x-ui.select id="traffic-ip-mode" :wire="false" :value="$trafficIpMode" onChange="saveChoice" :onChangeArgs="['trafficIpMode']" aria-label="Visitor IPs"
                                        :disabled="! $canUpdate" :options="[
                                            ['value' => 'full', 'label' => 'Full IP', 'description' => 'The whole address of each visitor'],
                                            ['value' => 'anonymized', 'label' => 'Short IP', 'description' => 'Only the network (/24 IPv4, /48 IPv6)'],
                                            ['value' => 'off', 'label' => 'No IP', 'description' => 'No IPs and no visitor cities'],
                                        ]" />
                                </span>
                                <x-ui.switch :checked="$isGeoipEnabled" :disabled="! $canUpdate" aria-label="Find the visitor location" x-on:click.prevent="$wire.toggleGeoip()"
                                    wire:key="traffic-geoip-{{ $isGeoipEnabled ? 1 : 0 }}" />
                            </span>
                        </div>
                    </div>
                </div>
            @else
                <x-ui.empty size="sm" title="Traffic analytics is disabled"
                    :description="$unsupportedReason ?? 'Enable traffic analytics to collect proxy access logs and geolocate visitor traffic.'"
                    icon="dashboard">
                    <x-slot:actions>
                        <div class="flex items-center gap-3">
                            @if ($unsupportedReason)
                                <x-forms.button disabled :tooltip="$unsupportedReason">
                                    Enable traffic analytics
                                </x-forms.button>
                            @else
                            <x-modal-confirmation title="Enable traffic analytics?"
                                buttonTitle="Enable traffic analytics" submitAction="toggleTrafficAnalytics"
                                :actions="[
                                    'Enabling traffic analytics will restart Sentinel and the proxy. Your applications will experience a brief interruption.',
                                ]"
                                warningMessage="Application traffic may be interrupted while Sentinel and the proxy restart."
                                :confirmWithText="false" :confirmWithPassword="false" :ignoreWire="false"
                                step2ButtonText="Enable traffic analytics" isHighlightedButton
                                :disabled="! auth()->user()->can('update', $server)"
                                :authDisabled="! auth()->user()->can('update', $server)" />
                            @endif
                        </div>
                    </x-slot:actions>
                </x-ui.empty>
            @endif
        </x-ui.section>
</div>
