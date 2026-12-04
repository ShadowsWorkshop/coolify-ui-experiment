{{-- Previews: Configuration (on or off, who can deploy, the address) and the previews in the shared table; a row opens
     its domains (and the Docker tag of an image application). resources/css/ui/previews.css --}}
@php
    $canUpdate = auth()->user()->can('update', $application);
    $isGit = $application->git_based();
    $isImage = $application->build_pack === 'dockerimage';
    $previews = data_get($application, 'previews') ?? collect();
    // The last deployment of each preview.
    $lastDeployments = $previews->isEmpty() ? collect() : \App\Models\ApplicationDeploymentQueue::query()
        ->where('application_id', $application->id)
        ->whereIn('pull_request_id', $previews->pluck('pull_request_id'))
        ->orderByDesc('id')->get(['id', 'deployment_uuid', 'pull_request_id', 'status', 'created_at'])
        ->unique('pull_request_id')->keyBy('pull_request_id');
    $server = $application->destination->server;
@endphp
<div class="flex flex-col gap-6">
    <x-ui.section title="Configuration" info="A preview is a copy of the application for one pull request, on its own address. It is deployed when the pull request opens or changes, and removed when it closes.">
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            @if ($isGit)
                <x-forms.listbox id="isPreviewDeploymentsEnabled" label="Preview deployments" onChange="savePreviewSettings"
                    helper="Deploy a preview for each pull request automatically."
                    :options="[['value' => true, 'label' => 'On for pull requests'], ['value' => false, 'label' => 'Off']]" :disabled="! $canUpdate" />
                <x-forms.listbox id="isPrDeploymentsPublicEnabled" label="Who can deploy" onChange="savePreviewSettings"
                    helper="Repository members: only pull requests from branches of the repository. Anyone: also pull requests from forks. The code of a fork can read the variables of its preview, so give previews their own values and never production secrets."
                    :options="[['value' => false, 'label' => 'Repository members'], ['value' => true, 'label' => 'Anyone, also forks']]"
                    :disabled="! $canUpdate || ! $isPreviewDeploymentsEnabled" />
            @endif
            <div @class(['sm:col-span-2' => $isGit, 'sm:col-span-2 lg:col-span-2' => ! $isGit])>
                <livewire:project.application.preview.form :application="$application" />
            </div>
        </div>
        @if (count($application->additional_servers) > 0)
            <p class="pv-note"><x-reicon name="info-circle" class="size-3.5 shrink-0" />Previews run on {{ $server->name }} only, not on the other servers of the application.</p>
        @endif
    </x-ui.section>

    <x-ui.section title="Previews" info="The previews of this application. Open a row to change its domains.">
        <x-slot:actions>
            @if ($isGit && $application->isGithubAppSource())
                @can('update', $application)
                    <x-modal-input title="Pull requests" subtitle="The open pull requests of the repository: deploy a preview for one, or only set it up."
                        :wireIgnore="false" :isLarge="true">
                        <x-slot:content>
                            <x-ui.button size="sm" wire:click="load_prs"><x-reicon name="sources" class="size-3.5" />Open pull requests</x-ui.button>
                        </x-slot:content>
                        <x-slot:headerActions>
                            @isset($rate_limit_remaining)
                                <span class="text-xs text-neutral-500 dark:text-fg-dim">{{ $rate_limit_remaining }} GitHub requests left</span>
                            @endisset
                            <x-ui.button size="sm" square label="Reload" wire:click="load_prs" wire:loading.attr="disabled" wire:target="load_prs"><x-reicon name="refresh" variant="duotone" class="size-4" wire:loading.class="animate-spin" wire:target="load_prs" /></x-ui.button>
                        </x-slot:headerActions>
                        <div class="-m-4" wire:loading wire:target="load_prs"><x-skeleton.list :rows="3" label="Loading pull requests" /></div>
                        <div class="-m-4" wire:loading.remove wire:target="load_prs">
                            @forelse ($pull_requests as $pull_request)
                                <div class="pv-pr">
                                    <span class="pv-pr-number">#{{ data_get($pull_request, 'number') }}</span>
                                    <div class="min-w-0 flex-1">
                                        <p class="truncate text-sm font-medium text-black dark:text-fg">{{ data_get($pull_request, 'title') }}</p>
                                        <a target="_blank" rel="noopener noreferrer" class="pv-link text-xs" href="{{ data_get($pull_request, 'html_url') }}">Open on GitHub</a>
                                    </div>
                                    <x-ui.button size="sm" wire:click="add('{{ data_get($pull_request, 'number') }}', '{{ data_get($pull_request, 'html_url') }}')">Set up</x-ui.button>
                                    @can('deploy', $application)
                                        <x-ui.button size="sm" variant="primary" wire:click="add_and_deploy('{{ data_get($pull_request, 'number') }}', '{{ data_get($pull_request, 'html_url') }}')">Deploy preview</x-ui.button>
                                    @endcan
                                </div>
                            @empty
                                <x-empty size="sm" title="No open pull requests" description="The repository has no open pull requests." icon-name="sources" />
                            @endforelse
                        </div>
                    </x-modal-input>
                @endcan
            @endif
            @if ($isImage)
                @can('deploy', $application)
                    <x-ui.button size="sm" wire:click="$set('manualPreviewDialog', true)"><x-reicon name="plus" class="size-3.5" />Deploy a preview</x-ui.button>
                @endcan
            @endif
        </x-slot:actions>

        @if ($previews->isEmpty())
            <x-empty size="sm" title="No previews"
                :description="$isImage ? 'Deploy a preview of an image tag to test it on its own address.' : ($isPreviewDeploymentsEnabled ? 'The next pull request gets a preview here.' : 'Turn on preview deployments, or deploy one from an open pull request.')"
                icon-name="eye" />
        @else
            <x-ui.table label="Previews" columns="minmax(12rem,1fr) 7rem minmax(12rem,1.2fr) 9rem 3rem" min-width="760px">
                <x-slot:head>
                    <x-ui.table.th class="pl-5">Preview</x-ui.table.th>
                    <x-ui.table.th>Status</x-ui.table.th>
                    <x-ui.table.th>Address</x-ui.table.th>
                    <x-ui.table.th>Last deploy</x-ui.table.th>
                    <x-ui.table.th align="right"><span class="sr-only">Actions</span></x-ui.table.th>
                </x-slot:head>
                @foreach ($previews as $preview)
                    @php
                        $prId = (int) data_get($preview, 'pull_request_id');
                        $status = (string) data_get($preview, 'status');
                        $isStopped = str($status)->startsWith('exited') || $status === '';
                        [$statusLabel, $statusTone] = match (true) {
                            str($status)->startsWith('running') => ['Running', 'success'],
                            str($status)->startsWith('restarting') => ['Restarting', 'warning'],
                            str($status)->startsWith('starting') => ['Starting', 'warning'],
                            default => ['Stopped', 'neutral'],
                        };
                        $address = str((string) data_get($preview, 'fqdn'))->before(',')->trim()->value();
                        $last = $lastDeployments->get($prId);
                        $prUrl = data_get($preview, 'pull_request_html_url');
                    @endphp
                    <x-ui.table.row wire:key="preview-{{ $preview->id }}" data-preview="{{ $prId }}">
                        <x-ui.table.cell class="relative min-w-0 pl-5">
                            <x-reicon name="chevron-down" ::class="open ? 'opacity-70' : '-rotate-90 opacity-30'" class="absolute top-1/2 left-0 size-3 -translate-y-1/2 transition-transform" />
                            <span class="flex min-w-0 items-center gap-2">
                                <span class="font-medium text-neutral-950 tabular-nums dark:text-fg">#{{ $prId }}</span>
                                @if ($prUrl)
                                    <a href="{{ $prUrl }}" target="_blank" rel="noopener noreferrer" class="pv-link truncate" data-row-ignore>Pull request</a>
                                @elseif (data_get($preview, 'docker_registry_image_tag'))
                                    <span class="truncate text-neutral-600 dark:text-fg-dim">Tag {{ data_get($preview, 'docker_registry_image_tag') }}</span>
                                @endif
                            </span>
                        </x-ui.table.cell>
                        <x-ui.table.cell label="Status"><x-ui.badge variant="tag" dot :tone="$statusTone">{{ $statusLabel }}</x-ui.badge></x-ui.table.cell>
                        <x-ui.table.cell label="Address" class="min-w-0">
                            @if ($address && ! $isStopped)
                                <a href="{{ $address }}" target="_blank" rel="noopener noreferrer" class="pv-link truncate" data-row-ignore>{{ preg_replace('#^https?://#', '', $address) }}</a>
                            @elseif ($address)
                                <span class="truncate text-neutral-500 dark:text-fg-dim" title="Starts with the next deploy">{{ preg_replace('#^https?://#', '', $address) }}</span>
                            @else
                                <span class="text-neutral-400 dark:text-fg-faint">No address</span>
                            @endif
                        </x-ui.table.cell>
                        <x-ui.table.cell label="Last deploy" class="min-w-0 text-[12.5px]">
                            @if ($last)
                                <a href="{{ route('project.application.deployment.show', [...$parameters, 'deployment_uuid' => $last->deployment_uuid]) }}" {{ wireNavigate() }} class="pv-link" data-row-ignore
                                    title="{{ ucfirst(str_replace('_', ' ', (string) $last->status)) }}"><x-ui.time :datetime="$last->created_at" format="short" /></a>
                                @if ($last->status === 'failed')<span class="ml-1 text-red-600 dark:text-red-400">failed</span>@endif
                            @else
                                <span class="text-neutral-400 dark:text-fg-faint">Never</span>
                            @endif
                        </x-ui.table.cell>
                        <x-ui.table.actions class="justify-end">
                            <x-ui.menu hover label="Preview actions" panel-class="w-52! min-w-52!">
                                <x-slot:trigger>
                                    <x-ui.button variant="ghost" square size="sm" label="Actions of preview #{{ $prId }}"><x-reicon name="dots-horizontal" class="size-4" /></x-ui.button>
                                </x-slot:trigger>
                                @if ($address && ! $isStopped)
                                    <x-ui.menu.item icon="external-link" :href="$address" :navigate="false" target="_blank">Open preview</x-ui.menu.item>
                                @endif
                                <x-ui.menu.item icon="graph" :href="route('project.application.deployment.index', [...$parameters, 'pull_request_id' => $prId])">Deployments</x-ui.menu.item>
                                <x-ui.menu.item icon="browser-terminal" :href="route('project.application.logs', [...$parameters, 'pull_request_id' => $prId])">Runtime logs</x-ui.menu.item>
                                @can('deploy', $application)
                                    <x-ui.menu.item icon="play-circle" wire:click="deploy({{ $prId }}, null, false, '{{ data_get($preview, 'docker_registry_image_tag') }}')">{{ $isStopped ? 'Deploy' : 'Redeploy' }}</x-ui.menu.item>
                                    @unless ($isImage)
                                        <x-ui.menu.item icon="refresh" wire:click="force_deploy_without_cache({{ $prId }})">Rebuild without cache</x-ui.menu.item>
                                    @endunless
                                @endcan
                                @if ((! $isStopped && auth()->user()->can('deploy', $application)) || auth()->user()->can('delete', $application))
                                    <x-slot:danger>
                                        @if (! $isStopped)
                                            @can('deploy', $application)
                                                <x-ui.menu.item icon="stop" danger @click="document.getElementById('preview-stop-trigger-{{ $prId }}')?.click()">Stop</x-ui.menu.item>
                                            @endcan
                                        @endif
                                        @can('delete', $application)
                                            <x-ui.menu.item icon="trash" danger @click="document.getElementById('preview-delete-trigger-{{ $prId }}')?.click()">Delete</x-ui.menu.item>
                                        @endcan
                                    </x-slot:danger>
                                @endif
                            </x-ui.menu>
                            <span class="hidden" aria-hidden="true">
                                @if (! $isStopped)
                                    @can('deploy', $application)
                                        <x-modal-confirmation title="Stop preview #{{ $prId }}?" buttonTitle="Stop" submitAction="stop({{ $prId }})"
                                            :actions="['The containers of this preview stop.', 'Data that is not in a volume is removed.']"
                                            :confirmWithText="false" :confirmWithPassword="false" step2ButtonText="Stop the preview">
                                            <x-slot:trigger><button id="preview-stop-trigger-{{ $prId }}" type="button"></button></x-slot:trigger>
                                        </x-modal-confirmation>
                                    @endcan
                                @endif
                                @can('delete', $application)
                                    <x-modal-confirmation title="Delete preview #{{ $prId }}?" buttonTitle="Delete" isErrorButton submitAction="delete({{ $prId }})"
                                        :actions="['The containers of this preview stop and are deleted.']"
                                        confirmationText="{{ data_get($preview, 'fqdn') . '/' }}" confirmationLabel="Enter the preview address to confirm"
                                        shortConfirmationLabel="Preview address" :confirmWithPassword="false">
                                        <x-slot:trigger><button id="preview-delete-trigger-{{ $prId }}" type="button"></button></x-slot:trigger>
                                    </x-modal-confirmation>
                                @endcan
                            </span>
                        </x-ui.table.actions>
                        <x-slot:details>
                            <div class="col-start-1 col-end-[-1] min-w-0 pt-1 pb-4 pl-5" data-preview-details>
                                <livewire:project.application.preview-domains wire:key="preview-domains-{{ $preview->id }}" :preview="$preview" />
                                @if ($isImage)
                                    <div class="mt-3 max-w-xs">
                                        <x-forms.input id="previewDockerTags.{{ $preview->id }}" label="Docker tag" canGate="update" :canResource="$application"
                                            wire:change="save_preview('{{ $preview->id }}')" helper="The image tag of this preview. Redeploy it to apply a change." />
                                    </div>
                                @endif
                            </div>
                        </x-slot:details>
                    </x-ui.table.row>
                @endforeach
            </x-ui.table>
        @endif
    </x-ui.section>

    @if ($isImage)
        <x-ui.dialog size="md" wire-open="manualPreviewDialog" title="Deploy a preview" description="Run another tag of the image as a preview, on its own address.">
            <form wire:submit.prevent="addDockerImagePreview" class="grid gap-4 sm:grid-cols-2" id="manual-preview-form">
                <x-forms.input id="manualPullRequestId" type="number" label="Preview number" placeholder="42"
                    helper="Names the preview: its address, containers and logs." />
                <x-forms.input id="manualDockerTag" label="Image tag" placeholder="pr-42" />
            </form>
            <x-slot:footer>
                <x-ui.button wire:click="$set('manualPreviewDialog', false)">Cancel</x-ui.button>
                <x-ui.button variant="primary" type="submit" form="manual-preview-form" loading-target="addDockerImagePreview">Deploy preview</x-ui.button>
            </x-slot:footer>
        </x-ui.dialog>
    @endif
</div>
