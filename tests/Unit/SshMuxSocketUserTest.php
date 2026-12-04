<?php

use App\Helpers\SshMultiplexingHelper;
use App\Jobs\CleanupStaleMultiplexedConnections;

it('gives a socket of its own to a system user that does not own the socket folder', function () {
    // www-data (33) owns the folder: the plain name. root (0), the queue worker: its own socket.
    expect(SshMultiplexingHelper::muxUserSuffixFor(33, 33))->toBe('')
        ->and(SshMultiplexingHelper::muxUserSuffixFor(33, 0))->toBe('.u0')
        ->and(SshMultiplexingHelper::muxUserSuffixFor(false, 0))->toBe('');
});

it('finds the server of a socket of another system user', function () {
    $extract = (new ReflectionClass(CleanupStaleMultiplexedConnections::class))->getMethod('extractServerUuidFromMuxFile');
    $job = (new ReflectionClass(CleanupStaleMultiplexedConnections::class))->newInstanceWithoutConstructor();

    expect($extract->invoke($job, 'mux_abc123'))->toBe('abc123')
        ->and($extract->invoke($job, 'mux_abc123.u0'))->toBe('abc123')
        ->and($extract->invoke($job, 'mux_localhost.u1000'))->toBe('localhost');
});
