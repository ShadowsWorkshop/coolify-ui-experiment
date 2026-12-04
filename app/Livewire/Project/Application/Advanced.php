<?php

namespace App\Livewire\Project\Application;

use App\Enums\ProxyTypes;
use App\Models\Application;
use App\Models\ApplicationSetting;
use App\Models\ServerSetting;
use App\Support\ValidationPatterns;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\On;
use Livewire\Attributes\Validate;
use Livewire\Component;

class Advanced extends Component
{
    use AuthorizesRequests;

    /** The format that saveCustomNamePrefix() produces with str()->slug(). */
    private const CONTAINER_NAME_PREFIX_PATTERN = '/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/';

    public Application $application;

    #[Validate(['boolean'])]
    public bool $isForceHttpsEnabled = false;

    #[Validate(['boolean'])]
    public bool $isGitSubmodulesEnabled = false;

    #[Validate(['boolean'])]
    public bool $isGitLfsEnabled = false;

    #[Validate(['boolean'])]
    public bool $isGitShallowCloneEnabled = false;

    #[Validate(['boolean'])]
    public bool $isAutoDeployEnabled = true;

    #[Validate(['boolean'])]
    public bool $isAutoCancelQueuedDeploymentsEnabled = true;

    #[Validate(['boolean'])]
    public bool $isAutoCancelBuildingDeploymentsEnabled = false;

    #[Validate(['boolean'])]
    public bool $disableBuildCache = false;

    #[Validate(['boolean'])]
    public bool $injectBuildArgsToDockerfile = true;

    #[Validate(['boolean'])]
    public bool $includeSourceCommitInBuild = false;

    #[Validate(['boolean'])]
    public bool $includeNetworkHostsInBuild = true;

    #[Validate(['boolean'])]
    public bool $isLogDrainEnabled = false;

    #[Validate(['boolean'])]
    public bool $isGpuEnabled = false;

    #[Validate(['string'])]
    public string $gpuDriver = '';

    #[Validate(['string', 'nullable'])]
    public ?string $gpuCount = null;

    #[Validate(['string', 'nullable'])]
    public ?string $gpuDeviceIds = null;

    #[Validate(['string', 'nullable'])]
    public ?string $gpuOptions = null;

    #[Validate(['string', 'nullable'])]
    public ?string $stopGracePeriod = null;

    public ?int $rollingUpdateDrainSeconds = DEFAULT_ROLLING_UPDATE_DRAIN_SECONDS;

    #[Validate(['boolean'])]
    public bool $isBuildServerEnabled = false;

    #[Validate(['boolean'])]
    public bool $isConsistentContainerNameEnabled = false;

    #[Validate(['nullable', 'string', 'max:255', 'regex:'.ValidationPatterns::CONTAINER_NAME_PATTERN])]
    public ?string $customInternalName = null;

    #[Validate(['string', 'nullable', 'max:'.ApplicationSetting::MAX_CONTAINER_NAME_PREFIX_LENGTH])]
    public ?string $customContainerNamePrefix = null;

    #[Validate(['boolean'])]
    public bool $isGzipEnabled = true;

    #[Validate(['boolean'])]
    public bool $isStripprefixEnabled = true;

    /** One of "server" (use the server setting), "none" (no resolver), or "custom". */
    public string $certificateResolverMode = 'server';

    public ?string $certificateResolverName = null;

    #[Validate(['boolean'])]
    public bool $isRawComposeDeploymentEnabled = false;

    #[Validate(['boolean'])]
    public bool $isConnectToDockerNetworkEnabled = false;

    #[Validate(['integer', 'min:0'])]
    public int $maxRestartCount = 0;

    /** The feature whose dialog is open (featuresFor() key), and the dialog. The page is gone: these settings are features of Configuration. */
    public ?string $feature = null;

    public bool $featureDialog = false;

