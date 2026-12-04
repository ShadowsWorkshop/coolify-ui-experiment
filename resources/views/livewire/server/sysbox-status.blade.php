<div>
    @if ($isInstalled)
        <x-ui.notice tone="success" title="Sysbox is installed">
            Jobs get a private Docker daemon in an unprivileged container.
        </x-ui.notice>
    @else
        <x-ui.notice tone="warning" title="Sysbox is not installed">
            Isolated Docker needs the Sysbox runtime. Coolify installs Sysbox
            {{ config('constants.github_runner.sysbox.version') }} from the official package
            (Debian and Ubuntu, kernel 5.12 or newer). Docker reloads its configuration, and
            running containers are not restarted.
            @can('update', $server)
                <div class="mt-3">
                    <x-forms.button type="button" wire:click="installSysbox"
                        wire:loading.attr="disabled" wire:target="installSysbox">
                        Install Sysbox
                    </x-forms.button>
                </div>
            @endcan
        </x-ui.notice>
    @endif
</div>
