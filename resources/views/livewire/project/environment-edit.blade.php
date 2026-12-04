<div>
    <x-slot:title>{{ data_get_str($environment, 'name')->limit(10) }} > Edit | Coolify</x-slot>
    <div class="w-full max-w-none">
        <header class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div class="min-w-0">
                <h1 class="truncate text-[24px]! leading-7! font-semibold! tracking-tight!">{{ $environment->name }}</h1>
                <p class="mt-1 text-[13px] text-neutral-500 dark:text-fg-dim">
                    Environment settings in {{ $project->name }}
                </p>
            </div>
            @can('createAnyResource')
                <div class="flex w-fit shrink-0 items-center gap-2">
                    <x-ui.button class="whitespace-nowrap" navigate
                        :href="route('project.clone-me', ['project_uuid' => $project->uuid, 'environment_uuid' => $environment->uuid])">
                        <x-reicon name="layers" class="size-3.5 opacity-70" />
                        Clone environment
                    </x-ui.button>
                </div>
            @endcan
        </header>

        <div class="flex flex-col gap-6">
        <form wire:submit="submit">
            <x-unsaved-bar action="submit" />
            <x-ui.section title="Environment details"
                :description="'Name and describe this environment inside '.e($project->name).'.'">
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-forms.input label="Name" id="name" canGate="update" :canResource="$environment" />
                    <x-forms.input label="Description" id="description" canGate="update"
                        :canResource="$environment" />
                </div>
            </x-ui.section>
        </form>

        @can('delete', $environment)
            <x-ui.notice variant="row" tone="error" title="Delete environment"
                detail="Remove every resource before permanently deleting this environment.">
                <x-slot:action>
                    <livewire:project.delete-environment :disabled="! $environment->isEmpty()"
                        :environment_id="$environment->id" />
                </x-slot:action>
            </x-ui.notice>
        @endcan
        </div>
    </div>
</div>
