@can('create', \App\Models\GitlabApp::class)
    <form wire:submit="createGitLabApp" class="flex w-full flex-col gap-4">
        <p class="text-[12px] leading-5 text-neutral-500 dark:text-fg-dim">
            Connect a GitLab OAuth application for private repositories, webhooks, and deployments.
        </p>

        <div class="grid gap-4 sm:grid-cols-2">
            <x-forms.input id="name" label="Name" required />
            <x-forms.input id="group_name" label="Group name"
                helper="Optional. Comma-separated group names to filter repositories (e.g. myorg,myteam)."
                placeholder="All accessible repositories when empty" />
        </div>

        @if (! isCloud() && auth()->user()->can('makeSystemWide', \App\Models\GitlabApp::class))
            <div x-data="{ showWarning: @entangle('is_system_wide') }">
                <div class="max-w-xs">
                    <x-forms.checkbox id="is_system_wide" label="System wide"
                        helper="If checked, this GitLab App will be available for everyone in this Coolify instance." />
                </div>
                <div x-cloak x-show="showWarning" x-transition class="mt-3">
                    <x-callout type="warning" title="Shared with every team">
                        System-wide GitLab Apps are available to every team on this instance. Prefer team-specific apps when you need repository isolation.
                    </x-callout>
                </div>
            </div>
        @endif

        <x-ui.disclosure look="card" title="Self-hosted GitLab">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-forms.input id="html_url" label="GitLab URL" required
                    helper="For self-hosted GitLab, enter your instance URL (e.g. https://gitlab.example.com)." />
                <x-forms.input id="api_url" label="API URL" required
                    helper="Usually your GitLab URL with /api/v4 appended." />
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
        You don't have permission to create new GitLab Apps. Contact your team administrator.
    </x-callout>
@endcan
