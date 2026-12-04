<x-layout>
    <x-slot:title>
        Sources | Coolify
    </x-slot>

    <div class="application-settings-form w-full">
        <header class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div class="min-w-0">
                <h1 class="truncate text-[24px]! leading-7! font-semibold! tracking-tight!">Sources</h1>
                <p class="mt-1 text-[13px] text-neutral-500 dark:text-fg-dim">
                    {{ $sources->count() }} {{ Str::plural('Git source', $sources->count()) }} connected to your team
                </p>
            </div>
            @can('createAnyResource')
                <x-ui.menu hover label="New source" class="w-fit shrink-0" panel-class="w-52 min-w-52">
                    <x-slot:trigger>
                        <x-ui.button variant="primary">
                            <x-reicon name="plus" class="size-3.5" />
                            New source
                            <x-reicon name="chevron-down" class="size-3 opacity-55" />
                        </x-ui.button>
                    </x-slot:trigger>
                    <x-modal-input title="New GitHub App" :closeOutside="false">
                        <x-slot:content>
                            <x-ui.menu.item class="gap-2.5!">
                                <x-git-icon class="size-3.5 shrink-0 opacity-70" git="App\Models\GithubApp" />
                                GitHub App
                            </x-ui.menu.item>
                        </x-slot:content>
                        <livewire:source.github.create />
                    </x-modal-input>
                    <x-modal-input title="New GitLab App" :closeOutside="false">
                        <x-slot:content>
                            <x-ui.menu.item class="gap-2.5!">
                                <x-git-icon class="size-3.5 shrink-0 opacity-70" git="App\Models\GitlabApp" />
                                GitLab App
                            </x-ui.menu.item>
                        </x-slot:content>
                        <livewire:source.gitlab.create />
                    </x-modal-input>
                    <x-modal-input title="New Gitea / Forgejo App" :closeOutside="false">
                        <x-slot:content>
                            <x-ui.menu.item class="gap-2.5!">
                                <x-git-icon class="size-3.5 shrink-0 opacity-70" git="App\Models\GiteaApp" />
                                Gitea / Forgejo App
                            </x-ui.menu.item>
                        </x-slot:content>
                        <livewire:source.gitea.create />
                    </x-modal-input>
                </x-ui.menu>
            @endcan
        </header>

        @if ($sources->isEmpty())
            <x-empty title="No sources yet"
                description="Connect a Git provider to deploy applications directly from your repositories."
                icon-name="sources" />
        @else
            @php
                $items = $sources->map(function ($source) {
                    $isGitlab = $source->getMorphClass() === 'App\\Models\\GitlabApp';
                    return [
                        'name' => $source->name,
                        'provider' => match ($source->getMorphClass()) {
                            'App\\Models\\GithubApp' => 'GitHub',
                            'App\\Models\\GiteaApp' => 'Gitea / Forgejo',
                            default => 'GitLab',
                        },
                        'organization' => $isGitlab ? $source->group_name : $source->organization,
                        'status' => $source->isConnected() ? 'Connected' : 'Setup incomplete',
                    ];
                })->values();
            @endphp
            <div x-data="{
                search: '', viewMode: localStorage.getItem('coolify-sources-view') || 'table', items: @js($items),
                get filteredItems() { const query = this.search.trim().toLowerCase(); return query ? this.items.filter(item => Object.values(item).some(value => String(value || '').toLowerCase().includes(query))) : this.items; },
                matches(values) { const query = this.search.trim().toLowerCase(); return !query || values.some(value => String(value || '').toLowerCase().includes(query)); },
                setViewMode(mode) { this.viewMode = mode; localStorage.setItem('coolify-sources-view', mode); }
            }">
            @include('livewire.shared.list-search-controls', ['placeholder' => 'Search sources'])
            <div x-cloak x-show="viewMode === 'grid'" class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($sources as $source)
                    @php
                        $morph = $source->getMorphClass();
                        [$provider, $organization, $href, $searchTerms] = match ($morph) {
                            'App\\Models\\GithubApp' => ['GitHub', $source->organization, route('source.github.show', ['github_app_uuid' => data_get($source, 'uuid')]), [$source->name, 'GitHub', $source->organization]],
                            'App\\Models\\GiteaApp' => ['Gitea', $source->organization, route('source.gitea.show', ['gitea_app_uuid' => data_get($source, 'uuid')]), [$source->name, 'Gitea', 'Forgejo', $source->organization]],
                            default => ['GitLab', $source->group_name, route('source.gitlab.show', ['gitlab_app_uuid' => data_get($source, 'uuid')]), [$source->name, 'GitLab', $source->group_name]],
                        };
                        $searchTerms[] = $source->isConnected() ? 'Connected' : 'Setup incomplete';
                        $description = $organization ? "{$provider} · {$organization}" : $provider;
                    @endphp
                    <x-ui.card :name="$source->name" :href="$href"
                        :description="$description"
                        x-show="matches({{ \Illuminate\Support\Js::from($searchTerms) }})">
                        <x-slot:avatar><x-git-icon class="size-4" :git="$morph" /></x-slot:avatar>
                        <x-slot:pinned>
                            @if ($source->isConnected())
                                <x-status-badge label="Connected" type="success" />
                            @else
                                <x-status-badge :label="$morph === 'App\\Models\\GithubApp' ? 'Setup incomplete' : 'Setup required'" type="warning" />
                            @endif
                        </x-slot:pinned>
                    </x-ui.card>
                @endforeach
            </div>
            <x-ui.table x-show="viewMode === 'table'" columns="minmax(0,1fr) minmax(10rem,.7fr) 9rem" label="Sources" min-width="620px">
                <x-slot:head>
                    <x-ui.table.th>Source</x-ui.table.th>
                    <x-ui.table.th>Provider</x-ui.table.th>
                    <x-ui.table.th>Status</x-ui.table.th>
                </x-slot:head>
                @foreach ($sources as $source)
                    @php
                        [$provider, $organization, $href] = match ($source->getMorphClass()) {
                            'App\\Models\\GithubApp' => ['GitHub', $source->organization, route('source.github.show', ['github_app_uuid' => $source->uuid])],
                            'App\\Models\\GiteaApp' => ['Gitea', $source->organization, route('source.gitea.show', ['gitea_app_uuid' => $source->uuid])],
                            default => ['GitLab', $source->group_name, route('source.gitlab.show', ['gitlab_app_uuid' => $source->uuid])],
                        };
                    @endphp
                    <x-ui.table.row :href="$href"
                        x-show="matches({{ \Illuminate\Support\Js::from([$source->name, $provider, $organization, $source->isConnected() ? 'Connected' : 'Setup incomplete']) }})">
                        <x-ui.table.cell label="Source" class="truncate font-semibold text-black dark:text-fg">{{ $source->name }}</x-ui.table.cell>
                        <x-ui.table.cell label="Provider" class="truncate text-neutral-500 dark:text-fg-dim">{{ $organization ? "{$provider} · {$organization}" : $provider }}</x-ui.table.cell>
                        <x-ui.table.cell label="Status"><x-status-badge :label="$source->isConnected() ? 'Connected' : 'Setup incomplete'" :type="$source->isConnected() ? 'success' : 'warning'" /></x-ui.table.cell>
                    </x-ui.table.row>
                @endforeach
            </x-ui.table>
            @include('livewire.shared.list-search-empty', ['label' => 'sources'])
            </div>
        @endif
    </div>
</x-layout>
