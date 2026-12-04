@php use App\Enums\HttpBasicAuthHashAlgorithm; use App\Enums\ProxyTypes; @endphp
{{-- The dialogs of the Features section: "Add features" (every feature as a card, by category, as the proxy page) and the
     settings of one feature (its fields; Save uses the normal save of the page, Remove sets the default again). --}}
@php
    $features = $this->features();
    $featureGroups = collect(\App\Livewire\Project\Application\General::FEATURE_GROUPS)
        ->map(fn ($group, $key) => ['key' => $key, 'name' => $group[0], 'icon' => $group[1], 'count' => collect($features)->where('group', $key)->count()])
        ->filter(fn ($group) => $group['count'] > 0)->values();
    $openFeature = $feature ? ($features[$feature] ?? null) : null;
@endphp
<div class="contents" x-data="{
        group: '', q: '', show: 'new', busy: null,
        cards: @js(collect($features)->map(fn ($card) => ['group' => $card['group'], 'text' => strtolower($card['name'].' '.$card['line']), 'on' => $card['on']])->values()->all()),
        count(group) { return this.cards.filter((card) => card.group === group && (this.show === 'all' || ! card.on)).length },
        names: @js(collect(\App\Livewire\Project\Application\General::FEATURE_GROUPS)->map(fn ($group) => $group[0])->all()),
        hit(index) { const card = this.cards[index]; const words = this.q.toLowerCase().trim().split(/\s+/).filter(Boolean); return (this.show === 'all' || ! card.on) && (this.group === '' || this.q.trim() !== '' || card.group === this.group) && words.every((word) => card.text.includes(word)) },
        get none() { return ! this.cards.some((card, index) => this.hit(index)) },
    }" x-init="$watch('$wire.featureCatalog', (open) => { busy = null; if (open) { q = ''; group = ''; show = 'new' } })">
    <x-ui.dialog size="xl" panel-class="max-w-[56rem]! tfg-panel" wire-open="featureCatalog" flush data-app-feature-gallery>
        <x-slot:nav>
            <p class="ui-dialog-nav-title">Add features<small>What this application can do</small></p>
            <x-ui.dialog.nav-item icon="layers" label="All features" active="group === '' && q.trim() === ''" x-on:click="group = ''; q = ''" />
            @foreach ($featureGroups as $featureGroup)
                <x-ui.dialog.nav-item :icon="$featureGroup['icon']" :label="$featureGroup['name']" active="group === '{{ $featureGroup['key'] }}' && q.trim() === ''"
                    x-on:click="group = '{{ $featureGroup['key'] }}'; q = ''"><span class="tfg-count" x-text="count('{{ $featureGroup['key'] }}')">{{ $featureGroup['count'] }}</span></x-ui.dialog.nav-item>
            @endforeach
        </x-slot:nav>
        <x-slot:header>
            <h3 class="ui-dialog-title" x-text="q.trim() !== '' ? 'Search' : (group === '' ? 'All features' : names[group])">All features</h3>
            <p class="ui-dialog-description">Each feature opens its settings. A feature that is off keeps the default.</p>
        </x-slot:header>
        <div class="tfg" x-on:keydown.enter.stop>
            <div class="tfg-bar">
                <div class="min-w-0 flex-1"><x-table.search placeholder="Search: auth, gpu, cache, gzip…" x-model="q" maxlength="60" /></div>
                <x-ui.segmented aria-label="Show" x-model="show" :options="[['value' => 'new', 'label' => 'Can be added'], ['value' => 'all', 'label' => 'All']]" />
            </div>
            <div class="tfg-scroll">
                <div class="tfg-grid">
                    @foreach ($features as $key => $card)
                        <button type="button" class="tfg-card" wire:key="app-feature-gallery-{{ $key }}" x-show="hit({{ $loop->index }})" data-app-feature-add="{{ $key }}"
                            @if ($card['on']) data-on disabled @elseif ($card['unavailable']) data-unavailable disabled title="{{ $card['unavailable'] }}" @elseif ($card['owner'] === 'advanced') x-on:click="$wire.featureCatalog = false; $wire.dispatch('open-advanced-feature', { key: '{{ $key }}' })" @else wire:click="openFeature('{{ $key }}')" wire:loading.attr="disabled" wire:target="openFeature" x-on:click="busy = '{{ $key }}'" :data-busy="busy === '{{ $key }}' ? '' : null" @endif>
                            <span class="tfg-top">
                                <span class="cxm tfg-icon" aria-hidden="true">@include('livewire.server.proxy.traefik-feature-icon', ['icon' => $card['icon'], 'logo' => null])</span>
                                @if ($card['on'])
                                    <x-ui.badge variant="tag" dot tone="success" class="tfg-added">Added</x-ui.badge>
                                @elseif (! $card['unavailable'])
                                    <span class="tfg-state" aria-hidden="true"><x-reicon name="arrow-right" class="size-3.5 tfg-go" />
                                        <svg class="tfg-spin size-3.5 animate-spin" viewBox="0 0 24 24" fill="none"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path></svg></span>
                                @endif
                            </span>
                            <b>{{ $card['name'] }}</b>
                            <span class="tfg-line">{{ $card['unavailable'] ?? $card['line'] }}</span>
                        </button>
                    @endforeach
                </div>
                <div class="tfg-none" x-show="none" x-cloak>
                    <p x-show="q.trim() !== ''">Nothing matches <b x-text="q.trim()"></b>.</p>
                    <p x-show="q.trim() === ''">Everything here is on already. <button type="button" class="underline" x-on:click="show = 'all'">Show all</button></p>
                </div>
            </div>
        </div>
    </x-ui.dialog>
