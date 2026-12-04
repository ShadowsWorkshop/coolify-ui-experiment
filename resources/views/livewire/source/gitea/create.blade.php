@can('create', \App\Models\GiteaApp::class)
    <form wire:submit="createGiteaApp" class="flex w-full flex-col gap-4">
        <p class="text-[12px] leading-5 text-neutral-500 dark:text-fg-dim">
            Connect a Gitea or Forgejo OAuth2 application (Gitea.com, Codeberg, or your own instance) for private repositories, webhooks, and deployments.
        </p>

        <x-forms.listbox id="provider" label="Provider" onChange="selectProvider" :onChangeArgs="[]"
            :options="[
                ['value' => 'gitea.com', 'label' => 'Gitea.com'],
                ['value' => 'codeberg.org', 'label' => 'Codeberg (Forgejo)'],
                ['value' => 'self-hosted', 'label' => 'Self-hosted Gitea or Forgejo'],
            ]"
            helper="Codeberg runs Forgejo. For your own Gitea or Forgejo instance, select Self-hosted and enter its URL below." />

        <div class="grid gap-4 sm:grid-cols-2">
            <x-forms.input id="name" label="Name" required />
            <x-forms.input id="organization" label="Organization"
                helper="Optional. Comma-separated organization or user names to filter repositories (e.g. myorg,myuser)."
                placeholder="All accessible repositories when empty" />
        </div>

        @if (! isCloud())
            <div x-data="{ showWarning: @entangle('is_system_wide') }">
                <div class="max-w-xs">
                    <x-forms.checkbox id="is_system_wide" label="System wide"
                        helper="If checked, this Gitea / Forgejo App will be available for everyone in this Coolify instance." />
                </div>
                <div x-cloak x-show="showWarning" x-transition class="mt-3">
                    <x-callout type="warning" title="Shared with every team">
                        System-wide Gitea / Forgejo Apps are available to every team on this instance. Prefer team-specific apps when you need repository isolation.
                    </x-callout>
                </div>
            </div>
        @endif

        <x-ui.disclosure look="card" title="Self-hosted Gitea or Forgejo" x-effect="if ($wire.provider === 'self-hosted') open = true">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-forms.input id="html_url" label="Instance URL" required
                    helper="For self-hosted Gitea or Forgejo, enter your instance URL (e.g. https://git.example.com)." />
                <x-forms.input id="api_url" label="API URL" required
                    helper="Usually your instance URL with /api/v1 appended." />
                <x-forms.input id="custom_user" label="Custom Git user" required />
                <x-forms.input id="custom_port" type="number" label="Custom Git port" required />
            </div>
        </x-ui.disclosure>

        <x-forms.button class="mt-1 w-full justify-center" type="submit">
            Continue
        </x-forms.button>
    </form>
@else
    <x-callout type="danger" title="Insufficient permissions">
        You don't have permission to create new Gitea / Forgejo Apps. Contact your team administrator.
    </x-callout>
@endcan
