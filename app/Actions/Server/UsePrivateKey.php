<?php

namespace App\Actions\Server;

use App\Models\PrivateKey;
use App\Models\Server;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Connects a server with another private key of its team and checks that the key works.
 * When the check fails, the server keeps its old key. Used by the Connection page and the
 * SSH key field of the Connection section.
 */
class UsePrivateKey
{
    /**
     * Throws AuthorizationException without update access to the server, and ThrottleRequestsException
     * when the team checks connections too often.
     *
     * @return string|null An error message, or null when the server uses the key now.
     */
    public function handle(Server $server, int|string|null $privateKeyId): ?string
    {
        $privateKey = PrivateKey::where('team_id', $server->team_id)->find($privateKeyId);

        if (is_null($privateKey)) {
            return 'You are not allowed to use this private key.';
        }

        Gate::authorize('update', $server);

        if ($server->isTransferredAway()) {
            return 'The private key of a transferred server cannot be changed.';
        }

        Server::throttleValidation($server->team_id, $server->ip);

        try {
            DB::transaction(function () use ($server, $privateKey) {
                $server->privateKey()->associate($privateKey);
                $server->save();
                ['uptime' => $uptime, 'error' => $error] = $server->validateConnection(justCheckingNewKey: true);
                if (! $uptime) {
                    throw new \Exception(self::unreachableMessage($error));
                }
            });
        } catch (\Exception $e) {
            $server->refresh();
            $server->validateConnection();

            return $e->getMessage();
        }

        return null;
    }

    public static function unreachableMessage(?string $error): string
    {
        $sanitizedError = htmlspecialchars($error ?? '', ENT_QUOTES, 'UTF-8');

        return 'Server is not reachable.<br><br>Check this <a target="_blank" class="underline" href="https://coolify.io/docs/knowledge-base/server/openssh">documentation</a> for further help.<br><br>Error: '.$sanitizedError;
    }
}
