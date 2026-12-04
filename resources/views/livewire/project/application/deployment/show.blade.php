<div>
    <x-slot:title>
        {{ data_get_str($application, 'name')->limit(10) }} > Deployment | Coolify
    </x-slot>
    <livewire:project.shared.configuration-checker :resource="$application" />
    <livewire:project.application.heading :application="$application" wire:key="application-heading-deployment-show" />

    @php
        $deployment = $application_deployment_queue;
        $status = (string) $deployment->status;
        $blocked = $deployment->isImageScanBlocked();
        [$stateLabel, $stateTone, $stateIcon] = match (true) {
            $blocked => ['Blocked', 'error', 'shield-alert'],
            $status === 'finished' => ['Success', 'success', 'check-circle'],
            $status === 'failed' => ['Failed', 'error', 'alert-circle'],
            $status === 'in_progress' => ['In progress', 'warning', null],
            $status === 'queued' => ['Queued', 'neutral', 'time-back'],
            $status === 'cancelled-by-user' => ['Cancelled', 'neutral', 'stop-circle'],
            default => [Str::headline($status), 'neutral', 'info-circle'],
        };
        // The state mark of the run, as the marks of its steps (Timing and Logs).
        [$stateMark, $stateFill] = match (true) {
            $blocked => ['blocked', 1],
            $status === 'finished' => ['done', 1],
            $status === 'failed' => ['failed', 1],
            $status === 'in_progress' => ['running', 0.5],
            $status === 'cancelled-by-user' => ['cancelled', 0.5],
            default => ['waiting', 0],
        };
        $pullRequestId = (int) $deployment->pull_request_id;
        $trigger = match (true) {
            (bool) $deployment->is_webhook && $pullRequestId > 0 => 'Webhook · PR #'.$pullRequestId,
            (bool) $deployment->is_webhook => 'Webhook',
            $pullRequestId > 0 => 'Pull request #'.$pullRequestId,
            (bool) $deployment->rollback => 'Rollback',
            (bool) $deployment->is_mcp => 'MCP',
            (bool) $deployment->is_api => 'API',
            default => 'Manual',
        };
        $commit = (string) $deployment->commit;
        $isSha = (bool) preg_match('/^[0-9a-f]{7,40}$/i', $commit);
        $commitUrl = $isSha ? $application->gitCommitLink($commit) : null;
        $message = $deployment->commitMessage() ? trim(Str::before($deployment->commitMessage(), "\n")) : null;
        $isImage = $application->build_pack === 'dockerimage';
        $image = $isImage
            ? $application->docker_registry_image_name.':'.($deployment->docker_registry_image_tag ?: ($application->docker_registry_image_tag ?: 'latest'))
            : null;
        $title = $message ? Str::limit($message, 240) : 'Deployment #'.$neighbours['number'];
        $serverName = $deployment->server_name ?: data_get($application, 'destination.server.name', '-');
        $server = data_get($application, 'destination.server');
        $running = in_array($status, ['queued', 'in_progress'], true);
        // "45s", "2m 05s", "1h 02m": as the step rows and the Deployments list.
        $span = function ($from, $to): ?string {
            if (! $from || ! $to) {
                return null;
            }
            $seconds = max(0, (int) \Carbon\Carbon::parse($from)->diffInSeconds(\Carbon\Carbon::parse($to), true));

            return match (true) {
                $seconds < 60 => $seconds.'s',
                $seconds < 3600 => intdiv($seconds, 60).'m '.str_pad((string) ($seconds % 60), 2, '0', STR_PAD_LEFT).'s',
                default => intdiv($seconds, 3600).'h '.str_pad((string) intdiv($seconds % 3600, 60), 2, '0', STR_PAD_LEFT).'m',
            };
        };
        $took = match ($status) {
            'queued' => null,
            'in_progress' => $span($deployment->created_at, now()),
            default => $span($deployment->created_at, $deployment->finished_at),
        };
        $base = route('project.application.deployment.index', [
            'project_uuid' => $application->environment->project->uuid,
            'environment_uuid' => $application->environment->uuid,
            'application_uuid' => $application->uuid,
        ]);
        $steps = $run['steps'];
        $failedStep = collect($steps)->firstWhere('key', $run['failedStep']);
        $total = max(1, (int) $run['total']);
        // A time in ms: "850ms" under a second, "2.5s" under a minute, "1m 5.5s" from a minute.
        $fmt = function (?int $ms): string {
            if ($ms === null) {
                return '';
            }
            $seconds = fn (float $value) => rtrim(rtrim(number_format($value, 1, '.', ''), '0'), '.').'s';

            return match (true) {
                $ms < 1000 => $ms.'ms',
                $ms < 60000 => $seconds($ms / 1000),
                default => intdiv($ms, 60000).'m '.$seconds(($ms % 60000) / 1000),
            };
        };
        // Lines of each step, in log order.
        $stepLines = [];
        foreach ($lines as $index => $line) {
            $stepLines[$run['lineSteps'][$index] ?? 'prepare'][$index] = $line;
        }
        $stepState = fn (array $step) => match ($step['state']) {
            'failed' => $step['key'] === 'scan' && $blocked ? 'Blocked' : 'Failed',
            'running' => 'Running',
            'cancelled' => 'Cancelled',
            'waiting' => 'Waiting',
            'skipped' => 'Skipped',
            'notrun' => 'Not run',
            default => 'Done',
        };
        $doneSteps = collect($steps)->where('state', 'done')->count();
        $imageScanGate = $this->imageScanGate;
    @endphp

    <section class="application-settings-workspace mt-4 w-full max-w-none lg:mt-0">
        <div class="grid min-w-0 gap-8 xl:grid-cols-[210px_minmax(0,1fr)] xl:gap-8">
            <x-application.configuration-sidebar :application="$application"
                current-route="project.application.deployment.show" />

            <div class="flex min-w-0 flex-col gap-4" @if ($isKeepAliveOn) wire:poll.2000ms="polling" @endif
                wire:key="deployment-{{ $deployment_uuid }}" data-live="{{ $isKeepAliveOn ? '1' : '0' }}"
                {{-- The x-data text must not change between polls: Livewire would start the component again (search,
                     follow and open steps lost). Values that change are read from data attributes. --}}
                x-data="{
        fullscreen: @entangle('fullscreen'),
        alwaysScroll: false,
        followManuallyDisabled: false,
        rafId: null,
        scrollTimeout: null,
        scrollDebounce: null,
        isScrolling: false,
        destroyed: false,
        morphUpdatedCleanup: null,
        deploymentFinishedCleanup: null,
        lastTouchY: 0,
        showTimestamps: false,
        searchQuery: '',
        matchCount: 0,
        openSteps: {},
        stepMatches: {},
        // steps: a row per step that opens to its lines; raw: every line, as the deployment wrote it.
        view: localStorage.getItem('coolify.deployment-log-view') === 'raw' ? 'raw' : 'steps',
        stepsTick: 0,
        commitCleanup: null,
        deploymentId: '{{ $deployment_uuid }}',
        isLive() {
            return this.$root.dataset.live === '1';
        },
        makeFullscreen() {
            this.fullscreen = !this.fullscreen;
        },
        downloadingAll: false,
        downloadAll() {
            this.downloadingAll = true;
            this.$wire.downloadAllLogs().then(logs => {
                if (!logs) return;
                const blob = new Blob([logs], { type: 'text/plain' });
                const url = URL.createObjectURL(blob);
                const a = document.createElement('a');
                a.href = url;
                const timestamp = new Date().toISOString().slice(0, 19).replace(/[T:]/g, '-');
                a.download = 'deployment-' + this.deploymentId + '-all-logs-' + timestamp + '.txt';
                a.click();
                URL.revokeObjectURL(url);
                Livewire.dispatch('success', ['All logs downloaded.']);
            }).finally(() => { this.downloadingAll = false; });
        },
        stepState(key) {
            void this.stepsTick;
            return this.$root.querySelector(`[data-step='${key}']`)?.dataset.stepState;
        },
        isOpen(key) {
            // Read after every poll: a morph drops the attributes Alpine set, the bindings set them again.
            void this.stepsTick;
            if (this.searchQuery.trim()) return (this.stepMatches[key] ?? 0) > 0;
            if (key in this.openSteps) return this.openSteps[key];
            return ['running', 'failed'].includes(this.stepState(key));
        },
        toggleStep(key) {
            this.openSteps[key] = !this.isOpen(key);
        },
        // A step of the timeline: show the steps, open it and scroll its row to the top of the log.
        openStep(key) {
            this.view = 'steps';
            this.openSteps[key] = true;
            this.disableFollow();
            this.followManuallyDisabled = true;
            this.$nextTick(() => {
                const head = this.$root.querySelector(`[data-step='${key}'] .dep-step-head`);
                const container = this.$root.querySelector('#logsContainer');
                if (!head || !container) return;
                container.scrollTop += head.getBoundingClientRect().top - container.getBoundingClientRect().top;
                container.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
            });
        },
        // Show a log line: stop following, clear a search that hides it, scroll it to the top and flash it.
        jumpTo(index) {
            const find = () => this.$root.querySelector(`#logs [data-line-index='${index}']`);
            if (find()?.classList.contains('hidden')) this.searchQuery = '';
            const step = find()?.closest('[data-step]')?.dataset.step;
            if (step) this.openSteps[step] = true;
            this.disableFollow();
            this.followManuallyDisabled = true;
            this.$nextTick(() => {
                const line = find();
                const container = this.$root.querySelector('#logsContainer');
                if (!line || !container) return;
                // Below the sticky axis and step row (both hidden in raw logs).
                const sticky = (line.closest('[data-step]')?.querySelector('.dep-step-head')?.offsetHeight ?? 0);
                container.scrollTop += line.getBoundingClientRect().top - container.getBoundingClientRect().top - sticky - 8;
                container.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
                line.classList.remove('dep-log-flash');
                void line.offsetWidth;
                line.classList.add('dep-log-flash');
            });
        },
        showError() {
            // The first error of the failed step (build tools also write normal output to stderr in earlier steps).
            const line = this.$root.querySelector(`#logs [data-step-state='failed'] [data-log-error]`)
                ?? this.$root.querySelector('#logs [data-log-error]');
            if (line) this.jumpTo(line.dataset.lineIndex);
        },
        scrollToBottom() {
            if (this.destroyed) return;
            const logsContainer = this.$root.querySelector('#logsContainer');
            if (logsContainer) {
                this.isScrolling = true;
                logsContainer.scrollTop = logsContainer.scrollHeight;
                requestAnimationFrame(() => { this.isScrolling = false; });
            }
        },
        cancelScrollLoop() {
            if (this.rafId) {
                cancelAnimationFrame(this.rafId);
                this.rafId = null;
            }
            if (this.scrollTimeout) {
                clearTimeout(this.scrollTimeout);
                this.scrollTimeout = null;
            }
            if (this.scrollDebounce) {
                clearTimeout(this.scrollDebounce);
                this.scrollDebounce = null;
            }
        },
        disableFollow() {
            if (!this.alwaysScroll) return;
            this.alwaysScroll = false;
            this.cancelScrollLoop();
        },
        handleWheel(event) {
            if (this.alwaysScroll && event.deltaY < 0) {
                this.disableFollow();
            }
        },
        handleTouchStart(event) {
            this.lastTouchY = event.touches[0].clientY;
        },
        handleTouchMove(event) {
            if (!this.alwaysScroll) return;
            const currentY = event.touches[0].clientY;
            if (currentY > this.lastTouchY) {
                this.disableFollow();
            }
            this.lastTouchY = currentY;
        },
        findShortcutLabel: /Mac|iPhone|iPad/.test(navigator.platform) ? '⌘F' : 'Ctrl+F',
        handleFindShortcut(event) {
            const isFind = (event.ctrlKey || event.metaKey) && !event.altKey && !event.shiftKey && event.key?.toLowerCase() === 'f';
            if (!isFind) return;
            const active = document.activeElement;
            const search = this.$root.querySelector('[data-dep-search]');
            if (!search || active === search) return;
            if (!this.$root.contains(active) && (active?.isContentEditable || active?.matches('input, textarea, select'))) return;
            event.preventDefault();
            search.focus();
            search.select();
        },
        handleKeyScroll(event) {
            if (!this.alwaysScroll) return;
            const upKeys = ['ArrowUp', 'PageUp', 'Home'];
            if (upKeys.includes(event.key)) {
                this.disableFollow();
            }
        },
        handleScroll(event) {
            if (this.isScrolling || this.destroyed) return;
            const el = event.target;
            clearTimeout(this.scrollDebounce);
            this.scrollDebounce = setTimeout(() => {
                if (this.destroyed) return;
                const distanceFromBottom = el.scrollHeight - el.scrollTop - el.clientHeight;
                if (!this.alwaysScroll && !this.followManuallyDisabled && this.isLive() && distanceFromBottom <= 10) {
                    this.alwaysScroll = true;
                    this.scheduleScroll();
                }
            }, 150);
        },
        scheduleScroll() {
            if (!this.alwaysScroll || this.destroyed) return;
            this.rafId = requestAnimationFrame(() => {
                if (!this.alwaysScroll || this.destroyed) return;
                this.scrollToBottom();
                if (this.alwaysScroll && !this.destroyed) {
                    this.scrollTimeout = setTimeout(() => this.scheduleScroll(), 250);
                }
            });
        },
        toggleScroll() {
            this.alwaysScroll = !this.alwaysScroll;
            if (this.alwaysScroll) {
                this.followManuallyDisabled = false;
                this.scheduleScroll();
            } else {
                this.followManuallyDisabled = true;
                this.cancelScrollLoop();
            }
        },
        hasActiveLogSelection() {
            const selection = window.getSelection();
            if (!selection || selection.isCollapsed || !selection.toString().trim()) {
                return false;
            }
            const logsContainer = document.getElementById('logs');
            if (!logsContainer) return false;
            const range = selection.getRangeAt(0);
            return logsContainer.contains(range.commonAncestorContainer);
        },
        highlightText(el, text, query) {
            if (this.hasActiveLogSelection()) return;

            el.textContent = '';
            const lowerText = text.toLowerCase();
            let lastIndex = 0;
            let index = lowerText.indexOf(query, lastIndex);

            while (index !== -1) {
                if (index > lastIndex) {
                    el.appendChild(document.createTextNode(text.substring(lastIndex, index)));
                }
                const mark = document.createElement('span');
                mark.className = 'log-highlight';
                mark.textContent = text.substring(index, index + query.length);
                el.appendChild(mark);
                lastIndex = index + query.length;
                index = lowerText.indexOf(query, lastIndex);
            }

            if (lastIndex < text.length) {
                el.appendChild(document.createTextNode(text.substring(lastIndex)));
            }
        },
        applySearch() {
            const logs = document.getElementById('logs');
            if (!logs) return;
            const lines = logs.querySelectorAll('[data-log-line]');
            const query = this.searchQuery.trim().toLowerCase();
            let count = 0;
            const perStep = {};

            lines.forEach(line => {
                const content = (line.dataset.logContent || '').toLowerCase();
                const textSpan = line.querySelector('[data-line-text]');
                const matches = !query || content.includes(query);

                line.classList.toggle('hidden', !matches);
                if (matches && query) {
                    count++;
                    const step = line.closest('[data-step]')?.dataset.step;
                    if (step) perStep[step] = (perStep[step] ?? 0) + 1;
                }

                if (textSpan) {
                    const originalText = textSpan.dataset.lineText || '';
                    // The colored HTML (from the server, escaped) is kept to put it back when the search is cleared.
                    textSpan.dataset.html ??= textSpan.innerHTML;
                    if (!query) {
                        textSpan.innerHTML = textSpan.dataset.html;
                    } else if (matches) {
                        this.highlightText(textSpan, originalText, query);
                    }
                }
            });

            this.stepMatches = perStep;
            this.matchCount = query ? count : 0;
        },
        async exportLogs() {
            try {
                return await this.$wire.exportLogs(this.showTimestamps, this.searchQuery.trim());
            } catch {
                Livewire.dispatch('error', ['Failed to prepare logs for export.']);
                return '';
            }
        },
        copyLogs() {
            if (!navigator.clipboard) {
                Livewire.dispatch('error', ['Clipboard is not available. Please use HTTPS or localhost.']);
                return;
            }
            // No await before the copy: iOS accepts the write only during the click.
            const content = this.$wire.exportLogs(this.showTimestamps, this.searchQuery.trim());
            window.copyTextToClipboard(content).then(() => {
                Livewire.dispatch('success', ['Logs copied to clipboard.']);
            }).catch(() => {
                Livewire.dispatch('error', ['Failed to copy logs to clipboard.']);
            });
        },
        async downloadLogs() {
            const content = await this.exportLogs();
            if (!content) return;
            const blob = new Blob([content + String.fromCharCode(10)], { type: 'text/plain' });
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            const timestamp = new Date().toISOString().slice(0,19).replace(/[T:]/g, '-');
            a.download = 'deployment-' + this.deploymentId + '-' + timestamp + '.txt';
            a.click();
            URL.revokeObjectURL(url);
        },
        stopScroll() {
            this.scrollToBottom();
            this.alwaysScroll = false;
            this.cancelScrollLoop();
        },
        init() {
            this.$watch('view', value => localStorage.setItem('coolify.deployment-log-view', value));

            // Watch search query changes
            this.$watch('searchQuery', () => {
                this.applySearch();
            });

            // Apply search after Livewire updates.
            // Livewire.hook() returns an unregister fn; keep it for destroy().
            this.morphUpdatedCleanup = Livewire.hook('morph.updated', ({ el }) => {
                if (this.destroyed) return;
                if (el.id !== 'logs' || !this.$root.contains(el)) return;
                this.$nextTick(() => {
                    if (this.destroyed) return;
                    // A new step may run now: its state comes from the DOM.
                    this.stepsTick++;
                    this.applySearch();
                    if (this.alwaysScroll) {
                        this.scrollToBottom();
                    }
                });
            });

            // Stop auto-scroll when deployment finishes.
            // Livewire.on() returns an unregister fn; keep it for destroy().
            this.deploymentFinishedCleanup = Livewire.on('deploymentFinished', () => {
                if (this.destroyed) return;
                setTimeout(() => {
                    if (this.destroyed) return;
                    this.stopScroll();
                }, 500);
            });

            // After each poll: read the step states again (a new step may run), search, follow.
            this.commitCleanup = this.$wire.$hook('commit', ({ succeed }) => succeed(() => this.$nextTick(() => {
                if (this.destroyed) return;
                this.stepsTick++;
                this.applySearch();
                if (this.alwaysScroll) this.scrollToBottom();
            })));

            // Start auto-scroll if deployment is in progress
            this.alwaysScroll = this.isLive();
            if (this.alwaysScroll) {
                this.scheduleScroll();
            }
        },
        destroy() {
            // Runs when Alpine tears the component down (wire:navigate away).
            this.destroyed = true;
            this.alwaysScroll = false;
            this.cancelScrollLoop();
            if (this.scrollDebounce) {
                clearTimeout(this.scrollDebounce);
                this.scrollDebounce = null;
            }
            if (typeof this.morphUpdatedCleanup === 'function') {
                this.morphUpdatedCleanup();
                this.morphUpdatedCleanup = null;
            }
            if (typeof this.deploymentFinishedCleanup === 'function') {
                this.deploymentFinishedCleanup();
                this.deploymentFinishedCleanup = null;
            }
            if (typeof this.commitCleanup === 'function') {
                this.commitCleanup();
                this.commitCleanup = null;
            }
        }
    }" @keydown.window="handleFindShortcut($event)"