    /**
     * The settings of this component as features of the Configuration page (General::features() adds them), one per
     * setting: key => group, icon, name, line, on, value (the card text), unavailable (why it cannot be added), shown,
     * default (it has the value Coolify sets) and removable. A setting that Coolify turns on (gzip, build cache, …) is a
     * card from the start, with "Default"; a setting with a value (stop and restart, resolver) is always a card.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function featuresFor(Application $application): array
    {
        $settings = $application->settings;
        $compose = $application->build_pack === 'dockercompose';
        $image = $application->build_pack === 'dockerimage';
        $git = $application->git_based();
        $labelsByHand = ! $settings->is_container_label_readonly_enabled;
        $server = $application->destination?->server;
        $isTraefik = $server?->proxyType() === ProxyTypes::TRAEFIK->value;
        $proxyBlocked = $labelsByHand ? 'Not with custom labels: the labels set the proxy.' : null;
        $grace = filled($settings->stop_grace_period) ? (int) $settings->stop_grace_period : DEFAULT_STOP_GRACE_PERIOD_SECONDS;
        $drain = $settings->rollingUpdateDrainSeconds();
        $restarts = (int) $application->max_restart_count;
        $resolver = $settings->traefik_certificate_resolver;
        $autoDeploy = (bool) $settings->is_auto_deploy_enabled;
        $cancelQueued = (bool) ($settings->is_auto_cancel_queued_deployments_enabled ?? true);
        $cancelBuilding = (bool) $settings->is_auto_cancel_building_deployments_enabled;
        // Health check: what it asks and how often. Resource limits: the limits that differ from no limit.
        $hcPort = $application->health_check_port ?: (str((string) $application->ports_exposes)->before(',')->trim()->value() ?: '80');
        $healthLine = ($application->health_check_type ?? 'http') === 'cmd'
            ? 'Runs '.str((string) $application->health_check_command)->limit(40)
            : $application->health_check_method.' '.$application->health_check_scheme.'://'.$application->health_check_host.':'.$hcPort.$application->health_check_path.' → '.$application->health_check_return_code;
        $healthLine .= ' · every '.$application->health_check_interval.' s';
        $limits = array_values(array_filter([
            ! in_array((string) $application->limits_cpus, ['', '0'], true) ? 'CPU '.$application->limits_cpus : null,
            ! in_array((string) $application->limits_cpuset, ['', '0'], true) ? 'cores '.$application->limits_cpuset : null,
            (int) $application->limits_cpu_shares !== 1024 ? 'CPU weight '.$application->limits_cpu_shares : null,
            ! in_array((string) $application->limits_memory, ['', '0'], true) ? 'memory '.$application->limits_memory : null,
            ! in_array((string) $application->limits_memory_reservation, ['', '0'], true) ? 'reserved '.$application->limits_memory_reservation : null,
            ! in_array((string) $application->limits_memory_swap, ['', '0'], true) ? 'with swap '.$application->limits_memory_swap : null,
            (int) $application->limits_memory_swappiness !== 60 ? 'swappiness '.$application->limits_memory_swappiness : null,
        ]));
        // key => [group, icon, name, line, on, value, unavailable, shown, default]
        $features = [
            'healthcheck' => ['container', 'graph', 'Health check', 'Coolify checks that a new container answers before it gets traffic, and the old one stops.',
                (bool) $application->health_check_enabled, $healthLine, null, ! $compose, false],
            'limits' => ['container', 'cpu', 'Resource limits', 'Limit the CPU and the memory the container may use.',
                $limits !== [], implode(' · ', $limits) ?: 'No limits', null, ! $compose, false],
            'autodeploy' => ['deployment', 'webhook', 'Auto deploy', 'Deploy each push to the branch (Git webhooks).',
                $autoDeploy, 'Deploys on push · '.($cancelBuilding ? 'a newer push stops older builds' : ($cancelQueued ? 'a newer push cancels queued ones' : 'deploys every push')),
                null, $git, $autoDeploy && $cancelQueued && ! $cancelBuilding],
            'buildcache' => ['build', 'layers', 'Build cache', 'Reuse the Docker layers of the last build.',
                ! $settings->disable_build_cache, 'Reuses layers between builds', null, ! $image, ! $settings->disable_build_cache],
            'buildargs' => ['build', 'code', 'Build arguments in the Dockerfile', 'Add ARG lines for the build variables to the Dockerfile.',
                (bool) ($settings->inject_build_args_to_dockerfile ?? true), 'ARG lines added for build variables', null, ! $image, true],
            'sourcecommit' => ['build', 'sources', 'Commit in the build', 'Give the build SOURCE_COMMIT. Each commit then misses the cache.',
                (bool) $settings->include_source_commit_in_build, 'SOURCE_COMMIT during the build', null, ! $image, false],
            'networkhosts' => ['build', 'network', 'Network hosts in the build', 'Let the build reach the containers of its network by name.',
                (bool) ($settings->include_network_hosts_in_build ?? true), 'The build reaches containers on the network', null, ! $image, true],
            'submodules' => ['build', 'sources', 'Git submodules', 'Clone the submodules of the repository.',
                (bool) $settings->is_git_submodules_enabled, 'Clones submodules', null, $git, true],
            'lfs' => ['build', 'sources', 'Git LFS', 'Fetch the Git LFS files of the repository.',
                (bool) $settings->is_git_lfs_enabled, 'Fetches LFS files', null, $git, true],
            'shallow' => ['build', 'sources', 'Shallow clone', 'Clone only the latest commit (--depth=1), faster for big repositories.',
                (bool) ($settings->is_git_shallow_clone_enabled ?? true), 'Only the latest commit', null, $git, true],
            'rawcompose' => ['build', 'layers', 'Raw compose deployment', 'Deploy the compose file as it is: Coolify changes nothing in it.',
                (bool) $settings->is_raw_compose_deployment_enabled, 'Deploys the file as it is', null, $compose, false],
            'predefinednetwork' => ['build', 'network', 'Destination network', 'Connect the compose services to the network of the destination.',
                (bool) $settings->connect_to_docker_network, 'On the destination network', null, $compose, false],
            'containername' => ['container', 'box2', 'Container name', 'Always the same container name, or a prefix for the generated names.',
                (bool) $settings->is_consistent_container_name_enabled || filled($settings->custom_container_name_prefix),
                $settings->is_consistent_container_name_enabled ? 'Always '.($settings->custom_internal_name ?: $application->uuid).' (no rolling updates)' : 'Prefix '.$settings->custom_container_name_prefix,
                null, true, false],
            'operations' => ['container', 'refresh', 'Stop and restart', 'How long a container gets to stop, the rolling update drain time and the restart limit.',
                true, implode(' · ', array_filter(['Stops in '.$grace.' s', $compose ? null : 'drain '.$drain.' s', $restarts > 0 ? 'at most '.$restarts.' restarts' : 'no restart limit'])),
                null, true, blank($settings->stop_grace_period) && $drain === DEFAULT_ROLLING_UPDATE_DRAIN_SECONDS && $restarts === 0],
            'logdrain' => ['container', 'file-content', 'Log drain', 'Send the container logs to the log drain of the server.',
                (bool) $settings->is_log_drain_enabled, 'Logs go to the log drain of the server',
                $server?->isLogDrainEnabled() ? null : 'Turn on a log drain for the server first.', true, false],
            'gpu' => ['container', 'cpu', 'GPU access', 'Give the container the GPUs of the server.',
                (bool) $settings->is_gpu_enabled,
                trim(($settings->gpu_count ? $settings->gpu_count.' GPU' : ($settings->gpu_device_ids ? 'GPUs '.$settings->gpu_device_ids : 'All GPUs')).($settings->gpu_driver ? ' · '.$settings->gpu_driver : '')),
                null, ! $compose, false],
            'gzip' => ['proxy', 'bolt', 'Gzip compression', 'The proxy compresses the answers of the application.',
                ! $labelsByHand && (bool) $settings->is_gzip_enabled, 'Compresses answers', $proxyBlocked, true, true],
            'stripprefix' => ['proxy', 'link', 'Strip path prefixes', 'The proxy removes the path of a domain, such as /api, before the request reaches the app.',
                ! $labelsByHand && (bool) $settings->is_stripprefix_enabled, 'Removes path prefixes such as /api', $proxyBlocked, true, true],
            'resolver' => ['proxy', 'shield-star', 'Certificate resolver', 'The Traefik resolver that gets the HTTPS certificates of the domains.',
                ! $labelsByHand,
                match (true) {
                    blank($resolver) => 'Server setting ('.($server?->traefikCertificateResolver() ?? ServerSetting::TRAEFIK_CERTIFICATE_RESOLVER_NONE).')',
                    $resolver === ServerSetting::TRAEFIK_CERTIFICATE_RESOLVER_NONE => 'None: your own certificates',
                    default => 'Resolver '.$resolver,
                },
                $proxyBlocked, $isTraefik, blank($resolver)],
        ];

        return collect($features)
            ->filter(fn (array $feature) => $feature[7])
            ->map(function (array $feature, string $key) {
                $item = array_combine(['group', 'icon', 'name', 'line', 'on', 'value', 'unavailable', 'shown', 'default'], $feature);
                // A setting with a value cannot be removed, only set back to the default.
                $item['removable'] = in_array($key, ['operations', 'resolver'], true) ? ! $item['default'] : $item['on'];

                return [...$item, 'owner' => 'advanced'];
            })
            ->all();
    }

    #[On('open-advanced-feature')]
    public function openFeature(string $key): void
    {
        $this->authorize('update', $this->application);
        $this->application->refresh();
        $feature = self::featuresFor($this->application)[$key] ?? null;
        if (! $feature || (! $feature['on'] && $feature['unavailable'])) {
            return;
        }
        $this->syncData();
        if ($key === 'healthcheck' && ! $this->application->health_check_enabled) {
            $this->application->health_check_enabled = true;
            $this->application->save();
            if ($this->application->isRunning()) {
                $this->dispatch('info', 'Health check turned on. Redeploy to apply it.');
            }
        }
        $this->feature = $key;
        $this->featureDialog = true;
    }

    /** Done: the fields save at once; the cards of the Configuration page read them again. */
    public function closeFeature(): void
    {
        $this->featureDialog = false;
        $this->feature = null;
        $this->dispatch('advanced-features-changed');
    }

