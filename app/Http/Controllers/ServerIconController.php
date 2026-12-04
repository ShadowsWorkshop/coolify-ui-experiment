<?php

namespace App\Http\Controllers;

use App\Models\Server;
use App\Services\ServerIconStorageService;
use Illuminate\Http\Response;

class ServerIconController extends Controller
{
    public function __invoke(string $server_uuid, ServerIconStorageService $iconStorage): Response
    {
        $server = Server::ownedByCurrentTeam()->where('uuid', $server_uuid)->firstOrFail();
        abort_unless(auth()->user()?->can('view', $server), 404);
        $contents = $iconStorage->serverContents($server);

        abort_if($contents === null, 404);

        return response($contents, 200, [
            'Content-Type' => ServerIconStorageService::imageType($contents),
            'Cache-Control' => 'private, max-age=31536000, immutable',
        ]);
    }
}
