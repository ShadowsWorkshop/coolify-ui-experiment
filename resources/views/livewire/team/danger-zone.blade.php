<div>
    @php
        $deletionBlockers = currentTeam()->deletionBlockers();
        $blockerDetails = [
            'projects' => ['label' => 'project', 'route' => 'project.index'],
            'servers' => ['label' => 'server', 'route' => 'server.index'],
            'sources' => ['label' => 'Git source', 'route' => 'source.all'],
        ];
    @endphp
    <x-slot:title>
        Team Danger Zone | Coolify
    </x-slot>

    <x-team.settings-layout>
        <div class="application-settings-form">
            <x-application.settings-section id="team-danger-zone" title="Danger zone"
                helper="Destructive actions for this team cannot be undone.">
                <x-danger-zone title="Delete team">
                            @if (auth()->user()->roleInTeam(currentTeam()->id) !== 'owner')
                                <p>
                                    Only team owners can delete this team.
                                </p>
                            @elseif (session('currentTeam.id') === 0)
                                <p>
                                    The default team cannot be deleted.
                                </p>
                            @elseif(auth()->user()->teams()->count() === 1 || auth()->user()->currentTeam()->personal_team)
                                <p>
                                    Your last or personal team cannot be deleted.
                                </p>
                            @elseif(currentTeam()->subscription)
                                <p>
                                    Cancel your <a class="font-medium text-coollabs hover:underline dark:text-brand-light"
                                        {{ wireNavigate() }} href="{{ route('subscription.show') }}">subscription</a>
                                    before deleting this team.
                                </p>
                            @elseif($deletionBlockers === [])
                                <p>
                                    Permanently delete <strong class="font-semibold text-black dark:text-fg">{{ currentTeam()->name }}</strong>
                                    from Coolify. This action cannot be undone.
                                </p>
                                <ul class="space-y-1 text-xs">
                                    <li>• All members will lose access to this team.</li>
                                    <li>• This team cannot be restored from Coolify after deletion.</li>
                                </ul>
                            @else
                                <p>
                                    This team still owns:
                                </p>
                                <ul class="space-y-1">
                                    @foreach ($deletionBlockers as $type => $count)
                                        <li>
                                            <a class="font-medium text-coollabs hover:underline dark:text-brand-light"
                                                {{ wireNavigate() }} href="{{ route($blockerDetails[$type]['route']) }}">
                                                {{ $count }} {{ str($blockerDetails[$type]['label'])->plural($count) }}
                                            </a>
                                        </li>
                                    @endforeach
                                </ul>
                                <p>
                                    Remove or move these resources before deleting the team.
                                </p>
                            @endif
                        <x-slot:action>
                            @if (
                                session('currentTeam.id') !== 0 &&
                                    auth()->user()->roleInTeam(currentTeam()->id) === 'owner' &&
                                    auth()->user()->teams()->count() > 1 &&
                                    !auth()->user()->currentTeam()->personal_team &&
                                    !currentTeam()->subscription &&
                                    $deletionBlockers === [])
                                <x-modal-confirmation title="Confirm Team Deletion?" buttonTitle="Delete team"
                                    isErrorButton submitAction="delete"
                                    :actions="['The current team will be permanently deleted from Coolify and the database.']"
                                    confirmationText="{{ currentTeam()->name }}"
                                    confirmationLabel="Enter the team name to confirm permanent deletion"
                                    shortConfirmationLabel="Team name" :confirmWithPassword="false"
                                    step2ButtonText="Permanently Delete" canGate="delete"
                                    :canResource="$team" />
                            @else
                                <x-forms.button isError disabled tooltip="Resolve the requirements shown before deleting this team.">
                                    Delete team
                                </x-forms.button>
                            @endif
                        </x-slot:action>
                </x-danger-zone>

                @if (session('currentTeam.id') !== 0 && !currentTeam()->subscription && (currentTeam()->projects->isNotEmpty() || currentTeam()->servers->isNotEmpty()))
                    <div class="mt-4 flex flex-col gap-2">
                        <div class="flex items-center justify-between gap-3">
                            <h5 class="text-sm font-medium text-black dark:text-fg">Resources</h5>
                            <x-ui.button size="sm" square label="Refresh resources" wire:click="refreshResources" wire:loading.attr="disabled" wire:target="refreshResources"><x-reicon name="refresh" variant="duotone" class="size-4" wire:loading.class="animate-spin" wire:target="refreshResources" /></x-ui.button>
                        </div>
                        <x-ui.table as="table" label="Resources">
                            <x-slot:head>
                                <x-ui.table.th>Resource</x-ui.table.th>
                                <x-ui.table.th>Name</x-ui.table.th>
                            </x-slot:head>
                            @foreach (currentTeam()->projects as $project)
                                <x-ui.table.row class="text-[13px] text-neutral-600 dark:text-fg-dim">
                                    <x-ui.table.cell label="Resource">
                                        <a href="{{ route('project.show', ['project_uuid' => $project->uuid]) }}"
                                            target="_blank" rel="noopener noreferrer">Project</a>
                                    </x-ui.table.cell>
                                    <x-ui.table.cell label="Name">
                                        <a class="font-medium text-black dark:text-fg"
                                            href="{{ route('project.show', ['project_uuid' => $project->uuid]) }}"
                                            target="_blank" rel="noopener noreferrer">{{ $project->name }}</a>
                                    </x-ui.table.cell>
                                </x-ui.table.row>
                            @endforeach
                            @foreach (currentTeam()->servers as $server)
                                <x-ui.table.row class="text-[13px] text-neutral-600 dark:text-fg-dim">
                                    <x-ui.table.cell label="Resource">
                                        <a href="{{ route('server.show', ['server_uuid' => $server->uuid]) }}"
                                            target="_blank" rel="noopener noreferrer">Server</a>
                                    </x-ui.table.cell>
                                    <x-ui.table.cell label="Name">
                                        <a class="font-medium text-black dark:text-fg"
                                            href="{{ route('server.show', ['server_uuid' => $server->uuid]) }}"
                                            target="_blank" rel="noopener noreferrer">{{ $server->name }}</a>
                                    </x-ui.table.cell>
                                </x-ui.table.row>
                            @endforeach
                        </x-ui.table>
                    </div>
                @endif
            </x-application.settings-section>
        </div>
    </x-team.settings-layout>
</div>