    public function updatedFeatureDialog(bool $open): void
    {
        if (! $open) {
            $this->feature = null;
            $this->dispatch('advanced-features-changed');
        }
    }

    /** Remove: a setting turns off; Stop and restart and the resolver go back to the Coolify default. */
    public function removeFeature(): void
    {
        try {
            $this->authorize('update', $this->application);
            match ($this->feature) {
                'autodeploy' => $this->isAutoDeployEnabled = false,
                'buildcache' => $this->disableBuildCache = true,
                'buildargs' => $this->injectBuildArgsToDockerfile = false,
                'sourcecommit' => $this->includeSourceCommitInBuild = false,
                'networkhosts' => $this->includeNetworkHostsInBuild = false,
                'submodules' => $this->isGitSubmodulesEnabled = false,
                'lfs' => $this->isGitLfsEnabled = false,
                'shallow' => $this->isGitShallowCloneEnabled = false,
                'rawcompose' => $this->isRawComposeDeploymentEnabled = false,
                'predefinednetwork' => $this->isConnectToDockerNetworkEnabled = false,
                'containername' => [$this->isConsistentContainerNameEnabled = false, $this->customInternalName = null, $this->customContainerNamePrefix = null],
                'logdrain' => $this->isLogDrainEnabled = false,
                'gpu' => $this->isGpuEnabled = false,
                'gzip' => $this->isGzipEnabled = false,
                'stripprefix' => $this->isStripprefixEnabled = false,
                default => null,
            };
            if ($this->feature === 'healthcheck') {
                $this->application->health_check_enabled = false;
                $this->application->save();
            } elseif ($this->feature === 'limits') {
                $this->application->forceFill([
                    'limits_cpus' => '0', 'limits_cpuset' => null, 'limits_cpu_shares' => 1024, 'limits_memory' => '0',
                    'limits_memory_swap' => '0', 'limits_memory_swappiness' => 60, 'limits_memory_reservation' => '0',
                ])->save();
            } elseif ($this->feature === 'operations') {
                $this->stopGracePeriod = '';
                $this->saveStopGracePeriod();
                $this->rollingUpdateDrainSeconds = DEFAULT_ROLLING_UPDATE_DRAIN_SECONDS;
                $this->saveRollingUpdateDrainSeconds();
                $this->maxRestartCount = 0;
                $this->saveMaxRestartCount();
            } elseif ($this->feature === 'resolver') {
                $this->certificateResolverMode = 'server';
                $this->saveCertificateResolverMode();
            } else {
                $this->instantSave();
            }
            $this->closeFeature();
        } catch (\Throwable $e) {
            handleError($e, $this);
        }
    }

