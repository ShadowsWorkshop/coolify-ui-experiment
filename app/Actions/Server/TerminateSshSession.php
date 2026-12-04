<?php

namespace App\Actions\Server;

use App\Models\Server;
use InvalidArgumentException;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Ends one SSH session on a server (Security › Overview): stops the sshd process of the session. The process must
 * still be the session of that user ("sshd: deploy@pts/0"), so a process ID that the system gave to another process
 * since the check is never stopped.
 */
class TerminateSshSession
{
    use AsAction;

    /** True when the session ended; false when it was already gone. */
    public function handle(Server $server, int $pid, string $user): bool
    {
        if ($pid < 2 || preg_match('/^[A-Za-z0-9_][A-Za-z0-9_.-]*\$?$/', $user) !== 1) {
            throw new InvalidArgumentException('Not an SSH session.');
        }
        $user = preg_quote($user, '/');
        $output = (string) instant_remote_process([
            "sh -c 'if ps -o args= -p {$pid} 2>/dev/null | grep -Eq \"^sshd(-session)?: {$user}@\"; then kill {$pid} && echo ended; else echo gone; fi'",
        ], $server, timeout: 30);

        return str_contains($output, 'ended');
    }
}
