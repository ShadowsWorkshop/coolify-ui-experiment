<div class="mt-8 flex w-full max-w-none flex-col gap-6 lg:mt-3">
    @if ($gitlab_apps->isEmpty())
        <x-ui.section title="GitLab App" info="Connect a GitLab App before selecting a private repository.">
                <x-empty title="No GitLab Apps"
                    description="Create an app to grant Coolify access to selected repositories."
                    icon-name="sources">
                    <x-slot:contents>
                        <x-modal-input buttonTitle="+ Add GitLab App" title="New GitLab App" closeOutside="false">
                            <livewire:source.gitlab.create />
                        </x-modal-input>
                    </x-slot:contents>
                </x-empty>
        </x-ui.section>
    @elseif ($current_step === 'gitlab_apps')
        <x-ui.section title="Choose GitLab App" info="Select the installation that can access the repository you want to deploy." flush>
            <x-slot:actions>
                <x-modal-input buttonTitle="+ Add GitLab App" title="New GitLab App" closeOutside="false">
                    <livewire:source.gitlab.create />
                </x-modal-input>
            </x-slot:actions>
                @foreach ($gitlab_apps as $glapp)
                    <button type="button"
                        class="group flex w-full items-center gap-3 border-b border-neutral-200 px-4 py-3 text-left transition-colors last:border-b-0 hover:bg-neutral-50 dark:border-white/[0.06] dark:hover:bg-white/[0.0125]"
                        wire:click.prevent="loadRepositories({{ $glapp->id }})"
                        wire:loading.attr="disabled" wire:target="loadRepositories({{ $glapp->id }})"
                        wire:key="{{ $glapp->id }}">
                        <div
                            class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-neutral-100 text-neutral-500 dark:bg-white/[0.03] dark:text-fg-dim">
                            <x-git-icon class="size-4" git="App\Models\GitlabApp" />
                        </div>
                        <div class="min-w-0 flex-1">
                            <div class="truncate text-sm font-semibold text-black dark:text-fg">
                                {{ data_get($glapp, 'name') }}
                            </div>
                            <p class="mt-0.5 truncate text-xs text-neutral-500 dark:text-fg-dim">
                                {{ data_get($glapp, 'html_url') }}
                            </p>
                        </div>
                        <x-loading wire:loading wire:target="loadRepositories({{ $glapp->id }})" />
                    </button>
                @endforeach
        </x-ui.section>
    @elseif ($current_step === 'repository')
        <x-ui.section title="Choose repository" info="Search repositories available through the selected GitLab App.">
            <x-slot:actions>
                @if ($gitlab_app_id)
                    <x-ui.button size="sm" square label="Refresh repositories" wire:click.prevent="loadRepositories({{ $gitlab_app_id }})" wire:loading.attr="disabled" wire:target="loadRepositories"><x-reicon name="refresh" variant="duotone" class="size-4" wire:loading.class="animate-spin" wire:target="loadRepositories" /></x-ui.button>
                @endif
            </x-slot:actions>
                @if ($repositories->isNotEmpty())
                    <div class="flex items-end gap-2">
                        <x-forms.listbox id="selected_project_id" label="Repository" searchable live
                            placeholder="Select a repository" searchPlaceholder="Search repositories…"
                            :options="$repositories->map(fn ($repository) => [
                                'value' => data_get($repository, 'id'),
                                'label' => data_get($repository, 'path_with_namespace'),
                            ])->values()->all()" />
                        <x-forms.button :showLoadingIndicator="false" wire:click.prevent="loadBranches"
                            wire:target="loadBranches,selected_project_id">
                            <x-loading-on-button wire:loading.delay
                                wire:target="loadBranches,selected_project_id" />
                            Load repository
                        </x-forms.button>
                    </div>
                @else
                    <x-empty size="sm" title="No repositories available"
                        description="Review this GitLab App configuration and grant access to a repository." />
                @endif
        </x-ui.section>

        @if ($branches->isNotEmpty())
            <form wire:submit="submit">
                <x-ui.section title="Build configuration" info="Choose the branch and build strategy for this application.">
                    <x-slot:actions>
                        <x-forms.button type="submit" isHighlighted>Continue</x-forms.button>
                    </x-slot:actions>
                    <div class="space-y-5">
                        <div class="grid gap-4 sm:grid-cols-2">
                            <x-forms.listbox id="selected_branch_name" label="Branch" required
                                :options="$branches->map(fn ($branch) => [
                                    'value' => data_get($branch, 'name'),
                                    'label' => data_get($branch, 'name'),
                                ])->values()->all()" />
                            <x-forms.listbox id="build_pack" label="Build pack" required live :options="[
                                ['value' => 'railpack', 'label' => 'Railpack'],
                                ['value' => 'nixpacks', 'label' => 'Nixpacks (deprecated)'],
                                ['value' => 'static', 'label' => 'Static'],
                                ['value' => 'dockerfile', 'label' => 'Dockerfile'],
                                ['value' => 'dockercompose', 'label' => 'Docker Compose'],
                            ]" />
                            @if ($show_is_static)
                                <x-forms.listbox id="is_static" label="Output type" onChange="instantSave"
                                    :options="[
                                        ['value' => false, 'label' => 'Web application'],
                                        ['value' => true, 'label' => 'Static site'],
                                    ]" />
                                <x-forms.input type="number" id="port" label="Port"
                                    :readonly="$is_static || $build_pack === 'static'"
                                    helper="Port the application listens on." />
                            @endif
                            @if ($is_static)
                                <x-forms.input id="publish_directory" label="Publish directory"
                                    helper="Directory containing the generated static assets." />
                            @endif
                        </div>

                        @if ($build_pack === 'nixpacks')
                            <x-nixpacks-deprecated-callout />
                        @endif

                        @if ($build_pack === 'dockercompose')
                            <x-forms.repository-paths class="sm:grid-cols-2" base="base_directory"
                                file="docker_compose_location" fileLabel="Compose file" compose
                                defaultFile="/docker-compose.yaml" />
                        @else
                            <x-forms.input id="base_directory" label="Base directory" placeholder="/"
                                helper="Repository directory used as the build root." />
                        @endif
                    </div>
                </x-ui.section>
            </form>
        @endif
    @endif
</div>
