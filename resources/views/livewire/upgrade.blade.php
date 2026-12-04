<div @if ($sidebarCard) @elseif ($isUpgradeAvailable) title="New version available" @else title="No upgrade available" @endif
    x-init="$wire.checkUpdate" x-data="upgradeModal({
        currentVersion: @js($currentVersion),
        latestVersion: @js($latestVersion),
        devMode: @js($devMode)
    })">
    @if ($isUpgradeAvailable)
        <div :class="{ 'z-40': modalOpen }" class="relative w-auto h-auto">
            @if ($fullButton)
                <x-forms.button type="button" @click="modalOpen=true" x-show="!showProgress" x-cloak isHighlighted>
                    Upgrade now
                </x-forms.button>
                <x-forms.button type="button" @click="modalOpen=true" x-show="showProgress" x-cloak isHighlighted>
                    Updating…
                </x-forms.button>
            @elseif ($sidebarCard)
                {{-- Sidebar update card. Dismiss hides it until the next version (Settings > Updates still upgrades). --}}
                <div x-init="$store.coolifyUpdate.set(@js($latestVersion))">
                    <button type="button" x-show="collapsed" x-cloak @click="modalOpen=true"
                        title="Update available: {{ $latestVersion }}" aria-label="Update available"
                        class="menu-item relative w-8 shrink-0 justify-center px-0">
                        <x-reicon name="server-update" class="menu-item-icon" />
                        <span class="absolute right-1 top-1 size-1.5 rounded-full bg-coollabs dark:bg-brand-light"></span>
                    </button>
                    <div x-show="!collapsed && (!$store.coolifyUpdate.dismissed || showProgress)" x-cloak x-transition:leave.opacity.duration.150ms
                        class="sidebar-update-card mb-1">
                        @include('livewire.upgrade-sidebar-card')
                    </div>
                </div>
            @else
            <x-ui.button variant="none" tooltip="Upgrade in progress" label="Upgrade in progress"
                x-on:click="modalOpen=true" x-show="showProgress" x-cloak class="cursor-pointer rounded-full">
                <x-ui.badge variant="tag" tone="accent">Updating</x-ui.badge>
            </x-ui.button>
            <x-ui.button variant="none" tooltip="Update available" label="Update available"
                x-on:click="modalOpen=true" x-show="!showProgress" x-cloak class="cursor-pointer rounded-full">
                <x-ui.badge variant="tag" tone="accent">Update available</x-ui.badge>
            </x-ui.button>
            @endif
            <x-ui.dialog.panel show="modalOpen" id="upgrade-dialog" size="auto" :close-on-escape="false"
                :close-on-backdrop="false" :close-button="false" :autofocus="false"
                panel-class="w-full lg:min-w-[36rem] lg:max-w-2xl">
                <x-slot:header>
                    <h3 id="upgrade-dialog-title" class="ui-dialog-title truncate"
                        x-text="upgradeComplete ? 'Upgrade complete' : (showProgress ? 'Upgrading…' : 'Upgrade available')">
                    </h3>
                    <p class="mt-0.5 text-[12px] leading-4"
                        style="color: var(--coollabs-subtle)">
                        {{ $currentVersion }} <span class="mx-0.5">&rarr;</span>
                        {{ $latestVersion }}
                    </p>
                    <p class="mt-0.5 text-[12px] leading-4"
                        style="color: var(--coollabs-subtle)">
                        {{ $updateChannel === 'custom' ? 'Custom image' : ucfirst($updateChannel) . ' channel' }}
                        <span class="mx-0.5">&middot;</span>
                        <a href="{{ route('settings.updates') }}" {{ wireNavigate() }}
                            @click="modalOpen=false"
                            class="font-medium text-coollabs underline decoration-coollabs/30 underline-offset-2 hover:decoration-coollabs dark:text-brand-light dark:decoration-brand-light/30 dark:hover:decoration-brand-light">Change
                            channel</a>
                    </p>
                </x-slot:header>
                <x-slot:actions>
                    <x-ui.button variant="ghost" square size="sm" label="Close" x-show="!showProgress || upgradeError"
                        x-on:click="upgradeError ? closeErrorModal() : modalOpen=false">
                        <x-reicon name="x" class="size-4" />
                    </x-ui.button>
                </x-slot:actions>
                {{-- Progress View --}}
                <template x-if="showProgress">
                    <div class="flex flex-col gap-4">
                        <x-upgrade-progress />

                        <div class="flex items-center justify-center gap-1.5 text-[12px]"
                            style="color: var(--coollabs-subtle)">
                            <span>Elapsed time</span>
                            <span class="font-mono text-neutral-700 dark:text-fg"
                                x-text="formatElapsedTime()"></span>
                        </div>

                        <div
                            class="flex items-center gap-2.5 rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2.5 dark:border-white/[0.08] dark:bg-white/[0.015]">
                            <template x-if="!upgradeComplete && !upgradeError">
                                <x-ui.progress variant="spinner" class="shrink-0" />
                            </template>
                            <template x-if="upgradeComplete">
                                <x-reicon name="check-circle"
                                    class="size-4 shrink-0 text-emerald-600 dark:text-emerald-400" />
                            </template>
                            <template x-if="upgradeError">
                                <x-reicon name="alert-circle"
                                    class="size-4 shrink-0 text-red-600 dark:text-red-400" />
                            </template>
                            <span x-text="currentStatus"
                                class="min-w-0 text-[13px] leading-5 text-neutral-700 dark:text-fg"></span>
                        </div>

                        <template x-if="upgradeComplete">
                            <div class="flex flex-col items-center gap-3">
                                <p class="text-[12px]" style="color: var(--coollabs-subtle)">
                                    Reloading in
                                    <span x-text="successCountdown"
                                        class="font-semibold text-coollabs dark:text-brand-light"></span>
                                    seconds…
                                </p>
                                <p class="text-center text-[11px] leading-4"
                                    style="color: var(--coollabs-subtle)">
                                    If the page does not reload automatically, reload it manually.
                                </p>
                                <x-forms.button @click="reloadNow()" type="button" isHighlighted>
                                    Reload now
                                </x-forms.button>
                            </div>
                        </template>

                        <template x-if="upgradeError">
                            <div class="flex flex-col gap-3">
                                <p class="text-[12px] leading-5" style="color: var(--coollabs-subtle)">
                                    Check the logs on the server at
                                    <span class="font-mono text-neutral-700 dark:text-fg">/data/coolify/source/upgrade*</span>.
                                </p>
                                <div
                                    class="flex flex-wrap justify-end gap-2 border-t border-neutral-200 pt-4 dark:border-white/[0.08]">
                                    <x-forms.button @click="closeErrorModal()" type="button">
                                        Close
                                    </x-forms.button>
                                </div>
                            </div>
                        </template>
                    </div>
                </template>

                {{-- Confirmation View --}}
                <template x-if="!showProgress">
                    <div class="flex flex-col gap-4">
                        <x-callout type="warning" title="Caution">
                            <p>Any deployments running during the update process will fail.</p>
                        </x-callout>

                        <p class="text-[12px] leading-5" style="color: var(--coollabs-subtle)">
                            If something goes wrong, check the
                            <a class="font-medium text-coollabs underline decoration-coollabs/30 underline-offset-2 hover:decoration-coollabs dark:text-brand-light dark:decoration-brand-light/30 dark:hover:decoration-brand-light"
                                href="https://coolify.io/docs/upgrade" target="_blank"
                                rel="noopener noreferrer">upgrade guide</a>
                            or the logs on the server at
                            <span class="font-mono text-neutral-700 dark:text-fg">/data/coolify/source/upgrade*</span>.
                        </p>

                        <div
                            class="flex flex-wrap items-center justify-end gap-2 border-t border-neutral-200 pt-4 dark:border-white/[0.08]">
                            <template x-if="devMode">
                                <x-forms.button @click="simulateUpgrade" type="button">
                                    Simulate
                                </x-forms.button>
                            </template>
                            <x-forms.button @click="confirmed" isHighlighted type="button">
                                Upgrade now
                            </x-forms.button>
                        </div>
                    </div>
                </template>
            </x-ui.dialog.panel>
        </div>
    @elseif ($fullButton)
        <p class="text-sm text-neutral-600 dark:text-fg-dim">Coolify is up to date.</p>
    @endif
