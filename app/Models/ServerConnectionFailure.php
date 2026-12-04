<?php

namespace App\Models;

use App\Support\ServerRouteCheck;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use Stevebauman\Purify\Facades\Purify;

/**
 * One failed connection check or validation of a server (Server › Connection, "Failure history"). The same failure
 * again within an hour counts on its row, so that a server that stays down does not fill the history.
 */
class ServerConnectionFailure extends Model
{
    /** Rows kept per server; older ones are deleted. */
    public const KEEP = 100;

    private const MERGE_MINUTES = 60;

    /** A validation writes its output just after the connection check that failed: both are one failure. */
    private const SAME_RUN_MINUTES = 2;

    public const SOURCES = ['route_check' => 'Route check', 'connection' => 'Connection check', 'automatic' => 'Automatic check', 'validation' => 'Validation'];

    public const STEPS = ['resolve' => 'Resolve the address', 'port' => 'Port', 'ssh' => 'SSH handshake', 'hostkey' => 'Host key', 'auth' => 'Sign in', 'run' => 'Run a test command'];

    /** By the kind of ServerRouteCheck: [title, what to do]. */
    public const CAUSES = [
        'address' => ['No address yet', 'Enter the address of the server, then check again.'],
        'resolve' => ['The address does not resolve', 'DNS has no record for this hostname. Check the spelling, or use the IP address of the server.'],
        'port' => ['The SSH port did not answer', 'A firewall blocks the port, SSH listens on another port, or the address is wrong.'],
        'ssh' => ['No SSH server answered', 'The port is open, but an SSH server did not answer on it, or it closed the connection.'],
        'hostkey' => ['The host key changed', 'The server sent another host key than the saved one. Compare it in the Security section before you trust it.'],
        'auth' => ['Permission denied', 'The server does not accept the SSH key for this user. Add the public key to authorized_keys, or pick the key that the server knows.'],
        'key' => ['The SSH key cannot be used', 'Coolify could not load the SSH key of this server. Pick another key, or add the key again.'],
        'sudo' => ['sudo asks for a password', 'Use the root user, or give this user sudo without a password.'],
        'command' => ['The test command failed', 'Coolify signed in, but the test command did not run.'],
        'disabled' => ['Coolify does not connect to this server', 'The server is disabled. Enable it, then check again.'],
        'validation' => ['Validation failed', 'Fix the cause in the output, then validate the server again.'],
    ];

    protected $fillable = ['server_id', 'source', 'step', 'kind', 'message', 'output', 'checks', 'occurrences', 'last_seen_at'];

    protected function casts(): array
    {
        return ['checks' => 'array', 'occurrences' => 'integer', 'last_seen_at' => 'datetime'];
    }

    public function setOutputAttribute(?string $value): void
    {
        $this->attributes['output'] = $value !== null ? Purify::config('validation_logs')->clean(remove_iip($value)) : null;
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    public function title(): string
    {
        return self::CAUSES[$this->kind][0] ?? 'The connection failed';
    }

    public function advice(): ?string
    {
        return self::CAUSES[$this->kind][1] ?? null;
    }

    /** Saves a failure. It never stops the check that reports it. Without a kind, the error text gives step and kind. */
    public static function record(Server $server, string $source, ?string $message, ?array $checks = null, ?string $kind = null, ?string $step = null, ?string $output = null): void
    {
        rescue(function () use ($server, $source, $message, $checks, $kind, $step, $output) {
            if ($kind === null) {
                [$step, $kind] = ServerRouteCheck::classify((string) $message);
            }
            $message = filled($message) ? Str::limit(trim(remove_iip($message)), 4000) : null;
            $latest = self::latestOf($server);
            if ($latest && $latest->source === $source && $latest->kind === $kind && $latest->message === $message && $latest->last_seen_at->gte(now()->subMinutes(self::MERGE_MINUTES))) {
                $latest->update(['occurrences' => $latest->occurrences + 1, 'last_seen_at' => now(), 'checks' => $checks ?? $latest->checks, 'output' => $output ?? $latest->output]);

                return;
            }
            self::create(['server_id' => $server->id, 'source' => $source, 'step' => $step, 'kind' => $kind,
                'message' => $message, 'output' => $output, 'checks' => $checks, 'last_seen_at' => now()]);
            $old = self::where('server_id', $server->id)->orderByDesc('last_seen_at')->orderByDesc('id')->skip(self::KEEP)->take(self::KEEP)->pluck('id');
            if ($old->isNotEmpty()) {
                self::whereIn('id', $old)->delete();
            }
        });
    }

    /** The output of a failed validation: on the connection failure it comes from, else a failure of its own. */
    public static function recordValidation(Server $server, string $output): void
    {
        rescue(function () use ($server, $output) {
            $latest = self::latestOf($server);
            if ($latest && $latest->output === null && $latest->last_seen_at->gte(now()->subMinutes(self::SAME_RUN_MINUTES))) {
                $latest->update(['source' => 'validation', 'output' => $output]);

                return;
            }
            $text = trim(html_entity_decode(strip_tags(preg_replace('/<br\s*\/?>/i', "\n", $output))));
            self::record($server, 'validation', $text, kind: 'validation', output: $output);
        });
    }

    private static function latestOf(Server $server): ?self
    {
        return self::where('server_id', $server->id)->orderByDesc('last_seen_at')->orderByDesc('id')->first();
    }
}
