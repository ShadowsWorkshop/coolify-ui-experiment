<?php

namespace App\Http\Controllers;

use App\Models\Application;
use App\Services\ApplicationIconStorageService;
use Illuminate\Http\Response;

class ApplicationIconController extends Controller
{
    public function __invoke(string $project_uuid, string $environment_uuid, string $application_uuid, ApplicationIconStorageService $iconStorage): Response
    {
        $application = Application::ownedByCurrentTeam()->where('uuid', $application_uuid)->firstOrFail();
        abort_unless(auth()->user()?->can('view', $application), 404);
        $contents = $iconStorage->applicationContents($application);

        abort_if($contents === null, 404);

        return response($contents, 200, [
            'Content-Type' => ApplicationIconStorageService::imageType($contents),
            'Cache-Control' => 'private, max-age=31536000, immutable',
        ]);
    }
}
