{{-- Rollback: the versions of the application on a rail, the running one on top. A row is a version that can run again:
     its commit message, commit, the deployment that built it and when. Hovering a row lights the rail from the running
     version to it (the way back); Roll back asks once more. resources/css/ui/rollback.css --}}
@php
    $server = $application->destination->server;
    $base = route('project.application.deployment.index', $parameters);
    $commitUrl = fn (string $tag) => preg_match('/^[0-9a-f]{7,40}$/i', $tag) ? $application->gitCommitLink($tag) : null;
    $older = collect($versions)->reject(fn ($version) => $version['is_current'])->values();
    $current = collect($versions)->firstWhere('is_current', true);
@endphp
<div class="flex flex-col gap-6" x-init="$wire.loadImages">
    <x-ui.section title="Configuration" info="Each deploy keeps the images of earlier versions on the server, so a rollback runs one again at once, without a build.">
        @if ($serverRetentionDisabled)
            <x-callout type="warning" title="Image retention is off on {{ $server->name }}" class="mb-4">
                Older versions are removed after each deploy, so this setting has no effect.
                @can('update', $server)<a href="{{ route('server.show', ['server_uuid' => $server->uuid]) }}" {{ wireNavigate() }} class="font-medium underline underline-offset-2">Open server settings</a>@endcan
            </x-callout>
        @endif
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <x-forms.input id="dockerImagesToKeep" type="number" min="0" max="100" label="Older versions to keep" wire:change="saveSettings"
                helper="How many images of earlier deploys stay on the server. 0: only the running one. Pull request images are always removed during cleanup."
                canGate="update" :canResource="$application" :disabled="$serverRetentionDisabled" />
        </div>
    </x-ui.section>

    <x-ui.section title="History" info="The versions that can run again, newest first, the running one on top. Roll back runs one at once, without a build. Images in the Docker registry are pulled to the server first.">
        <x-slot:actions>
            @can('view', $application)
                <x-ui.button size="sm" square label="Reload versions" wire:click="loadImages(true)">
                    <x-reicon name="refresh" variant="duotone" class="size-4" wire:loading.class="animate-spin" wire:target="loadImages" />
                </x-ui.button>
            @endcan
        </x-slot:actions>


        <div wire:loading.remove wire:target="loadImages">
            @if ($loaded)
                <ol class="rb">
                    {{-- The running version: the top of the rail. --}}
                    <li @class(['rb-row is-current', 'is-idle' => ! $current])>
                        <span class="rb-node" aria-hidden="true"></span>
                        <div class="rb-text">
                            <p class="rb-title">
                                @if ($current)
                                    <span class="truncate">{{ $current['message'] ?? ($current['number'] ? 'Deployment #'.$current['number'] : 'Image '.$current['tag']) }}</span>
                                    <x-ui.badge variant="tag" dot tone="success">Running now</x-ui.badge>
                                @else
                                    <span class="rb-dim">Nothing runs now</span>
                                @endif
                            </p>
                            @if ($current)
                                <p class="rb-meta">
                                    @include('livewire.project.application.partials.rollback-meta', ['version' => $current])
                                </p>
                            @endif
                        </div>
                    </li>
                    @forelse ($older as $version)
                        <li @class(['rb-row', 'is-off' => ! $version['rollbackable']]) wire:key="rb-{{ $version['tag'] }}" x-data="{ sure: false }" x-on:mouseleave="sure = false">
                            <span class="rb-node" aria-hidden="true"></span>
                            <div class="rb-text">
                                <p class="rb-title"><span class="truncate" title="{{ $version['message'] }}">{{ $version['message'] ?? ($version['number'] ? 'Deployment #'.$version['number'] : 'Image '.$version['tag']) }}</span>
                                    @if ($version['source'] === 'registry')<x-ui.badge variant="tag" title="Pulled from the Docker registry first">In registry</x-ui.badge>@endif</p>
                                <p class="rb-meta">@include('livewire.project.application.partials.rollback-meta', ['version' => $version])</p>
                            </div>
                            @can('deploy', $application)
                                @if ($version['rollbackable'])
                                    <span class="rb-act">
                                        <x-ui.button size="sm" x-show="! sure" x-on:click="sure = true"><x-reicon name="time-back" class="size-3.5" />Roll back</x-ui.button>
                                        <x-ui.button size="sm" variant="primary" x-show="sure" x-cloak wire:click="rollbackImage('{{ $version['tag'] }}')" loading-target="rollbackImage">Run this version</x-ui.button>
                                    </span>
                                @else
                                    <x-ui.button size="sm" disabled tooltip="Only images of a commit or a pull request can run again.">Roll back</x-ui.button>
                                @endif
                            @endcan
                        </li>
                    @empty
                        <li class="rb-row is-empty">
                            <span class="rb-node" aria-hidden="true"></span>
                            <div class="rb-text">
                                <p class="rb-title rb-dim">No older versions yet</p>
                                <p class="rb-meta">{{ $serverRetentionDisabled ? 'Turn on image retention for the server to keep them.' : 'Each deploy keeps the last '.$dockerImagesToKeep.' '.Str::plural('version', $dockerImagesToKeep).' here.' }}</p>
                            </div>
                        </li>
                    @endforelse
                </ol>
            @endif
        </div>
        <div wire:loading wire:target="loadImages" class="w-full">
            <x-skeleton.list :rows="3" label="Reading the versions" />
        </div>
    </x-ui.section>
</div>
