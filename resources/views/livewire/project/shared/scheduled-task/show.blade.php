{{-- A scheduled task in the dialog of the list (All): the fields, saved with the Save button of the dialog footer
     (form="task-form-…"). The runs have their own page (Runs, Run). --}}
@php $canUpdate = auth()->user()->can('update', $resource); @endphp
<div class="flex min-w-0 flex-col gap-4">
    @if (! $isEnabled && $task->disabled_reason)
        <x-callout type="danger" title="Disabled because it kept failing">
            {{ $task->disabled_reason }} Fix the task, then set State to Active.
        </x-callout>
    @endif
    <form id="task-form-{{ $task->uuid }}" wire:submit="submit" class="grid gap-4 sm:grid-cols-2">
        <x-forms.input id="name" label="Name" placeholder="Clear cache" required canGate="update" :canResource="$resource" :disabled="! $canUpdate" />
        <x-forms.listbox id="isEnabled" label="State" :disabled="! $canUpdate"
            helper="Disabled: the task does not run on its schedule. Run now still works."
            :options="[['value' => true, 'label' => 'Active'], ['value' => false, 'label' => 'Disabled']]" />
        <x-forms.input id="frequency" label="Schedule" placeholder="daily or 0 3 * * *" required canGate="update" :canResource="$resource" :disabled="! $canUpdate"
            helper="every_minute, hourly, daily, weekly, monthly, yearly, or a cron expression. Server time ({{ $serverTimezone }})." />
        <x-forms.input type="number" id="timeout" label="Timeout (seconds)" placeholder="300" required canGate="update" :canResource="$resource" :disabled="! $canUpdate"
            helper="60 to 36,000 seconds." />
        <div class="min-w-0 sm:col-span-2">
            <x-forms.input id="command" label="Command" placeholder="php artisan schedule:run" required canGate="update" :canResource="$resource" :disabled="! $canUpdate" />
        </div>
        <x-forms.input id="container" label="{{ $type === 'service' ? 'Service' : 'Container' }}" placeholder="Empty: the only container"
            helper="Only for a resource with more than one container." canGate="update" :canResource="$resource" :disabled="! $canUpdate" />
        <x-forms.listbox id="useShell" label="Run the command" :disabled="! $canUpdate"
            helper="In a shell, the command can use variables, pipes and redirects. Directly: for images without a shell (distroless, scratch); Coolify splits the command into arguments."
            :options="[['value' => true, 'label' => 'In a shell (sh -c)'], ['value' => false, 'label' => 'Directly, without a shell']]" />
    </form>
</div>
