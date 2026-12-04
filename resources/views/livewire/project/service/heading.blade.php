<nav wire:poll.10000ms="checkStatus" class="w-full max-w-none">
    @teleport('#resource-star-slot-mobile')
        <livewire:star-toggle :resource="$service" :wire:key="'star-mobile-'.$service->getMorphClass().'-'.$service->uuid" />
    @endteleport
    @php
        $serviceStatus = str($service->status ?? 'exited');
        $selectedResourceUuid = data_get($parameters, 'stack_service_uuid');
        $selectedResource = $selectedResourceUuid
            ? $service->applications->firstWhere('uuid', $selectedResourceUuid)
                ?? $service->databases->firstWhere('uuid', $selectedResourceUuid)
            : null;
        $displayStatus = $selectedResource?->status ?? $service->status;
        $selectedResourceStatus = str($selectedResource?->status ?? '');
        $environmentVariablesUrl = route('project.service.environment-variables', [
            'project_uuid' => $service->environment->project->uuid,
            'environment_uuid' => $service->environment->uuid,
            'service_uuid' => $service->uuid,
        ]);
    @endphp

    <livewire:project.shared.configuration-checker :resource="$service" />

    <x-process-dialog @startservice.window="processDialogOpen = true" closeWithX>
        <x-slot:title>Service Startup Logs</x-slot:title>
        <x-slot:content>
            <livewire:activity-monitor fullHeight />
        </x-slot:content>
    </x-process-dialog>

    <div x-data="{ deploying: false }" @service-restarting.window="deploying = true"
        @service-deploy-finished.window="deploying = false">
        {{-- Below xl: the title and the resource actions share one row. --}}
        <div class="mb-3 flex w-full min-w-0 items-start gap-3 xl:hidden">
            <div class="min-w-0 flex-1">
                <div class="flex min-w-0 flex-col items-start gap-2">
                    <h1 class="min-w-0 max-w-full truncate text-[24px]! leading-7! font-semibold! tracking-tight! text-black dark:text-fg">
                        {{ $service->name }}
                    </h1>
                    <div class="relative flex w-full min-w-0 items-center gap-2">
                        <x-status-summary :status="$displayStatus" :title="$selectedResource ? 'Resource status' : 'Service status'"
                            :container-name="$selectedResource ? 'Container' : 'Containers'" />
                        <x-services.links :service="$service" compact />
                        @if ($isDeploymentProgress)
                            <x-deploying-indicator />
                        @endif
                    </div>
                    <div class="flex w-full flex-wrap gap-1">
                        @if ($selectedResource)
                            <x-application.restart-limit-warning :application="$selectedResource" />
                        @endif
                    </div>
                </div>
            </div>

            <div class="shrink-0">
                @if ($service->isDeployable)
                    @can('deploy', $service)
                        <x-split-action id="service-mobile-actions">
                            @if ($selectedResource && $selectedResource->container_present !== false && $selectedResourceStatus->startsWith('exited'))
                                <x-slot:main @click="document.getElementById('selected-resource-remove-trigger')?.click()">
                                    <x-reicon name="trash" class="size-3.5" />
                                    Remove container
                                </x-slot:main>
                            @elseif ($serviceStatus->contains('running') || $serviceStatus->contains('degraded'))
                                <x-slot:main x-bind:disabled="deploying"
                                    @click="document.getElementById('service-restart-trigger')?.click()">
                                    <x-loading-on-button x-show="deploying" x-cloak />
                                    <x-reicon name="restart" class="size-3.5" x-show="!deploying" />
                                    <span x-text="deploying ? 'Restarting…' : 'Restart'">Restart</span>
                                </x-slot:main>
                                @if ($serviceStatus->contains('running'))
                                    <x-ui.menu.item icon="refresh" tabindex="0" @click="$wire.dispatch('pullAndRestartEvent'); open = false">Restart (pull latest)</x-ui.menu.item>
                                @endif
                                @if ($serviceStatus->contains('degraded'))
                                    <x-ui.menu.item icon="refresh" tabindex="0" @click="$wire.dispatch('forceDeployEvent'); open = false">Force Restart</x-ui.menu.item>
                                @endif
                                <x-ui.menu.item icon="stop-circle" danger tabindex="0" :disabled="! auth()->user()->can('stop', $service)" @click="open = false; document.getElementById('service-stop-trigger')?.click()">Stop</x-ui.menu.item>
                            @else
                                <x-slot:main x-bind:disabled="deploying" @click="deploying = true; $wire.dispatch('startEvent')">
                                    <x-loading-on-button x-show="deploying" x-cloak />
                                    <x-reicon name="play-circle" class="size-3.5" x-show="!deploying" />
                                    <span x-text="deploying ? 'Deploying…' : 'Deploy'">Deploy</span>
                                </x-slot:main>
                                <x-ui.menu.item icon="refresh" tabindex="0" @click="$wire.dispatch('forceDeployEvent'); open = false">Force Deploy</x-ui.menu.item>
                                <x-ui.menu.item icon="trash" tabindex="0" :disabled="! auth()->user()->can('stop', $service)" @click="$wire.dispatch('cleanupEvent'); open = false">Force Cleanup Containers</x-ui.menu.item>
                            @endif
                        </x-split-action>
                    @endcan
                @else
                    @can('deploy', $service)
                        <x-ui.menu hover id="service-mobile-actions" label="Service actions">
                            <x-slot:trigger>
                                <x-ui.button class="gap-1.5">
                                    <span>Actions</span>
                                    <x-reicon name="chevron-down" class="size-3 opacity-55" />
                                </x-ui.button>
                            </x-slot:trigger>
                            <x-ui.menu.item icon="play-circle" :href="$environmentVariablesUrl">Deploy (missing required env vars)</x-ui.menu.item>
                        </x-ui.menu>
                    @endcan
                @endif

            </div>
        </div>

        @teleport('#resource-action-hud-slot')
        <div class="hidden w-full items-center xl:flex xl:w-auto">
            <div
                class="resource-heading-navbar application-heading-actions flex w-auto min-w-0 items-center justify-end gap-1 overflow-visible">
                <div class="resource-heading-actions flex shrink-0 items-center gap-0.5">
                    @if ($isDeploymentProgress)
                        <x-deploying-indicator class="mr-1" />
                    @endif
                    @if ($service->isDeployable)
                        <div class="resource-heading-menus shrink-0">
                            <x-services.links :service="$service" />
                        </div>
                        @can('deploy', $service)
                            <x-split-action id="service-desktop-actions">
                                @if ($selectedResource && $selectedResource->container_present !== false && $selectedResourceStatus->startsWith('exited'))
                            <x-slot:main @click="document.getElementById('selected-resource-remove-trigger')?.click()">
                                <x-reicon name="trash" class="size-3.5" />
                                Remove container
                            </x-slot:main>
                        @elseif ($serviceStatus->contains('running') || $serviceStatus->contains('degraded'))
                                    <x-slot:main x-bind:disabled="deploying"
                                        @click="document.getElementById('service-restart-trigger')?.click()">
                                        <x-loading-on-button x-show="deploying" x-cloak />
                                        <x-reicon name="restart" class="size-3.5" x-show="!deploying" />
                                        <span x-text="deploying ? 'Restarting…' : 'Restart current version'">Restart current version</span>
                                    </x-slot:main>
                                    @if ($serviceStatus->contains('running'))
                                        <x-ui.menu.item icon="refresh" tabindex="0" @click="$wire.dispatch('pullAndRestartEvent'); open = false">Pull latest and restart</x-ui.menu.item>
                                    @endif
                                    @if ($serviceStatus->contains('degraded'))
                                        <x-ui.menu.item icon="refresh" tabindex="0" @click="$wire.dispatch('forceDeployEvent'); open = false">Force Restart</x-ui.menu.item>
                                    @endif
                                    <x-ui.menu.item icon="stop-circle" danger tabindex="0" :disabled="! auth()->user()->can('stop', $service)" @click="open = false; document.getElementById('service-stop-trigger')?.click()">Stop</x-ui.menu.item>
                                @else
                                    <x-slot:main x-bind:disabled="deploying" @click="deploying = true; $wire.dispatch('startEvent')">
                                        <x-loading-on-button x-show="deploying" x-cloak />
                                        <x-reicon name="play-circle" class="size-3.5" x-show="!deploying" />
                                        <span x-text="deploying ? 'Deploying…' : 'Deploy'">Deploy</span>
                                    </x-slot:main>
                                    <x-ui.menu.item icon="refresh" tabindex="0" @click="$wire.dispatch('forceDeployEvent'); open = false">Force Deploy</x-ui.menu.item>
                                    <x-ui.menu.item icon="trash" tabindex="0" :disabled="! auth()->user()->can('stop', $service)" @click="$wire.dispatch('cleanupEvent'); open = false">Force Cleanup Containers</x-ui.menu.item>
                                @endif
                            </x-split-action>
                        @endcan
                    @else
                        @can('deploy', $service)
                            <x-ui.menu hover id="service-desktop-actions" label="Service actions" panel-class="w-64! min-w-0!"
                                x-effect="$dispatch('resource-actions-toggled', { open })">
                                <x-slot:trigger>
                                    <x-ui.button variant="primary">
                                        Actions
                                        <x-reicon name="chevron-down" class="size-3 opacity-55" />
                                    </x-ui.button>
                                </x-slot:trigger>
                                <x-ui.menu.item icon="play-circle" :href="$environmentVariablesUrl">Deploy (missing required env vars)</x-ui.menu.item>
                            </x-ui.menu>
                        @endcan
                    @endif
                </div>
            </div>
        </div>
        @endteleport

    </div>

    @if ($service->isDeployable)
        <div class="hidden" aria-hidden="true">
            <x-modal-confirmation title="Confirm Service Restart?" buttonTitle="Restart"
                submitAction="restartEvent" :dispatchAction="true" :actions="['This service will be restarted.']"
                :confirmWithText="false" :confirmWithPassword="false" step2ButtonText="Confirm">
                <x-slot:trigger>
                    <button id="service-restart-trigger" type="button">Restart</button>
                </x-slot:trigger>
            </x-modal-confirmation>
            <x-modal-confirmation title="Confirm Service Stopping?" buttonTitle="Stop"
                submitAction="stop" :checkboxes="$checkboxes" :actions="[__('service.stop'), __('resource.non_persistent')]"
                :confirmWithText="false" :confirmWithPassword="false" step1ButtonText="Continue"
                step2ButtonText="Confirm">
                <x-slot:trigger>
                    <button id="service-stop-trigger" type="button">Stop</button>
                </x-slot:trigger>
            </x-modal-confirmation>
            @if ($selectedResource)
                <x-modal-confirmation title="Confirm Container Removal?" buttonTitle="Remove container"
                    canGate="deploy" :canResource="$service" submitAction="removeSelectedResourceContainer"
                    :actions="['The exited service resource container will be removed.', __('resource.non_persistent')]"
                    :confirmWithText="false" :confirmWithPassword="false" step1ButtonText="Continue"
                    step2ButtonText="Confirm">
                    <x-slot:trigger>
                        <button id="selected-resource-remove-trigger" type="button">Remove container</button>
                    </x-slot:trigger>
                </x-modal-confirmation>
            @endif
        </div>
    @endif

    @script
        <script>
            $wire.$on('stopEvent', () => {
                $wire.$dispatch('info',
                    'Gracefully stopping service.<br/><br/>It could take a while depending on the service.');
                $wire.$call('stop');
            });
            $wire.$on('startEvent', async () => {
                try {
                    const isDeploymentProgress = await $wire.$call('checkDeployments');

                    if (isDeploymentProgress) {
                        // A deploy is already running: reopen its live log instead of erroring.
                        $wire.$call('reopenDeployment');
                        return;
                    }

                    await $wire.$call('start');
                } finally {
                    window.dispatchEvent(new CustomEvent('service-deploy-finished'));
                }
            });
            $wire.$on('restartEvent', async () => {
                const isDeploymentProgress = await $wire.$call('checkDeployments');

                if (isDeploymentProgress) {
                    // A deploy is already running: reopen its live log instead of erroring.
                    $wire.$call('reopenDeployment');
                    return;
                }

                window.dispatchEvent(new CustomEvent('service-restarting'));
                $wire.$dispatch('info',
                    'Gracefully stopping service.<br/><br/>It could take a while depending on the service.');
                try {
                    await $wire.$call('restart');
                } finally {
                    window.dispatchEvent(new CustomEvent('service-deploy-finished'));
                }
            });
            $wire.$on('forceDeployEvent', () => $wire.$call('forceDeploy'));
            $wire.$on('pullAndRestartEvent', () => {
                $wire.$dispatch('info', 'Pulling new images and restarting service.');
                $wire.$call('pullAndRestartEvent');
            });
            $wire.$on('cleanupEvent', () => $wire.$call('stop', true));
            $wire.on('imagePulled', () => {
                window.dispatchEvent(new CustomEvent('startservice'));
                $wire.$dispatch('info', 'Restarting service.');
            });
        </script>
    @endscript
</nav>