</div>

{{-- The dialog of the features of the former Advanced page (its own component, it saves its own settings). --}}
<livewire:project.application.advanced :application="$application" :key="'app-advanced-features-'.$application->uuid" />

<x-ui.dialog size="md" :panel-class="in_array($feature, ['labels', 'runoptions'], true) ? 'max-w-[56rem]!' : 'max-w-[36rem]!'" wire-open="featureDialog"
    :title="$openFeature['name'] ?? ''" :description="$openFeature['line'] ?? ''" data-app-feature-dialog>
    @if ($featureDialog && $openFeature)
        <div class="grid gap-4" wire:key="app-feature-form-{{ $feature }}" x-on:keydown.enter.stop>
            @switch($feature)
                @case('auth')
                    <div class="grid w-full gap-4 sm:grid-cols-2">
                        <x-forms.input id="httpBasicAuthUsername" label="Username" required
                            x-bind:disabled="!canUpdate" />
                        <x-forms.input id="httpBasicAuthPassword" type="password" label="Password" required
                            x-bind:disabled="!canUpdate" />
                    </div>
                    @php
                        $server = $application->destination->server;
                        $supportsArgon2id = $server->caddySupportsArgon2idBasicAuth();
                        $usesArgon2id = $httpBasicAuthHashAlgorithm === HttpBasicAuthHashAlgorithm::ARGON2ID->value;
                    @endphp
                    <div class="mt-5 border-t border-neutral-200 pt-5 dark:border-white/[0.07]">
                        <h3 class="mb-3 text-sm font-semibold text-black dark:text-fg">Password hashing</h3>
                        <div class="grid w-full gap-4 {{ $usesArgon2id ? 'sm:grid-cols-3' : 'sm:grid-cols-2' }}">
                            <x-forms.listbox id="httpBasicAuthHashAlgorithm" label="Algorithm" onChange="instantSave"
                                helper="Algorithm that hashes the password for the proxy labels.<br><br>Traefik supports only bcrypt. Argon2id needs the Caddy proxy, version 2.11 or newer. With Argon2id, labels generated for Traefik use bcrypt."
                                :options="[
                                    ['value' => HttpBasicAuthHashAlgorithm::BCRYPT->value, 'label' => 'bcrypt', 'description' => 'Works with every proxy'],
                                    ['value' => HttpBasicAuthHashAlgorithm::ARGON2ID->value, 'label' => 'Argon2id', 'disabled' => ! $supportsArgon2id, 'description' => match (true) {
                                        $supportsArgon2id => 'Memory-hard, more resistant to cracking',
                                        $server->proxyType() === ProxyTypes::CADDY->value => 'Needs Caddy 2.11 or newer on this server',
                                        default => 'Only supported by the Caddy proxy',
                                    }],
                                ]" x-bind:disabled="!canUpdate" />
                            @if ($usesArgon2id)
                                <div wire:key="http-basic-auth-argon2id-memory-cost" class="min-w-0">
                                    <x-forms.listbox id="httpBasicAuthArgon2idMemoryCost" label="Memory" onChange="instantSave"
                                        helper="Memory that the proxy needs to check a password. More memory makes the hash harder to crack, but every login attempt that the proxy has not seen before uses this much memory on the server."
                                        :options="collect([8, 16, 32, 64, 128, 256])->map(fn (int $mebibytes) => ['value' => $mebibytes * 1024, 'label' => $mebibytes.' MiB'])->all()" x-bind:disabled="!canUpdate" />
                                </div>
                                <div wire:key="http-basic-auth-argon2id-time-cost" class="min-w-0">
                                    <x-forms.listbox id="httpBasicAuthArgon2idTimeCost" label="Iterations" onChange="instantSave"
                                        helper="Number of passes over the memory. More iterations make the hash harder to crack and a password check slower."
                                        :options="collect(range(1, 12))->map(fn (int $iterations) => ['value' => $iterations, 'label' => (string) $iterations])->all()" x-bind:disabled="!canUpdate" />
                                </div>
                            @else
                                <div wire:key="http-basic-auth-bcrypt-cost" class="min-w-0">
                                    <x-forms.listbox id="httpBasicAuthBcryptCost" label="Cost factor" onChange="instantSave"
                                        helper="Each step doubles the work to check or crack the password. Traefik checks the password on every request, so a higher cost makes every request slower."
                                        :options="collect(range(4, 14))->map(fn (int $cost) => ['value' => $cost, 'label' => (string) $cost])->all()" x-bind:disabled="!canUpdate" />
                                </div>
                            @endif
                        </div>
                    </div>
                    @break
                @case('pre')
                    <x-forms.input x-bind:disabled="shouldDisable()" placeholder="php artisan migrate" id="preDeploymentCommand" label="Command"
                        helper="Runs with sh -c in the container that runs now, before the new version starts. Skipped on the first deployment (nothing runs yet)." />
                    @if ($buildPack === 'dockercompose')
                        <x-forms.input x-bind:disabled="shouldDisable()" id="preDeploymentCommandContainer" label="Container name"
                            helper="The name of the container to run it in. Leave it empty when the application has one container." />
                    @endif
                    @break
                @case('post')
                    <x-forms.input x-bind:disabled="shouldDisable()" placeholder="php artisan cache:warm" id="postDeploymentCommand" label="Command"
                        helper="Runs with sh -c in the new container after the deployment." />
                    @if ($buildPack === 'dockercompose')
                        <x-forms.input x-bind:disabled="shouldDisable()" id="postDeploymentCommandContainer" label="Container name"
                            helper="The name of the container to run it in. Leave it empty when the application has one container." />
                    @endif
                    @break
                @case('labels')
                    <div class="grid w-full gap-4 sm:grid-cols-2">
                        <x-forms.listbox id="isContainerLabelEscapeEnabled" label="Special characters"
                            onChange="instantSave"
                            helper="By default, $ (and other special characters) are escaped: writing $ saves it as $$.<br><br>Keep them unescaped if you want to use environment variables inside the labels."
                            :options="[
                                ['value' => true, 'label' => 'Escape special characters ($ becomes $$)'],
                                ['value' => false, 'label' => 'Keep unescaped (allow env variables)'],
                            ]" x-bind:disabled="!canUpdate" />
                    </div>
                    <div class="mt-5 border-t border-neutral-200 pt-5 dark:border-white/[0.07]">
                        <div class="mb-1.5 flex items-center justify-between gap-3">
                            <label class="flex w-fit items-center gap-1.5" style="margin-bottom: 0">Active labels</label>
                            @can('update', $application)
                                <x-modal-confirmation title="Confirm Labels Reset to Coolify Defaults?"
                                    buttonTitle="Reset to defaults" submitAction="resetDefaultLabels(true)"
                                    :actions="[
                                        'All your custom proxy labels will be lost.',
                                        'Proxy labels (traefik, caddy, etc) will be reset to the coolify defaults.',
                                    ]" confirmationText="{{ $application->fqdn . '/' }}"
                                    confirmationLabel="Please confirm the execution of the actions by entering the Application URL below"
                                    shortConfirmationLabel="Application URL" :confirmWithPassword="false"
                                    step2ButtonText="Permanently Reset Labels" />
                            @endcan
                        </div>
                        @if ($isContainerLabelReadonlyEnabled)
                            <x-forms.textarea readonly disabled rows="15" id="customLabels"
                                monacoEditorLanguage="ini" useMonacoEditor x-bind:disabled="!canUpdate"></x-forms.textarea>
                        @else
                            <x-forms.textarea rows="15" id="customLabels"
                                monacoEditorLanguage="ini" useMonacoEditor x-bind:disabled="!canUpdate"></x-forms.textarea>
                        @endif
                    </div>
                    @break
                @case('runoptions')
                    <div class="flow-wrap" x-data="{ get rows() { return window.explainDockerRunFlags?.($wire.customDockerRunOptions) ?? [] } }">
                                            <div class="flow is-two">
                                                <div class="flow-node">
                                                    <div class="flow-node-head">
                                                        <span class="flow-badge"><x-reicon name="sliders" class="size-4" /></span>
                                                        <div class="flow-titles">
                                                            <span class="flow-title">Docker run options</span>
                                                            <span class="flow-sub">Added when the container starts</span>
                                                        </div>
                                                    </div>
                                                    <div class="flow-kv">
                                                        <span class="flow-k">Options <x-helper helper="You can add custom docker run options that will be used when your container is started.<br>Note: Not all options are supported, as they could mess up Coolify's automation and could cause bad experience for users.<br><br>Check the <a class='underline dark:text-white' href='https://coolify.io/docs/knowledge-base/docker/custom-commands'>docs.</a>" /></span>
                                                        <x-forms.input placeholder="--cap-add SYS_ADMIN --device=/dev/fuse --security-opt apparmor:unconfined --ulimit nofile=1024:1024 --tmpfs /run:rw,noexec,nosuid,size=65536k --hostname=myapp"
                                                            id="customDockerRunOptions" class="font-mono text-[12.5px]!" aria-label="Docker run options"
                                                            x-bind:disabled="!canUpdate" />
                                                    </div>
                                                    <div class="flow-foot">
                                                        <x-reicon name="info-circle" class="size-3.5 shrink-0" />
                                                        <span class="truncate">Write them as on docker run, e.g. --cap-add SYS_ADMIN.</span>
                                                    </div>
                                                </div>

                                                <div class="flow-wire is-right" aria-hidden="true"></div>

                                                <div class="flow-node">
                                                    <div class="flow-node-head">
                                                        <span class="flow-badge"><x-reicon name="layers" class="size-4" /></span>
                                                        <div class="flow-titles">
                                                            <span class="flow-title">What the container gets</span>
                                                            <span class="flow-sub">Read the way Coolify reads it</span>
                                                        </div>
                                                    </div>
                                                    <p class="flow-empty" x-show="!rows.length">Nothing extra. The container starts with Coolify’s defaults.</p>
                                                    <div class="flow-flags" x-show="rows.length" x-cloak>
                                                        <template x-for="(row, index) in rows" :key="index">
                                                            <div class="flow-flag" :class="{ 'is-warn': row.warn, 'is-ignored': row.ignored }" :title="row.title">
                                                                <div class="flow-flag-start">
                                                                    <code class="is-sign" x-show="row.sign" x-text="row.sign"></code>
                                                                    <code x-text="row.code"></code>
                                                                </div>
                                                                <span x-text="row.text"></span>
                                                            </div>
                                                        </template>
                                                    </div>
                                                    <div class="flow-foot">
                                                        <x-reicon name="info-circle" class="size-3.5 shrink-0" />
                                                        <span class="truncate" x-text="(() => { const n = rows.filter(r => r.ignored).length; return n ? n + (n === 1 ? ' option is' : ' options are') + ' skipped by Coolify.' : 'Only supported options reach the container.' })()"></span>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                    @break
            @endswitch
        </div>
    @endif
    <x-slot:footer>
        @if ($openFeature['on'] ?? false)
            <x-ui.button variant="danger" class="mr-auto" wire:click="removeFeature" loading-target="removeFeature" data-app-feature-remove>Remove</x-ui.button>
        @endif
        <x-ui.button x-on:click="open = false">Cancel</x-ui.button>
        <x-ui.button variant="primary" wire:click="saveFeature" loading-target="saveFeature" data-app-feature-save>Save</x-ui.button>
    </x-slot:footer>
</x-ui.dialog>
