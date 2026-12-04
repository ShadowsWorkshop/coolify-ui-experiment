<?php

namespace App\Support;

use App\Enums\ApplicationDeploymentStatus;
use App\Models\Application;
use App\Models\ApplicationDeploymentQueue;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Throwable;

/**
 * The steps of a deployment, read from its log: the deployment job writes fixed sentences when it moves on
 * (`Importing … to /artifacts`, `Building docker image started.`, `Rolling update started.` …). A step starts at the
 * first line that matches one of its patterns and only moves forward, so an earlier sentence later in the log (a
 * pull during the start) stays in the step it belongs to. Old deployments get steps too: nothing new is stored.
 */
final class DeploymentSteps
{
    /** Step key => [label, x-reicon name, patterns of the line that starts the step]. In the order the job runs them. */
    public const STEPS = [
        'prepare' => ['Set up the builder', 'server-square', []],
        'helper' => ['Start the helper container', 'docker', [
            '/^Preparing container with helper image/',
        ]],
        'source' => ['Get code', 'sources', [
            '/^Importing .+ to \//',
            '/^Checking out tag pull\//',
            '/^Using commit .+ of the latest deployment/',
            '/^Pulling latest image \(/',
            '/^Pulling image \(.+\) that the main server pushed/',
            '/^Image \(.+\) not found on the server\. Pulling/',
            '/^Pulling image \(.+\) to scan it/',
        ]],
        'plan' => ['Prepare the build', 'sliders', [
            '/^Image not found \(/',
            '/^Image found \(/',
            '/^Images found with the same Git Commit/',
            '/^No build configuration changed/',
            '/^Build configuration changed/',
            '/^The last deployment stored no configuration snapshot/',
            '/^Remote build-time secrets are configured/',
            '/^Generating nixpacks configuration/',
            '/^Generating Railpack build plan/',
            '/^\[DEBUG\] Generating build-time environment variables/',
            '/^Creating build-time \.env/',
        ]],
        'build' => ['Build image', 'hammer', [
            '/^Building docker image/',
            '/^Static deployment\./',
            '/^Pulling & building required images/',
        ]],
        'push' => ['Push image', 'upload', [
            '/^Pushing image to docker registry/',
        ]],
        'scan' => ['Scan image', 'shield-star', [
            '/^Scanning the image for vulnerabilities/',
            '/^Another image scan is running/',
            '/^Pulling the scanned build/',
            '/^Image scan:/',
            '/^Scan skipped:/',
            '/^Deploy blocked:/',
            '/^Rollback to an image that ran before\. The image scan/',
        ]],
        'pre' => ['Pre-deployment command', 'time-back', [
            '/^Executing pre-deployment command/',
            '/^Pre-deployment command:/',
        ]],
        'start' => ['Start the new container', 'play-circle', [
            '/^Pulling image-based services/',
            '/^Pulling latest images from the registry/',
            '/^Starting new application/',
            '/^Rolling update started/',
        ]],
        'health' => ['Health check', 'graph', [
            '/^Using the custom healthcheck/',
            '/^Waiting for healthcheck/',
            '/^Waiting for the start period/',
        ]],
        'traffic' => ['Switch traffic to the new container', 'network', [
            '/^Switching traffic to the new container/',
            '/^Waiting \d+ seconds for the proxy to send traffic/',
            '/^The proxy labels changed, so the old containers stop/',
        ]],
        'switch' => ['Remove the old version', 'refresh', [
            '/^Removing old containers/',
            '/^Rolling update completed/',
        ]],
        'post' => ['Post-deployment command', 'check-circle', [
            '/^Executing post-deployment command/',
            '/^Post-deployment command/',
        ]],
        'finish' => ['Clean up', 'broom', [
            '/^Gracefully shutting down build container/',
        ]],
    ];

    /** A line that says the step did nothing: the step is shown as skipped. */
    private const SKIPPED = '/^(Scan skipped:|Pre-deployment command: No running containers found\. Skipping|Post-deployment command: No running containers found\. Skipping)/';

    /** The hidden line the deployment writes when its status turns final (ApplicationDeploymentQueue): the exact end. */
    public const END_MARK = 'Deployment status changed to ';

    /** A line that says the deployment failed: the step it is in is the failed step. */
    private const FAILURE = '/^(Deployment failed|Deploy blocked:|New container is unhealthy|Server is not functional|Deployment was cancelled before starting)/';