    public function mount()
    {
        try {
            $this->syncData();
            // The old Healthcheck and Resource limits pages redirect to the Configuration page with ?feature=…
            $open = request()->query('feature');
            // An open link changes nothing: a feature that is on opens its settings, one that is off the Add features list.
            if (in_array($open, ['healthcheck', 'limits'], true) && auth()->user()?->can('update', $this->application)) {
                if (self::featuresFor($this->application)[$open]['on'] ?? false) {
                    $this->openFeature($open);
                } else {
                    $this->dispatch('open-feature-catalog');
                }
            }
        } catch (\Throwable $e) {
            return handleError($e, $this);
        }
    }

    private function syncData(bool $toModel = false): void
    {
        if ($toModel) {
            $this->validate();
            $this->validateChangedContainerNamePrefix();
            $this->application->settings->is_force_https_enabled = $this->isForceHttpsEnabled;
            $this->application->settings->is_git_submodules_enabled = $this->isGitSubmodulesEnabled;
            $this->application->settings->is_git_lfs_enabled = $this->isGitLfsEnabled;
            $this->application->settings->is_git_shallow_clone_enabled = $this->isGitShallowCloneEnabled;
            $this->application->settings->is_auto_deploy_enabled = $this->isAutoDeployEnabled;
            // Stopping older builds also cancels older queued deployments.
            $this->isAutoCancelQueuedDeploymentsEnabled = $this->isAutoCancelQueuedDeploymentsEnabled || $this->isAutoCancelBuildingDeploymentsEnabled;
            $this->application->settings->is_auto_cancel_queued_deployments_enabled = $this->isAutoCancelQueuedDeploymentsEnabled;
            $this->application->settings->is_auto_cancel_building_deployments_enabled = $this->isAutoCancelBuildingDeploymentsEnabled;
            $this->application->settings->is_log_drain_enabled = $this->isLogDrainEnabled;
            $this->application->settings->is_gpu_enabled = $this->isGpuEnabled;
            $this->application->settings->gpu_driver = $this->gpuDriver;
            $this->application->settings->gpu_count = $this->gpuCount;
            $this->application->settings->gpu_device_ids = $this->gpuDeviceIds;
            $this->application->settings->gpu_options = $this->gpuOptions;
            $this->application->settings->is_build_server_enabled = $this->isBuildServerEnabled;
            $this->application->settings->is_consistent_container_name_enabled = $this->isConsistentContainerNameEnabled;
            $this->application->settings->custom_internal_name = $this->customInternalName;
            $this->application->settings->custom_container_name_prefix = $this->customContainerNamePrefix;
            $this->application->settings->is_gzip_enabled = $this->isGzipEnabled;
            $this->application->settings->is_stripprefix_enabled = $this->isStripprefixEnabled;
            $this->application->settings->is_raw_compose_deployment_enabled = $this->isRawComposeDeploymentEnabled;
            $this->application->settings->connect_to_docker_network = $this->isConnectToDockerNetworkEnabled;
            $this->application->settings->disable_build_cache = $this->disableBuildCache;
            $this->application->settings->inject_build_args_to_dockerfile = $this->injectBuildArgsToDockerfile;
            $this->application->settings->include_source_commit_in_build = $this->includeSourceCommitInBuild;
            $this->application->settings->include_network_hosts_in_build = $this->includeNetworkHostsInBuild;
            $changedFields = array_keys($this->application->settings->getDirty());
            $this->application->settings->save();
            $this->auditSettingsUpdate($changedFields);
        } else {
            $this->isForceHttpsEnabled = $this->application->isForceHttpsEnabled();
            $this->isGzipEnabled = $this->application->isGzipEnabled();
            $this->isStripprefixEnabled = $this->application->isStripprefixEnabled();
            $this->syncCertificateResolverFromModel();
            $this->isLogDrainEnabled = $this->application->isLogDrainEnabled();

            $this->isGitSubmodulesEnabled = $this->application->settings->is_git_submodules_enabled;
            $this->isGitLfsEnabled = $this->application->settings->is_git_lfs_enabled;
            $this->isGitShallowCloneEnabled = $this->application->settings->is_git_shallow_clone_enabled ?? false;
            $this->isAutoDeployEnabled = $this->application->settings->is_auto_deploy_enabled;
            $this->isAutoCancelQueuedDeploymentsEnabled = $this->application->settings->is_auto_cancel_queued_deployments_enabled ?? true;
            $this->isAutoCancelBuildingDeploymentsEnabled = $this->application->settings->is_auto_cancel_building_deployments_enabled ?? false;
            $this->isGpuEnabled = $this->application->settings->is_gpu_enabled;
            $this->gpuDriver = $this->application->settings->gpu_driver;
            $this->gpuCount = $this->application->settings->gpu_count;
            $this->gpuDeviceIds = $this->application->settings->gpu_device_ids;
            $this->gpuOptions = $this->application->settings->gpu_options;
            $this->isBuildServerEnabled = $this->application->settings->is_build_server_enabled;
            $this->isConsistentContainerNameEnabled = $this->application->settings->is_consistent_container_name_enabled;
            $this->customInternalName = $this->application->settings->custom_internal_name;
            $this->customContainerNamePrefix = $this->application->settings->custom_container_name_prefix;
            $this->isRawComposeDeploymentEnabled = $this->application->settings->is_raw_compose_deployment_enabled;
            $this->isConnectToDockerNetworkEnabled = $this->application->settings->connect_to_docker_network;
            $this->disableBuildCache = $this->application->settings->disable_build_cache;
            $this->injectBuildArgsToDockerfile = $this->application->settings->inject_build_args_to_dockerfile ?? true;
            $this->includeSourceCommitInBuild = $this->application->settings->include_source_commit_in_build ?? false;
            $this->includeNetworkHostsInBuild = $this->application->settings->include_network_hosts_in_build ?? true;
            $this->maxRestartCount = $this->application->max_restart_count ?? 0;
        }

        // Load stop_grace_period separately since it has its own save handler
        // Convert null to empty string to prevent dirty detection issues
        $this->stopGracePeriod = $this->application->settings->stop_grace_period ?? '';
        $this->rollingUpdateDrainSeconds = $this->application->settings->rollingUpdateDrainSeconds();
    }

