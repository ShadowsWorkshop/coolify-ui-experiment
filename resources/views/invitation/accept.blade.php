<x-layout-simple>
    <x-auth.shell title="Coolify" description="Review your invitation to join a team.">
        <div class="flex flex-col gap-4">
            <x-ui.notice tone="info" icon="teams">
                You have been invited to collaborate on Coolify.
            </x-ui.notice>

            <x-ui.rows>
                <x-ui.rows.row label="Team"><span class="block truncate">{{ $team->name }}</span></x-ui.rows.row>
                <x-ui.rows.row label="Role">{{ ucfirst($invitation->role) }}</x-ui.rows.row>
            </x-ui.rows>

            @if ($alreadyMember)
                <x-auth.alert type="warning">You are already a member of this team. Dismiss the invitation to continue.</x-auth.alert>
            @endif

            <form method="POST" action="{{ $formAction }}">
                @csrf
                @isset($token)
                    <input type="hidden" name="token" value="{{ $token }}">
                @endisset
                <x-forms.button class="w-full justify-center" type="submit" isHighlighted>
                    {{ $alreadyMember ? 'Dismiss invitation' : 'Accept invitation' }}
                </x-forms.button>
            </form>
        </div>
    </x-auth.shell>
</x-layout-simple>