</div>

<script>
    document.addEventListener('alpine:init', () => {
        Alpine.data('upgradeModal', (config) => ({
            modalOpen: false,
            showProgress: false,
            currentStatus: '',
            checkHealthInterval: null,
            checkUpgradeStatusInterval: null,
            elapsedInterval: null,
            healthCheckAttempts: 0,
            healthProbePending: false,
            healthTimeouts: 0,
            statusRequestPending: false,
            livewireFailures: 0,
            startTime: null,
            elapsedTime: 0,
            currentStep: 0,
            upgradeComplete: false,
            upgradeError: false,
            successCountdown: 3,
            currentVersion: config.currentVersion || '',
            latestVersion: config.latestVersion || '',
            serviceDown: false,
            instanceWentDown: false,
            devMode: config.devMode || false,
            simulationInterval: null,

            simulateUpgrade() {
                if (!this.devMode) return;

                this.showProgress = true;
                this.currentStep = 1;
                this.currentStatus = '[DEV] Starting simulated upgrade...';
                this.startTimer();
                this.upgradeComplete = false;
                this.upgradeError = false;

                const steps = [
                    { step: 1, status: '[DEV] Preparing upgrade environment...' },
                    { step: 2, status: '[DEV] Pulling helper image...' },
                    { step: 3, status: '[DEV] Pulling Coolify image...' },
                    { step: 4, status: '[DEV] Restarting services...' },
                ];

                let stepIndex = 0;
                this.simulationInterval = setInterval(() => {
                    if (stepIndex < steps.length) {
                        this.currentStep = steps[stepIndex].step;
                        this.currentStatus = steps[stepIndex].status;
                        stepIndex++;
                    } else {
                        clearInterval(this.simulationInterval);
                        this.simulationInterval = null;
                        this.showSuccess();
                    }
                }, 2000);
            },

            confirmed() {
                this.showProgress = true;
                this.currentStep = 1;
                this.currentStatus = 'Starting upgrade...';
                this.startTimer();
                // Coolify restarts during the upgrade, so do not show failed Livewire requests as error pages.
                window.coolifyUpgradeInProgress = true;
                // Trigger server-side upgrade script via Livewire
                this.$wire.$call('upgrade');
                // Start client-side status polling
                this.upgrade();
                // Prevent accidental navigation during upgrade
                this.beforeUnloadHandler = (event) => {
                    event.preventDefault();
                    event.returnValue = '';
                };
                window.addEventListener('beforeunload', this.beforeUnloadHandler);
            },

            startTimer() {
                this.startTime = Date.now();
                this.elapsedInterval = setInterval(() => {
                    this.elapsedTime = Math.floor((Date.now() - this.startTime) / 1000);
                }, 1000);
            },

            formatElapsedTime() {
                const minutes = Math.floor(this.elapsedTime / 60);
                const seconds = this.elapsedTime % 60;
                return `${minutes}:${seconds.toString().padStart(2, '0')}`;
            },

            // Livewire never settles a $wire call when its request fails, and a request to a removed
            // container can hang. Time out both so the progress view does not freeze.
            withTimeout(promise, ms) {
                return Promise.race([
                    promise,
                    new Promise((_, reject) => setTimeout(() => reject(new Error('Request timed out')), ms)),
                ]);
            },

            fetchUpgradeStatus() {
                return this.withTimeout(this.$wire.getUpgradeStatus(), 15000);
            },

            mapStepToUI(apiStep) {
                // Map backend steps (1-6) to UI steps (1-4)
                // Backend: 1=config, 2=env, 3=pull, 4=stop, 5=start, 6=complete
                // UI: 1=prepare, 2=pull images, 3=pull coolify, 4=restart
                if (apiStep <= 2) return 1;
                if (apiStep === 3) return 2;
                if (apiStep <= 5) return 3;
                return 4;
            },

            startHealthWatch() {
                if (this.checkHealthInterval) {
                    return;
                }
                this.checkHealthInterval = setInterval(() => {
                    this.probeHealth();
                }, 2000);
            },

            async probeHealth() {
                if (this.healthProbePending) {
                    return;
                }
                this.healthProbePending = true;
                try {
                    await this.runHealthProbe();
                } finally {
                    this.healthProbePending = false;
                }
            },

            async runHealthProbe() {
                if (this.upgradeComplete || this.upgradeError) {
                    return;
                }
                this.healthCheckAttempts++;
                const elapsedMinutes = Math.floor((Date.now() - this.startTime) / 60000);

                try {
                    const response = await fetch('/api/health', {
                        cache: 'no-store',
                        signal: AbortSignal.timeout(10000),
                    });
                    this.healthTimeouts = 0;
                    if (!response.ok) {
                        this.instanceWentDown = true;
                        this.currentStep = 4;
                        this.currentStatus = this.getReviveStatusMessage(elapsedMinutes, this.healthCheckAttempts);
                        return;
                    }
                    if (!this.instanceWentDown && this.currentStep < 4) {
                        return;
                    }

                    let data;
                    try {
                        data = await this.fetchUpgradeStatus();
                    } catch (error) {
                        if (this.instanceWentDown) {
                            this.showSuccess();
                            return;
                        }
                        throw error;
                    }
                    if (!data) {
                        if (this.instanceWentDown) {
                            // The upgraded instance can no longer return data for the old Livewire component.
                            // A healthy response after observed downtime confirms that the restart completed.
                            this.showSuccess();
                        } else {
                            this.currentStatus = this.getReviveStatusMessage(elapsedMinutes, this.healthCheckAttempts);
                        }
                        return;
                    }
                    if (data.status === 'complete') {
                        this.showSuccess();
                    } else if (data.status === 'error') {
                        this.showError(data.message);
                    } else if (data.status === 'none' && this.instanceWentDown) {
                        // Older target releases cannot report the new upgrade status.
                        // A failed health probe followed by a healthy response proves the restart completed.
                        this.showSuccess();
                    } else {
                        this.currentStatus = data.message ?? this.getReviveStatusMessage(elapsedMinutes, this.healthCheckAttempts);
                    }
                } catch (error) {
                    // A busy server can answer slowly, so one timeout does not prove that it is down.
                    if (error?.name === 'TimeoutError' && ++this.healthTimeouts < 2) {
                        return;
                    }
                    console.error('Health check failed:', error);
                    this.instanceWentDown = true;
                    this.currentStep = 4;
                    this.currentStatus = this.getReviveStatusMessage(elapsedMinutes, this.healthCheckAttempts);
                }
            },

            getReviveStatusMessage(elapsedMinutes, attempts) {
                if (elapsedMinutes === 0) {
                    return `Waiting for Coolify to come back online... (attempt ${attempts})`;
                } else if (elapsedMinutes < 2) {
                    return `Waiting for Coolify to come back online... (${elapsedMinutes} minute${elapsedMinutes !== 1 ? 's' : ''} elapsed)`;
                } else if (elapsedMinutes < 5) {
                    return `Update in progress, this may take several minutes... (${elapsedMinutes} minutes elapsed)`;
                } else if (elapsedMinutes < 10) {
                    return `Large updates can take 10+ minutes. Please be patient... (${elapsedMinutes} minutes elapsed)`;
                } else {
                    return `Still updating. If this takes longer than 15 minutes, please check server logs... (${elapsedMinutes} minutes elapsed)`;
                }
            },

            revive() {
                this.currentStep = 4;
                console.log('Checking server\'s health...');
                this.startHealthWatch();
            },

            showSuccess() {
                if (this.upgradeComplete) {
                    return;
                }
                if (this.checkHealthInterval) {
                    clearInterval(this.checkHealthInterval);
                    this.checkHealthInterval = null;
                }
                if (this.checkUpgradeStatusInterval) {
                    clearInterval(this.checkUpgradeStatusInterval);
                    this.checkUpgradeStatusInterval = null;
                }
                if (this.elapsedInterval) {
                    clearInterval(this.elapsedInterval);
                    this.elapsedInterval = null;
                }
                // Remove beforeunload handler now that upgrade is complete
                if (this.beforeUnloadHandler) {
                    window.removeEventListener('beforeunload', this.beforeUnloadHandler);
                    this.beforeUnloadHandler = null;
                }

                this.upgradeComplete = true;
                this.currentStep = 5;
                this.currentStatus = `Successfully upgraded to ${this.latestVersion}`;
                this.successCountdown = 3;

                const countdownInterval = setInterval(() => {
                    this.successCountdown--;
                    if (this.successCountdown <= 0) {
                        clearInterval(countdownInterval);
                        window.location.reload();
                    }
                }, 1000);
            },

            reloadNow() {
                window.location.reload();
            },

            showError(message) {
                // Stop all intervals
                if (this.checkHealthInterval) {
                    clearInterval(this.checkHealthInterval);
                    this.checkHealthInterval = null;
                }
                if (this.checkUpgradeStatusInterval) {
                    clearInterval(this.checkUpgradeStatusInterval);
                    this.checkUpgradeStatusInterval = null;
                }
                if (this.elapsedInterval) {
                    clearInterval(this.elapsedInterval);
                    this.elapsedInterval = null;
                }
                // Remove beforeunload handler so user can close modal
                if (this.beforeUnloadHandler) {
                    window.removeEventListener('beforeunload', this.beforeUnloadHandler);
                    this.beforeUnloadHandler = null;
                }

                window.coolifyUpgradeInProgress = false;
                this.upgradeError = true;
                this.currentStatus = `Error: ${message}`;
            },

            closeErrorModal() {
                this.modalOpen = false;
                this.showProgress = false;
                this.upgradeError = false;
                this.currentStatus = '';
                this.currentStep = 0;
            },

            upgrade() {
                if (this.checkUpgradeStatusInterval) return true;
                this.currentStep = 1;
                this.currentStatus = 'Starting upgrade...';
                this.serviceDown = false;
                this.instanceWentDown = false;
                this.livewireFailures = 0;
                this.healthTimeouts = 0;
                this.startHealthWatch();

                // Poll upgrade status via Livewire
                this.checkUpgradeStatusInterval = setInterval(async () => {
                    if (this.statusRequestPending) {
                        return;
                    }
                    this.statusRequestPending = true;
                    try {
                        const data = await this.fetchUpgradeStatus();
                        this.livewireFailures = 0;
                        if (data.status === 'in_progress') {
                            this.currentStep = this.mapStepToUI(data.step);
                            this.currentStatus = data.message;
                        } else if (data.status === 'complete') {
                            this.showSuccess();
                        } else if (data.status === 'error') {
                            this.showError(data.message);
                        } else if (data.status === 'none' && this.instanceWentDown) {
                            this.revive();
                            await this.probeHealth();
                        }
                    } catch (error) {
                        if (this.upgradeComplete || this.upgradeError) {
                            return;
                        }
                        this.livewireFailures++;
                        if (this.livewireFailures < 3) {
                            this.currentStatus = 'Reconnecting. This is expected during an upgrade...';
                            return;
                        }
                        // Repeated Livewire failures usually mean the instance is restarting
                        console.log('Livewire unavailable, switching to health check mode');
                        if (!this.serviceDown) {
                            this.serviceDown = true;
                            this.instanceWentDown = true;
                            this.currentStep = 4;
                            this.currentStatus = 'Coolify is restarting with the new version...';
                            if (this.checkUpgradeStatusInterval) {
                                clearInterval(this.checkUpgradeStatusInterval);
                                this.checkUpgradeStatusInterval = null;
                            }
                            this.revive();
                        }
                    } finally {
                        this.statusRequestPending = false;
                    }
                }, 2000);
            }
        }))
    })
</script>