    private function syncCertificateResolverFromModel(): void
    {
        $resolver = $this->application->settings->traefik_certificate_resolver;

        $this->certificateResolverMode = match (true) {
            blank($resolver) => 'server',
            $resolver === ServerSetting::TRAEFIK_CERTIFICATE_RESOLVER_NONE => 'none',
            default => 'custom',
        };
        $this->certificateResolverName = $this->certificateResolverMode === 'custom' ? $resolver : null;
    }

    /**
     * An unchanged stored prefix is skipped, so older values do not block other settings.
     */
    private function validateChangedContainerNamePrefix(): void
    {
        $prefix = $this->customContainerNamePrefix;
        if (blank($prefix) || $prefix === $this->application->settings->custom_container_name_prefix) {
            return;
        }

        if (preg_match(self::CONTAINER_NAME_PREFIX_PATTERN, $prefix) !== 1) {
            throw ValidationException::withMessages([
                'customContainerNamePrefix' => 'The container name prefix may only contain lowercase letters, numbers, and single hyphens between them.',
            ]);
        }

        if (ApplicationSetting::isContainerNamePrefixInUse($prefix, $this->application->destination->server, $this->application->id)) {
            throw ValidationException::withMessages([
                'customContainerNamePrefix' => 'This container name prefix is already in use by another application on this Coolify instance.',
            ]);
        }
    }