    /**
     * @param  Collection<int, array{line: string, timestamp: string, stderr: bool, hidden: bool, command?: bool}>  $lines
     *                                                                                                                      from decode_remote_command_output()
     * @return array{steps: list<array{key: string, label: string, icon: string, state: string, first: ?int, lines: int, errors: int, seconds: ?int, offset: ?int}>, lineSteps: list<string>, failedStep: ?string, error: ?string, total: ?int}
     *                                                                                                                                                                                                                                          `state`: done, skipped, failed, running, cancelled, waiting, notrun (after a failure). `first`: index of the step's first line.
     *                                                                                                                                                                                                                                          `offset`, `seconds`: when the step started after the first line, and how long it took.
     */
    public static function of(ApplicationDeploymentQueue $deployment, Collection $lines, ?Application $application = null): array
    {
        $keys = array_keys(self::STEPS);
        $position = 0;
        $lineSteps = [];
        $starts = [];
        $failedStep = null;
        $error = null;
        $errorIndex = null;

        // The exact end of a deployment that ended (its end mark). Lines after it (the clean-up of the build container)
        // stay in the step that ran last: the timeline ends there and does not change when they arrive.
        $endMarkMs = null;
        foreach ($lines as $line) {
            if (str_starts_with(trim((string) data_get($line, 'line')), self::END_MARK) && data_get($line, 'at')) {
                $endMarkMs = (int) data_get($line, 'at');
                break;
            }
        }

        foreach ($lines->values() as $index => $line) {
            $text = trim((string) data_get($line, 'line'));
            $afterEnd = $endMarkMs !== null && (int) data_get($line, 'at') > $endMarkMs;
            if (! data_get($line, 'command') && ! data_get($line, 'hidden') && $text !== '') {
                // The step of a failure keeps the lines after it (the cleanup of a failed deployment is part of it).
                if ($failedStep === null && ! $afterEnd) {
                    foreach (array_slice($keys, $position + 1, null, true) as $next => $key) {
                        foreach (self::STEPS[$key][2] as $pattern) {
                            if (preg_match($pattern, $text)) {
                                $position = $next;
                                break 2;
                            }
                        }
                    }
                }
                if ($failedStep === null && preg_match(self::FAILURE, $text)) {
                    $failedStep = $keys[$position];
                }
                if ($error === null && data_get($line, 'stderr') && preg_match('/^(Deployment failed: |Deploy blocked: )(.+)$/', $text, $match)) {
                    $error = $match[1] === 'Deploy blocked: ' ? $text : $match[2];
                    $errorIndex = $index;
                }
            }
            $key = $keys[$position];
            $lineSteps[] = $key;
            $starts[$key] ??= ['index' => $index, 'time' => self::time(data_get($line, 'timestamp')), 'ms' => data_get($line, 'at')];
        }

        $status = (string) $deployment->status;
        $running = in_array($status, [ApplicationDeploymentStatus::QUEUED->value, ApplicationDeploymentStatus::IN_PROGRESS->value], true);
        $failed = $status === ApplicationDeploymentStatus::FAILED->value;
        if ($failed && $failedStep === null && $starts !== []) {
            $failedStep = array_key_last($starts);
        }
        if ($failed && $error === null) {
            $error = $lines->first(fn ($line) => data_get($line, 'stderr') && ! data_get($line, 'command') && trim((string) data_get($line, 'line')) !== '' && ! str_starts_with(trim((string) data_get($line, 'line')), '====='));
            $error = $error ? trim((string) $error['line']) : null;
        }
        // "Command execution failed (exit code 128): <the whole command>" says little: the cause is the last error line
        // the command wrote (git's "fatal: …", npm's "ERR! …"), if the viewer may see it (debug lines are for admins).
        if ($error !== null && preg_match('/^Command execution failed \(exit code (\d+)\)/', $error, $match)) {
            $cause = null;
            foreach ($lines->values() as $index => $line) {
                if ($index >= ($errorIndex ?? PHP_INT_MAX)) {
                    break;
                }
                $text = trim((string) data_get($line, 'line'));
                if (! data_get($line, 'command') && preg_match('/^(fatal|error|ERROR|Error|npm ERR!|ERR!|failed to|permission denied)\b|\berror:/i', $text)) {
                    $cause = $text;
                }
            }
            $error = $cause !== null
                ? "{$cause} (exit code {$match[1]})"
                : "A command failed with exit code {$match[1]}. Turn on Debug logs to see its output.";
        }

        // The steps a deployment of this application still goes through, shown as waiting while it runs.
        // The steps still to come while it runs; after a failure or a cancel, the steps it never reached ("not run").
        $stopped = in_array($status, [ApplicationDeploymentStatus::FAILED->value, ApplicationDeploymentStatus::CANCELLED_BY_USER->value], true);
        $expected = $running || $stopped ? self::expected($application ?? $deployment->application) : [];
        $current = $starts === [] ? null : array_key_last($starts);
        $after = $current === null ? 0 : array_search($current, $keys, true) + 1;

        // The log times are wall-clock times of the server's time zone: read the end the same way.
        $timezone = getServerTimezone(data_get($application ?? $deployment->application, 'destination.server'));
        $clock = fn (Carbon $at) => self::time($at->copy()->setTimezone($timezone)->format('Y-M-d H:i:s'));
        $end = match (true) {
            $running => $clock(now()),
            filled($deployment->finished_at) => $clock(Carbon::parse($deployment->finished_at)),
            default => null,
        };
        $origin = $starts === [] ? null : reset($starts)['time'];
        // Milliseconds, when the lines have their exact time (decode_remote_command_output): the end is the later of the
        // end of the deployment and its last line (the clean-up runs after the deployment is marked finished).
        $lastMs = $lines->values()->map(fn ($line) => data_get($line, 'at'))->filter()->max();
        // The timeline starts when the deployment was created: the first step also holds the wait in the queue, and a
        // deployment without lines yet has a start (the page moves its playhead at once).
        $createdMs = filled($deployment->created_at) ? (int) Carbon::parse($deployment->created_at)->getTimestampMs() : null;
        $firstMs = $starts === [] ? null : reset($starts)['ms'];
        $originMs = match (true) {
            $firstMs === null => $createdMs,
            $createdMs === null => (int) $firstMs,
            default => min($createdMs, (int) $firstMs),
        };
        if ($starts !== [] && $originMs !== null) {
            $starts[array_key_first($starts)]['ms'] = $originMs;
        }
        $endMs = match (true) {
            $originMs === null || $firstMs === null => null,
            ! $running && $endMarkMs !== null => $endMarkMs,
            $running => (int) now()->getTimestampMs(),
            filled($deployment->finished_at) => max((int) Carbon::parse($deployment->finished_at)->getTimestampMs(), (int) $lastMs),
            default => $lastMs ? (int) $lastMs : null,
        };
        $counts = array_count_values($lineSteps);

        $steps = [];
        $startKeys = array_keys($starts);
        foreach ($keys as $position => $key) {
            [$label, $icon] = self::STEPS[$key];
            if ($key === 'source' && ($application ?? $deployment->application)?->build_pack === 'dockerimage') {
                [$label, $icon] = ['Pull image', 'docker'];
            }
            if (! isset($starts[$key])) {
                // Before its first line a running deployment is already in its first step (it holds the wait in the
                // queue): it runs from the start, so the page grows it at once instead of projecting every step.
                if ($key === 'prepare' && $starts === [] && $running && $originMs !== null) {
                    $steps[] = ['key' => $key, 'label' => $label, 'icon' => $icon, 'state' => 'running', 'first' => null, 'lines' => 0, 'errors' => 0,
                        'seconds' => null, 'offset' => 0, 'ms' => max(0, (int) now()->getTimestampMs() - $originMs), 'offset_ms' => 0];

                    continue;
                }
                if ($position >= $after && in_array($key, $expected, true)) {
                    $steps[] = ['key' => $key, 'label' => $label, 'icon' => $icon, 'state' => $running ? 'waiting' : 'notrun', 'first' => null, 'lines' => 0, 'errors' => 0, 'seconds' => null, 'offset' => null, 'ms' => null, 'offset_ms' => null];
                }

                continue;
            }
            $nextKey = $startKeys[array_search($key, $startKeys, true) + 1] ?? null;
            $from = $starts[$key]['time'];
            $to = $nextKey ? $starts[$nextKey]['time'] : $end;
            $fromMs = $starts[$key]['ms'];
            $toMs = $nextKey ? $starts[$nextKey]['ms'] : $endMs;
            $state = match (true) {
                $key === $failedStep => 'failed',
                $failedStep !== null && array_search($key, $keys, true) > array_search($failedStep, $keys, true) => 'done',
                $key !== $current => 'done',
                $running => 'running',
                $status === ApplicationDeploymentStatus::CANCELLED_BY_USER->value => 'cancelled',
                $failed => 'failed',
                default => 'done',
            };
            if ($state === 'done' && $lines->values()->contains(fn ($line, $i) => $lineSteps[$i] === $key && preg_match(self::SKIPPED, trim((string) data_get($line, 'line'))))) {
                $state = 'skipped';
            }
            $steps[] = [
                'key' => $key,
                'label' => $label,
                'icon' => $icon,
                'state' => $state,
                'first' => $starts[$key]['index'],
                'lines' => $counts[$key] ?? 0,
                'errors' => $lines->values()->filter(fn ($line, $i) => $lineSteps[$i] === $key && data_get($line, 'stderr') && ! data_get($line, 'command'))->count(),
                'seconds' => $from && $to ? max(0, (int) $from->diffInSeconds($to, true)) : null,
                'offset' => $from && $origin ? max(0, (int) $origin->diffInSeconds($from, true)) : null,
                'ms' => $fromMs !== null && $toMs !== null ? max(0, (int) $toMs - (int) $fromMs) : null,
                'offset_ms' => $fromMs !== null && $originMs !== null ? max(0, (int) $fromMs - (int) $originMs) : null,
            ];
        }

        $total = $origin && $end ? max(0, (int) $origin->diffInSeconds($end, true)) : null;

        $totalMs = $originMs !== null && $endMs !== null ? max(0, $endMs - (int) $originMs) : null;

        return ['steps' => $steps, 'lineSteps' => $lineSteps, 'failedStep' => $failedStep, 'error' => $error, 'total' => $total, 'total_ms' => $totalMs, 'origin_ms' => $originMs];
    }

