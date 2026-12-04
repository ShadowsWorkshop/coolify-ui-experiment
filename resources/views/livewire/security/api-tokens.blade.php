{{-- The new token value lives only in Alpine, so a Livewire update can not hide it or close its modal. --}}
<div x-data="{
    editingToken: null,
    issuedToken: null,
    editToken(values) {
        this.editingToken = values;
        for (const field of ['description', 'expiresInDays', 'permissions', 'scopeMode', 'selectedScopes']) {
            this.$wire.$set(`editForm.${field}`, values[field], false);
        }
        this.$dispatch('open-api-token-edit');
    },
}" @api-token-issued.window="issuedToken = $event.detail.token">
    <x-slot:title>
        API Tokens | Coolify
    </x-slot>

    <x-security.settings-layout>

        @php
            $expirationList = collect($expirationOptions)
                ->map(fn ($label, $days) => ['value' => (string) $days, 'label' => $label])
                ->values()
                ->push(['value' => '', 'label' => 'Never'])
                ->all();
        @endphp

        <div class="application-settings-form flex flex-col gap-6">
            <x-api-disabled-callout
                message="REST API requests are rejected. Tokens still authenticate the MCP endpoint when the MCP server is enabled." />

            <x-application.settings-section title="Issued tokens">
                @can('create', App\Models\PersonalAccessToken::class)
                    <x-slot:actions>
                        <x-ui.button variant="primary" x-on:click="$dispatch('open-api-token-create')">
                            <x-ui.icon name="plus" :size="14" />
                            New token
                        </x-ui.button>
                    </x-slot:actions>
                @endcan
                <div x-data="{
                    search: '',
                    page: 1,
                    perPage: 10,
                    get tokens() {
                        return this.$wire.tokenSearchIndex;
                    },
                    get filteredTokens() {
                        const query = this.search.trim().toLowerCase();

                        return query
                            ? this.tokens.filter(token => token.search.includes(query))
                            : this.tokens;
                    },
                    get lastPage() {
                        return Math.max(1, Math.ceil(this.filteredTokens.length / this.perPage));
                    },
                    get firstVisibleRow() {
                        return this.filteredTokens.length === 0 ? 0 : ((this.page - 1) * this.perPage) + 1;
                    },
                    get lastVisibleRow() {
                        return Math.min(this.page * this.perPage, this.filteredTokens.length);
                    },
                    isVisible(id) {
                        const start = (this.page - 1) * this.perPage;

                        return this.filteredTokens
                            .slice(start, start + this.perPage)
                            .some(token => token.id === String(id));
                    },
                    goToPage(page) {
                        this.page = Math.min(Math.max(page, 1), this.lastPage);
                    }
                }">
                    @if ($tokens->count() > 1)
                        <div class="flex items-center gap-2 mb-3">
                            <div class="relative w-full max-w-sm">
                                <x-ui.input type="search" icon="search" class="pr-8!"
                                    x-model.debounce.150ms="search" x-on:input="page = 1"
                                    placeholder="Search tokens" aria-label="Search tokens" />
                                <x-ui.button variant="ghost" square size="sm" label="Clear search"
                                    class="absolute top-1/2 right-1 z-10 -translate-y-1/2"
                                    x-cloak x-show="search" x-on:click="search = ''; page = 1">
                                    <x-ui.icon name="x" :size="12" />
                                </x-ui.button>
                            </div>
                            <x-helper label="Search help"
                                helper="Search by token name, ability, or the name of a project, environment, or resource that the token can use." />
                        </div>
                    @endif

                    @if ($tokens->isEmpty())
                        <div>
                            <x-empty title="No API tokens" description="Create a token when an external client needs access."
                                icon-name="keys" size="sm" />
                        </div>
                    @else
                        {{-- Columns: 6 from 900px; Last used and Created hide below; the rows stack below 640px. --}}
                        <x-ui.table label="API tokens" data-cols x-cloak x-show="filteredTokens.length > 0"
                            class="[--ui-table-cols:minmax(0,1fr)_minmax(9rem,1.3fr)_6.5rem_10.5rem] min-[900px]:[--ui-table-cols:minmax(9rem,1.15fr)_minmax(14rem,1.9fr)_7rem_6.5rem_6.5rem_10.5rem]">
                            <x-slot:head>
                                <x-ui.table.th>Description</x-ui.table.th>
                                <x-ui.table.th>Permissions</x-ui.table.th>
                                <x-ui.table.th class="max-[900px]:hidden">Last used</x-ui.table.th>
                                <x-ui.table.th class="max-[900px]:hidden">Created</x-ui.table.th>
                                <x-ui.table.th>Expires</x-ui.table.th>
                                <x-ui.table.th align="right">Actions</x-ui.table.th>
                            </x-slot:head>
                            @foreach ($tokens as $token)
                                <x-ui.table.row wire:key="api-token-{{ $token->id }}"
                                    x-show="isVisible({{ \Illuminate\Support\Js::from((string) $token->id) }})">
                                    <x-ui.table.cell label="Description" class="min-w-0">
                                        <div class="flex min-w-0 items-center gap-1.5">
                                            <span class="truncate text-[12px] font-medium text-black dark:text-fg">{{ $token->name }}</span>
                                            @if ($token->isPaused())
                                                <x-status-badge label="Paused" type="warning" size="sm" />
                                            @endif
                                        </div>
                                        <div class="truncate text-[11px] text-neutral-500 dark:text-fg-dim">
                                            @if ($token->scopes === null)
                                                All resources in the team
                                            @else
                                                @php
                                                    $tokenScopes = collect($token->scopes)
                                                        ->map(fn ($scope) => [
                                                            'type' => $scope['scope'] ?? 'scope',
                                                            'label' => $scopeLabels[($scope['scope'] ?? '').':'.($scope['uuid'] ?? '')] ?? 'Unavailable '.($scope['scope'] ?? 'scope'),
                                                        ])
                                                        ->sortBy([
                                                            fn ($a, $b) => array_search($a['type'], ['project', 'environment', 'resource']) <=> array_search($b['type'], ['project', 'environment', 'resource']),
                                                            fn ($a, $b) => strnatcasecmp($a['label'], $b['label']),
                                                        ]);
                                                @endphp
                                                {{-- The modal is wire:ignore, so a new key re-renders it when the scopes change. --}}
                                                <x-modal-input title="Access of {{ $token->name }}"
                                                    wire:key="api-token-scopes-{{ $token->id }}-{{ md5(json_encode($token->scopes)) }}"
                                                    subtitle="This token can use only these projects, environments, and resources.">
                                                    <x-slot:content>
                                                        <button type="button"
                                                            class="max-w-full truncate underline decoration-dotted underline-offset-2 hover:text-black dark:hover:text-fg">
                                                            {{ $tokenScopes->countBy('type')->map(fn ($count, $type) => $count.' '.Str::plural($type, $count))->join(', ') }}
                                                        </button>
                                                    </x-slot:content>
                                                    <x-ui.rows label-width="5rem">
                                                        @foreach ($tokenScopes as $tokenScope)
                                                            <x-ui.rows.row :label="ucfirst($tokenScope['type'])">
                                                                <span class="break-words">{{ $tokenScope['label'] }}</span>
                                                            </x-ui.rows.row>
                                                        @endforeach
                                                    </x-ui.rows>
                                                </x-modal-input>
                                            @endif
                                        </div>
                                    </x-ui.table.cell>
                                    <x-ui.table.cell label="Permissions" class="min-w-0">
                                        <div class="flex min-w-0 flex-wrap items-center gap-1.5">
                                            @foreach ($token->abilities ?? [] as $ability)
                                                @php
                                                    $abilityTone = match (true) {
                                                        in_array($ability, ['root', 'delete']) => 'error',
                                                        in_array($ability, ['write', 'write:sensitive']) => 'warning',
                                                        $ability === 'deploy' => 'accent',
                                                        default => 'neutral',
                                                    };
                                                @endphp
                                                <x-ui.badge variant="tag" :tone="$abilityTone">{{ $ability }}</x-ui.badge>
                                            @endforeach
                                        </div>
                                    </x-ui.table.cell>
                                    <x-ui.table.cell label="Last used" class="text-[11px] text-neutral-500 max-[900px]:hidden dark:text-fg-dim">
                                        {{ $token->last_used_at?->diffForHumans() ?? 'Never' }}
                                    </x-ui.table.cell>
                                    <x-ui.table.cell label="Created" class="text-[11px] text-neutral-500 max-[900px]:hidden dark:text-fg-dim">
                                        {{ $token->created_at->format('Y-m-d') }}
                                    </x-ui.table.cell>
                                    <x-ui.table.cell label="Expires" class="text-[11px] text-neutral-500 dark:text-fg-dim">
                                        @if (!$token->expires_at)
                                            Never
                                        @elseif ($token->expires_at->isPast())
                                            <x-status-badge label="Expired" type="error" size="sm" />
                                        @else
                                            {{ $token->expires_at->format('Y-m-d') }}
                                        @endif
                                    </x-ui.table.cell>
                                    <x-ui.table.actions>
                                        @if (auth()->id() === $token->tokenable_id)
                                            <x-table.row-actions label="Token actions">
                                                <x-table.row-action
                                                    x-on:click="editToken({{ \Illuminate\Support\Js::from(App\Livewire\Forms\ApiTokenForm::valuesOf($token)) }})">
                                                    Edit
                                                </x-table.row-action>
                                                <x-table.row-action
                                                    wire:click="setPaused({{ $token->id }}, {{ $token->isPaused() ? 'false' : 'true' }})">
                                                    {{ $token->isPaused() ? 'Resume' : 'Pause' }}
                                                </x-table.row-action>
                                                <x-modal-confirmation title="Roll API Token?" buttonFullWidth
                                                    submitAction="roll({{ $token->id }})" :actions="[
                                                        'A new secret replaces this token. The current secret stops working at once.',
                                                        'The description, permissions, scopes, and expiry do not change.',
                                                    ]"
                                                    confirmationText="{{ $token->name }}"
                                                    confirmationLabel="Enter the token description to confirm"
                                                    shortConfirmationLabel="Token description"
                                                    :confirmWithPassword="false" step2ButtonText="Roll token">
                                                    <x-slot:trigger>
                                                        <x-table.row-action>Roll</x-table.row-action>
                                                    </x-slot:trigger>
                                                </x-modal-confirmation>
                                                <x-slot:danger>
                                                <x-modal-confirmation title="Confirm API Token Revocation?" buttonFullWidth
                                                    submitAction="revoke({{ $token->id }})" :actions="[
                                                        'This API token will be permanently revoked.',
                                                    ]"
                                                    confirmationText="{{ $token->name }}"
                                                    confirmationLabel="Enter the token description to confirm"
                                                    shortConfirmationLabel="Token description"
                                                    :confirmWithPassword="false" step2ButtonText="Revoke token">
                                                    <x-slot:trigger>
                                                        <x-table.row-action>Revoke</x-table.row-action>
                                                    </x-slot:trigger>
                                                </x-modal-confirmation>
                                                </x-slot:danger>
                                            </x-table.row-actions>
                                        @endif
                                    </x-ui.table.actions>
                                </x-ui.table.row>
                            @endforeach
                        <x-slot:footer>
