<?php

use App\Models\Application;
use App\Models\ApplicationDeploymentQueue;
use App\Support\DeploymentSteps;
use Illuminate\Support\Carbon;

/**
 * Lines as decode_remote_command_output() gives them, one per second from 10:00:00.
 *
 * @param  list<string|array{0: string, 1?: bool, 2?: bool, 3?: bool}>  $lines  text, or [text, stderr, hidden, command]
 */
function stepLines(array $lines): Illuminate\Support\Collection
{
    return collect($lines)->values()->map(function ($line, int $second) {
        [$text, $stderr, $hidden, $command] = is_array($line) ? $line + [1 => false, 2 => false, 3 => false] : [$line, false, false, false];

        return [
            'line' => $text,
            'timestamp' => Carbon::create(2026, 11, 16, 10, 0, $second)->format('Y-M-d H:i:s'),
            'stderr' => $stderr,
            'hidden' => $hidden,
            'command' => $command,
        ];
    });
}

/** An application without a server: the log times stay in UTC, no database is needed. */
function stepApplication(array $attributes): Application
{
    return (new Application)->forceFill($attributes)->setRelation('destination', null);
}

function stepDeployment(string $status, ?string $finishedAt = null): ApplicationDeploymentQueue
{
    // Raw attributes, a Carbon end: a date string would need a database connection for its format.
    return (new ApplicationDeploymentQueue)->setRawAttributes([
        'status' => $status,
        'finished_at' => $finishedAt === null ? null : Carbon::parse($finishedAt, 'UTC'),
    ]);
}

it('splits a successful deployment into the steps it went through, with their times', function () {
    $lines = stepLines([
        'Starting deployment of acme/web:main to prod.',
        'Preparing container with helper image: coolify-helper.',
        'Importing acme/web:main (commit sha abc) to /artifacts/x.',
        'Image not found (web:abc). Building new image.',
        'Building docker image started.',
        'Building docker image completed.',
        'Rolling update started.',
        'New container started.',
        'Rolling update completed.',
    ]);

    $run = DeploymentSteps::of(stepDeployment('finished', '2026-11-16 10:00:10'), $lines, stepApplication(['build_pack' => 'dockerfile']));

    expect(collect($run['steps'])->map(fn ($step) => $step['key'].':'.$step['state'])->all())
        ->toBe(['prepare:done', 'helper:done', 'source:done', 'plan:done', 'build:done', 'start:done', 'switch:done'])
        ->and(collect($run['steps'])->firstWhere('key', 'build'))
        ->toMatchArray(['first' => 4, 'lines' => 2, 'offset' => 4, 'seconds' => 2])
        ->and(collect($run['steps'])->firstWhere('key', 'switch')['seconds'])->toBe(2)
        ->and($run['total'])->toBe(10)
        ->and($run['failedStep'])->toBeNull()
        ->and($run['lineSteps'])->toHaveCount(9);
});

it('marks the step a deployment failed in and keeps the cleanup lines in it', function () {
    $lines = stepLines([
        'Starting deployment of acme/web:main to prod.',
        'Importing acme/web:main (commit sha abc) to /artifacts/x.',
        ['git clone …', false, true, true],
        ['fatal: remote error: upload-pack: not our ref abc', false, true],
        ['========================================', true],
        ['Deployment failed: Command execution failed (exit code 128): docker exec x bash -c \'git clone …\'', true],
        ['Deployment failed. Removing the new version of your application.', true],
        'Gracefully shutting down build container: x',
    ]);

    $run = DeploymentSteps::of(stepDeployment('failed', '2026-11-16 10:00:08'), $lines, stepApplication(['build_pack' => 'dockerfile']));

    expect(collect($run['steps'])->map(fn ($step) => $step['key'].':'.$step['state'])->all())
        ->toBe(['prepare:done', 'source:failed', 'plan:notrun', 'build:notrun', 'start:notrun', 'traffic:notrun', 'switch:notrun'])
        ->and($run['failedStep'])->toBe('source')
        ->and($run['error'])->toBe('fatal: remote error: upload-pack: not our ref abc (exit code 128)');
});

it('says to turn on debug logs when the output of the failed command is hidden', function () {
    $lines = stepLines([
        'Starting deployment of acme/web:main to prod.',
        'Importing acme/web:main (commit sha abc) to /artifacts/x.',
        ['Deployment failed: Command execution failed (exit code 128): docker exec x bash -c \'git clone …\'', true],
    ]);

    $run = DeploymentSteps::of(stepDeployment('failed'), $lines, stepApplication(['build_pack' => 'dockerfile']));

    expect($run['error'])->toBe('A command failed with exit code 128. Turn on Debug logs to see its output.');
});

it('puts a blocked image in the scan step and names a pull of an image app Pull image', function () {
    $lines = stepLines([
        'Starting deployment of nginx:alpine to prod.',
        'Pulling image (nginx:alpine) to scan it before the start.',
        ['Deploy blocked: this image has a known exploited vulnerability.', true],
        ['Deployment failed.', true],
        'Gracefully shutting down build container: x',
    ]);

    $run = DeploymentSteps::of(stepDeployment('failed'), $lines, stepApplication(['build_pack' => 'dockerimage']));

    expect(collect($run['steps'])->map(fn ($step) => $step['key'].':'.$step['state'])->all())
        ->toBe(['prepare:done', 'source:done', 'scan:failed', 'start:notrun', 'traffic:notrun', 'switch:notrun'])
        ->and($run['error'])->toBe('Deploy blocked: this image has a known exploited vulnerability.');

    $pulled = DeploymentSteps::of(stepDeployment('finished'), stepLines([
        'Starting deployment of nginx:alpine to prod.',
        'Pulling latest image (nginx:alpine) from the registry.',
    ]), stepApplication(['build_pack' => 'dockerimage']));

    expect($pulled['steps'][1])->toMatchArray(['key' => 'source', 'label' => 'Pull image', 'icon' => 'docker']);
});

it('shows the steps still to come as waiting while a deployment runs, and never moves back', function () {
    $lines = stepLines([
        'Starting deployment of acme/web:main to prod.',
        'Importing acme/web:main (commit sha abc) to /artifacts/x.',
        'Building docker image started.',
        // A later sentence of an earlier step stays in the step that runs.
        'Importing acme/other:main (commit sha def) to /artifacts/y.',
    ]);

    $run = DeploymentSteps::of(stepDeployment('in_progress'), $lines, stepApplication(['build_pack' => 'dockerfile', 'health_check_enabled' => true]));

    expect(collect($run['steps'])->map(fn ($step) => $step['key'].':'.$step['state'])->all())
        ->toBe(['prepare:done', 'source:done', 'build:running', 'start:waiting', 'health:waiting', 'traffic:waiting', 'switch:waiting'])
        ->and($run['lineSteps'][3])->toBe('build');
});

it('has every step waiting for a queued deployment', function () {
    $run = DeploymentSteps::of(stepDeployment('queued'), collect(), stepApplication(['build_pack' => 'dockerimage']));

    expect(collect($run['steps'])->pluck('state')->unique()->all())->toBe(['waiting'])
        ->and(collect($run['steps'])->pluck('key')->all())->toBe(['prepare', 'helper', 'source', 'start', 'traffic', 'switch']);
});
