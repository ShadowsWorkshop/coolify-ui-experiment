<div>
    <x-slot:title>
        {{ $name ?: 'GitLab App' }} | Sources | Coolify
    </x-slot>

    @if ($isConnected)
        <header class="mb-5 flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="truncate text-[24px]! leading-7! font-semibold! tracking-tight!">
                        {{ $name ?: 'GitLab App' }}
                    </h1>
                    <x-status-badge label="Connected" type="success" />
                </div>
                <p class="mt-1 text-[13px] text-neutral-500 dark:text-fg-dim">
                    {{ filled($groupName) ? 'GitLab App for '.$groupName : 'Private GitLab source' }}
                </p>
            </div>
            <div class="flex shrink-0 flex-wrap items-center gap-2 sm:ml-auto">
                @can('view', $gitlab_app)
                    <x-forms.button type="button" wire:click.prevent="testConnection">
                        Test connection
                    </x-forms.button>
                @endcan
                @can('delete', $gitlab_app)
                    <x-modal-confirmation title="Confirm GitLab App Deletion?" isErrorButton buttonTitle="Delete"
                        submitAction="delete" :actions="['The selected GitLab App will be permanently deleted.']"
                        confirmationText="{{ data_get($gitlab_app, 'name') }}"
                        confirmationLabel="Please confirm by entering the GitLab App Name below"
                        shortConfirmationLabel="GitLab App Name" :confirmWithPassword="false"
                        step2ButtonText="Permanently Delete" />
                @endcan
            </div>
        </header>

        <form wire:submit="submit" class="application-settings-form flex flex-col gap-6">
            <x-unsaved-bar action="submit" />

            <x-application.settings-section title="General"
                description="Name, visibility, and webhook of this source.">
                <div class="grid gap-4 lg:grid-cols-2">
                    <x-forms.input canGate="update" :canResource="$gitlab_app" id="name" label="Name" />

                    @if (! isCloud())
                        @can('makeSystemWide', \App\Models\GitlabApp::class)
                            <div class="lg:col-span-2 max-w-xs">
                                <x-forms.checkbox canGate="update" :canResource="$gitlab_app" label="System wide"
                                    helper="If checked, this GitLab App will be available for everyone in this Coolify instance."
                                    instantSave id="isSystemWide" />
                            </div>
                        @endcan
                        @if ($isSystemWide)
                            <div class="lg:col-span-2">
                                <x-callout type="warning" title="Shared with every team">
                                    System-wide GitLab Apps are shared across all teams on this Coolify instance. Prefer team-specific apps when you need repository isolation.
                                </x-callout>
                            </div>
                        @endif
                    @endif
                </div>
                <x-application.settings-subsection title="Webhook"
                    helper="Configure this webhook URL in your GitLab project settings (Settings → Webhooks). On self-managed GitLab, an admin can instead add the same URL and token once as a system hook (Admin Area → System hooks) with Push events and Merge request events enabled.">
                    <div class="grid gap-4 lg:grid-cols-2">
                        <div class="lg:col-span-2">
                            <x-forms.input readonly label="Webhook URL"
                                value="{{ rtrim($this->resolvePublicBaseUrl(), '/') }}/webhooks/source/gitlab/events" />
                        </div>
                        <x-forms.input canGate="update" :canResource="$gitlab_app" id="webhookToken"
                            label="Webhook secret token" type="password"
                            helper="Set this same token in your GitLab webhook's Secret token field. Stored encrypted." />
                    </div>
                </x-application.settings-subsection>
            </x-application.settings-section>

            <x-application.settings-section id="connection-section" title="Connection"
                helper="OAuth credentials and the endpoints Coolify uses to reach this source.">
                <x-application.settings-subsection first title="OAuth credentials"
                    helper="Application credentials from your GitLab OAuth application.">
                    <div class="grid gap-4 lg:grid-cols-2">
                        <x-forms.input canGate="update" :canResource="$gitlab_app" id="clientId"
                            label="Application ID" />
                        <x-forms.input canGate="update" :canResource="$gitlab_app" id="clientSecretInput"
                            label="Application secret" type="password"
                            helper="Stored encrypted. Leave empty to keep the existing secret." />
                        <x-forms.input canGate="update" :canResource="$gitlab_app" id="groupName" label="Group name"
                            helper="Comma-separated group names to filter visible repositories." />
                    </div>
                </x-application.settings-subsection>
                <x-application.settings-subsection title="Self-hosted / advanced"
                    helper="Override endpoints and SSH settings for self-hosted GitLab.">
                    <div class="grid gap-4 lg:grid-cols-2">
                        <x-forms.input canGate="update" :canResource="$gitlab_app" id="htmlUrl"
                            label="GitLab URL" />
                        <x-forms.input canGate="update" :canResource="$gitlab_app" id="apiUrl" label="API URL" />
                        <x-forms.input canGate="update" :canResource="$gitlab_app" id="customUser"
                            label="SSH user" />
                        <x-forms.input canGate="update" :canResource="$gitlab_app" type="number" id="customPort"
                            label="SSH port" />
                        <div class="lg:col-span-2">
                            <x-forms.listbox canGate="update" :canResource="$gitlab_app" id="privateKeyId" label="SSH private key (optional)"
                                :options="collect($privateKeys)->map(fn ($key) => [
                                    'value' => $key->id,
                                    'label' => $key->name,
                                ])->prepend(['value' => null, 'label' => 'None'])->values()->all()"
                                :disabled="! auth()->user()->can('update', $gitlab_app)" />
                        </div>
                    </div>
                </x-application.settings-subsection>
            </x-application.settings-section>

        </form>

        <div x-data="{ search: '' }" class="application-settings-form mt-6">
            <x-application.settings-section title="Resources"
                description="Applications currently using this GitLab App.">
                @if ($applications->isEmpty())
                    <x-empty title="No resources use this source"
                        description="Applications will appear here after this GitLab App is selected as their source."
                        icon-name="sources" size="sm" />
                @else
                    <div class="mb-3">
                        <div class="w-full max-w-sm">
                            <x-ui.input type="search" icon="search" x-model.debounce.150ms="search"
                                placeholder="Search resources" aria-label="Search resources" />
                        </div>
                    </div>
                    <x-ui.table columns="minmax(10rem,.8fr) minmax(10rem,.8fr) minmax(12rem,1fr) 8rem"
                        label="Resources" min-width="680px">
                        <x-slot:head>
                            <x-ui.table.th>Project</x-ui.table.th>
                            <x-ui.table.th>Environment</x-ui.table.th>
                            <x-ui.table.th>Resource</x-ui.table.th>
                            <x-ui.table.th>Repository</x-ui.table.th>
                        </x-slot:head>
                        @foreach ($applications->sortBy('name', SORT_NATURAL) as $application)
                            @php
                                $projectName = (string) data_get($application, 'environment.project.name');
                                $environmentName = (string) data_get($application, 'environment.name');
                                $resourceName = (string) $application->name;
                                $repoLabel = $application->git_repository.':'.$application->git_branch;
                                $searchValue = strtolower(
                                    $projectName.' '.$environmentName.' '.$resourceName.' '.$repoLabel,
                                );
                            @endphp
                            <x-ui.table.row :href="route('project.application.overview', [
                                    'project_uuid' => data_get($application, 'environment.project.uuid'),
                                    'environment_uuid' => data_get($application, 'environment.uuid'),
                                    'application_uuid' => data_get($application, 'uuid'),
                                ])"
                                x-show="search === '' || '{{ addslashes($searchValue) }}'.includes(search.toLowerCase())">
                                <x-ui.table.cell label="Project" class="truncate text-neutral-500 dark:text-fg-dim">{{ $projectName }}</x-ui.table.cell>
                                <x-ui.table.cell label="Environment" class="truncate text-neutral-500 dark:text-fg-dim">{{ $environmentName }}</x-ui.table.cell>
                                <x-ui.table.cell label="Resource" class="truncate font-medium text-black dark:text-fg">{{ $resourceName }}</x-ui.table.cell>
                                <x-ui.table.cell label="Repository" class="truncate text-neutral-500 dark:text-fg-dim">{{ $repoLabel }}</x-ui.table.cell>
                            </x-ui.table.row>
                        @endforeach
                    </x-ui.table>
                @endif
            </x-application.settings-section>
        </div>
    @else
        <header class="mb-8 flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
            <div class="min-w-0">
                <h1 class="truncate text-[24px]! leading-7! font-semibold! tracking-tight!">
                    {{ $name ?: 'GitLab App' }}
                </h1>
                <p class="mt-1 text-[13px] text-neutral-500 dark:text-fg-dim">
                    Finish connecting this GitLab App before using it as a source
                </p>
            </div>
            @can('delete', $gitlab_app)
                <div class="shrink-0 sm:ml-auto">
                    <x-modal-confirmation title="Confirm GitLab App Deletion?" isErrorButton buttonTitle="Delete"
                        submitAction="delete" :actions="['The selected GitLab App will be permanently deleted.']"
                        confirmationText="{{ data_get($gitlab_app, 'name') }}"
                        confirmationLabel="Please confirm by entering the GitLab App Name below"
                        shortConfirmationLabel="GitLab App Name" :confirmWithPassword="false"
                        step2ButtonText="Permanently Delete" />
                </div>
            @endcan
        </header>

        <div class="application-settings-form flex flex-col gap-6"
            x-data="{
                webhookEndpoint: $wire.entangle('webhook_endpoint').live,
                useCustomWebhookEndpoint: $wire.entangle('use_custom_webhook_endpoint').live,
                customWebhookEndpoint: $wire.entangle('custom_webhook_endpoint').live,
                redirectPath: '/webhooks/source/gitlab/redirect',
                get redirectUri() {
                    const base = (this.useCustomWebhookEndpoint ? this.customWebhookEndpoint : this.webhookEndpoint) || '';
                    return base ? base.replace(/\/+$/, '') + this.redirectPath : '';
                }
            }">
            <x-application.settings-section title="Step 1 · Create an OAuth application"
                description="Register a new OAuth application in your GitLab instance with the redirect URI below.">
                <div class="flex flex-col gap-3 text-[12px] leading-5 text-neutral-600 dark:text-fg-dim">
                    <a href="{{ rtrim($htmlUrl, '/') }}/-/profile/applications" target="_blank"
                        class="inline-flex w-fit items-center gap-1 font-medium text-black underline-offset-2 hover:underline dark:text-fg">
                        {{ rtrim($htmlUrl, '/') }}/-/profile/applications
                        <x-external-link />
                    </a>
                    <ul class="list-inside list-disc space-y-1.5">
                        <li>
                            Set <strong class="text-black dark:text-fg">Redirect URI</strong> to:
                            <code class="rounded bg-neutral-100 px-1.5 py-0.5 text-[11px] dark:bg-white/[0.03]"
                                x-text="redirectUri || @js($redirectUri)">{{ $redirectUri }}</code>
                        </li>
                        <li>
                            Enable scopes: <code class="rounded bg-neutral-100 px-1.5 py-0.5 text-[11px] dark:bg-white/[0.03]">api</code>,
                            <code class="rounded bg-neutral-100 px-1.5 py-0.5 text-[11px] dark:bg-white/[0.03]">read_user</code>,
                            <code class="rounded bg-neutral-100 px-1.5 py-0.5 text-[11px] dark:bg-white/[0.03]">read_repository</code>
                        </li>
                        <li>Uncheck <strong class="text-black dark:text-fg">Confidential</strong> if you run into issues</li>
                    </ul>
                </div>
            </x-application.settings-section>

            <form wire:submit="submit" class="contents">
                <x-application.settings-section title="Step 2 · Enter credentials"
                    description="Paste the Application ID and secret from GitLab, then save.">
                    <x-slot:actions>
                        <x-forms.button type="submit">Save</x-forms.button>
                    </x-slot:actions>

                    <div class="grid gap-4 lg:grid-cols-2">
                        <x-forms.input id="name" label="Name" />
                        <x-forms.input id="clientId" label="Application ID" required
                            helper="The Application ID from your GitLab OAuth Application." />
                        <x-forms.input id="clientSecretInput" label="Application secret" type="password"
                            :required="blank($clientSecretInput) && blank(data_get($gitlab_app, 'client_secret'))"
                            helper="The Secret from your GitLab OAuth Application. Saved encrypted." />
                        <x-forms.input id="groupName" label="Group name"
                            helper="Optional. Comma-separated group names to filter repositories." />
                    </div>

                    @if (! isCloud() || isDev())
                        <div class="mt-4 grid gap-4 lg:grid-cols-2">
                            <div class="lg:col-span-2 text-[12px] text-neutral-500 dark:text-fg-dim">
                                GitLab will redirect back to this Coolify URL. It must match the Callback URL on your GitLab OAuth Application exactly.
                            </div>
                            <div class="lg:col-span-2 max-w-md">
                                <x-forms.listbox id="use_custom_webhook_endpoint" label="Webhook endpoint"
                                    :live="true" :options="[
                                        ['value' => false, 'label' => 'Use an instance endpoint'],
                                        ['value' => true, 'label' => 'Use a custom endpoint'],
                                    ]"
                                    x-model="useCustomWebhookEndpoint"
                                    helper="Use a custom public URL when Coolify is behind a tunnel or reverse proxy." />
                            </div>
                            <div class="lg:col-span-2" x-show="!useCustomWebhookEndpoint">
                                <x-forms.listbox id="webhook_endpoint" x-model="webhookEndpoint"
                                    label="Selected endpoint"
                                    helper="GitLab will use this endpoint unless custom mode is enabled."
                                    :options="collect([$fqdn, $ipv4, $ipv6, config('app.url')])
                                        ->filter()->unique()->map(fn ($endpoint) => [
                                            'value' => $endpoint,
                                            'label' => 'Use '.$endpoint,
                                        ])->values()->all()" />
                            </div>
                            <div class="lg:col-span-2" x-cloak x-show="useCustomWebhookEndpoint">
                                <x-forms.input x-model="customWebhookEndpoint" id="custom_webhook_endpoint"
                                    type="url" label="Custom endpoint"
                                    placeholder="https://coolify.example.com"
                                    helper="GitLab will use this custom public URL. Do not include /webhooks." />
                            </div>
                        </div>
                    @endif

                    <x-ui.disclosure look="card" title="Advanced / self-hosted" class="mt-4"
                        content-class="grid gap-4 lg:grid-cols-2">
                            <x-forms.input id="htmlUrl" label="GitLab URL"
                                helper="Only change this for self-hosted GitLab (e.g. https://gitlab.example.com)." />
                            <x-forms.input id="apiUrl" label="API URL"
                                helper="Usually your GitLab URL with /api/v4 appended." />
                            <x-forms.input id="customUser" label="SSH user" />
                            <x-forms.input type="number" id="customPort" label="SSH port" />
                            @if (! isCloud() && auth()->user()->can('makeSystemWide', \App\Models\GitlabApp::class))
                                <div class="max-w-xs lg:col-span-2">
                                    <x-forms.checkbox label="System wide" id="isSystemWide"
                                        helper="If checked, this GitLab App will be available for everyone in this Coolify instance." />
                                </div>
                            @endif
                    </x-ui.disclosure>
                </x-application.settings-section>
            </form>

            @if ($clientId)
                <x-application.settings-section title="Step 3 · Authorize with GitLab"
                    description="Authorize Coolify with your GitLab instance. The redirect URI must match the Callback URL configured in GitLab.">
                    <x-ui.button variant="primary" :href="$this->getOAuthUrl()" wire:key="oauth-url-{{ md5((string) $redirectUri) }}">
                        Connect to GitLab
                        <x-external-link />
                    </x-ui.button>
                </x-application.settings-section>
            @endif
        </div>
    @endif
</div>