    private function resetDefaultLabels()
    {
        if ($this->application->settings->is_container_label_readonly_enabled === false) {
            return;
        }
        $customLabels = str(implode('|coolify|', generateLabelsApplication($this->application)))->replace('|coolify|', "\n");
        $this->application->custom_labels = base64_encode($customLabels);
        $this->application->save();
    }

    public function instantSave()
    {
        try {
            $this->authorize('update', $this->application);
            $reset = false;
            if ($this->isLogDrainEnabled) {
                if (! $this->application->destination->server->isLogDrainEnabled()) {
                    $this->isLogDrainEnabled = false;
                    $this->syncData(true);
                    $this->dispatch('error', 'Log drain is not enabled on this server.');

                    return;
                }
            }
            if ($this->application->isForceHttpsEnabled() !== $this->isForceHttpsEnabled ||
                $this->application->isGzipEnabled() !== $this->isGzipEnabled ||
                $this->application->isStripprefixEnabled() !== $this->isStripprefixEnabled
            ) {
                $reset = true;
            }

            if ($this->application->settings->is_raw_compose_deployment_enabled) {
                $this->application->oldRawParser();
            } else {
                $this->application->parse();
            }
            $this->syncData(true);

            if ($reset) {
                $this->resetDefaultLabels();
            }

            $this->dispatch('success', 'Settings saved.');
            $this->dispatch('configurationChanged');
        } catch (\Throwable $e) {
            return handleError($e, $this);
        }
    }

