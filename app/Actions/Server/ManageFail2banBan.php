<?php

namespace App\Actions\Server;

use App\Models\Server;
use InvalidArgumentException;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Bans or unbans one address (or network) in a fail2ban jail of a server (Security › Login Guard), with
 * `fail2ban-client set <JAIL> banip|unbanip <IP>` (fail2ban-client(1)).
 *
 * `banip` has no time: a ban gets the ban time of the jail at that moment. For a ban with another time the ban time
 * of the jail is set, the address is banned and the ban time is set back, in one script. A ban of the jail that
 * starts in that moment gets the other time too; the setting in the files of the server does not change.
 */
class ManageFail2banBan
{
    use AsAction;

    /** The times of a manual ban, in seconds; -1 does not end. */
    public const DURATIONS = [3600 => '1 hour', 86400 => '1 day', 604800 => '1 week', 2592000 => '30 days', -1 => 'Until I unban it'];

    public function handle(Server $server, string $operation, string $address, string $jail = 'sshd', ?int $seconds = null): void
    {
        if (! in_array($operation, ['ban', 'unban'], true) || preg_match('/^[A-Za-z0-9_.-]{1,64}$/', $jail) !== 1 || ! ConfigureLoginGuard::validAddress($address)) {
            throw new InvalidArgumentException('Not an address of a fail2ban jail.');
        }
        if ($seconds !== null && ! array_key_exists($seconds, self::DURATIONS)) {
            throw new InvalidArgumentException('Not a ban time.');
        }

        instant_remote_process(self::commands($operation, $address, $jail, $seconds), $server, timeout: 30);
    }

    /**
     * @return list<string>
     */
    public static function commands(string $operation, string $address, string $jail, ?int $seconds): array
    {
        if ($operation === 'unban') {
            return ["fail2ban-client set {$jail} unbanip {$address}"];
        }
        if ($seconds === null) {
            return ["fail2ban-client set {$jail} banip {$address}"];
        }

        return [
            "sh -c 'old=\$(fail2ban-client get {$jail} bantime) && fail2ban-client set {$jail} bantime {$seconds} >/dev/null && fail2ban-client set {$jail} banip {$address}; rc=\$?; [ -n \"\$old\" ] && fail2ban-client set {$jail} bantime \"\$old\" >/dev/null; exit \$rc'",
        ];
    }
}
