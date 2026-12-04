{{-- New scheduled task: the fields of the edit dialog; the Add task button is in the dialog footer (form="task-add-form"). --}}
<form id="task-add-form" class="grid gap-4 sm:grid-cols-2" wire:submit="submit">
    <x-forms.input placeholder="Clear cache" id="name" label="Name" required />
    <x-forms.input placeholder="daily or 0 3 * * *" id="frequency" label="Schedule" required
        helper="every_minute, hourly, daily, weekly, monthly, yearly, or a cron expression. Server time ({{ $serverTimezone }})." />
    <div class="sm:col-span-2">
        <x-forms.input placeholder="php artisan schedule:run" id="command" label="Command" required />
    </div>
    @if (($type === 'application' && $containerNames->count() > 1) || $type === 'service')
        <x-forms.listbox id="container" label="{{ $type === 'service' ? 'Service' : 'Container' }}"
            :options="$containerNames->map(fn ($containerName) => ['value' => $containerName, 'label' => $containerName])->values()->all()" />
    @else
        <x-forms.input placeholder="Empty: the only container" id="container" label="Container"
            helper="Only for a resource with more than one container." />
    @endif
    <x-forms.input type="number" placeholder="300" id="timeout" label="Timeout (seconds)" helper="60 to 36,000 seconds." />
    <x-forms.listbox id="useShell" label="Run the command"
        helper="In a shell, the command can use variables, pipes and redirects. Directly: for images without a shell (distroless, scratch); Coolify splits the command into arguments."
        :options="[['value' => true, 'label' => 'In a shell (sh -c)'], ['value' => false, 'label' => 'Directly, without a shell']]" />
</form>
