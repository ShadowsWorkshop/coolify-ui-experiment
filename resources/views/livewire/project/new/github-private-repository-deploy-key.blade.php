<div class="mt-8 flex w-full max-w-none flex-col gap-6 lg:mt-3">
    @if ($current_step === 'private_keys')
        <x-ui.section title="Private repository" info="Choose the SSH key Coolify will use to clone this repository." flush>
                @forelse ($private_keys as $key)
                    <button type="button"
                        class="group flex w-full items-center gap-3 border-b border-neutral-200 px-4 py-3 text-left transition-colors last:border-b-0 hover:bg-neutral-50 dark:border-white/[0.06] dark:hover:bg-white/[0.0125]"
                        wire:click="setPrivateKey('{{ $key->id }}')"
                        wire:loading.attr="disabled" wire:target="setPrivateKey('{{ $key->id }}')"
                        wire:key="{{ $key->id }}">
                        <div
                            class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-neutral-100 text-neutral-500 dark:bg-white/[0.03] dark:text-fg-dim">
                            <x-reicon name="keys" class="size-4" />
                        </div>
                        <div class="min-w-0 flex-1">
                            <div class="truncate text-sm font-semibold text-black dark:text-fg">{{ $key->name }}</div>
                            <p class="mt-0.5 truncate text-xs text-neutral-500 dark:text-fg-dim">
                                {{ $key->description ?: 'SSH deploy key' }}
                            </p>
                        </div>
                    </button>
                @empty
                    <x-empty title="No private keys"
                        description="Create an SSH key before connecting a private repository."
                        icon-name="keys">
                        <x-slot:contents>
                            <x-ui.button :href="route('security.private-key.index')" navigate>
                                Create private key
                            </x-ui.button>
                        </x-slot:contents>
                    </x-empty>
                @endforelse
        </x-ui.section>
    @endif

    @if ($current_step === 'repository')
        <form wire:submit="submit">
            <x-ui.section title="Repository configuration" info="Enter the repository location and choose how Coolify should build it.">
                <x-slot:actions>
                    <x-forms.button type="submit" isHighlighted>Continue</x-forms.button>
                </x-slot:actions>
                <div class="space-y-5">
                    <x-forms.input id="repository_url" required label="Repository URL"
                        placeholder="git@github.com:owner/repository.git" />
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-forms.input id="branch" required label="Branch" />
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
                            <x-forms.input type="number" required id="port" label="Port"
                                :readonly="$is_static || $build_pack === 'static'" />
                        @endif
                        @if ($is_static)
                            <x-forms.input id="publish_directory" required label="Publish directory" />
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

                    @include('livewire.project.new.partials.smart-scan-summary')

                    {{-- Dockerfile: pick a detected file or type a path --}}
                    @if ($build_pack === 'dockerfile')
                        <x-forms.listbox id="selectedDockerfile" label="Dockerfile" live searchable allowCustom placeholder="/Dockerfile"
                            emptyText="No Dockerfiles detected. Type a path in the search field."
                            searchPlaceholder="Search or type a path…"
                            helper="Select a detected Dockerfile, or type a path relative to the base directory."
                            :options="collect($detectedDockerfiles)->map(fn ($file) => ['value' => $file, 'label' => $file])->all()" />
                    @endif

                    {{-- Docker Compose file selector: pick a detected file or type a path --}}
                    @if ($build_pack === 'dockercompose' && count($detectedDockerComposeFiles) > 0)
                        <x-forms.listbox id="selectedDockerComposeFile" label="Docker Compose File" live searchable allowCustom
                            searchPlaceholder="Search or type a path…"
                            helper="Select a detected Docker Compose file, or type a path relative to the base directory."
                            :options="collect($detectedDockerComposeFiles)->map(fn ($file) => ['value' => $file, 'label' => $file])->all()" />
                    @endif
                </div>
            </x-ui.section>
        </form>
    @endif
</div>
