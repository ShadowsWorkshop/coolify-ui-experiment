<div>
    @if ($resource instanceof \App\Models\Service && $missingRequiredEnvironmentVariableCount > 0)
        @php
            $environmentVariablesUrl = route('project.service.environment-variables', [
                'project_uuid' => $resource->environment->project->uuid,
                'environment_uuid' => $resource->environment->uuid,
                'service_uuid' => $resource->uuid,
            ]);
        @endphp
        <x-popup-small :compact-after="5000" compact-storage-key="required-environment-variables:{{ $resource->uuid }}">
            <x-slot:title>
                {{ $missingRequiredEnvironmentVariableCount === 1 ? 'Required environment variable missing' : 'Required environment variables missing' }}
            </x-slot:title>
            <x-slot:icon>
                <x-reicon name="alert-triangle" class="size-4" />
            </x-slot:icon>
            <x-slot:description>
                <span>
                    {{ implode(', ', $missingRequiredEnvironmentVariableNames) }} must be set before this service can be deployed.
                    <a href="{{ $environmentVariablesUrl }}" {{ wireNavigate() }}
                        class="ml-0.5 inline-flex items-center gap-0.5 font-semibold text-coollabs transition-colors hover:text-coollabs-100 dark:text-brand-light dark:hover:text-brand-light/80">
                        Open environment variables
                        <x-reicon name="arrow-right" class="size-2.5" />
                    </a>
                </span>
            </x-slot:description>
        </x-popup-small>
    @endif

    @if ($isConfigurationChanged && !is_null($resource->config_hash) && !$resource->isExited())
        @php
            $currentConfigurationHash = $resource instanceof \App\Models\Application
                ? $resource->deploymentConfigurationHash()
                : md5((string) $resource->config_hash);
        @endphp
        <div wire:key="configuration-warning-{{ $currentConfigurationHash }}"
            x-data="{ configurationDiffModalOpen: false, expandedRows: {} }"
            @open-configuration-diff.window="configurationDiffModalOpen = true">
            @teleport('#configuration-warning-hud-slot')
                <div>
                    <x-configuration-warning :diff="$configurationDiff" />
                </div>
            @endteleport

            @teleport('#configuration-warning-hud-slot-mobile')
                <div>
                    <x-configuration-warning :diff="$configurationDiff" />
                </div>
            @endteleport

            @if (data_get($configurationDiff, 'count'))
                <x-ui.dialog.panel show="configurationDiffModalOpen" title="Configuration changes" size="auto"
                    panel-class="w-full max-w-6xl max-h-[calc(100dvh-2rem)]" body-class="min-h-0 flex-1 overflow-y-auto !p-3">
                    <x-slot:media>
                        <x-reicon name="alert-triangle" class="mt-1 size-3.5 shrink-0 text-amber-600 dark:text-warning" />
                    </x-slot:media>
                    <x-ui.notice variant="row" tone="warning" class="mb-3"
                        title="{{ data_get($configurationDiff, 'count') }} {{ data_get($configurationDiff, 'count') === 1 ? 'change' : 'changes' }} · Deploy again to apply">
                        <x-slot:action>
                            <x-status-badge
                                :status="data_get($configurationDiff, 'requires_build') ? 'Rebuild required' : 'Redeploy required'"
                                type="warning" />
                        </x-slot:action>
                    </x-ui.notice>
                    <x-deployment.configuration-diff :diff="$configurationDiff" compact />
                </x-ui.dialog.panel>
            @endif
        </div>
    @endif
</div>
