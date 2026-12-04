<?php

namespace App\Support;

/**
 * A failed deployment in plain words: what went wrong, what to do, and the action that helps (a button on the
 * deployment page). Known error texts of git, Docker and Coolify; anything else says which step failed.
 */
final class DeploymentFailure
{
    /**
     * @return array{title: string, hint: string, action: ?string}
     *                                                             `action`: latest (deploy the latest commit), source (the Git source page), server (the server page),
     *                                                             healthcheck (the Health check feature), retry (deploy this commit again), or null.
     */
    public static function explain(?string $error, ?string $step, string $stepLabel, ?string $commit): array
    {
        $text = strtolower((string) $error);
        $short = $commit && preg_match('/^[0-9a-f]{7,}$/i', $commit) ? substr($commit, 0, 7) : $commit;
        $has = fn (string ...$needles) => collect($needles)->contains(fn ($needle) => str_contains($text, $needle));

        return match (true) {
            $has('not our ref', "couldn't find remote ref", 'did not match any', 'unknown revision', 'reference is not a tree') => [
                'title' => 'Commit '.($short ?: '').' is not in the repository',
                'hint' => 'It may have been removed by a force-push, or it is on another branch. Deploy the latest commit instead.',
                'action' => 'latest',
            ],
            $has('permission denied (publickey)', 'repository not found', 'authentication failed', 'could not read username', 'host key verification failed') => [
                'title' => 'Coolify cannot read the repository',
                'hint' => 'The deploy key, the GitHub App or the access token has no access, or the repository moved. Check the Git source.',
                'action' => 'source',
            ],
            $has('could not resolve host', 'connection timed out', 'network is unreachable', 'temporary failure in name resolution') => [
                'title' => 'The server cannot reach the network',
                'hint' => 'A host name did not resolve or a connection timed out. Check the DNS and the firewall of the server, then try again.',
                'action' => 'retry',
            ],
            $has('no space left on device') => [
                'title' => 'The server is out of disk space',
                'hint' => 'Free space on the server (old images and build cache), then try again.',
                'action' => 'server',
            ],
            $has('pull access denied', 'manifest unknown', 'manifest for', 'not found: manifest') => [
                'title' => 'The image cannot be pulled',
                'hint' => 'The image or its tag does not exist, or it is private and the server has no login for its registry.',
                'action' => 'retry',
            ],
            $has('timeout of', 'timed out after') => [
                'title' => 'The deployment took too long',
                'hint' => 'It stopped at '.$stepLabel.'. Increase the deployment timeout in the server settings, or make the step faster.',
                'action' => 'server',
            ],
            $has('unhealthy', 'healthcheck') => [
                'title' => 'The new container did not become healthy',
                'hint' => 'The health check failed, so the old version keeps running. Check the port and the path of the health check.',
                'action' => 'healthcheck',
            ],
            $step === 'build' => [
                'title' => 'The build failed',
                'hint' => 'The build command stopped with an error. The log shows the output of the build.',
                'action' => 'retry',
            ],
            default => [
                'title' => 'Failed at '.$stepLabel,
                'hint' => 'The log of this step shows what happened.',
                'action' => 'retry',
            ],
        };
    }
}
