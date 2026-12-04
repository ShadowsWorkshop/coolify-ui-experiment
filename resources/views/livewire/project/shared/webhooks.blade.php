<div>
    @if ($resource->type() === 'application')
        @php
            $manualWebhookProviders = [
                [
                    'name' => 'GitHub',
                    'url' => $githubManualWebhook,
                    'key' => 'github',
                    'secret' => 'githubManualWebhookSecret',
                    'description' => 'Push and pull request events.',
                ],
                [
                    'name' => 'GitLab',
                    'url' => $gitlabManualWebhook,
                    'key' => 'gitlab',
                    'secret' => 'gitlabManualWebhookSecret',
                    'description' => 'Push and merge request events.',
                ],
                [
                    'name' => 'Bitbucket',
                    'url' => $bitbucketManualWebhook,
                    'key' => 'bitbucket',
                    'secret' => 'bitbucketManualWebhookSecret',
                    'description' => 'Push and pull request events.',
                ],
                [
                    'name' => 'Gitea',
                    'url' => $giteaManualWebhook,
                    'key' => 'gitea',
                    'secret' => 'giteaManualWebhookSecret',
                    'description' => 'Push and pull request events.',
                ],
            ];
        @endphp

        <div class="flex flex-col gap-6">
            @include('livewire.project.shared.partials.deploy-webhook')

            @if ($resource->git_based() && $githubManualWebhook && $gitlabManualWebhook)
                {{-- One card per Git source: logo, name and state, then two rows: the URL to paste in the source and
                     the secret it signs the requests with. resources/css/ui/webhooks.css --}}
                {{-- The form is inside the section, so the section follows the one above (the divider of the default layout). --}}
                    <x-ui.section id="manual-git-webhooks-section" title="Git webhooks"
                        info="Deploy on each push without a Git App: in the repository settings of your Git source, add a webhook with the URL and the secret of its card. A source without a secret is off.">
                        <x-slot:actions>
                            @if (filled($resource?->gitWebhook))
                                <x-ui.button size="sm" href="{{ $resource->gitWebhook }}" target="_blank">
                                    Repository settings
                                    <x-external-link />
                                </x-ui.button>
                            @endif
                        </x-slot:actions>

                        <form wire:submit.prevent="submit">
                        <x-unsaved-bar action="submit"
                            dirty="Object.entries($wire.savedSecrets).some(([property, saved]) => ($wire[property] ?? '') !== (saved ?? ''))" />
                        <div class="wh-grid">
                            @foreach ($manualWebhookProviders as $provider)
                                @php $hasSecret = filled($savedSecrets[$provider['secret']] ?? null); @endphp
                                <article class="wh-card" wire:key="manual-webhook-{{ $provider['key'] }}" data-webhook="{{ $provider['key'] }}">
                                    <header class="wh-head">
                                        {{-- The logos of the New resource page (public/svgs/resources), GitHub with its dark one. --}}
                                        @if ($provider['key'] === 'github')
                                            <img class="wh-logo dark:hidden" src="{{ resource_logo_url('github-app') }}" alt="">
                                            <img class="wh-logo hidden dark:block" src="{{ resource_logo_url('github-app-dark') }}" alt="">
                                        @else
                                            <img class="wh-logo" src="{{ resource_logo_url($provider['key'] === 'gitlab' ? 'gitlab-app' : $provider['key']) }}" alt="">
                                        @endif
                                        <div class="min-w-0 flex-1">
                                            <h4 class="wh-name">{{ $provider['name'] }}</h4>
                                            <p class="wh-line">{{ $provider['description'] }}</p>
                                        </div>
                                    </header>
                                    <div class="wh-row">
                                        <span class="wh-label">URL</span>
                                        <div class="min-w-0 flex-1">
                                            <x-ui.input :value="$provider['url'] ?? ''" readonly :lock="false" :copy="\Illuminate\Support\Js::from($provider['url'] ?? '')->toHtml()"
                                                aria-label="{{ $provider['name'] }} webhook URL" x-on:keydown.prevent="" x-on:focus="$event.target.select()" />
                                        </div>
                                    </div>
                                    <div class="wh-row">
                                        <span class="wh-label">Secret</span>
                                        @can('update', $resource)
                                            <div class="min-w-0 flex-1">
                                                <x-forms.input type="password" :id="$provider['secret']" autocomplete="new-password" copyable
                                                    aria-label="{{ $provider['name'] }} webhook secret" placeholder="No secret: the webhook is off" />
                                            </div>
                                            <x-ui.button type="button" wire:click="generateSecret('{{ $provider['key'] }}')"
                                                title="Make a new random secret and save it. Then paste it in {{ $provider['name'] }}."
                                                aria-label="Generate a {{ $provider['name'] }} webhook secret">{{ $hasSecret ? 'Regenerate' : 'Generate' }}</x-ui.button>
                                        @else
                                            <span class="wh-hidden">Hidden. Only administrators can see it.</span>
                                        @endcan
                                    </div>
                                </article>
                            @endforeach
                        </div>
                        </form>
                    </x-ui.section>
            @elseif ($gitlabAppWebhook)
                <x-application.settings-section id="manual-git-webhooks-section" title="Manual Git webhooks"
                    helper="GitLab Apps cannot register repository webhooks, so add this webhook to the GitLab project yourself." flush>
                    <x-slot:actions>
                        @can('view', $resource->source)
                            <x-ui.button href="{{ route('source.gitlab.show', ['gitlab_app_uuid' => $resource->source->uuid]) }}" navigate>
                                Source settings
                            </x-ui.button>
                        @endcan
                        @if (filled($resource?->gitWebhook))
                            <x-ui.button href="{{ $resource->gitWebhook }}" target="_blank">
                                Repository settings
                                <x-external-link />
                            </x-ui.button>
                        @endif
                    </x-slot:actions>

                    <section class="px-4 py-5">
                        <div class="mb-4">
                            <h4 class="text-sm font-semibold text-black dark:text-fg">GitLab</h4>
                            <p class="mt-1 text-[13px] leading-5 text-neutral-500 dark:text-fg-dim">
                                Add this URL in the GitLab project under Settings → Webhooks. Set the Secret token to
                                the Webhook secret token from the source settings, and enable Push events and Merge
                                request events.
                            </p>
                        </div>
                        <x-forms.copy-input label="Webhook URL" :text="$gitlabAppWebhook" />
                    </section>
                </x-application.settings-section>
            @elseif ($resource->git_based())
                {{-- An application without Git (Docker image, Dockerfile) has no repository webhooks. --}}
                <x-application.settings-section id="manual-git-webhooks-section" title="Manual Git webhooks"
                    helper="Manual repository webhooks are only required when a repository is not connected through an official Git App.">
                    <x-empty size="sm" title="Managed by your Git App"
                        description="This application uses an official Git App, so Coolify configures repository webhooks automatically."
                        icon-name="notifications" />
                </x-application.settings-section>
            @endif
        </div>
    @else
        <div class="application-settings-form">
            @include('livewire.project.shared.partials.deploy-webhook')
        </div>
    @endif
</div>