    public function submit()
    {
        try {
            $this->authorize('update', $this->application);
            // Check only changed GPU values, so stored legacy values do not block other settings.
            $settings = $this->application->settings;
            $gpuSelectionChanged = $this->gpuCount !== $settings->gpu_count || $this->gpuDeviceIds !== $settings->gpu_device_ids;
            if ($gpuSelectionChanged && filled($this->gpuCount) && filled($this->gpuDeviceIds)) {
                $this->dispatch('error', 'You cannot set both GPU count and GPU device IDs.');

                return;
            }
            if ($this->gpuCount !== $settings->gpu_count && filled($this->gpuCount) && ! preg_match(ApplicationSetting::GPU_COUNT_PATTERN, trim($this->gpuCount))) {
                $this->dispatch('error', 'GPU count must be a number or "all".');

                return;
            }
            if ($this->gpuOptions !== $settings->gpu_options && ApplicationSetting::parseGpuOptions($this->gpuOptions) === null) {
                $this->dispatch('error', 'GPU options must be key=value pairs (one per line) or a YAML mapping.');

                return;
            }
            $this->syncData(true);
            $this->dispatch('success', 'Settings saved.');
            $this->dispatch('configurationChanged');
        } catch (\Throwable $e) {
            return handleError($e, $this);
        }
    }

    public function saveCustomName()
    {
        try {
            $this->authorize('update', $this->application);

            if (str($this->customInternalName)->isNotEmpty()) {
                $this->customInternalName = str($this->customInternalName)->slug()->value();
            } else {
                $this->customInternalName = null;
            }
            if (is_null($this->customInternalName)) {
                $this->syncData(true);
                $this->dispatch('success', 'Custom name saved.');
                $this->dispatch('configurationChanged');

                return;
            }
            $server = $this->application->destination->server;
            $allApplications = $server->applications();

            $foundSameInternalName = $allApplications->filter(function ($application) {
                return $application->id !== $this->application->id && $application->settings->custom_internal_name === $this->customInternalName;
            });
            if ($foundSameInternalName->isNotEmpty()) {
                $this->customInternalName = $this->application->settings->custom_internal_name;
                $this->dispatch('error', 'This custom container name is already in use by another application on this server.');

                return;
            }
            $this->syncData(true);
            $this->dispatch('success', 'Custom name saved.');
            $this->dispatch('configurationChanged');
        } catch (\Throwable $e) {
            return handleError($e, $this);
        }
    }

    public function saveCustomNamePrefix()
    {
        try {
            $this->authorize('update', $this->application);

            $this->customContainerNamePrefix = str($this->customContainerNamePrefix)->slug()->value() ?: null;

            if ($this->customContainerNamePrefix && ApplicationSetting::isContainerNamePrefixInUse($this->customContainerNamePrefix, $this->application->destination->server, $this->application->id)) {
                $this->customContainerNamePrefix = $this->application->settings->custom_container_name_prefix;
                $this->dispatch('error', 'This container name prefix is already in use by another application on this Coolify instance.');

                return;
            }

            $this->syncData(true);
            $this->dispatch('success', 'Container name prefix saved.');
            $this->dispatch('configurationChanged');
        } catch (\Throwable $e) {
            return handleError($e, $this);
        }
    }

    /**
     * Listbox change: "custom" waits for a resolver name before it saves.
     */
    public function saveCertificateResolverMode()
    {
        if ($this->certificateResolverMode === 'custom' && blank($this->certificateResolverName)) {
            $this->resetErrorBag('certificateResolverName');

            return;
        }

        return $this->saveCertificateResolver();
    }

    public function saveCertificateResolver()
    {
        try {
            $this->authorize('update', $this->application);

            $this->validate([
                'certificateResolverMode' => ['required', Rule::in(['server', 'none', 'custom'])],
                'certificateResolverName' => [
                    'exclude_unless:certificateResolverMode,custom',
                    'required',
                    'string',
                    'max:255',
                    'regex:'.ServerSetting::TRAEFIK_CERTIFICATE_RESOLVER_PATTERN,
                    Rule::notIn([ServerSetting::TRAEFIK_CERTIFICATE_RESOLVER_NONE]),
                ],
            ], [
                'certificateResolverName.regex' => 'The resolver name may only contain letters, numbers, hyphens, and underscores.',
                'certificateResolverName.not_in' => 'Choose "None" instead of a custom resolver named "none".',
            ], [
                'certificateResolverName' => 'resolver name',
            ]);

            $this->application->settings->traefik_certificate_resolver = match ($this->certificateResolverMode) {
                'none' => ServerSetting::TRAEFIK_CERTIFICATE_RESOLVER_NONE,
                'custom' => $this->certificateResolverName,
                default => null,
            };
            $changedFields = array_keys($this->application->settings->getDirty());
            $this->application->settings->save();
            $this->auditSettingsUpdate($changedFields);
            $this->syncCertificateResolverFromModel();

            if (in_array('traefik_certificate_resolver', $changedFields, true)) {
                $this->resetDefaultLabels();
            }

            $this->dispatch('success', 'Certificate resolver saved.');
            $this->dispatch('configurationChanged');
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return handleError($e, $this);
        }
    }