>

                {{-- The run: what was deployed, how it went, what to do next. --}}
                {{-- The run (the look of x-ui.section, with its own title block): "← All deployments", then the state mark and the
                     title (two lines at most); the facts on the right. --}}
                @php
                    // A skipped image scan is worth a notice, but not when scanning is simply turned off on the server.
                    $scanSkippedNotice = $deployment->isImageScanSkipped() && $imageScanGate
                        && data_get($deployment->scan_gate_result, 'error') !== \App\Enums\ImageScanErrorCode::ScanningOff->value;
                    $hasNotice = $this->hostKeyChangedSourceUrl || ($blocked && $imageScanGate) || ($status === 'failed' && $failedStep)
                        || $scanSkippedNotice;
                @endphp
                <section class="application-settings-section ui-section" data-deployment-header data-settings-section-title="{{ $title }}">
                    <header @class(['is-collapsed' => ! $hasNotice])>
                        {{-- Its own row on top; the title and the facts share the row under it, centred. --}}
                        <a href="{{ $base }}" {{ wireNavigate() }} class="dep-back"><x-reicon name="arrow-right" class="size-3.5 rotate-180" />All deployments</a>
                        <div class="dep-head">
                            <div class="dep-head-title">
                                <span class="dep-head-mark dep-pa--{{ $stateMark }}" title="{{ $stateLabel }}"><span class="dep-pa-mark" style="--p: {{ $stateFill }}" aria-hidden="true"></span></span>
                                <h3 title="{{ $title }}">{{ $title }}</h3>
                            </div>
                        </div>
                        <div class="flex min-w-0 max-w-full flex-wrap items-center gap-2">
                        <dl class="dep-facts">
                            <div>
                                <dt>Status</dt>
                                <dd class="dep-status dep-pa--{{ $stateMark }}">{{ $stateLabel }}</dd>
                            </div>
                            <div>
                                <dt>Started</dt>
                                <dd title="{{ formatDateInServerTimezone($deployment->created_at, $server) }}">
                                    {{ \Carbon\Carbon::parse($deployment->created_at)->diffForHumans() }}</dd>
                            </div>
                            <div>
                                <dt>{{ $running ? 'Running for' : 'Took' }}</dt>
                                <dd class="tabular-nums">{{ $took ?? 'Waiting' }}</dd>
                            </div>
                            <div>
                                <dt>Trigger</dt>
                                <dd>{{ $trigger }}</dd>
                            </div>
                            @if ($isImage)
                                <div class="min-w-0">
                                    <dt>Image</dt>
                                    <dd class="truncate" title="{{ $image }}">{{ $image }}</dd>
                                </div>
                            @else
                                <div class="min-w-0">
                                    <dt>Commit</dt>
                                    <dd class="truncate">
                                        @if ($commitUrl)
                                            <a href="{{ $commitUrl }}" target="_blank" rel="noopener noreferrer" class="dep-link font-mono">{{ substr($commit, 0, 7) }}</a>
                                        @else
                                            <span class="font-mono">{{ $isSha ? substr($commit, 0, 7) : $commit }}</span>
                                        @endif
                                        @if ($application->git_branch)
                                            <span class="text-neutral-500 dark:text-fg-faint">on {{ $application->git_branch }}</span>
                                        @endif
                                    </dd>
                                </div>
                            @endif
                            <div class="min-w-0">
                                <dt>Server</dt>
                                <dd class="truncate">{{ $serverName }}</dd>
                            </div>
                        </dl>
                        @if ($running)
                            <livewire:project.application.deployment-navbar :application_deployment_queue="$deployment"
                                wire:key="deployment-actions-{{ $deployment_uuid }}-{{ $status }}" />
                        @endif
                        </div>
                    </header>
                    @if ($hasNotice)
                    <div class="application-settings-section-body" wire:key="deployment-notice" x-data x-init="window.depReveal?.($el)">



                    @if ($this->hostKeyChangedSourceUrl)
                        <x-callout type="danger" title="The SSH host key of the Git host changed" class="mt-4">
                            The Git host sent an SSH host key that is not the saved or published key. This can be an attack. Ask the
                            administrator of the Git host if the key changed. Then fetch the current key, compare its
                            fingerprint with the fingerprint from the administrator, and accept it only if they are the same.
                            <a href="{{ $this->hostKeyChangedSourceUrl }}#ssh-host-keys" {{ wireNavigate() }}
                                class="font-medium underline underline-offset-2">Open SSH host keys</a>
                        </x-callout>
                    @elseif ($blocked && $imageScanGate)
                        {{-- The image scan stopped it: say why and offer the two ways on. --}}
                        <div class="dep-failure" data-deployment-failure>
                            <span class="dep-failure-icon"><x-reicon name="shield-alert" class="size-4" /></span>
                            <div class="min-w-0 flex-1">
                                <p class="dep-failure-title">{{ data_get($imageScanGate, 'result.headline') }}</p>
                                @if (filled($imageScanGate['action']))
                                    <p class="dep-failure-text">{{ $imageScanGate['action'] }}</p>
                                @endif
                                @foreach (array_slice((array) data_get($imageScanGate, 'result.top', []), 0, 3) as $finding)
                                    <p class="dep-failure-text">
                                        <span class="font-medium text-neutral-800 dark:text-fg">{{ data_get($finding, 'display_id') }}</span>
                                        · {{ data_get($finding, 'package') }} {{ data_get($finding, 'version') }}
                                        @if (filled(data_get($finding, 'fixed_in')))
                                            · fixed in {{ data_get($finding, 'fixed_in') }}
                                        @endif
                                    </p>
                                @endforeach
                            </div>
                            <div class="flex shrink-0 flex-wrap items-center gap-2">
                                <x-ui.button size="sm" variant="ghost" x-on:click="showError()">Show in log</x-ui.button>
                                <x-ui.button size="sm" navigate :href="route('project.application.vulnerabilities', [
                                    'project_uuid' => $application->environment->project->uuid,
                                    'environment_uuid' => $application->environment->uuid,
                                    'application_uuid' => $application->uuid,
                                ])">Open Security</x-ui.button>
                                @can('update', $application)
                                    <x-ui.button size="sm" variant="danger" wire:click="deployAnyway" loading-target="deployAnyway">Deploy anyway</x-ui.button>
                                @endcan
                            </div>
                            @cannot('update', $application)
                                <p class="dep-failure-text basis-full pl-10">Ask someone with write access to deploy anyway.</p>
                            @endcannot
                        </div>
                    @elseif ($status === 'failed' && $failedStep)
                        @php
                            $why = \App\Support\DeploymentFailure::explain($run['error'], $failedStep['key'], $failedStep['label'], $commit);
                            $routeParams = ['project_uuid' => $application->environment->project->uuid, 'environment_uuid' => $application->environment->uuid, 'application_uuid' => $application->uuid];
                        @endphp
                        {{-- Why it failed in plain words, what to do, the button that helps; the raw error below it. --}}
                        <div class="dep-failure" data-deployment-failure>
                            <span class="dep-failure-icon"><x-reicon name="alert-circle" class="size-4" /></span>
                            <div class="dep-failure-body">
                                <p class="dep-failure-title">{{ $why['title'] }}<span class="dep-failure-step">at {{ $failedStep['label'] }}</span></p>
                                <p class="dep-failure-hint">{{ $why['hint'] }}</p>
                                @if (filled($run['error']))
                                    <pre class="dep-failure-raw font-logs" title="{{ $run['error'] }}">{{ Str::limit($run['error'], 400) }}</pre>
                                @endif
                            </div>
                            <div class="dep-failure-actions">
                                <x-ui.button size="sm" x-on:click="showError()"><x-reicon name="file-content" class="size-3.5" />Show in log</x-ui.button>
                                @can('deploy', $application)
                                    @if ($why['action'] === 'latest')
                                        <x-ui.button size="sm" variant="primary" wire:click="deployLatest" loading-target="deployLatest"><x-reicon name="rocket" class="size-3.5" />Deploy latest commit</x-ui.button>
                                    @elseif ($why['action'] === 'retry')
                                        <x-ui.button size="sm" variant="primary" wire:click="redeploy" loading-target="redeploy"><x-reicon name="restart" class="size-3.5" />Try again</x-ui.button>
                                    @endif
                                @endcan
                                @if ($why['action'] === 'source')
                                    <x-ui.button size="sm" variant="primary" :href="route('project.application.source', $routeParams)" navigate>Open Git source</x-ui.button>
                                @elseif ($why['action'] === 'server' && $server)
                                    <x-ui.button size="sm" variant="primary" :href="route('server.show', ['server_uuid' => $server->uuid])" navigate>Open server</x-ui.button>
                                @elseif ($why['action'] === 'healthcheck')
                                    <x-ui.button size="sm" variant="primary" :href="route('project.application.healthcheck', $routeParams)" navigate>Open health check</x-ui.button>
                                @endif
                            </div>
                        </div>
                    @elseif ($scanSkippedNotice)
                        <x-callout type="warning" title="Not scanned" class="mt-4">
                            {{ data_get($imageScanGate, 'result.headline') }}
                            <a href="{{ route('project.application.vulnerabilities', [
                                'project_uuid' => $application->environment->project->uuid,
                                'environment_uuid' => $application->environment->uuid,
                                'application_uuid' => $application->uuid,
                            ]) }}" {{ wireNavigate() }} class="font-medium underline underline-offset-2">Open Security</a>
                        </x-callout>
                    @endif
                    </div>
                    @endif
                </section>

                {{-- Time vs estimate: each step on one time axis. Estimate (dashed): its median time in the last deployments, one
                     after the other. Actual: when it ran and how long; the part over its plan is orange. While it runs: a
                     line for now, the steps still to come where they will run, and the expected end (ETA). --}}
                @if (count($steps) > 0)
                    @php
                        // All times in ms.
                        $planOf = $plan['plan'];
                        $hasPlan = collect($steps)->contains(fn ($step) => isset($planOf[$step['key']]));
                        $delta = fn (int $d) => ($d < 0 ? '−' : '+').$fmt(abs($d));
                        $elapsed = (int) ($run['total_ms'] ?? 0);
                        // Estimate: the steps one after the other. Projection: a step still to come starts when the one before ends.
                        $rows = [];
                        $planAt = 0;
                        $nextFree = 0;
                        foreach ($steps as $step) {
                            // A step a failed run never reached has no estimate here: the chart and the total stay the run's own.
                            $p = $step['state'] === 'notrun' ? null : ($planOf[$step['key']] ?? null);
                            $row = ['step' => $step, 'plan' => $p, 'planAt' => $planAt];
                            if ($step['state'] === 'waiting') {
                                $row['at'] = max($elapsed, $nextFree);
                                $row['ms'] = $p ?? 0;
                            } else {
                                $row['at'] = (int) ($step['offset_ms'] ?? 0);
                                $row['ms'] = (int) ($step['ms'] ?? 0);
                            }
                            // A step that runs takes at least its estimate.
                            $nextFree = $row['at'] + ($step['state'] === 'running' ? max($row['ms'], $p ?? 0) : $row['ms']);
                            $planAt += $p ?? $row['ms'];
                            $rows[] = $row;
                        }
                        $planTotal = $hasPlan ? $planAt : null;
                        $end = $running ? $nextFree : $elapsed;
                        // The difference with the estimate, when the deployment finished. While it runs there is no expected end: the
                        // estimate is the only forecast.
                        $gap = $planTotal !== null && $status === 'finished' ? $end - $planTotal : null;
                        // Room on the right for the playhead between two polls; the same while it runs and after, so the end does
                        // not zoom the chart.
                        $axisEnd = (int) ceil(max(1, $planTotal ?? 0, $end, $elapsed) * 1.2);
                        $tick = collect([100, 200, 500, 1000, 2000, 5000, 10000, 15000, 30000, 60000, 120000, 300000, 600000, 900000, 1800000, 3600000])
                            ->first(fn ($t) => $axisEnd / $t <= 7) ?? 3600000;
                        // A place on the axis: ms against the axis length in --axis (on .dep-pa). When a poll makes the axis
                        // longer, --axis glides to the new length and every bar, line, label and the grid move with it.
                        // (Plain calc(): a browser animates it, not min().)
                        $pct = fn (int|float $ms) => 'calc('.max(0, (int) round($ms)).' * 100% / var(--axis))';
                        // The marker of the end, after the end only: green when it finished, red when it stopped. While it
                        // runs the chart shows the estimate and now.
                        // The end is on the estimate when it is within 3 % of it (at least 250 ms): the summary says "as
                        // estimated" and the chart shows one line and one tag, not two times that are almost the same.
                        $near = $planTotal !== null ? max(250, (int) round($planTotal * 0.03)) : 250;
                        $onEstimate = ! $running && $planTotal !== null && abs($end - $planTotal) < $near;
                        [$endLabel, $endTone] = $status === 'finished' ? ['Finished', 'is-done'] : ['Stopped', 'is-bad'];
                    @endphp
                    @php
                        $timingInfo = 'How long each step took. '.($hasPlan
                            ? 'The estimate of a step is its usual time in the last '.$plan['runs'].' '.Str::plural('deployment', $plan['runs']).' of this application; the part over it is orange.'
                            : 'There is no estimate yet: it comes from earlier deployments of this application.')
                            .' Click a step to open its log.';
                    @endphp
                    <x-ui.section class="dep-pa-card" title="Timing" :info="$timingInfo">
                        <x-slot:actions>
                            <span class="dep-pa-sum">
                                <b data-ph="elapsed">{{ $fmt($elapsed) }}</b>{{ ($running ? ' so far' : '').($planTotal !== null ? ' of '.$fmt($planTotal).' estimated' : '') }}
                                @if ($gap !== null)
                                    <span class="dep-pa-sep" aria-hidden="true">·</span>
                                    <span data-ph="gap" @class(['dep-pa-gap', 'is-late' => $gap >= $near, 'is-early' => $gap <= -$near])>{{ abs($gap) < $near ? 'as estimated' : $fmt(abs($gap)).' '.($gap > 0 ? 'slower' : 'faster') }}</span>
                                @endif
                            </span>
                        </x-slot:actions>

                        {{-- The playhead: while it runs, the now line, the bar of the running step, its time and the elapsed time
                             move every frame from the clock (resources/js/deployment-playhead.js); a poll brings the rest. --}}
                        <div @class(['dep-pa dep-pa-frame', 'is-on-estimate' => $onEstimate]) style="--axis: {{ $axisEnd }}; --tick-ms: {{ $tick }}" x-data="depPlayhead" data-uuid="{{ $deployment_uuid }}"
                            data-live="{{ $running && $run['origin_ms'] ? '1' : '0' }}" data-origin="{{ $run['origin_ms'] }}"
                            data-server-now="{{ (int) now()->getTimestampMs() }}" data-plan-total="{{ $planTotal }}" data-near="{{ $near }}">
                            <div class="dep-pa-row is-head">
                                <span class="dep-pa-k">Step</span>
                                <span class="dep-pa-track">
                                    @for ($t = $tick; $t < $axisEnd; $t += $tick)
                                        <span class="dep-pa-tick" data-l="{{ (int) round($t) }}" style="left: {{ $pct($t) }}">{{ $fmt($t) }}</span>
                                    @endfor
                                </span>
                            </div>
                            <div class="dep-pa-body">
                                {{-- Lines over all rows: the estimate, after the end the end and the band to a later end, while it
                                     runs now. --}}
                                <div class="dep-pa-marks" aria-hidden="true">
                                    @if ($planTotal !== null && ! $running && $end > $planTotal)
                                        <span class="dep-pa-band" data-l="{{ (int) round($planTotal) }}" data-r="{{ (int) round($end) }}" style="left: {{ $pct($planTotal) }}; width: calc({{ $pct($end) }} - {{ $pct($planTotal) }})"></span>
                                    @endif
                                    @if ($planTotal !== null)
                                        <span class="dep-pa-vline is-plan" data-estimate data-l="{{ (int) round($planTotal) }}" style="left: {{ $pct($planTotal) }}"></span>
                                    @endif
                                    @unless ($running)
                                        <span class="dep-pa-vline is-end {{ $endTone }}" data-l="{{ (int) round($end) }}" style="left: {{ $pct($end) }}"></span>
                                    @endunless
                                    @if ($running)
                                        <span class="dep-pa-vline is-now" data-ph="now" data-l="{{ (int) round($elapsed) }}" style="left: {{ $pct($elapsed) }}"></span>
                                    @endif
                                </div>
                                @foreach ($rows as $row)
                                    @php
                                        $step = $row['step'];
                                        $state = $step['state'] === 'failed' && $step['key'] === 'scan' && $blocked ? 'blocked' : $step['state'];
                                        $p = $row['plan'];
                                        $within = $p === null ? $row['ms'] : min($row['ms'], $p);
                                        $over = $p === null ? 0 : max(0, $row['ms'] - $p);
                                        // The difference with the estimate, when it is worth a badge (100ms or more).
                                        $d = $p !== null && in_array($step['state'], ['done', 'running'], true) && abs($row['ms'] - $p) >= 100 ? $row['ms'] - $p : null;
                                        // A step that has not started: its time sits at the end of its estimate (it does not move with the
                                        // playhead); the others after their bar.
                                        $tail = $state === 'waiting' && $p !== null ? $row['planAt'] + $p : max($row['at'] + $row['ms'], $p !== null ? $row['planAt'] + $p : 0);
                                        // The pie in the circle: how far the step is (a running step against its estimate).
                                        $progress = match ($state) {
                                            'waiting', 'skipped', 'notrun' => 0,
                                            'running' => $p ? round(min(0.9, max(0.1, $row['ms'] / max(1, $p))), 2) : 0.5,
                                            'cancelled' => 0.5,
                                            default => 1,
                                        };
                                    @endphp
                                    <button type="button" wire:key="timing-{{ $step['key'] }}" data-step-key="{{ $step['key'] }}" x-data x-init="window.depEnter?.($el)" class="dep-pa-row dep-pa--{{ $state }}" x-on:click="openStep('{{ $step['key'] }}')" title="Open the log of {{ $step['label'] }}">
                                        <span class="dep-pa-k">
                                            <span class="dep-pa-mark" style="--p: {{ $progress }}" aria-hidden="true"></span>
                                            <span class="dep-pa-name">{{ $step['label'] }}</span>
                                        </span>
                                        <span class="dep-pa-track">
                                            @if ($p !== null)
                                                <span class="dep-pa-plan" data-l="{{ (int) round($row['planAt']) }}" data-w="{{ (int) round($p) }}" style="left: {{ $pct($row['planAt']) }}; width: {{ $pct($p) }}"></span>
                                            @endif
                                            @if ($state === 'waiting')
                                                <span class="dep-pa-bar is-next" data-ph="next" data-ms="{{ $row['ms'] }}" data-plan-at="{{ $row['planAt'] }}" data-l="{{ (int) round($row['at']) }}" data-w="{{ (int) round($row['ms']) }}" style="left: {{ $pct($row['at']) }}; width: {{ $pct($row['ms']) }}"></span>
                                            @elseif ($state === 'notrun')
                                            @else
                                                <span class="dep-pa-bar" @if ($state === 'running') data-ph="within" @endif data-l="{{ (int) round($row['at']) }}" data-w="{{ (int) round($within) }}" style="left: {{ $pct($row['at']) }}; width: {{ $pct($within) }}"></span>
                                                @if ($over > 0 || $state === 'running')
                                                    <span class="dep-pa-bar is-over" @if ($state === 'running') data-ph="over" @endif data-l="{{ (int) round($row['at'] + $within) }}" data-w="{{ (int) round($over) }}" style="left: {{ $pct($row['at'] + $within) }}; width: {{ $pct($over) }}{{ $over > 0 ? '' : '; display: none' }}"></span>
                                                @endif
                                            @endif
                                            <span class="dep-pa-val" data-l="{{ (int) round($tail) }}" data-x=" + 0.5rem" style="left: calc({{ $pct($tail) }} + 0.5rem)"
                                                @if ($state === 'running') data-ph="val" data-at="{{ $row['at'] }}" data-plan="{{ $p }}" data-plan-at="{{ $row['planAt'] }}" @elseif ($state === 'waiting') data-ph="next-val" @endif>
                                                <span data-ph-text>{{ $state === 'waiting' ? $fmt($p) : ($state === 'notrun' ? 'Not run' : $fmt($row['ms'])) }}</span>
                                                @if ($state === 'blocked')
                                                    <span class="dep-pa-badge is-late">Blocked</span>
                                                @elseif ($state === 'failed')
                                                    <span class="dep-pa-badge is-bad">Failed</span>
                                                @elseif ($state === 'running' && $p !== null)
                                                    <span data-ph-delta @class(['dep-pa-badge', 'is-late' => ($d ?? 0) > 0, 'is-early' => ($d ?? 0) < 0]) @if ($d === null || $d < 100) hidden @endif>{{ $d !== null ? $delta($d) : '' }}</span>
                                                @elseif ($d !== null)
                                                    <span @class(['dep-pa-badge', 'is-late' => $d > 0, 'is-early' => $d < 0])>{{ $delta($d) }}</span>
                                                @endif
                                            </span>
                                        </span>
                                    </button>
                                @endforeach
                            </div>
                            <div class="dep-pa-row is-foot">
                                <span class="dep-pa-k dep-pa-legend">
                                    @if ($hasPlan)<span><i class="is-plan"></i>Estimate</span>@endif
                                    <span><i class="is-actual"></i>This deployment</span>
                                    @if ($hasPlan)<span><i class="is-over"></i>Over the estimate</span>@endif
                                </span>
                                <span class="dep-pa-track">
                                    @php
                                        $marks = collect([
                                            // Text, place, tone, is it the estimate, what it means (on hover).
                                            $planTotal !== null ? ['Estimate '.$fmt($planTotal), $planTotal, 'is-plan', true, 'The usual time of this deployment, from the last '.$plan['runs'].' '.Str::plural('deployment', $plan['runs']).' of this application'] : null,
                                            $running ? null : [$endLabel.' '.$fmt($end), $end, $endTone, false, null],
                                        ])->filter()->sortBy(1)->values();
                                    @endphp
                                    @php
                                        // A marker hangs under its line, centred, with a pointer up to the line. Two markers close together
                                        // share one tag with a pointer at each line.
                                        $close = $marks->count() > 1 && ($marks[1][1] - $marks[0][1]) / $axisEnd < 0.1;
                                    @endphp
                                    @if ($close)
                                        {{-- Two markers close together: one tag under both lines, a pointer at each. --}}
                                        <span class="dep-pa-pair" @if ($running) data-ph="pair" @endif data-l="{{ (int) round($marks[0][1]) }}" data-r="{{ (int) round($marks[1][1]) }}" style="left: {{ $pct($marks[0][1]) }}; width: calc({{ $pct($marks[1][1]) }} - {{ $pct($marks[0][1]) }})">
                                            <i class="dep-pa-stem {{ $marks[0][2] }}" @if ($marks[0][3]) data-estimate @endif style="left: 0"></i>
                                            <i class="dep-pa-stem {{ $marks[1][2] }}" @if ($marks[1][3]) data-estimate @endif style="right: 0"></i>
                                            <span @class(['dep-pa-chip is-pair', 'is-right' => $marks[1][1] / $axisEnd > 0.7])>
                                                <span class="dep-pa-tone {{ $marks[0][2] }}" @if ($marks[0][3]) data-estimate @endif @if ($marks[0][4]) title="{{ $marks[0][4] }}" @endif @if ($running && ! $marks[0][3]) data-ph="end-text" @endif>{{ $marks[0][0] }}</span><span class="dep-pa-pair-sep" aria-hidden="true">·</span><span class="dep-pa-tone {{ $marks[1][2] }}" @if ($marks[1][3]) data-estimate @endif @if ($marks[1][4]) title="{{ $marks[1][4] }}" @endif @if ($running && ! $marks[1][3]) data-ph="end-text" @endif>{{ $marks[1][0] }}</span>
                                            </span>
                                        </span>
                                    @else
                                        @foreach ($marks as [$text, $at, $tone, $isEstimate, $meaning])
                                            <span class="dep-pa-pin {{ $tone }}" @if ($isEstimate) data-estimate @endif @if ($running && ! $isEstimate) data-ph="end-pin" @endif data-l="{{ (int) round($at) }}" style="left: {{ $pct($at) }}"><span class="dep-pa-chip" @if ($meaning) title="{{ $meaning }}" @endif @if ($running && ! $isEstimate) data-ph="end-text" @endif>{{ $text }}</span></span>
                                        @endforeach
                                    @endif
                                </span>
                            </div>
                        </div>
                    </x-ui.section>

                    @include('livewire.project.application.deployment.usage')
                @endif

                {{-- Logs: its own section, with the controls in its header as on Proxy › Logs (search, follow, the view,
                     Display options, Actions). Steps: a row per step (GitHub Actions style) that opens to its numbered
                     lines; Raw logs: every line as written. --}}
                <x-ui.section title="Logs" info="The lines of each step. Raw logs shows every line as the deployment wrote it. Copied and downloaded logs hide secrets."
                    class="logs-settings-section dep-logs-section">
                    <x-slot:actions>
                        <x-table.search pill duotone placeholder="Find in logs" data-dep-search x-model.debounce.300ms="searchQuery" />
                        <span class="ui-logs-match-count" x-cloak x-show="searchQuery.trim()" x-text="matchCount + (matchCount === 1 ? ' match' : ' matches')" aria-live="polite"></span>
                        @if ($isKeepAliveOn)
                            <x-ui.button size="sm" square label="Follow the log" x-on:click="toggleScroll"
                                x-bind:class="alwaysScroll && 'button-highlighted'" x-bind:aria-pressed="alwaysScroll ? 'true' : 'false'">
                                <svg class="size-4" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M12 5v14m-5-5 5 5 5-5" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" /></svg>
                            </x-ui.button>
                        @endif
                        <span class="mx-1 h-5 w-px bg-neutral-200 dark:bg-white/[0.08]" aria-hidden="true"></span>
                        <x-ui.menu size="sm" label="Display options" panel-class="ui-logs-menu w-52">
                            <x-slot:trigger>
                                <x-ui.button size="sm"><x-reicon name="settings" variant="duotone" class="size-4" />Display options</x-ui.button>
                            </x-slot:trigger>
                            <x-ui.menu.heading>View</x-ui.menu.heading>
                            @foreach (['steps' => 'Steps', 'raw' => 'Raw logs'] as $viewKey => $viewLabel)
                                <x-ui.menu.item :checked="false" radio keep-open x-bind:aria-checked="view === '{{ $viewKey }}' ? 'true' : 'false'"
                                    x-on:click="view = '{{ $viewKey }}'">
                                    <span>{{ $viewLabel }}</span>
                                    <x-slot:check><x-reicon name="check" class="ui-menu-check usage-range-check" /></x-slot:check>
                                </x-ui.menu.item>
                            @endforeach
                            <x-ui.menu.separator />
                            <x-ui.menu.heading>Show</x-ui.menu.heading>
                            <x-ui.menu.item :checked="false" keep-open x-bind:aria-checked="showTimestamps ? 'true' : 'false'"
                                x-on:click="showTimestamps = !showTimestamps">
                                <span>Timestamps</span>
                                <x-slot:check><x-ui.option-check /></x-slot:check>
                            </x-ui.menu.item>
                            @can('update', $application)
                                <x-ui.menu.item :checked="$is_debug_enabled" keep-open wire:click="toggleDebug">
                                    <span>Debug logs</span>
                                    <x-slot:check><x-ui.option-check /></x-slot:check>
                                </x-ui.menu.item>
                            @endcan
                        </x-ui.menu>
                        <x-ui.menu hover size="sm" label="Log actions" panel-class="ui-logs-menu w-60">
                            <x-slot:trigger>
                                <x-ui.button size="sm">Actions <x-reicon name="chevron-down" class="size-3.5" /></x-ui.button>
                            </x-slot:trigger>
                            <x-ui.menu.item icon="copy" x-on:click="copyLogs()">Copy logs</x-ui.menu.item>
                            <x-ui.menu.item icon="download" x-on:click="downloadLogs()">Download visible logs</x-ui.menu.item>
                            @can('update', $application)
                                <x-ui.menu.item icon="download" x-bind:disabled="downloadingAll" x-on:click="downloadAll()">
                                    <span x-text="downloadingAll ? 'Downloading full log' : 'Download full log (with debug)'">Download full log (with debug)</span>
                                </x-ui.menu.item>
                            @endcan
                            <x-ui.menu.item icon="external-link" x-on:click="makeFullscreen()">
                                <span x-text="fullscreen ? 'Exit full screen' : 'Full screen'">Full screen</span>
                            </x-ui.menu.item>
                            <x-ui.menu.separator />
                            <p class="ui-logs-menu-note">Copied and downloaded logs hide secrets.</p>
                        </x-ui.menu>
                    </x-slot:actions>

                <div id="screen" :class="fullscreen ? 'fullscreen flex flex-col' : ''">
                    <div class="logs-viewer dep-log flex min-h-0 w-full flex-col overflow-hidden"
                        :class="fullscreen ? 'h-full' : 'rounded-xl border'">
                        <div class="dep-log-fullbar" x-cloak x-show="fullscreen">
                            <span>Logs</span>
                            <x-ui.button size="sm" x-on:click="makeFullscreen()">Exit full screen</x-ui.button>
                        </div>

                        <div id="logsContainer" @scroll="handleScroll" @wheel="handleWheel"
                            @touchstart="handleTouchStart" @touchmove="handleTouchMove" @keydown="handleKeyScroll" tabindex="0"
                            class="dep-log-viewport scrollbar" :class="fullscreen && 'dep-log-viewport--full'">
                            <div id="logs" class="dep-log-lines flex min-w-0 flex-col" :class="view === 'raw' && 'is-raw'">
                                @foreach ($steps as $step)
                                    @php
                                        $key = $step['key'];
                                        $time = match ($step['state']) {
                                            'done' => $fmt($step['ms']),
                                            'running' => $fmt($step['ms']) ?: 'Running',
                                            'waiting' => 'Waiting',
                                            'skipped' => 'Skipped',
                                            'notrun' => 'Not run',
                                            default => $stepState($step).($step['ms'] !== null ? ' · '.$fmt($step['ms']) : ''),
                                        };
                                    @endphp
                                    @php
                                        $markState = $step['state'] === 'failed' && $key === 'scan' && $blocked ? 'blocked' : $step['state'];
                                        $markFill = match ($step['state']) { 'waiting', 'skipped', 'notrun' => 0, 'running', 'cancelled' => 0.5, default => 1 };
                                    @endphp
                                    <div x-init="window.depEnter?.($el)" @class(['dep-step', 'dep-step--'.$step['state'], 'dep-pa--'.$markState, 'is-last' => $loop->last]) data-step="{{ $key }}" data-step-state="{{ $step['state'] }}"
                                        wire:key="step-{{ $deployment_uuid }}-{{ $key }}">
                                        <button type="button" class="dep-step-head" x-on:click="toggleStep('{{ $key }}')"
                                            :aria-expanded="isOpen('{{ $key }}') ? 'true' : 'false'" @disabled($step['lines'] === 0)>
                                            <x-reicon name="chevron-down" class="dep-step-chevron" ::class="isOpen('{{ $key }}') || '-rotate-90'" />
                                            <span class="dep-pa-mark" style="--p: {{ $markFill }}" aria-hidden="true"></span>
                                            <span class="dep-step-label">
                                                <span class="dep-step-name">{{ $step['label'] }}</span>
                                                <span class="dep-step-matches" x-cloak x-show="searchQuery.trim()"
                                                    x-text="(stepMatches['{{ $key }}'] ?? 0) + ((stepMatches['{{ $key }}'] ?? 0) === 1 ? ' match' : ' matches')"></span>
                                            </span>
                                            <span class="dep-step-time">{{ $time }}</span>
                                        </button>
                                        @if ($step['lines'] > 0)
                                            <div class="dep-step-body font-logs" style="--gutter: {{ strlen((string) count($stepLines[$key] ?? [])) }}ch" wire:ignore.self x-show="view === 'raw' || isOpen('{{ $key }}')"
                                                @unless (in_array($step['state'], ['running', 'failed'], true)) x-cloak @endunless>
                                                @foreach ($stepLines[$key] ?? [] as $index => $line)
                                                    @php
                                                        $isCommand = ! empty($line['command']);
                                                        $lineText = trim($line['line']);
                                                        $lineContent = ($isCommand ? '[CMD]: ' : '').$lineText;
                                                        $searchableContent = $line['timestamp'].' '.$lineContent;
                                                        // Tools also write normal progress to stderr (git, docker): only the failed step shows it as an error.
                                                        $isError = $line['stderr'] && ! $isCommand && $step['state'] === 'failed';
                                                    @endphp
                                                    <div data-log-line data-line-index="{{ $index }}" data-log-content="{{ $searchableContent }}"
                                                        @if ($isError) data-log-error @endif
                                                        @class(['log-line logs-viewer-line', 'is-cmd' => $isCommand, 'is-error' => $isError, 'is-debug' => $line['hidden']])>
                                                        <span x-show="showTimestamps" class="logs-viewer-timestamp">{{ $line['timestamp'] }}</span>
                                                        {{-- Syntax colors; a search shows the plain text with its matches, an empty search the colors again. --}}
                                                        <span data-line-text="{{ $lineText }}" class="logs-viewer-line-text">@if ($isError){{ $lineText }}@else{!! \App\Support\DeploymentSteps::highlight($lineText, $isCommand) !!}@endif</span>
                                                    </div>
                                                @endforeach
                                            </div>
                                        @endif
                                    </div>
                                @endforeach
                                @if (count($lines) === 0)
                                    <p class="dep-log-empty">{{ $status === 'queued' ? 'Waiting in the queue. The log starts when the deployment starts.' : 'No logs yet.' }}</p>
                                @endif
                                <div x-show="searchQuery.trim() && matchCount === 0" x-cloak class="dep-log-empty">No matches found.</div>
                            </div>
                        </div>
                    </div>
                </div>
                </x-ui.section>
            </div>
        </div>
    </section>
</div>
