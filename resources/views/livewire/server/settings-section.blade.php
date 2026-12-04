{{-- One part of the former Advanced page, with its own save (see App\Livewire\Server\SettingsSection). --}}
<div>
    <form wire:submit="submit" class="application-settings-form flex w-full flex-col gap-6">
        @if ($part === 'disk-alerts')
            <x-unsaved-bar action="submit" targets="serverDiskUsageCheckFrequency,serverDiskUsageNotificationThreshold,serverDiskUsageNotificationIntervalHours" />
            <x-ui.section id="server-disk-usage-section" title="Disk usage alerts"
                helper="Control when Coolify checks this server and when your team is notified.">
                <div class="grid gap-4 lg:grid-cols-3">
                    <x-forms.input canGate="update" :canResource="$server" placeholder="0 23 * * *"
                        id="serverDiskUsageCheckFrequency" label="Check frequency" required
                        helper="Cron expression or preset such as hourly, daily, weekly, monthly, or yearly." />
                    <x-forms.input canGate="update" :canResource="$server"
                        id="serverDiskUsageNotificationThreshold" type="number" min="1" max="99"
                        label="Notification threshold" required
                        helper="Notify the team when root filesystem usage exceeds this percentage." />
                    <x-forms.input canGate="update" :canResource="$server"
                        id="serverDiskUsageNotificationIntervalHours" type="number" min="1" max="720"
                        label="Notification interval (hours)" required
                        helper="Minimum time between high disk usage notifications for this server." />
                </div>
            </x-ui.section>
        @elseif ($part === 'builds')
            <x-unsaved-bar action="submit" targets="concurrentBuilds,dynamicTimeout,deploymentQueueLimit" />
            <x-ui.section id="server-builds-section" title="Builds"
                info="Set deployment concurrency, execution timeouts, and queue capacity.">
                <div class="grid gap-4 lg:grid-cols-3">
                    <x-forms.input canGate="update" :canResource="$server" id="concurrentBuilds"
                        type="number" min="1" label="Concurrent builds" required
                        helper="Maximum deployments that can build at the same time." />
                    <x-forms.input canGate="update" :canResource="$server" id="dynamicTimeout"
                        type="number" min="1" label="Deployment timeout" required
                        helper="Maximum deployment duration in seconds." />
                    <x-forms.input canGate="update" :canResource="$server" id="deploymentQueueLimit"
                        type="number" min="1" label="Queue limit" required
                        helper="Maximum queued deployments before new requests are rejected." />
                </div>
            </x-ui.section>
        @else
            <x-ui.section id="server-backups-section" title="Backup limits"
                info="Limit how much CPU volume backup compression may use on this server.">
                <div class="grid gap-4 lg:grid-cols-3">
                    <x-forms.listbox canGate="update" :canResource="$server" id="backupCompressionCpuPercentage"
                        label="Volume backup compression CPU" onChange="instantSave"
                        helper="Sets how many CPU threads can be used to compress volume backups, based on this server's available CPUs." :options="[
                            ['value' => 25, 'label' => 'Low (25%)'],
                            ['value' => 50, 'label' => 'Balanced (50%)'],
                            ['value' => 75, 'label' => 'High (75%)'],
                            ['value' => 100, 'label' => 'Maximum (100%)'],
                        ]" />
                </div>
            </x-ui.section>
        @endif
    </form>
</div>