    /** The step a log line starts, if it is one of the sentences of STEPS (for the live push of the page). */
    public static function startsStep(string $line): ?string
    {
        $text = trim($line);
        foreach (self::STEPS as $key => [, , $patterns]) {
            foreach ($patterns as $pattern) {
                if (preg_match($pattern, $text)) {
                    return $key;
                }
            }
        }

        return null;
    }

    /**
     * One log line as escaped HTML with syntax colors (the ui-code-* classes of x-ui.code.block): a command as shell
     * (CodeHighlight), an output line with its URLs, paths, quoted text, hashes, numbers, a leading "Label:" and the
     * BuildKit step marks (#5, [2/4]). A rule line (=====) is dim.
     */
    public static function highlight(string $text, bool $command = false): string
    {
        if ($command) {
            return CodeHighlight::line($text, 'shell');
        }
        $escape = fn (string $value) => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $wrap = fn (string $type, string $value) => '<span class="ui-code-'.$type.'">'.$escape($value).'</span>';
        if (preg_match('/^\s*(=+|-+)\s*$/', $text)) {
            return $wrap('comment', $text);
        }
        $html = '';
        if (preg_match('/^([A-Z][A-Za-z ]{1,30}:)(?=\s)/', $text, $lead)) {
            $html = $wrap('key', $lead[1]);
            $text = substr($text, strlen($lead[1]));
        }
        $pattern = '~(?<attr>https?://[^\s\'"<>]+)|(?<string>"[^"]*"|\'[^\']*\')|(?<number>sha256[:@-]?[0-9a-f]{12,}|\b[0-9a-f]{12,}\b)'
            .'|(?<placeholder>(?<![\w.:/-])/[\w.\-/@]+)|(?<key>^#\d+\b|\[\s*\d+/\d+\])|(?<num>\b\d+(?:\.\d+)?(?:ms|s|m|h|B|kB|KB|MB|GB|%)?\b)~';
        $pos = 0;
        preg_match_all($pattern, $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL);
        foreach ($matches as $match) {
            [$value, $at] = $match[0];
            $type = collect(['attr', 'string', 'number', 'placeholder', 'key', 'num'])->first(fn ($group) => isset($match[$group][0]));
            $html .= $escape(substr($text, $pos, $at - $pos)).$wrap($type === 'num' ? 'number' : $type, $value);
            $pos = $at + strlen($value);
        }

        return $html.$escape(substr($text, $pos));
    }

    /**
     * @return list<string>
     */
    private static function expected(?Application $application): array
    {
        if ($application === null) {
            return ['prepare', 'helper', 'source', 'plan', 'build', 'start'];
        }

        return array_values(array_filter([
            'prepare',
            'helper',
            'source',
            $application->build_pack === 'dockerimage' ? null : 'plan',
            $application->build_pack === 'dockerimage' ? null : 'build',
            $application->build_pack !== 'dockerimage' && filled($application->docker_registry_image_name) ? 'push' : null,
            filled($application->pre_deployment_command) ? 'pre' : null,
            'start',
            $application->health_check_enabled && $application->build_pack !== 'dockercompose' ? 'health' : null,
            $application->build_pack !== 'dockercompose' ? 'traffic' : null,
            'switch',
            filled($application->post_deployment_command) ? 'post' : null,
        ]));
    }

    /** decode_remote_command_output() writes `Y-M-d H:i:s` in the server's time zone; only differences are used. */
    private static function time(?string $value): ?Carbon
    {
        if (blank($value)) {
            return null;
        }
        try {
            return Carbon::createFromFormat('Y-M-d H:i:s', $value) ?: null;
        } catch (Throwable) {
            return null;
        }
    }
}
