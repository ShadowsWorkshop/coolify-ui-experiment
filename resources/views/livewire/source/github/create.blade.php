@can('create', \App\Models\GithubApp::class)
    <form wire:submit="createGitHubApp" class="flex w-full flex-col gap-4">
        <p class="text-[12px] leading-5 text-neutral-500 dark:text-fg-dim">
            Connect a GitHub App for private repositories, webhooks, and commit / pull request deployments.
        </p>

        <div class="grid gap-4 sm:grid-cols-2">
            <x-forms.input id="name" label="Name" required />
            <x-forms.input id="organization" label="Organization" :required="$use_for_github_runners"
                :helper="$use_for_github_runners
                    ? 'GitHub Actions runners are registered at organization level.'
                    : 'If empty, your GitHub user will be used. GitHub Actions runners need an organization.'"
                :placeholder="$use_for_github_runners ? 'GitHub organization, for example coollabsio' : 'Personal account when empty'" />
        </div>

        @if (! isCloud() && auth()->user()->can('makeSystemWide', \App\Models\GithubApp::class))
            <div x-data="{ showWarning: @entangle('is_system_wide') }">
                <div class="max-w-xs">
                    <x-forms.checkbox id="is_system_wide" label="System wide"
                        helper="If checked, this GitHub App will be available for everyone in this Coolify instance." />
                </div>
                <div x-cloak x-show="showWarning" x-transition class="mt-3">
                    <x-callout type="warning" title="Shared with every team">
                        System-wide GitHub Apps are available to every team on this instance. Prefer team-specific apps when you need repository isolation.
                    </x-callout>
                </div>
            </div>
        @endif

        <div>
            <p class="text-[12px] font-medium text-neutral-700 dark:text-fg-dim">Use this App for</p>
            <p class="mt-1 text-[12px] leading-5 text-neutral-500 dark:text-fg-dim">
                Deploying applications from private repositories is always included. The choices below select the
                permissions and webhook events on the next page.
            </p>
            <div class="mt-2 flex max-w-xs flex-col gap-1">
                <x-forms.checkbox id="use_for_pull_request_previews" label="Pull request previews"
                    helper="Deploys pull requests and posts deployment status on them." />
                <x-forms.checkbox id="use_for_github_runners" live label="GitHub Actions runners"
                    helper="Runs workflow jobs on your servers. Needs an organization." />
            </div>
        </div>

        <x-ui.disclosure look="card" title="Self-hosted / Enterprise GitHub">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-forms.input id="html_url" label="HTML URL" required
                    helper="For GitHub Enterprise, enter your instance URL (e.g. https://github.example.com)." />
                <x-forms.input id="api_url" label="API URL" required
                    helper="Usually https://api.github.com or your Enterprise API base URL." />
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
        You don't have permission to create new GitHub Apps. Contact your team administrator.
    </x-callout>
@endcan
