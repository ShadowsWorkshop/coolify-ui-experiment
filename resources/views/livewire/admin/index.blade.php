<div>
    <x-slot:title>Admin | Coolify</x-slot>
    <div class="mt-8 flex w-full max-w-none flex-col gap-6 lg:mt-3">
        <x-ui.stat.group class="sm:grid-cols-3">
            <x-ui.stat label="Current user" :hint="auth()->user()->email">
                <span class="block truncate text-sm">{{ auth()->user()->name }}</span>
            </x-ui.stat>
            <x-ui.stat label="Active subscribers" :value="$activeSubscribers" />
            <x-ui.stat label="Inactive subscribers" :value="$inactiveSubscribers" />
        </x-ui.stat.group>

        @if (session('impersonating'))
            <x-callout type="warning" title="Impersonation is active">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <span>You are viewing Coolify as {{ auth()->user()->name }}.</span>
                    <x-forms.button wire:click="back">Return to root user</x-forms.button>
                </div>
            </x-callout>
        @endif

        <x-ui.section title="User lookup"
            description="Find an account and switch into it for support or administration.">
                <form wire:submit="submitSearch"
                    class="flex items-end gap-2 mb-3">
                    <div class="max-w-md flex-1">
                        <x-forms.input wire:model="search" label="Name or email"
                            placeholder="Search for a user…" />
                    </div>
                    <x-forms.button type="submit">
                        <x-reicon name="search" class="size-4" />
                        Search
                    </x-forms.button>
                </form>

                @if ($search)
                    @if ($foundUsers->isEmpty())
                        <x-empty size="sm" title="No users found"
                            description="No account matches {{ $search }}." icon-name="profile" />
                    @else
                        <x-ui.table label="Users"
                            columns="minmax(10rem, 1fr) minmax(12rem, 1.2fr) 8rem 7rem">
                            <x-slot:head>
                                <x-ui.table.th>Name</x-ui.table.th>
                                <x-ui.table.th>Email</x-ui.table.th>
                                <x-ui.table.th>Subscription</x-ui.table.th>
                                <x-ui.table.th align="right">Actions</x-ui.table.th>
                            </x-slot:head>
                            @foreach ($foundUsers as $user)
                                @php
                                    $hasActiveSubscription = $user->teams()
                                        ->whereRelation('subscription', 'stripe_invoice_paid', true)
                                        ->exists();
                                @endphp
                                <x-ui.table.row>
                                    <x-ui.table.cell label="Name" class="truncate font-semibold text-black dark:text-fg">
                                        {{ $user->name }}
                                    </x-ui.table.cell>
                                    <x-ui.table.cell label="Email" class="truncate text-neutral-600 dark:text-fg-dim">
                                        {{ $user->email }}
                                    </x-ui.table.cell>
                                    <x-ui.table.cell label="Subscription">
                                        <x-status-badge :status="$hasActiveSubscription ? 'Active' : 'Inactive'"
                                            :type="$hasActiveSubscription ? 'success' : 'neutral'" />
                                    </x-ui.table.cell>
                                    <x-ui.table.actions>
                                        <x-ui.button wire:click="switchUser({{ $user->id }})">
                                            Switch user
                                        </x-ui.button>
                                    </x-ui.table.actions>
                                </x-ui.table.row>
                            @endforeach
                            <x-slot:footer>
                                <span class="text-[11px] text-neutral-500 dark:text-fg-faint">
                                    {{ $foundUsers->count() }} {{ Str::plural('matching user', $foundUsers->count()) }}
                                </span>
                            </x-slot:footer>
                        </x-ui.table>
                    @endif
                @else
                    <x-empty size="sm" title="Search for an account"
                        description="Enter a name or email address to begin." icon-name="profile" />
                @endif
        </x-ui.section>
    </div>
</div>
