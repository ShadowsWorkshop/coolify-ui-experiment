<div x-data
    x-init="window.toast = function(message, options = {}) {
        try {
            window.dispatchEvent(new CustomEvent('toast-show', {
                detail: {
                    type: options.type ?? 'default',
                    message,
                    description: options.description ?? '',
                    position: options.position ?? 'bottom-right',
                    html: options.html ?? '',
                    persistent: options.persistent ?? false,
                },
            }));
        } catch (error) {
            console.error('Error showing toast:', error);
        }
    }">
    <template x-teleport="body">
        <ul x-data="{
            toasts: [],
            position: 'bottom-right',
            addToast(event) {
                this.position = event.detail.position || 'bottom-right';

                const toast = {
                    id: `toast-${Math.random().toString(16).slice(2)}`,
                    visible: false,
                    message: event.detail.message,
                    description: event.detail.description,
                    type: event.detail.type,
                    html: event.detail.html ? window.sanitizeHTML(event.detail.html) : '',
                    timeout: null,
                    persistent: event.detail.persistent === true,
                    copied: false,
                    copiedTimeout: null,
                };

                this.toasts.unshift(toast);
                if (this.toasts.length > 4) {
                    const index = this.toasts.findLastIndex(item => !item.persistent);
                    if (index !== -1) {
                        const [removed] = this.toasts.splice(index, 1);
                        clearTimeout(removed.timeout);
                        clearTimeout(removed.copiedTimeout);
                    }
                }

                this.$nextTick(() => {
                    const activeToast = this.toasts.find(item => item.id === toast.id);
                    if (!activeToast) return;

                    activeToast.visible = true;
                    this.scheduleToast(activeToast, 4000);
                });
            },
            scheduleToast(toast, delay = 2000) {
                clearTimeout(toast.timeout);
                if (toast.persistent) return;
                toast.timeout = setTimeout(() => this.removeToast(toast.id), delay);
            },
            pauseToast(toast) {
                clearTimeout(toast.timeout);
            },
            resumeToast(toast) {
                this.scheduleToast(toast);
            },
            async copyToast(toast) {
                await navigator.clipboard.writeText(toast.description);
                toast.copied = true;
                clearTimeout(toast.copiedTimeout);
                toast.copiedTimeout = setTimeout(() => {
                    toast.copied = false;
                }, 2000);
            },
            removeToast(id) {
                const toast = this.toasts.find(item => item.id === id);
                if (!toast) return;

                toast.visible = false;
                clearTimeout(toast.timeout);
                clearTimeout(toast.copiedTimeout);
                setTimeout(() => {
                    this.toasts = this.toasts.filter(item => item.id !== id);
                }, 150);
            },
        }" @toast-show.window="addToast($event)"
            class="fixed z-9999 flex w-[calc(100%-2rem)] gap-2.5 sm:max-w-[26rem]"
            :class="{
                'right-4 top-4 flex-col': position === 'top-right',
                'left-4 top-4 flex-col': position === 'top-left',
                'left-1/2 top-4 -translate-x-1/2 flex-col': position === 'top-center',
                'right-4 bottom-4 flex-col-reverse': position === 'bottom-right',
                'left-4 bottom-4 flex-col-reverse': position === 'bottom-left',
                'left-1/2 bottom-4 -translate-x-1/2 flex-col-reverse': position === 'bottom-center',
            }"
            x-cloak>
            <template x-for="toast in toasts" :key="toast.id">
                {{-- Styled by .ui-toast (docs/ui/foundations.md#toast); the queue logic above is unchanged. --}}
                <li x-show="toast.visible"
                    x-transition:enter="transition ease-out duration-200"
                    x-transition:enter-start="translate-y-2 opacity-0"
                    x-transition:enter-end="translate-y-0 opacity-100"
                    x-transition:leave="transition ease-in duration-150"
                    x-transition:leave-start="translate-y-0 opacity-100"
                    x-transition:leave-end="translate-y-1 opacity-0"
                    @mouseenter="pauseToast(toast)" @mouseleave="resumeToast(toast)"
                    :role="toast.type === 'danger' ? 'alert' : 'status'"
                    :data-tone="({ success: 'success', info: 'info', warning: 'warning', danger: 'error' })[toast.type] ?? 'neutral'"
                    :data-plain="toast.html ? null : ''"
                    class="ui-toast surface-popover toast-card group">
                    <template x-if="!toast.html">
                        <div class="ui-toast-main">
                            <x-ui.icon name="check-circle" x-show="toast.type === 'success'" class="ui-toast-icon" />
                            <x-ui.icon name="info-circle" x-show="toast.type === 'info' || toast.type === 'default'" class="ui-toast-icon" />
                            <x-ui.icon name="alert-triangle" x-show="toast.type === 'warning'" class="ui-toast-icon" />
                            <x-ui.icon name="alert-circle" x-show="toast.type === 'danger'" class="ui-toast-icon" />
                            <div class="min-w-0 flex-1">
                                <p class="ui-toast-title" x-text="toast.message"></p>
                                <div x-show="toast.description" class="ui-toast-description"
                                    x-html="window.sanitizeHTML(toast.description)"></div>
                            </div>
                        </div>
                    </template>

                    <template x-if="toast.html">
                        <div class="w-full" x-html="window.sanitizeHTML(toast.html)"></div>
                    </template>

                    <div class="ui-toast-actions">
                        <x-ui.button variant="ghost" square size="sm" class="ui-toast-copy" label="Copy details"
                            x-show="toast.description && !toast.html" x-on:click="copyToast(toast)"
                            x-bind:aria-label="toast.copied ? 'Copied' : 'Copy details'"
                            x-bind:data-copied="toast.copied ? '' : null">
                            <x-ui.icon name="copy" :size="14" x-show="!toast.copied" />
                            <x-ui.icon name="check" :size="14" x-show="toast.copied" />
                        </x-ui.button>
                        <x-ui.button variant="ghost" square size="sm" label="Dismiss" x-on:click="removeToast(toast.id)">
                            <x-ui.icon name="x" :size="14" />
                        </x-ui.button>
                    </div>
                </li>
            </template>
        </ul>
    </template>
</div>