    public function saveStopGracePeriod()
    {
        try {
            $this->authorize('update', $this->application);

            $validated = Validator::make(
                ['stopGracePeriod' => $this->stopGracePeriod === '' ? null : $this->stopGracePeriod],
                ['stopGracePeriod' => ['nullable', 'integer', 'min:'.MIN_STOP_GRACE_PERIOD_SECONDS, 'max:'.MAX_STOP_GRACE_PERIOD_SECONDS]],
                [],
                ['stopGracePeriod' => 'stop grace period']
            )->validate();

            $this->application->settings->stop_grace_period = $validated['stopGracePeriod'] === null
                ? null
                : (int) $validated['stopGracePeriod'];
            $changedFields = array_keys($this->application->settings->getDirty());
            $this->application->settings->save();
            $this->auditSettingsUpdate($changedFields);

            $this->dispatch('success', 'Stop grace period updated.');
            $this->dispatch('configurationChanged');
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return handleError($e, $this);
        }
    }

    public function saveRollingUpdateDrainSeconds()
    {
        try {
            $this->authorize('update', $this->application);

            $validated = $this->validate(
                ['rollingUpdateDrainSeconds' => ['required', 'integer', 'min:0', 'max:'.MAX_ROLLING_UPDATE_DRAIN_SECONDS]],
                [],
                ['rollingUpdateDrainSeconds' => 'rolling update drain time']
            );

            $this->application->settings->rolling_update_drain_seconds = $validated['rollingUpdateDrainSeconds'];
            $changedFields = array_keys($this->application->settings->getDirty());
            $this->application->settings->save();
            $this->auditSettingsUpdate($changedFields);

            $this->dispatch('success', 'Rolling update drain time updated.');
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return handleError($e, $this);
        }
    }

    public function saveMaxRestartCount()
    {
        try {
            $this->authorize('update', $this->application);
            $this->validate([
                'maxRestartCount' => 'integer|min:0',
            ]);
            $this->application->max_restart_count = $this->maxRestartCount;
            $this->application->save();
            $this->dispatch('success', 'Max restart count saved.');
        } catch (\Throwable $e) {
            return handleError($e, $this);
        }
    }

    public function refreshGpus(): void
    {
        try {
            $servers = $this->application->maintenanceServers();
            foreach ($servers as $server) {
                $this->authorize('update', $server);
            }
            $functionalServers = $servers->filter(fn ($server) => $server->isFunctional());
            if ($functionalServers->isEmpty()) {
                $this->dispatch('error', 'Validate the server connection before you refresh GPUs.');

                return;
            }

            $failed = $functionalServers->reject(fn ($server) => $server->gatherServerMetadata())->pluck('name');
            $this->application->unsetRelation('destination')->unsetRelation('additional_servers');
            if ($failed->isNotEmpty()) {
                $this->dispatch('error', 'Could not collect GPUs from '.$failed->implode(', ').'. Check the application logs for the remote command output.');

                return;
            }
            $this->dispatch('success', 'GPUs refreshed.');
        } catch (\Throwable $e) {
            handleError($e, $this);
        }
    }

    public function render()
    {
        $server = data_get($this->application, 'destination.server');

        return view('livewire.project.application.advanced', [
            'isTraefikProxy' => $server?->proxyType() === ProxyTypes::TRAEFIK->value,
            'serverCertificateResolver' => $server?->traefikCertificateResolver() ?? ServerSetting::TRAEFIK_CERTIFICATE_RESOLVER_NONE,
            'gpuServers' => $this->application->maintenanceServers(),
        ]);
    }

    /** @param array<int, string> $changedFields */
    private function auditSettingsUpdate(array $changedFields): void
    {
        $changedFields = array_values(array_diff($changedFields, ['updated_at']));
        if ($changedFields === []) {
            return;
        }

        auditLog('ui.application.settings_updated', [
            'team_id' => $this->application->team()?->id,
            'application_uuid' => $this->application->uuid,
            'application_name' => $this->application->name,
            'changed_fields' => $changedFields,
        ]);
    }
}