<x-client-pagination total="filteredTokens.length" x-cloak x-show="filteredTokens.length > 0"
                            summary="`${firstVisibleRow}-${lastVisibleRow} of ${filteredTokens.length}`"
                            page-size-model="perPage" storage-key="coolify.page-size.api-tokens"
                            previous-action="goToPage(page - 1)" next-action="goToPage(page + 1)"
                            next-disabled="page >= lastPage" />
</x-slot:footer>
</x-ui.table>

                        <div x-cloak x-show="filteredTokens.length === 0" class="p-4">
                            <x-empty size="sm" title="No matching tokens"
                                description="Try a different description or permission." />
                        </div>

                        
                    @endif
                </div>
            </x-application.settings-section>
        </div>

        @can('create', App\Models\PersonalAccessToken::class)
            <x-modal-input title="New API token" :wireIgnore="false" :closeOutside="false"
                @open-api-token-create.window="modalOpen = true" @api-token-issued.window="modalOpen = false">
                <x-slot:content><span></span></x-slot:content>

                <form wire:submit="addNewToken" id="api-token-create-form" class="lg:w-3xl">
                    @include('livewire.security.partials.api-token-fields', [
                        'form' => 'form',
                        'expiryOptions' => $expirationList,
                        'inModal' => true,
                    ])
                </form>

                <x-slot:footer>
                    <x-forms.button @click="modalOpen = false">Cancel</x-forms.button>
                    <x-forms.button isHighlighted type="submit" form="api-token-create-form">Create token</x-forms.button>
                </x-slot:footer>
            </x-modal-input>

            <x-modal-input title="Edit API token" :wireIgnore="false" :closeOutside="false"
                @open-api-token-edit.window="modalOpen = true" @api-token-updated.window="modalOpen = false">
                <x-slot:content><span></span></x-slot:content>

                <form x-on:submit.prevent="$wire.updateToken(editingToken.id)" id="api-token-edit-form" class="lg:w-3xl">
                    <p class="mb-4 text-[12px] text-neutral-500 dark:text-fg-dim">
                        The token value does not change. Clients that use it get the new access on their next request.
                    </p>

                    @include('livewire.security.partials.api-token-fields', [
                        'form' => 'editForm',
                        'expiryOptions' => [['value' => 'keep', 'label' => 'Keep current'], ...$expirationList],
                        'inModal' => true,
                    ])
                </form>

                <x-slot:footer>
                    <x-forms.button @click="modalOpen = false">Cancel</x-forms.button>
                    <x-forms.button isHighlighted type="submit" form="api-token-edit-form">Save changes</x-forms.button>
                </x-slot:footer>
            </x-modal-input>
        @endcan

        <x-modal-input title="Copy your token" :closeOutside="false"
            @api-token-issued.window="modalOpen = true" x-effect="if (!modalOpen) issuedToken = null">
            <x-slot:content><span></span></x-slot:content>

            <div class="flex flex-col gap-3 lg:w-2xl">
                <p class="text-sm text-neutral-500 dark:text-fg-dim">
                    Copy the token now. It is not shown again after you close this window.
                </p>
                <x-ui.input readonly copy="issuedToken" aria-label="New API token"
                    x-bind:value="issuedToken" x-on:focus="$el.select()"
                    class="font-mono text-[12px] text-black dark:text-fg" />
            </div>

            <x-slot:footer>
                <x-forms.button isHighlighted @click="modalOpen = false">Done</x-forms.button>
            </x-slot:footer>
        </x-modal-input>
    </x-security.settings-layout>
</div>
