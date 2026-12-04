@php
    $resolveStatus = function (mixed $value, bool $visible, bool $hasError): string {
        if (! $visible) {
            return 'pending';
        }

        if ($value === true) {
            return 'success';
        }

        if ($hasError) {
            return 'error';
        }

        return 'running';
    };

    $showUptime = true;
    $showOs = (bool) $uptime;
    $showPrerequisites = (bool) ($uptime && $supported_os_type);
    $showDocker = (bool) ($uptime && $supported_os_type && $prerequisites_installed);
    $showCompose = $showDocker;
    $showVersion = (bool) ($showDocker && $docker_compose_installed);
    $validationComplete = (bool) ($uptime
        && $supported_os_type
        && $prerequisites_installed
        && $docker_installed
        && $docker_compose_installed
        && $docker_version);

    $checkpoints = [
        [
            'title' => 'Server is reachable',
            'description' => 'Verify SSH connectivity and key-based authentication',
            'status' => $resolveStatus($uptime === null ? null : (bool) $uptime, $showUptime, (bool) $error && ! $uptime),
            'visible' => $showUptime,
        ],
        [
            'title' => 'Supported OS type',
            'description' => 'Confirm a supported Linux distribution',
            'status' => $resolveStatus($supported_os_type === null ? null : (bool) $supported_os_type, $showOs, (bool) $error && $showOs && ! $supported_os_type),
            'visible' => $showOs,
        ],
        [
            'title' => 'Prerequisites are installed',
            'description' => 'Install required system packages when missing',
            'status' => $resolveStatus($prerequisites_installed === null ? null : (bool) $prerequisites_installed, $showPrerequisites, (bool) $error && $showPrerequisites && ! $prerequisites_installed),
            'visible' => $showPrerequisites,
        ],
        [
            'title' => 'Docker is installed',
            'description' => 'Install or detect Docker Engine',
            'status' => $resolveStatus($docker_installed === null ? null : (bool) $docker_installed, $showDocker, (bool) $error && $showDocker && ! $docker_installed),
            'visible' => $showDocker,
        ],
        [
            'title' => 'Docker Compose is installed',
            'description' => 'Install or detect Docker Compose',
            'status' => $resolveStatus($docker_compose_installed === null ? null : (bool) $docker_compose_installed, $showCompose, (bool) $error && $showCompose && ! $docker_compose_installed),
            'visible' => $showCompose,
        ],
        [
            'title' => 'Minimum Docker version',
            'description' => 'Require Docker Engine '.str(config('constants.docker.minimum_required_version'))->before('.').' or newer',
            'status' => $resolveStatus(
                isset($docker_version) ? (bool) $docker_version : null,
                $showVersion,
                (bool) $error && $showVersion && isset($docker_version) && ! $docker_version
            ),
            'visible' => $showVersion,
        ],
    ];
@endphp

<div class="flex h-full min-h-0 flex-col gap-4 overflow-y-auto scrollbar">
    @if ($ask)
        <x-ui.notice tone="info">
            This will revalidate the server, install or update Docker Engine, Docker Compose, and related
            configuration. Docker Engine will restart, so running containers may be briefly unreachable.
        </x-ui.notice>
        <x-forms.button isHighlighted wire:click="startValidatingAfterAsking">
            Continue
        </x-forms.button>
    @else
        <x-ui.section data-validation-checkpoints class="shrink-0" title="Validation checkpoints" flush>
            <div class="divide-y divide-neutral-200 dark:divide-white/[0.07]">
                @foreach ($checkpoints as $checkpoint)
                    <x-checkpoint-item :title="$checkpoint['title']" :description="$checkpoint['description']"
                        :status="$checkpoint['status']" />
                @endforeach
            </div>
        </x-ui.section>

        @if ($validationComplete)
            <x-ui.notice variant="row" tone="success" title="Validation complete" class="mt-auto shrink-0">
                <x-slot:action>
                    <x-forms.button type="button" @click="processDialogOpen = false">
                        Close
                    </x-forms.button>
                </x-slot:action>
            </x-ui.notice>
        @elseif ($isInstalling)
            <section class="application-settings-section validation-installation-logs">
                <div class="application-settings-section-body">
                    <livewire:activity-monitor :header="$installationStep.' installation logs'" :showWaiting="false" />
                </div>
            </section>
        @endif

        @isset($error)
            <x-ui.notice tone="error" title="Validation failed">
                <div class="font-mono text-[12px] leading-5 whitespace-pre-line">{!! $error !!}</div>
            </x-ui.notice>
            <x-forms.button canGate="update" :canResource="$server" wire:click="retry">
                <x-reicon name="refresh" class="size-3.5" />
                Retry validation
            </x-forms.button>
        @endisset
    @endif
</div>
