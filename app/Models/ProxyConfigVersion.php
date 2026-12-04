<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The files of a server's proxy (docker-compose.yml and dynamic/*) after one change: Proxy › Config shows what each
 * version changed and can roll back to it. The files can hold secrets (basic auth hashes, tokens), so they are encrypted.
 */
class ProxyConfigVersion extends Model
{
    /** Versions kept per server; older ones are deleted. */
    public const KEEP = 50;

    protected $fillable = ['server_id', 'number', 'summary', 'files', 'changed', 'user_id', 'by', 'result'];

    protected function casts(): array
    {
        return [
            'files' => 'encrypted:array',
            'changed' => 'array',
        ];
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }
}
