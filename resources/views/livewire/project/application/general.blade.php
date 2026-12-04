@php use App\Enums\HttpBasicAuthHashAlgorithm; use App\Enums\ProxyTypes; @endphp
<div x-data="{
    initLoadingCompose: $wire.entangle('initLoadingCompose'),
    canUpdate: @js(auth()->user()->can('update', $application)),
    shouldDisable() {
        return this.initLoadingCompose || !this.canUpdate;
    }
}">
    <form wire:submit='submit' class="application-settings-form flex flex-col">
        <x-unsaved-bar action="submit"
            targets="name,description,buildPack,staticImage,baseDirectory,dockerComposeLocation,dockerComposeCustomBuildCommand,dockerComposeCustomStartCommand,watchPaths,dockerfileLocation,dockerfileTargetBuild,publishDirectory,installCommand,buildCommand,startCommand,customNginxConfiguration,dockerfile,dockerRegistryImageName,dockerRegistryImageTag,portsExposes,portsMappings,customNetworkAliases,customDockerRunOptions,httpBasicAuthUsername,httpBasicAuthPassword,preDeploymentCommand,preDeploymentCommandContainer,postDeploymentCommand,postDeploymentCommandContainer,isContainerLabelReadonlyEnabled,isContainerLabelEscapeEnabled,customLabels" />
        <div class="application-settings-grid flex flex-col gap-6">
            <x-application.settings-section id="application-details-section" title="Identity" info="The name, description, icon and tags Coolify shows for this application.">
            @if ($buildPack === 'dockercompose' && filled($dockerComposeRaw))
                <x-slot:actions>
                    <x-forms.button canGate="update" :canResource="$application" wire:target='initLoadingCompose'
                        x-on:click="$wire.dispatch('loadCompose', false)">
                        Reload compose
                    </x-forms.button>
                </x-slot:actions>
            @endif
            {{-- As the server Identity: Name | Description (2), then Icon | Tags (2). --}}
            <div class="grid gap-x-4 gap-y-6 sm:grid-cols-2 lg:grid-cols-3">
                <x-forms.input x-bind:disabled="shouldDisable()" id="name" label="Name" required />
                <div class="lg:col-span-2">
                    <x-forms.input x-bind:disabled="shouldDisable()" id="description" label="Description" />
                </div>
                {{-- Own components: they save at once, apart from the form and its unsaved bar. --}}
                <livewire:project.application.icon :application="$application" :key="'application-icon-'.$application->uuid" />
                <livewire:project.shared.tags :resource="$application" field :key="'application-tags-'.$application->uuid" />
            </div>

            </x-application.settings-section>

            <x-application.settings-section id="access-section" title="Access" helper="Manage how this application is reached publicly, who can access it, and how it is reached from the Docker network.">
            @if ($buildPack !== 'dockercompose')
                @include('livewire.project.application.partials.access-flow')
            @else
            <section id="public-access-section">
            <h3 class="mb-3 text-sm font-semibold text-black dark:text-fg">Public access</h3>
            @php
                $domainCount = 0;
                $primaryDomain = null;
                if ($buildPack === 'dockercompose') {
                    $composeDomains = $application->docker_compose_domains
                        ? json_decode($application->docker_compose_domains, true)
                        : null;
                    if (is_array($composeDomains)) {
                        foreach ($composeDomains as $serviceDomain) {
                            $domainString = data_get($serviceDomain, 'domain');
                            if (filled($domainString)) {
                                $domainCount += countDomains($domainString);
                                $primaryDomain ??= collect(explode(',', $domainString))
                                    ->map(fn ($domain) => trim($domain))
                                    ->first(fn ($domain) => filled($domain));
                            }
                        }
                    }
                } elseif (filled($fqdn)) {
                    $domainCount = countDomains($fqdn);
                    $primaryDomain = collect(explode(',', $fqdn))
                        ->map(fn ($domain) => trim($domain))
                        ->first(fn ($domain) => filled($domain));
                }
                $additionalDomainCount = max(0, $domainCount - 1);
            @endphp
            @php
                $applicationDomainsUrl = route('project.application.domains', [
                    'project_uuid' => $application->environment->project->uuid,
                    'environment_uuid' => $application->environment->uuid,
                    'application_uuid' => $application->uuid,
                ]);
            @endphp
            <div class="group relative flex items-center gap-3 rounded-lg border border-neutral-200 bg-neutral-50/60 px-4 py-3 transition-colors hover:bg-neutral-100 focus-within:ring-2 focus-within:ring-coollabs/40 dark:border-white/[0.07] dark:bg-white/[0.025] dark:hover:bg-white/[0.04] dark:focus-within:ring-brand-light/40">
                <a class="flex min-w-0 flex-1 items-center gap-3 after:absolute after:inset-0 after:content-[''] focus-visible:outline-none"
                    aria-label="{{ $domainCount > 0 ? 'Manage application domains' : 'Add an application domain' }}"
                    href="{{ $applicationDomainsUrl }}" {{ wireNavigate() }}>
                    <div class="flex size-9 shrink-0 items-center justify-center rounded-md bg-neutral-200/70 text-neutral-600 dark:bg-white/[0.035] dark:text-fg-dim">
                        <x-reicon name="globe" class="size-4" />
                    </div>
                    <div class="min-w-0">
                        <p class="text-sm font-medium text-black dark:text-fg">
                            @if ($primaryDomain)
                                <span class="block truncate">{{ $primaryDomain }}</span>
                            @else
                                No public domain configured
                            @endif
                        </p>
                        <p class="text-xs text-neutral-500 dark:text-fg-dim">
                            @if ($additionalDomainCount > 0)
                                +{{ $additionalDomainCount }} more {{ Str::plural('domain', $additionalDomainCount) }}
                            @elseif ($domainCount === 0)
                                Make this application available from a URL
                            @else
                                Manage DNS checks and redirect settings
                            @endif
                        </p>
                    </div>
                </a>
                <x-ui.button class="relative z-10 ml-auto shrink-0" :label="$domainCount > 0 ? 'Manage application domains' : 'Add an application domain'"
                    :href="$applicationDomainsUrl" navigate>
                    {{ $domainCount > 0 ? 'Manage domains' : 'Add domain' }}
                    <x-reicon name="arrow-right" class="size-4" />
                </x-ui.button>
            </div>
            </section>
            @endif


            </x-application.settings-section>

            <x-application.settings-section id="build-pipeline-section" :title="$application->build_pack === 'dockerimage' ? 'Image & deploy' : 'Build & deploy'" :helper="$application->build_pack === 'dockerimage' ? 'The image Coolify pulls and the commands it runs around each deployment.' : 'How Coolify builds the application, where it pushes the image, and the commands it runs around each deployment.'">
            @php
                $strategyLabels = ['railpack' => 'Railpack', 'nixpacks' => 'Nixpacks', 'static' => 'Static', 'dockerfile' => 'Dockerfile', 'dockercompose' => 'Docker Compose', 'dockerimage' => 'Docker image'];
                $showStrategy = ! $application->dockerfile && $application->build_pack !== 'dockerimage';
                $showSiteType = $application->could_set_build_commands() || ($isStatic && $buildPack !== 'static');
            @endphp
            @if ($showStrategy || $showSiteType)
                {{-- Strategy row: the top choices in columns, closed by a divider. --}}
                <div class="application-build-pack-options flow-strip">
                    @if ($showStrategy)
                        <x-forms.listbox id="buildPack" label="Build strategy" live :options="[
                        ['value' => 'railpack', 'label' => 'Railpack'],
                        ['value' => 'nixpacks', 'label' => 'Nixpacks (deprecated)'],
                        ['value' => 'static', 'label' => 'Static'],
                        ['value' => 'dockerfile', 'label' => 'Dockerfile'],
                            ['value' => 'dockercompose', 'label' => 'Compose'],
                        ]" x-bind:disabled="shouldDisable()" />
                        @if ($isStatic || $buildPack === 'static')
                            <x-forms.listbox id="staticImage" label="Web server" required :options="[
                            ['value' => 'nginx:alpine', 'label' => 'nginx:alpine'],
                                ['value' => 'apache:alpine', 'label' => 'apache:alpine', 'disabled' => true],
                            ]" x-bind:disabled="!canUpdate" />
                        @endif
                    @endif
                    @if ($showSiteType)
                        <x-forms.listbox id="siteType" label="Site type" onChange="setSiteType" :options="[
                        ['value' => 'dynamic', 'label' => 'Dynamic'],
                        ['value' => 'static', 'label' => 'Static'],
                            ['value' => 'spa', 'label' => 'SPA (single-page application)'],
                        ]"
                        helper="Static: the final build assets are served as a static site. SPA: a static site with single-page-app routing."
                        x-bind:disabled="!canUpdate" />
                    @endif
                </div>
            @endif
            @if ($application->build_pack !== 'dockerimage')
                {{-- From code to container: Source → Build → Run. --}}
                @php
                    $hasBuildServers = \App\Models\Server::buildServers($application->team()?->id)->exists();
                    $buildServerOptions = [
                        ['value' => false, 'label' => 'Deployment server'],
                        $hasBuildServers
                            ? ['value' => true, 'label' => 'Available build server (auto-select)']
                            : ['value' => true, 'label' => 'No build servers connected', 'disabled' => true],
                    ];
                    $buildServerFallbackPolicy = $application->environment->project->team->is_build_server_fallback_enabled
                        ? 'If no usable build server is available, Coolify builds on the deployment server.'
                        : 'If no usable build server is available, the deployment fails.';
                @endphp
                <div class="flow-wrap">
                    <div class="flow">
                        <div class="flow-node">
                            <div class="flow-node-head">
                                <span class="flow-badge"><x-reicon name="folder" class="size-4" /></span>
                                <div class="flow-titles">
                                    <span class="flow-title">Source</span>
                                    <span class="flow-sub">Where Coolify finds the code</span>
                                </div>
                            </div>
                            @if ($buildPack === 'dockercompose')
                            <x-forms.repository-paths base="baseDirectory"
                            file="dockerComposeLocation" fileLabel="Docker compose location" compose
                            defaultFile="/docker-compose.yaml" disabled="shouldDisable()" />
                            <x-forms.checkbox instantSave id="isPreserveRepositoryEnabled"
                            label="Preserve repository during deployment"
                            helper="Git repository (based on the base directory settings) will be copied to the deployment directory."
                            x-bind:disabled="shouldDisable()" />
                            @else
                            <x-forms.repository-paths base="baseDirectory"
                            :file="$buildPack === 'dockerfile' && !$application->dockerfile ? 'dockerfileLocation' : null"
                            fileLabel="Dockerfile location" defaultFile="/Dockerfile" disabled="!canUpdate"/>
                            @endif
                            @if ($this->application->supportsWatchPaths())
                            <x-forms.textarea
                            helper="Order-based pattern matching to filter Git webhook deployments. Enter one pattern per line. Commas do not separate patterns. Supports wildcards (*, **, ?) and negation (!). Last matching pattern wins."
                            placeholder="{{ $buildPack === 'dockercompose' ? 'services/api/**' : 'src/pages/**' }}" id="watchPaths" label="Watch paths"
                            x-bind:disabled="shouldDisable()" />
                            @endif
                            <div class="flow-foot">
                                <x-reicon name="info-circle" class="size-3.5 shrink-0" />
                                <span class="truncate">Paths start at the repository root.</span>
                            </div>
                        </div>

                        <div class="flow-wire is-right" aria-hidden="true"></div>

                        <div class="flow-node">
                            <div class="flow-node-head">
                                <span class="flow-badge"><x-reicon name="code" class="size-4" /></span>
                                <div class="flow-titles">
                                    <span class="flow-title">Build</span>
                                    <span class="flow-sub">How it becomes an image</span>
                                </div>
                            </div>
                            @if ($buildPack === 'dockerfile')
                            <x-forms.input id="dockerfileTargetBuild" label="Docker build stage target"
                            helper="Useful if you have multi-staged dockerfile."
                            x-bind:disabled="!canUpdate" />
                            @endif
                            @if ($application->could_set_build_commands() && ($buildPack === 'nixpacks' || $buildPack === 'railpack'))
                            <x-forms.input helper="If you modify this, you probably need to have a {{ $buildPack === 'railpack' ? 'railpack.json' : 'nixpacks.toml' }}"
                            id="installCommand" label="Install command" x-bind:disabled="!canUpdate" />
                            <x-forms.input helper="If you modify this, you probably need to have a {{ $buildPack === 'railpack' ? 'railpack.json' : 'nixpacks.toml' }}"
                            id="buildCommand" label="Build command" x-bind:disabled="!canUpdate" />
                            @endif
                            @if ($buildPack === 'dockercompose')
                            <x-forms.input x-bind:disabled="shouldDisable()"
                            placeholder="docker compose build" id="dockerComposeCustomBuildCommand"
                            helper="The compose file path (<span class='dark:text-brand-light'>-f</span> flag) and environment variables (<span class='dark:text-brand-light'>--env-file</span> flag) are automatically injected based on your Base Directory and Docker Compose Location settings. You can override by providing your own <span class='dark:text-brand-light'>-f</span> or <span class='dark:text-brand-light'>--env-file</span> flags.<br><br>If you use this, you need to specify paths relatively and should use the same compose file in the custom command, otherwise the automatically configured labels / etc won't work.<br><br>Example usage: <span class='dark:text-brand-light'>docker compose build</span>"
                            label="Custom build command" />
                                @if ($this->dockerComposeCustomBuildCommand)
                                <div wire:key="docker-compose-build-preview">
                                    <x-forms.input readonly value="{{ $this->dockerComposeBuildCommandPreview }}"
                                        label="Final build command (preview)"
                                        helper="This shows the actual command that will be executed with auto-injected flags." />
                                </div>
                                @endif
                            @else
                            <x-forms.listbox id="isBuildServerEnabled" label="Builder selection"
                            onChange="instantSave" :options="$buildServerOptions"
                            helper="Build your application on a dedicated build server. If several build servers are connected, Coolify picks an available one automatically. {{ $buildServerFallbackPolicy }} More info in the <a href='https://coolify.io/docs/knowledge-base/server/build-server' class='underline' target='_blank'>documentation</a>."
                            x-bind:disabled="!canUpdate" />
                            @endif
                            <div class="flow-foot">
                                <x-reicon name="info-circle" class="size-3.5 shrink-0" />
                                <span class="truncate">{{ $strategyLabels[$buildPack] ?? 'Coolify' }} builds it{{ $buildPack === 'dockercompose' ? '' : ($application->settings->is_build_server_enabled ? ' on a build server' : ' on the deployment server') }}.</span>
                            </div>
                        </div>

                        <div class="flow-wire is-right" aria-hidden="true"></div>

                        <div class="flow-node">
                            <div class="flow-node-head">
                                <span class="flow-badge"><x-reicon name="play-circle" class="size-4" /></span>
                                <div class="flow-titles">
                                    <span class="flow-title">Run</span>
                                    <span class="flow-sub">What starts when it deploys</span>
                                </div>
                            </div>
                            @if ($application->could_set_build_commands() && ($buildPack === 'nixpacks' || $buildPack === 'railpack'))
                            <x-forms.input helper="If you modify this, you probably need to have a {{ $buildPack === 'railpack' ? 'railpack.json' : 'nixpacks.toml' }}"
                            id="startCommand" label="Start command" x-bind:disabled="!canUpdate" />
                            @endif
                            @if ($buildPack === 'dockercompose')
                            <x-forms.input x-bind:disabled="shouldDisable()"
                            placeholder="docker compose up -d" id="dockerComposeCustomStartCommand"
                            helper="The compose file path (<span class='dark:text-brand-light'>-f</span> flag) and environment variables (<span class='dark:text-brand-light'>--env-file</span> flag) are automatically injected based on your Base Directory and Docker Compose Location settings. You can override by providing your own <span class='dark:text-brand-light'>-f</span> or <span class='dark:text-brand-light'>--env-file</span> flags.<br><br>If you use this, you need to specify paths relatively and should use the same compose file in the custom command, otherwise the automatically configured labels / etc won't work.<br><br>Example usage: <span class='dark:text-brand-light'>docker compose up -d</span>"
                            label="Custom start command" />
                                @if ($this->dockerComposeCustomStartCommand)
                                <div wire:key="docker-compose-start-preview">
                                    <x-forms.input readonly value="{{ $this->dockerComposeStartCommandPreview }}"
                                        label="Final start command (preview)"
                                        helper="This shows the actual command that will be executed with auto-injected flags." />
                                </div>
                                @endif
                            @endif
                            @if ($application->could_set_build_commands())
                                @if ($application->settings->is_static)
                                    <x-forms.input placeholder="/dist" id="publishDirectory"
                                    label="Publish directory" required x-bind:disabled="!canUpdate" />
                                @else
                                    <x-forms.input placeholder="/" id="publishDirectory"
                                    label="Publish directory" x-bind:disabled="!canUpdate" />
                                @endif
                            @elseif ($buildPack !== 'dockercompose')
                                <p class="flow-empty">{{ $buildPack === 'dockerfile' ? 'It starts with the CMD or ENTRYPOINT of your Dockerfile.' : 'Nothing to set here for this strategy.' }}</p>
                            @endif
                            <div class="flow-foot">
                                <x-reicon name="info-circle" class="size-3.5 shrink-0" />
                                <span class="truncate">{{ match ($buildPack) { 'dockercompose' => 'Empty commands use compose defaults.', 'dockerfile' => 'Change the start in the Dockerfile.', 'static' => 'Served as static files.', default => 'Empty commands are detected for you.' } }}</span>
                            </div>
                        </div>
                    </div>
                </div>
            @endif
            @if ($isStatic || $buildPack === 'static')
                <div class="mt-5 border-t border-neutral-200 pt-5 dark:border-white/[0.07]">
                    <div class="mb-1.5 flex items-center justify-between gap-3">
                        <label class="flex w-fit items-center gap-1.5" style="margin-bottom: 0">
                            Custom Nginx configuration
                            <x-helper helper="You can add custom Nginx configuration here." />
                        </label>
                        @can('update', $application)
                            <x-modal-confirmation title="Confirm Nginx Configuration Generation?"
                                buttonTitle="Generate default"
                                submitAction="generateNginxConfiguration('{{ $application->settings->is_spa ? 'spa' : 'static' }}')"
                                :actions="[
                                    'This will overwrite your current custom Nginx configuration.',
                                    'The default configuration will be generated based on your application type (' .
                                    ($application->settings->is_spa ? 'SPA' : 'static') .
                                    ').',
                                ]" />
                        @endcan
                    </div>
                    <x-forms.textarea id="customNginxConfiguration"
                        placeholder="Empty means default configuration will be used." rows="10"
                        monacoEditorLanguage="nginx" useMonacoEditor x-bind:disabled="!canUpdate" />
                </div>
            @endif
            @if ($buildPack === 'dockercompose')
                <div x-data="{ showRaw: true }" class="mt-5">
                    @can('update', $application)
                        <div class="mb-2 flex items-center justify-between gap-4">
                            <h3>Docker Compose</h3>
                            <x-forms.button x-show="{{ $application->settings->is_raw_compose_deployment_enabled ? 'false' : 'true' }}"
                                @click.prevent="showRaw = !showRaw"
                                x-text="showRaw ? 'Show deployable compose' : 'Show raw compose'"></x-forms.button>
                        </div>
                        @if ($application->settings->is_raw_compose_deployment_enabled)
                            <x-forms.textarea rows="10" readonly id="dockerComposeRaw"
                                label="Docker compose content (applicationId: {{ $application->id }})"
                                helper="You need to modify the docker compose file in the git repository."
                                monacoEditorLanguage="yaml" useMonacoEditor />
                        @else
                            @if ((int) $application->compose_parsing_version >= 3)
                                <div x-show="showRaw">
                                    <x-forms.textarea rows="10" readonly id="dockerComposeRaw"
                                        label="Docker compose content (raw)"
                                        helper="You need to modify the docker compose file in the git repository."
                                        monacoEditorLanguage="yaml" useMonacoEditor />
                                </div>
                            @endif
                            <div x-show="showRaw === false">
                                <x-forms.textarea rows="10" readonly id="dockerCompose"
                                    label="Docker compose content"
                                    helper="You need to modify the docker compose file in the git repository."
                                    monacoEditorLanguage="yaml" useMonacoEditor />
                            </div>
                        @endif
                    @else
                        <h3 class="mb-2">Docker Compose</h3>
                        <x-callout type="info" title="Hidden (only admins can view)" class="mb-4">
                            The Docker Compose file can contain secrets.
                        </x-callout>
                    @endcan
                    <div class="w-full sm:w-96">
                        <x-forms.checkbox label="Escape special characters in labels?"
                            helper="By default, $ (and other chars) is escaped. So if you write $ in the labels, it will be saved as $$.<br><br>If you want to use env variables inside the labels, turn this off."
                            id="isContainerLabelEscapeEnabled" instantSave
                            x-bind:disabled="!canUpdate"></x-forms.checkbox>
                        {{-- <x-forms.checkbox label="Readonly labels"
                            helper="Labels are readonly by default. Readonly means that edits you do to the labels could be lost and Coolify will autogenerate the labels for you. If you want to edit the labels directly, disable this option. <br><br>Be careful, it could break the proxy configuration after you restart the container as Coolify will now NOT autogenerate the labels for you (ofc you can always reset the labels to the coolify defaults manually)."
                            id="isContainerLabelReadonlyEnabled" instantSave></x-forms.checkbox> --}}
                    </div>
                </div>
            @endif
            @if ($application->dockerfile)
                <div class="mt-6">
                    <x-forms.textarea label="Dockerfile" id="dockerfile" monacoEditorLanguage="dockerfile"
                        useMonacoEditor rows="6" x-bind:disabled="!canUpdate"> </x-forms.textarea>
                </div>
            @endif
            @if ($buildPack !== 'dockercompose')
                {{-- A Docker image has no build part above it: then this is the first sub-section. --}}
                <x-application.settings-subsection id="container-image-section" title="Container image" :first="$application->build_pack === 'dockerimage'">
                {{-- Built app: Build → Image → Pull it anywhere. Docker image app: Registry → Image → This application. --}}
                <div class="flow-wrap" x-data="{
                    get image() { return String($wire.dockerRegistryImageName ?? '').trim() },
                    get tag() { return String($wire.dockerRegistryImageTag ?? '').trim() },
                    get host() {
                        if (!this.image) return '';
                        const first = this.image.split('/')[0];
                        return this.image.includes('/') && (first.includes('.') || first.includes(':') || first === 'localhost') ? first : 'docker.io';
                    },
                }">
                    <div class="flow">
                    @if ($application->build_pack === 'dockerimage')
                        @php
                            // The registries to choose: Docker Hub, the logins of the server, and the one of the image now.
                            $currentRegistry = \App\Services\DockerRegistryLogins::registryFromImage((string) $dockerRegistryImageName);
                            $registryChoices = collect(['docker.io' => $registryLogins['docker.io'] ?? null])
                                ->merge($registryLogins)
                                ->when(! array_key_exists($currentRegistry, $registryLogins) && $currentRegistry !== 'docker.io', fn ($choices) => $choices->put($currentRegistry, null))
                                ->map(fn ($user, $registry) => [
                                    'value' => $registry,
                                    'label' => $registry === 'docker.io' ? 'Docker Hub (docker.io)' : $registry,
                                    'description' => array_key_exists($registry, $registryLogins) ? ($user ? 'Logged in as '.$user : 'Added on this server (no login needed)') : ($registry === 'docker.io' ? 'Public images' : 'Not logged in on this server'),
                                ])->values()->all();
                        @endphp
                        {{-- The registry: a choice of the logins of the server. A choice puts its host in front of the image name. --}}
                        <div class="flow-node" wire:init="loadRegistryLogins" data-app-registry
                            x-data="{
                                {{-- The logins arrive after the page shows (loadRegistryLogins): read them from Livewire. --}}
                                get logins() { return $wire.registryLogins ?? {} },
                                withRegistry(image, registry) {
                                    let rest = String(image ?? '').trim();
                                    const first = rest.split('/')[0];
                                    if (rest.includes('/') && (first.includes('.') || first.includes(':') || first === 'localhost')) rest = rest.slice(first.length + 1);
                                    return registry === 'docker.io' ? rest : registry + '/' + rest;
                                },
                            }"
                            x-on:listbox-change="$wire.dockerRegistryImageName = withRegistry($wire.dockerRegistryImageName, $event.detail.value)">
                            <div class="flow-node-head">
                                <span class="flow-badge"><x-reicon name="database" class="size-4" /></span>
                                <div class="flow-titles">
                                    <span class="flow-title">Registry</span>
                                    <span class="flow-sub">Where the image comes from</span>
                                </div>
                            </div>
                            <div wire:key="app-registry-choice-{{ $registryLoginsLoaded ? 'loaded' : 'loading' }}-{{ $currentRegistry }}">
                                <x-ui.select :wire="false" :value="$currentRegistry" aria-label="Registry" :options="$registryChoices"
                                    :disabled="! auth()->user()?->can('update', $application)" data-app-registry-select />
                            </div>
                            <p class="flow-status" :class="host === 'docker.io' || host in logins ? 'is-ok' : 'is-warn'"
                                x-text="host in logins ? (logins[host] ? 'Logged in as ' + logins[host] + ': private images work' : 'Added on this server (no login needed)') : (host === 'docker.io' ? 'Public images only (no login)' : 'Not logged in: private images fail')"></p>
                            <div class="flow-foot">
                                <x-reicon name="info-circle" class="size-3.5 shrink-0" />
                                <span class="truncate">
                                    @if (! $registryLoginsLoaded)
                                        Reading the logins of the server…
                                    @else
                                        Logins of {{ $application->destination->server->name }}.
                                        @can('update', $application->destination->server)
                                            <a class="underline" href="{{ route('server.registries', ['server_uuid' => $application->destination->server->uuid]) }}" {{ wireNavigate() }}>Log in to a registry</a>
                                        @endcan
                                    @endif
                                </span>
                            </div>
                        </div>
                        <div class="flow-wire is-right" aria-hidden="true"></div>
                        <div class="flow-node">
                            <div class="flow-node-head">
                                <span class="flow-badge"><x-reicon name="layers" class="size-4" /></span>
                                <div class="flow-titles">
                                    <span class="flow-title">Image</span>
                                    <span class="flow-sub">{{ $application->build_pack === 'dockerimage' ? 'What Coolify runs' : 'The name and tag it gets' }}</span>
                                </div>
                            </div>
                                    @if ($application->build_pack === 'dockerimage')
                                        @if ($application->destination->server->isSwarm())
                                            <x-forms.input required id="dockerRegistryImageName" label="Image" placeholder="nginx"
                                                x-bind:disabled="!canUpdate" />
                                            <x-forms.input id="dockerRegistryImageTag" label="Tag" placeholder="alpine"
                                                helper="Enter a tag (e.g., 'latest', 'v1.2.3') or SHA256 hash (e.g., 'sha256-59e02939b1bf39f16c93138a28727aec520bb916da021180ae502c61626b3cf0')"
                                                x-bind:disabled="!canUpdate" />
                                        @else
                                            <x-forms.input id="dockerRegistryImageName" label="Image" placeholder="nginx"
                                                x-bind:disabled="!canUpdate" />
                                            <x-forms.input id="dockerRegistryImageTag" label="Tag" placeholder="alpine"
                                                helper="Enter a tag (e.g., 'latest', 'v1.2.3') or SHA256 hash (e.g., 'sha256-59e02939b1bf39f16c93138a28727aec520bb916da021180ae502c61626b3cf0')"
                                                x-bind:disabled="!canUpdate" />
                                        @endif
                                    @else
                                        @if (
                                            $application->destination->server->isSwarm() ||
                                                $application->additional_servers->count() > 0 ||
                                                $application->settings->is_build_server_enabled ||
                                                ! $application->destination->server->canBuildApplications())
                                            <x-forms.input id="dockerRegistryImageName" required label="Image"
                                                placeholder="ghcr.io/your-org/your-app" x-bind:disabled="!canUpdate" />
                                            <x-forms.input id="dockerRegistryImageTag"
                                                helper="If set, it will tag the built image with this tag too. <br><br>Example: If you set it to 'latest', it will push the image with the commit sha tag + with the latest tag."
                                                placeholder="latest" label="Tag"
                                                x-bind:disabled="!canUpdate" />
                                        @else
                                            <x-forms.input id="dockerRegistryImageName"
                                                helper="Empty means it won't push the image to a docker registry. Pre-tag the image with your registry url if you want to push it to a private registry (default: Dockerhub). <br><br>Example: ghcr.io/myimage"
                                                placeholder="ghcr.io/your-org/your-app"
                                                label="Image" x-bind:disabled="!canUpdate" />
                                            <x-forms.input id="dockerRegistryImageTag"
                                                placeholder="latest"
                                                helper="If set, it will tag the built image with this tag too. <br><br>Example: If you set it to 'latest', it will push the image with the commit sha tag + with the latest tag."
                                                label="Tag" x-bind:disabled="!canUpdate" />
                                        @endif
                                    @endif
                            @if ($application->destination->server->isSwarm() && $application->build_pack !== 'dockerimage')
                                <p class="flow-status is-warn">Docker Swarm needs the image in a registry. <a class="underline" href="https://coolify.io/docs/knowledge-base/docker/registry" target="_blank">More info</a></p>
                            @endif
                            <div class="flow-foot">
                                <x-reicon name="info-circle" class="size-3.5 shrink-0" />
                                <span class="truncate">{{ $application->build_pack === 'dockerimage' ? 'A tag or a sha256 digest both work.' : 'Prefix a registry URL for a private one.' }}</span>
                            </div>
                        </div>
                        <div class="flow-wire is-right" aria-hidden="true"></div>
                        <div class="flow-node">
                            <div class="flow-node-head">
                                <span class="flow-badge"><x-reicon name="play-circle" class="size-4" /></span>
                                <div class="flow-titles">
                                    <span class="flow-title">This application</span>
                                    <span class="flow-sub">Runs the pulled image</span>
                                </div>
                            </div>
                            <div class="flow-kv">
                                <span class="flow-k">Runs</span>
                                <span class="flow-chip" :class="image || 'is-muted'" x-text="image ? image + ':' + (tag || 'latest') : 'nothing yet'"></span>
                            </div>
                            <div class="flow-foot">
                                <x-reicon name="info-circle" class="size-3.5 shrink-0" />
                                <span class="truncate">Each deploy pulls the image again.</span>
                            </div>
                        </div>
                    @else
                        <div class="flow-node">
                            <div class="flow-node-head">
                                <span class="flow-badge"><x-reicon name="code" class="size-4" /></span>
                                <div class="flow-titles">
                                    <span class="flow-title">Build</span>
                                    <span class="flow-sub">From the build pipeline</span>
                                </div>
                            </div>
                            <div class="flow-kv">
                                <span class="flow-k">Strategy</span>
                                <span class="flow-value">{{ $strategyLabels[$application->build_pack] ?? $application->build_pack }}</span>
                            </div>
                            @if (in_array($application->build_pack, ['railpack', 'nixpacks', 'static'], true))
                                <div class="flow-kv">
                                    <span class="flow-k">Site type</span>
                                    <span class="flow-value">{{ match ($siteType) { 'static' => 'Static', 'spa' => 'SPA', default => 'Dynamic' } }}</span>
                                </div>
                            @endif
                            <div class="flow-foot">
                                <a class="flow-go" href="#build-pipeline-section" @click.prevent="window.scrollToSettingsSection?.('build-pipeline-section')">
                                    Edit build options
                                    <x-reicon name="arrow-right" class="size-3.5" />
                                </a>
                            </div>
                        </div>
                        <div class="flow-wire is-right" aria-hidden="true"></div>
                        <div class="flow-node">
                            <div class="flow-node-head">
                                <span class="flow-badge"><x-reicon name="layers" class="size-4" /></span>
                                <div class="flow-titles">
                                    <span class="flow-title">Image</span>
                                    <span class="flow-sub">{{ $application->build_pack === 'dockerimage' ? 'What Coolify runs' : 'The name and tag it gets' }}</span>
                                </div>
                            </div>
                                    @if ($application->build_pack === 'dockerimage')
                                        @if ($application->destination->server->isSwarm())
                                            <x-forms.input required id="dockerRegistryImageName" label="Image" placeholder="nginx"
                                                x-bind:disabled="!canUpdate" />
                                            <x-forms.input id="dockerRegistryImageTag" label="Tag" placeholder="alpine"
                                                helper="Enter a tag (e.g., 'latest', 'v1.2.3') or SHA256 hash (e.g., 'sha256-59e02939b1bf39f16c93138a28727aec520bb916da021180ae502c61626b3cf0')"
                                                x-bind:disabled="!canUpdate" />
                                        @else
                                            <x-forms.input id="dockerRegistryImageName" label="Image" placeholder="nginx"
                                                x-bind:disabled="!canUpdate" />
                                            <x-forms.input id="dockerRegistryImageTag" label="Tag" placeholder="alpine"
                                                helper="Enter a tag (e.g., 'latest', 'v1.2.3') or SHA256 hash (e.g., 'sha256-59e02939b1bf39f16c93138a28727aec520bb916da021180ae502c61626b3cf0')"
                                                x-bind:disabled="!canUpdate" />
                                        @endif
                                    @else
                                        @if (
                                            $application->destination->server->isSwarm() ||
                                                $application->additional_servers->count() > 0 ||
                                                $application->settings->is_build_server_enabled ||
                                                ! $application->destination->server->canBuildApplications())
                                            <x-forms.input id="dockerRegistryImageName" required label="Image"
                                                placeholder="ghcr.io/your-org/your-app" x-bind:disabled="!canUpdate" />
                                            <x-forms.input id="dockerRegistryImageTag"
                                                helper="If set, it will tag the built image with this tag too. <br><br>Example: If you set it to 'latest', it will push the image with the commit sha tag + with the latest tag."
                                                placeholder="latest" label="Tag"
                                                x-bind:disabled="!canUpdate" />
                                        @else
                                            <x-forms.input id="dockerRegistryImageName"
                                                helper="Empty means it won't push the image to a docker registry. Pre-tag the image with your registry url if you want to push it to a private registry (default: Dockerhub). <br><br>Example: ghcr.io/myimage"
                                                placeholder="ghcr.io/your-org/your-app"
                                                label="Image" x-bind:disabled="!canUpdate" />
                                            <x-forms.input id="dockerRegistryImageTag"
                                                placeholder="latest"
                                                helper="If set, it will tag the built image with this tag too. <br><br>Example: If you set it to 'latest', it will push the image with the commit sha tag + with the latest tag."
                                                label="Tag" x-bind:disabled="!canUpdate" />
                                        @endif
                                    @endif
                            @if ($application->destination->server->isSwarm() && $application->build_pack !== 'dockerimage')
                                <p class="flow-status is-warn">Docker Swarm needs the image in a registry. <a class="underline" href="https://coolify.io/docs/knowledge-base/docker/registry" target="_blank">More info</a></p>
                            @endif
                            <div class="flow-foot">
                                <x-reicon name="info-circle" class="size-3.5 shrink-0" />
                                <span class="truncate">{{ $application->build_pack === 'dockerimage' ? 'A tag or a sha256 digest both work.' : 'Prefix a registry URL for a private one.' }}</span>
                            </div>
                        </div>
                        <div class="flow-wire is-right" aria-hidden="true"></div>
                        <div class="flow-node">
                            <div class="flow-node-head">
                                <span class="flow-badge"><x-reicon name="download" class="size-4" /></span>
                                <div class="flow-titles">
                                    <span class="flow-title">Pull it anywhere</span>
                                    <span class="flow-sub" x-text="host || 'Only on the deployment server'"></span>
                                </div>
                            </div>
                            <div class="flow-kv">
                                <span class="flow-k" x-text="image ? 'Pushed as' : 'Kept as'"></span>
                                <div class="flow-refs">
                                    <x-ui.input readonly copy class="font-mono text-[12px]!" aria-label="Image reference"
                                        x-bind:value="(image || '{{ $application->uuid }}') + ':<commit-sha>'" />
                                    <div x-show="image && tag" x-cloak>
                                        <x-ui.input readonly copy class="font-mono text-[12px]!" aria-label="Tagged image reference"
                                            x-bind:value="image + ':' + tag" />
                                    </div>
                                </div>
                            </div>
                            <div class="flow-foot">
                                <x-reicon name="info-circle" class="size-3.5 shrink-0" />
                                <span class="truncate" x-text="image ? 'Each deploy pushes a new commit tag.' : 'Add an image name to pull it elsewhere.'"></span>
                            </div>
                        </div>
                    @endif
                    </div>
                </div>
                </x-application.settings-subsection>
            @endif
            </x-application.settings-section>

            @include('livewire.project.application.partials.features')
        </div>
    </form>

    @include('livewire.project.application.partials.feature-dialogs')

    <x-domain-conflict-modal :conflicts="$domainConflicts" :showModal="$showDomainConflictModal" confirmAction="confirmDomainUsage" />

    @script
        <script>
            $wire.$on('loadCompose', (isInit = true) => {
                // Only load compose file if user has permission (this event should only be dispatched when authorized)
                $wire.initLoadingCompose = true;
                $wire.loadComposeFile(isInit);
            });
        </script>
    @endscript
</div>
