<div x-data="{
    popups: {
        sponsorship: true,
        notification: true,
        realtime: false,
    },
    reminders: {
        sponsorship: { compact: false },
        notification: { compact: false },
    },
    reminderCollapseAfter: 10000,
    isDevelopment: {{ isDev() ? 'true' : 'false' }},
    init() {
        this.popups.sponsorship = !this.isDevelopment && this.shouldShowMonthlyPopup('popupSponsorship');
        this.popups.notification = this.shouldShowMonthlyPopup('popupNotification');
        this.popups.realtime = localStorage.getItem('popupRealtime');

        if (this.popups.sponsorship) {
            this.scheduleReminderCollapse('sponsorship');
        }

        if (this.popups.notification) {
            this.scheduleReminderCollapse('notification');
        }

        let checkNumber = 1;
        let checkPusherInterval = null;
        let checkReconnectInterval = null;

        if (!this.popups.realtime) {
            checkPusherInterval = setInterval(() => {
                if (window.Echo) {
                    if (window.Echo.connector.pusher.connection.state === 'connected') {
                        this.popups.realtime = false;
                    } else {
                        checkNumber++;
                        if (checkNumber > 5) {
                            this.popups.realtime = true;
                            console.error(
                                'Coolify could not connect to its real-time service. This will cause unusual problems on the UI if not fixed! Please check the related documentation (https://coolify.io/docs/knowledge-base/cloudflare/tunnels/overview) or get help on Discord (https://coollabs.io/discord).)'
                            );
                        }

                    }
                }
            }, 2000);
        }
    },
    scheduleReminderCollapse(reminder) {
        setTimeout(() => {
            if (reminder === 'sponsorship') {
                this.reminders.sponsorship.compact = true;
            }

            if (reminder === 'notification') {
                this.reminders.notification.compact = true;
            }
        }, this.reminderCollapseAfter);
    },
    shouldShowMonthlyPopup(storageKey) {
        const disabledTimestamp = localStorage.getItem(storageKey);

        // If never disabled, show the popup
        if (!disabledTimestamp || disabledTimestamp === 'false') {
            return true;
        }

        // If disabled timestamp is not a valid number, show the popup
        const disabledTime = parseInt(disabledTimestamp);
        if (isNaN(disabledTime)) {
            return true;
        }

        const now = new Date();
        const disabledDate = new Date(disabledTime);

        {{-- if (this.isDevelopment) {
            // In development: check if 10 seconds have passed
            const timeDifference = now.getTime() - disabledDate.getTime();
            const tenSecondsInMs = 10 * 1000;
            return timeDifference >= tenSecondsInMs;
        } else { --}}
        // In production: check if we're in a different month or year
        const isDifferentMonth = now.getMonth() !== disabledDate.getMonth() ||
            now.getFullYear() !== disabledDate.getFullYear();
        return isDifferentMonth;
        {{-- } --}}
    }
}" x-on:show-sponsorship-reminder.window="popups.sponsorship = true; reminders.sponsorship.compact = false">
    @auth
        <span x-show="popups.realtime === true">
            @if (!isCloud())
                <x-popup>
                    <x-slot:customActions>
                        <div
                            class="relative mx-auto flex w-full max-w-2xl flex-col gap-5 overflow-hidden rounded-2xl border border-red-200 bg-white p-5 shadow-modal sm:p-6 dark:border-red-500/20 dark:bg-surface">
                            <x-ui.button variant="ghost" size="sm" square label="Dismiss real-time connection warning"
                                class="absolute top-3 right-3 rounded-full"
                                x-on:click="bannerVisible=false;disableRealtime()">
                                <x-ui.icon name="x" :size="14" />
                            </x-ui.button>

                            <div class="flex items-start gap-4 pr-8">
                                <div
                                    class="hidden size-12 shrink-0 items-center justify-center rounded-xl border border-red-200 bg-red-50 text-red-600 sm:flex dark:border-red-500/20 dark:bg-red-500/10 dark:text-red-400">
                                    <x-reicon name="alert-triangle" class="size-6" />
                                </div>
                                <div class="min-w-0">
                                    <h2 class="text-[15px]! leading-5! font-semibold! text-black dark:text-fg">
                                        Cannot connect to real-time service
                                    </h2>
                                    <p class="mt-1 text-[12px] leading-5 text-neutral-500 dark:text-fg-dim">
                                        This will cause unusual problems on the UI. Open the
                                        <a class="font-medium text-coollabs underline decoration-coollabs/30 underline-offset-2 transition-colors hover:text-coollabs-100 dark:text-brand-light dark:decoration-brand-light/30 dark:hover:text-brand-light/90"
                                            href="https://coolify.io/docs/knowledge-base/server/firewall"
                                            target="_blank" rel="noopener noreferrer">required ports</a>
                                        or get help on
                                        <a class="font-medium text-coollabs underline decoration-coollabs/30 underline-offset-2 transition-colors hover:text-coollabs-100 dark:text-brand-light dark:decoration-brand-light/30 dark:hover:text-brand-light/90"
                                            href="https://coollabs.io/discord" target="_blank"
                                            rel="noopener noreferrer">Discord</a>.
                                    </p>
                                </div>
                            </div>

                            <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-end">
                                <x-ui.button size="lg" target="_blank"
                                    href="https://coolify.io/docs/knowledge-base/server/firewall"
                                    class="justify-center sm:min-w-28">
                                    View docs
                                </x-ui.button>
                                <x-ui.button variant="danger" size="lg" class="justify-center sm:min-w-40"
                                    x-on:click="bannerVisible=false;disableRealtime()">
                                    Acknowledge &amp; disable
                                </x-ui.button>
                            </div>
                        </div>
                    </x-slot:customActions>
                </x-popup>
            @endif
        </span>
    @endauth
    @if ((isDev() || instanceSettings()->is_sponsorship_popup_enabled) && ! isCloud())
        <span x-show="popups.sponsorship">
            <x-popup>
                <x-slot:customActions>
                    <div class="relative mx-auto flex w-full flex-col overflow-hidden rounded-2xl border border-neutral-200 bg-white shadow-modal transition-all duration-300 dark:border-white/[0.1] dark:bg-surface"
                        x-on:show-sponsorship-reminder.window="bannerVisible = true"
                        :class="reminders.sponsorship.compact ? 'max-w-sm gap-3 p-4' : 'max-w-2xl gap-5 p-5 sm:p-6'">
                        <x-ui.button variant="ghost" size="sm" square label="Dismiss sponsorship reminder"
                            class="absolute top-3 right-3 rounded-full"
                            x-on:click="bannerVisible=false;disableSponsorship()">
                            <x-ui.icon name="x" :size="14" />
                        </x-ui.button>

                        <div class="flex items-start gap-4 pr-8">
                            <div x-show="!reminders.sponsorship.compact" x-transition.opacity
                                class="hidden size-12 shrink-0 items-center justify-center rounded-xl border border-neutral-200 bg-neutral-50 sm:flex dark:border-white/[0.08] dark:bg-white/[0.02]">
                                <img src="{{ asset('heart.png') }}" alt="" class="size-9">
                            </div>
                            <div class="min-w-0">
                                <h2 class="text-[15px]! leading-5! font-semibold! text-black dark:text-fg">
                                    Love Coolify? Support our work.
                                </h2>
                                <p x-show="!reminders.sponsorship.compact" x-transition.opacity
                                    class="mt-1 text-[12px] leading-5 text-neutral-500 dark:text-fg-dim">
                                    Coolify is profitable thanks to <span
                                        class="font-semibold text-coollabs dark:text-brand-light">you</span>. Your support
                                    helps us build more features and keep improving the project.
                                </p>
                            </div>
                        </div>

                        <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
                            <x-ui.button variant="primary" size="lg" target="_blank" href="https://github.com/sponsors/coollabsio"
                                class="justify-center sm:flex-1">
                                GitHub Sponsors
                            </x-ui.button>
                            <x-ui.button size="lg" x-show="!reminders.sponsorship.compact" x-transition.opacity target="_blank"
                                href="https://opencollective.com/coollabsio/donate?interval=month&amount=10&name=&legalName=&email="
                                class="justify-center sm:flex-1">
                                Open Collective
                            </x-ui.button>
                            <x-ui.button size="lg" x-show="!reminders.sponsorship.compact" x-transition.opacity
                                href="https://donate.stripe.com/8x2bJ104ifmB9kB45u38402" target="_blank"
                                class="justify-center sm:flex-1">
                                Stripe
                            </x-ui.button>
                            <x-ui.button variant="ghost" size="lg" x-show="!reminders.sponsorship.compact" x-transition.opacity
                                class="px-2 text-[12px] sm:shrink-0"
                                x-on:click="bannerVisible=false;disableSponsorship()">
                                Maybe next time
                            </x-ui.button>
                        </div>
                    </div>
                </x-slot:customActions>
            </x-popup>
        </span>
    @endif
    @if (request()->query->get('cancelled'))
        <x-ui.notice variant="bar" tone="error">
            <div class="flex items-center gap-2">
                <x-ui.icon name="alert-circle" :size="20" class="text-red-500" />
                <span><span class="font-bold text-red-600 dark:text-red-500">Subscription Error.</span> Something went wrong. Please try
                    again or <a class="underline font-medium text-black dark:text-white"
                        href="{{ config('constants.urls.contact') }}" target="_blank">contact support</a>.</span>
            </div>
        </x-ui.notice>
    @endif
    @if (request()->query->get('success'))
        <span x-init="$nextTick(() => window.toast('Welcome onboard!', {
            type: 'success',
            description: 'Your subscription has been activated. It could take a few seconds before it is fully active.',
            persistent: true,
        }))"></span>
    @endif
    @if (currentTeam()->subscriptionPastOverDue())
        <x-ui.notice variant="bar" tone="error" :closable="false">
            <div><span class="font-bold text-red-600 dark:text-red-500">WARNING:</span> Your subscription is in over-due. If your
                latest
                payment is not paid within a week, all automations <span class="font-bold text-red-600 dark:text-red-500">will
                    be deactivated</span>. Visit <a href="{{ route('subscription.show') }}" {{ wireNavigate() }}
                    class="underline font-medium text-black dark:text-white">/subscription</a> to check your subscription status or pay
                your
                invoice (or check your email for the invoice).
            </div>
        </x-ui.notice>
    @endif
    @if (currentTeam()->serverOverflow())
        <x-ui.notice variant="bar" tone="error" :closable="false">
            <div><span class="font-bold text-red-600 dark:text-red-500">WARNING:</span> The number of active servers exceeds the limit
                covered by your payment. If not resolved, some of your servers <span class="font-bold text-red-600 dark:text-red-500">will
                    be deactivated</span>. Visit <a href="{{ route('subscription.show') }}" {{ wireNavigate() }}
                    class="underline font-medium text-black dark:text-white">/subscription</a> to update your subscription or remove some
                servers.
            </div>
        </x-ui.notice>
    @endif
    @if (!currentTeam()->isAnyNotificationEnabled())
        <span x-show="popups.notification">
            <x-popup>
                <x-slot:customActions>
                    <div class="relative mx-auto flex w-full flex-col overflow-hidden rounded-2xl border border-neutral-200 bg-white shadow-modal transition-all duration-300 dark:border-white/[0.1] dark:bg-surface"
                        :class="reminders.notification.compact ? 'max-w-sm gap-3 p-4' : 'max-w-2xl gap-5 p-5 sm:p-6'">
                        <x-ui.button variant="ghost" size="sm" square label="Dismiss notifications reminder"
                            class="absolute top-3 right-3 rounded-full"
                            x-on:click="bannerVisible=false;disableNotification()">
                            <x-ui.icon name="x" :size="14" />
                        </x-ui.button>

                        <div class="flex items-start gap-4 pr-8">
                            <div x-show="!reminders.notification.compact" x-transition.opacity
                                class="hidden size-12 shrink-0 items-center justify-center rounded-xl border border-amber-200 bg-amber-50 text-amber-700 sm:flex dark:border-warning/20 dark:bg-warning/10 dark:text-warning">
                                <x-reicon name="alert-triangle" class="size-6" />
                            </div>
                            <div class="min-w-0">
                                <h2 class="text-[15px]! leading-5! font-semibold! text-black dark:text-fg">
                                    No notifications enabled
                                </h2>
                                <p x-show="!reminders.notification.compact" x-transition.opacity
                                    class="mt-1 text-[12px] leading-5 text-neutral-500 dark:text-fg-dim">
                                    Enable at least one notification channel so you receive important alerts.
                                    Visit
                                    <a href="{{ route('notifications.email') }}" {{ wireNavigate() }}
                                        class="font-medium text-coollabs underline decoration-coollabs/30 underline-offset-2 transition-colors hover:text-coollabs-100 dark:text-brand-light dark:decoration-brand-light/30 dark:hover:text-brand-light/90">notifications</a>
                                    to get started.
                                </p>
                            </div>
                        </div>

                        <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-end">
                            <x-ui.button size="lg" :href="route('notifications.email')" :wire:navigate="wireNavigate() !== ''"
                                class="justify-center sm:min-w-28">
                                Open notifications
                            </x-ui.button>
                            <x-ui.button size="lg" x-show="!reminders.notification.compact" x-transition.opacity
                                class="justify-center sm:min-w-32"
                                x-on:click="bannerVisible=false;disableNotification()">
                                Accept and close
                            </x-ui.button>
                        </div>
                    </div>
                </x-slot:customActions>
            </x-popup>
        </span>
    @endif
    <script>
        function disableSponsorship() {
            // Store current timestamp instead of just 'false'
            localStorage.setItem('popupSponsorship', Date.now().toString());
        }

        function disableNotification() {
            // Store current timestamp instead of just 'false'
            localStorage.setItem('popupNotification', Date.now().toString());
        }

        function disableRealtime() {
            localStorage.setItem('popupRealtime', 'disabled');
        }
    </script>
</div>
