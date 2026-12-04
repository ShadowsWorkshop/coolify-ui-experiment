{{-- Server role. The change goes through requestServerRoleChange(); "Deployments and builds" asks first (the role
     confirmation modal in show.blade.php). Read-only on localhost: the Coolify server keeps its role (a rich tooltip on hover and focus says so). --}}
@php
    $roleOptions = [
        ['value' => 'deployment', 'label' => 'Deployments only', 'icon' => 'rocket', 'description' => 'Runs your resources. Images are built on a build server.'],
        ['value' => 'build', 'label' => 'Builds only', 'icon' => 'box2', 'description' => 'Builds images for other servers and runs GitHub Actions runners.'],
        ['value' => 'both', 'label' => 'Deployments and builds', 'icon' => 'bolt', 'description' => 'Builds and runs your resources on this server. Can also run GitHub Actions runners.'],
    ];
@endphp
<x-ui.field label="Server role">
    <x-slot:labelSuffix><x-ui.tooltip label="About Server role" align="start"><x-slot:content>What Coolify uses this server for. Builds can use large amounts of CPU and memory: deployments on the same server can become slow or unreachable during a build. GitHub Actions runners need the Builds only or the Deployments and builds role.</x-slot:content></x-ui.tooltip></x-slot:labelSuffix>
    @if ($server->isLocalhost())
        <x-ui.tooltip as="div" label="Why the server role cannot be changed" align="start">
            <x-slot:content>Cannot be changed on the Coolify server.</x-slot:content>
            <x-forms.listbox id="serverRole" disabled :options="$roleOptions" />
        </x-ui.tooltip>
    @else
        <x-forms.listbox canGate="update" :canResource="$server" id="serverRole"
            onChange="requestServerRoleChange" :disabled="$isValidating" :options="$roleOptions" />
    @endif
</x-ui.field>
