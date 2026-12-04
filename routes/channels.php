<?php

/*
|--------------------------------------------------------------------------
| Broadcast Channels
|--------------------------------------------------------------------------
|
| Here you may register all of the event broadcasting channels that your
| application supports. The given channel authorization callbacks are
| used to check if an authenticated user can listen to the channel.
|
*/

use App\Models\ApplicationDeploymentQueue;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('team.{teamId}', function (User $user, int $teamId) {
    if ($user->teams->pluck('id')->contains($teamId)) {
        return true;
    }

    return false;
});

Broadcast::channel('user.{userId}', function (User $user, int $userId) {
    return (int) $user->id === $userId;
});

// The progress of one deployment (DeploymentProgressed): for users who may view its application.
Broadcast::channel('deployment.{uuid}', function (User $user, string $uuid) {
    $application = ApplicationDeploymentQueue::query()->where('deployment_uuid', $uuid)->first()?->application;

    return $application !== null && $user->can('view', $application);
});
