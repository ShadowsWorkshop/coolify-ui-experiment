<div class="application-settings-form flex flex-col gap-6">
    @if (filled($privateKeyId))
        <x-application.settings-section title="Deploy key"
            info="The SSH key Coolify uses to clone this private repository.">
            {{-- One choice: the key of this application, the other keys of the team in the list. --}}
            <div class="grid gap-4 sm:grid-cols-2">
                {{-- privateKeyId is locked: the list is client-side and setPrivateKey() saves the choice. --}}
                <x-forms.listbox id="deployKeyChoice" :wire="false" :value="$privateKeyId" label="Private key" onChange="setPrivateKey" :onChangeArgs="[]"
                    helper="The repository must have the public key of this private key as a deploy key."
                    :disabled="! auth()->user()->can('update', $application)"
                    :options="collect([['value' => $privateKeyId, 'label' => $privateKeyName]])
                        ->merge(collect($privateKeys)->map(fn ($key) => ['value' => $key->id, 'label' => $key->name]))->values()->all()" />
            </div>
        </x-application.settings-section>
    @else
        @can('update', $application)
            @php
                // The logos of the New resource page (public/svgs/resources): [light, dark].
                $sourceLogo = fn (?string $morph) => match ($morph) {
                    \App\Models\GithubApp::class => [resource_logo_url('github-app'), resource_logo_url('github-app-dark')],
                    \App\Models\GitlabApp::class => [resource_logo_url('gitlab-app'), resource_logo_url('gitlab-app')],
                    \App\Models\GiteaApp::class => [resource_logo_url('gitea'), resource_logo_url('gitea')],
                    default => [resource_logo_url('public-repo'), resource_logo_url('public-repo')],
                };
                $currentSource = $application->source;
                $currentSourceMorph = $currentSource?->getMorphClass();
                $currentSourceIsGithub = $currentSourceMorph === \App\Models\GithubApp::class;
                $currentSourceIsGitlab = $currentSourceMorph === \App\Models\GitlabApp::class;
                $currentSourceIsGitea = $currentSourceMorph === \App\Models\GiteaApp::class;
                $currentSourceSubtitle = match (true) {
                    $currentSourceIsGithub && filled(data_get($currentSource, 'organization')) => 'GitHub · '.$currentSource->organization,
                    $currentSourceIsGithub => data_get($currentSource, 'is_public') ? 'GitHub · Public repositories only' : 'GitHub · Personal account',
                    $currentSourceIsGitlab && filled(data_get($currentSource, 'group_name')) => 'GitLab · '.$currentSource->group_name,
                    $currentSourceIsGitlab => 'GitLab · Personal account',
                    $currentSourceIsGitea && filled(data_get($currentSource, 'organization')) => 'Gitea · '.$currentSource->organization,
                    $currentSourceIsGitea => 'Gitea · Personal account',
                    default => 'Connected source',
                };
            @endphp
            <x-application.settings-section title="Git source"
                info="The Git App that Coolify uses to clone this repository and to get its webhooks. Click another source to switch.">
                <div class="grid gap-2 sm:grid-cols-2">
                    @if ($currentSource)
                        <div
                            class="relative flex min-h-16 items-center gap-3 rounded-xl border border-coollabs/30 bg-coollabs/[0.06] p-3 ring-1 ring-coollabs/20 dark:border-brand-light/30 dark:bg-brand/[0.12] dark:ring-brand-light/15"
                            aria-current="true">
                            <img class="size-9 shrink-0 dark:hidden" src="{{ $sourceLogo($currentSourceMorph)[0] }}" alt="">
                            <img class="hidden size-9 shrink-0 dark:block" src="{{ $sourceLogo($currentSourceMorph)[1] }}" alt="">
                            <div class="min-w-0 flex-1">
                                <div class="flex min-w-0 flex-wrap items-center gap-2">
                                    <span
                                        class="truncate text-[13px] font-semibold text-black dark:text-fg">{{ $currentSource->name }}</span>
                                    <x-ui.badge variant="tag" tone="accent">Current</x-ui.badge>
                                </div>
                                <p class="mt-0.5 truncate text-[11px] text-neutral-500 dark:text-fg-faint">
                                    {{ $currentSourceSubtitle }}
                                </p>
                            </div>
                        </div>
                    @endif

                    @forelse ($sources as $source)
                        @php
                            $sourceMorph = $source->getMorphClass();
                            $sourceIsGithub = $sourceMorph === \App\Models\GithubApp::class;
                            $sourceIsGitlab = $sourceMorph === \App\Models\GitlabApp::class;
                            $sourceIsGitea = $sourceMorph === \App\Models\GiteaApp::class;
                            $sourceSubtitle = match (true) {
                                $sourceIsGithub && filled($source->organization) => 'GitHub · '.$source->organization,
                                $sourceIsGithub => data_get($source, 'is_public') ? 'GitHub · Public repositories only' : 'GitHub · Personal account',
                                $sourceIsGitlab && filled($source->group_name) => 'GitLab · '.$source->group_name,
                                $sourceIsGitlab => 'GitLab · Personal account',
                                $sourceIsGitea && filled($source->organization) => 'Gitea · '.$source->organization,
                                $sourceIsGitea => 'Gitea · Personal account',
                                default => 'Git source',
                            };
                        @endphp
                        <x-modal-confirmation title="Change Git source?"
                            :actions="['Change Git source to ' . $source->name]" :buttonFullWidth="true"
                            submitAction="changeSource({{ $source->id }}, {{ $sourceMorph }})"
                            :confirmWithText="true" confirmationText="Change Git Source"
                            confirmationLabel="Enter the text below to confirm changing the Git source."
                            shortConfirmationLabel="Confirmation text" :confirmWithPassword="false">
                            <x-slot:trigger>
                                <button type="button"
                                    class="card-tile group flex w-full min-h-16 items-center gap-3 p-3 text-left focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-accent">
                                    <img class="size-9 shrink-0 dark:hidden" src="{{ $sourceLogo($sourceMorph)[0] }}" alt="">
                                    <img class="hidden size-9 shrink-0 dark:block" src="{{ $sourceLogo($sourceMorph)[1] }}" alt="">
                                    <div class="min-w-0 flex-1">
                                        <span
                                            class="block truncate text-[13px] font-semibold text-black dark:text-fg">{{ $source->name }}</span>
                                        <span
                                            class="mt-0.5 block truncate text-[11px] text-neutral-500 dark:text-fg-faint">{{ $sourceSubtitle }}</span>
                                    </div>
                                    <x-reicon name="arrow-right"
                                        class="size-3.5 shrink-0 text-neutral-300 opacity-0 transition-all group-hover:translate-x-0.5 group-hover:opacity-100 dark:text-fg-faint" />
                                </button>
                            </x-slot:trigger>
                        </x-modal-confirmation>
                    @empty
                        @if (! $currentSource)
                            <div class="col-span-full">
                                <x-empty title="No other sources"
                                    description="Connect another Git source before moving this application."
                                    icon-name="sources" size="sm">
                                    <x-slot:contents>
                                        <x-ui.button href="{{ route('source.all') }}" navigate>
                                            Connect source
                                        </x-ui.button>
                                    </x-slot:contents>
                                </x-empty>
                            </div>
                        @endif
                    @endforelse
                </div>
                @if ($currentSource && $sources->isEmpty())
                    <p class="mt-3 text-[12px] leading-5 text-neutral-500 dark:text-fg-dim">
                        No other sources available.
                        <a href="{{ route('source.all') }}" {{ wireNavigate() }}
                            class="font-medium text-coollabs underline-offset-2 hover:underline dark:text-brand-light">Connect
                            another source</a>
                        to switch providers.
                    </p>
                @endif
            </x-application.settings-section>
        @endcan
    @endif
    <form wire:submit="submit" class="flex flex-col gap-6">
        <x-unsaved-bar action="submit" />

        <x-application.settings-section title="Repository and branch"
            info="The repository, branch and commit that Coolify deploys. Commit: HEAD deploys the latest commit of the branch; a commit SHA deploys that commit.">
            <x-slot:actions>
                <div class="flex flex-wrap items-center gap-2">
                    <x-ui.button size="sm" target="_blank" href="{{ $application?->gitBranchLocation }}">
                        Repository
                        <x-external-link />
                    </x-ui.button>
                    @if (data_get($application, 'source.is_public') === false && $application->source instanceof \App\Models\GithubApp)
                        <x-ui.button size="sm" target="_blank" href="{{ getInstallationPath($application->source) }}">
                            Git app
                            <x-external-link />
                        </x-ui.button>
                    @endif
                    <x-ui.button size="sm" target="_blank" href="{{ $application?->gitCommits }}">
                        Commits
                        <x-external-link />
                    </x-ui.button>
                </div>
            </x-slot:actions>

            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,1fr)]">
                <x-forms.input placeholder="coollabsio/coolify-example" id="gitRepository" label="Repository"
                    canGate="update" :canResource="$application" />
                <x-forms.input placeholder="main" id="gitBranch" label="Branch" canGate="update"
                    :canResource="$application" />
                <x-forms.input placeholder="HEAD" id="gitCommitSha" label="Commit" canGate="update"
                    :canResource="$application" />
            </div>
        </x-application.settings-section>

        @php
            $usesGitSsh = $application->gitSshHost() !== null;
        @endphp
        @if ($usesGitSsh || filled($application->git_ssh_known_hosts))
        <x-application.settings-section id="ssh-host-keys" title="SSH host keys" x-data="{ editManually: false }" x-on:known-hosts-invalid.window="editManually = true"
            info="The host keys that git over SSH accepts for self-hosted Git hosts. On the first deployment, Coolify saves the key that the host sends, and later deployments fail if the key changes. To accept a new key (also of a submodule host), click Fetch current host key, compare the fingerprint with the fingerprint from the administrator of the Git host, and click Accept. GitHub, GitLab.com, and Bitbucket Cloud always accept their published keys. If GitHub or Bitbucket Cloud changes its keys, click Fetch current host key to read the new keys from their official HTTPS endpoint. If GitLab.com changes its keys, click Fetch current host key and compare the fingerprint with the keys on docs.gitlab.com.">
            @can('update', $application)
                <x-slot:actions>
                    <x-ui.button size="sm" @click="editManually = !editManually" x-bind:aria-expanded="editManually" aria-controls="manual-host-keys">
                        <x-reicon name="edit" class="size-3.5" />
                        Edit manually
                    </x-ui.button>
                    @if ($usesGitSsh || filled($application->git_ssh_known_hosts))
                        <x-ui.button size="sm" type="button" wire:click="fetchHostKeys" loading-target="fetchHostKeys">
                            Fetch current host key
                        </x-ui.button>
                    @endif
                </x-slot:actions>
            @endcan
            @if ($fetchedHostKeys !== [])
                <x-callout type="warning" title="Compare these fingerprints before you accept them" class="mb-4">
                    <p>These are the keys that the Git host sends now. Accept them only if the fingerprint is the same
                        as the fingerprint from the administrator of the Git host.</p>
                    <ul class="my-2 flex flex-col gap-1">
                        @foreach ($this->fetchedHostKeyFingerprints() as $fingerprint)
                            <li class="break-all"><span class="font-medium">{{ $fingerprint['host'] }}</span>
                                {{ $fingerprint['type'] }} <span class="font-mono">{{ $fingerprint['fingerprint'] }}</span></li>
                        @endforeach
                    </ul>
                    <div class="flex flex-wrap gap-2">
                        <x-forms.button type="button" wire:click="acceptFetchedHostKeys">Accept</x-forms.button>
                        <x-forms.button type="button" wire:click="declineFetchedHostKeys">Decline</x-forms.button>
                    </div>
                </x-callout>
            @endif
            @php
                $fingerprints = [...$this->publishedHostKeyFingerprints(), ...$this->knownHostFingerprints()];
            @endphp
            @if ($fingerprints === [])
                <x-empty size="sm" icon-name="keys" title="No saved host keys"
                    description="The next deployment saves the key that the Git host sends. To save it now, click Fetch current host key." />
            @else
                <x-ui.table :collapse="false" label="SSH host keys" min-width="36rem"
                    columns="minmax(0,1fr) 11rem minmax(0,2fr) 1.75rem">
                    <x-slot:head>
                        <x-ui.table.th class="pl-11">Host</x-ui.table.th>
                        <x-ui.table.th>Type</x-ui.table.th>
                        <x-ui.table.th>Fingerprint</x-ui.table.th>
                        <x-ui.table.th><span class="sr-only">Actions</span></x-ui.table.th>
                    </x-slot:head>
                    @foreach ($fingerprints as $fingerprint)
                        <x-ui.table.row wire:key="host-key-{{ $fingerprint['id'] }}">
                            <x-ui.table.cell class="flex items-center gap-3">
                                <div class="flex size-8 shrink-0 items-center justify-center rounded-lg border border-neutral-200 bg-neutral-50 text-neutral-500 dark:border-white/[0.08] dark:bg-white/[0.02] dark:text-fg-dim"><x-reicon name="keys" class="size-4" /></div>
                                <span class="flex min-w-0 items-center gap-2">
                                    <span class="break-all text-[13px] font-semibold text-black dark:text-fg">{{ $fingerprint['host'] }}</span>
                                    @if ($fingerprint['published'])
                                        <x-ui.badge variant="tag" title="Published by the provider, used for every deployment">Published</x-ui.badge>
                                    @endif
                                </span>
                            </x-ui.table.cell>
                            <x-ui.table.cell class="text-[12px] text-neutral-500 dark:text-fg-dim">{{ $fingerprint['type'] }}</x-ui.table.cell>
                            <x-ui.table.cell class="break-all font-mono text-[12px] text-neutral-500 dark:text-fg-dim">{{ $fingerprint['fingerprint'] }}</x-ui.table.cell>
                            <x-ui.table.actions>
                                @if (! $fingerprint['published'])
                                    @can('update', $application)
                                        <x-modal-confirmation class="!w-auto shrink-0" title="Remove host key?" buttonTitle="Remove"
                                            isErrorButton canGate="update" :canResource="$application"
                                            submitAction="removeHostKey('{{ $fingerprint['id'] }}')" :actions="[
                                                'The host key ' . $fingerprint['fingerprint'] . ' of ' . $fingerprint['host'] . ' will be removed.',
                                                'The next deployment saves the key that the Git host sends then, without a check.',
                                            ]" :confirmWithPassword="false" :confirmWithText="false" step2ButtonText="Remove host key">
                                            <x-slot:trigger>
                                                <x-ui.button variant="ghost" square danger class="shrink-0 text-red-500 dark:text-red-400"
                                                    label="Remove host key of {{ $fingerprint['host'] }}">
                                                    <x-reicon name="trash" class="size-3.5" />
                                                </x-ui.button>
                                            </x-slot:trigger>
                                        </x-modal-confirmation>
                                    @endcan
                                @endif
                            </x-ui.table.actions>
                        </x-ui.table.row>
                    @endforeach
                </x-ui.table>
            @endif
            @can('update', $application)
                <div id="manual-host-keys" x-show="editManually" x-cloak class="p-4">
                    <div>
                        <x-forms.textarea id="gitSshKnownHosts" rows="4" label="Known hosts"
                            helper="One line for each key: host key-type key. Use [host]:port for a custom SSH port. GitHub and Bitbucket Cloud use their published keys and cannot be added here. Click Save to apply."
                            placeholder="[git.example.com]:2222 ssh-ed25519 AAAA..." canGate="update"
                            :canResource="$application" />
                    </div>
                </div>
            @endcan
        </x-application.settings-section>
        @endif
        @if ($application->deploymentType() === 'other')
            <x-application.settings-section title="HTTPS credentials"
                info="The username and password or access token Coolify uses to clone a private repository from a custom Git host (Azure DevOps, Bitbucket, Gitea, and others) over HTTP(S). Coolify sends them only to the host of the repository URL and never shows the saved password or token.">
                @if ($hasGitHttpsPassword)
                    @can('update', $application)
                        <x-slot:actions>
                            <x-forms.button type="button" isError wire:click="removeGitHttpsCredential">
                                Remove credentials
                            </x-forms.button>
                        </x-slot:actions>
                    @endcan
                @endif
                <div class="grid gap-4 lg:grid-cols-2">
                    <x-forms.input id="gitHttpsUsername" label="Username" autocomplete="off"
                        helper="Some hosts accept any username with an access token (for example Azure DevOps)."
                        canGate="update" :canResource="$application" />
                    <x-forms.input id="gitHttpsPassword" type="password" label="Password or token"
                        autocomplete="new-password"
                        placeholder="{{ $hasGitHttpsPassword ? 'Saved. Enter a new value to replace it.' : '' }}"
                        canGate="update" :canResource="$application" />
                </div>
            </x-application.settings-section>
        @endif
    </form>

</div>
