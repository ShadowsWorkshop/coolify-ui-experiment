<?php

namespace App\Actions\Star;

use App\Models\Star;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

/**
 * Stars or unstars a resource for a user. Only starrable types the user can view.
 */
class ToggleStar
{
    /**
     * @return bool True when the resource is starred after the call.
     */
    public function handle(User $user, Model $resource): bool
    {
        $type = $resource->getMorphClass();
        abort_unless(in_array($type, Star::STARRABLE_TYPES, true), 404);
        Gate::forUser($user)->authorize('view', $resource);

        $star = $user->stars()->where('starrable_type', $type)->where('starrable_id', $resource->getKey());

        if ($star->exists()) {
            $star->delete();

            return false;
        }

        $user->stars()->create([
            'starrable_type' => $type,
            'starrable_id' => $resource->getKey(),
            'position' => ($user->stars()->max('position') ?? -1) + 1,
        ]);

        return true;
    }

    /**
     * IDs of the resources of one type that the user starred.
     *
     * @param  class-string<Model>  $type
     * @return list<int>
     */
    public static function starredIds(User $user, string $type): array
    {
        return $user->stars()->where('starrable_type', (new $type)->getMorphClass())
            ->pluck('starrable_id')->map(fn ($id) => (int) $id)->all();
    }
}
