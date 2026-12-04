<?php

namespace App\Services;

use App\Models\Server;
use Illuminate\Http\UploadedFile;
use RuntimeException;

/**
 * Server icons in the instance image storage (local `images` disk or the S3 storage of the instance
 * settings): server-icons/{uuid}/icon.png when the browser sent its 256px transparent PNG (kept as it is),
 * else a compressed JPEG at server-icons/{uuid}/icon.jpg, like the project icons.
 */
class ServerIconStorageService extends AvatarStorageService
{
    public function storeServer(Server $server, UploadedFile $upload): void
    {
        $settings = instanceSettings();
        $storageType = $settings->avatar_storage_type === 's3' && $settings->avatar_s3_storage_id ? 's3' : 'local';
        $s3StorageId = $storageType === 's3' ? $settings->avatar_s3_storage_id : null;
        $disk = $this->disk($storageType, $s3StorageId);
        // The uuid is a path segment, so it must not leave the server-icons directory.
        if (preg_match('/\A[a-zA-Z0-9_-]+\z/', (string) $server->uuid) !== 1) {
            throw new RuntimeException('Unable to store the server icon: the server UUID is not valid.');
        }
        $png = $this->isSmallPng($upload);
        $path = "server-icons/{$server->uuid}/icon.".($png ? 'png' : 'jpg');
        $contents = $png ? file_get_contents($upload->getRealPath()) : $this->compress($upload);

        if (! $disk->put($path, $contents)) {
            throw new RuntimeException('Unable to store the server icon.');
        }

        $oldStorageType = $server->icon_storage_type;
        $oldS3StorageId = $server->icon_s3_storage_id;
        $oldPath = $server->icon_path;

        $server->forceFill([
            'icon_path' => $path,
            'icon_storage_type' => $storageType,
            'icon_s3_storage_id' => $s3StorageId,
        ])->save();

        if ($oldPath && ($oldPath !== $path || $oldStorageType !== $storageType || $oldS3StorageId !== $s3StorageId)) {
            $this->disk($oldStorageType ?? 'local', $oldS3StorageId)->delete($oldPath);
        }
    }

    public function serverContents(Server $server): ?string
    {
        if (! $server->icon_path) {
            return null;
        }

        try {
            $disk = $this->disk($server->icon_storage_type ?? 'local', $server->icon_s3_storage_id);
        } catch (RuntimeException) {
            return null;
        }

        return $disk->exists($server->icon_path) ? $disk->get($server->icon_path) : null;
    }

    /**
     * Deletes the icon file. `$save`: also clears the columns (false while the server is deleted).
     */
    public function deleteServer(Server $server, bool $save = true): void
    {
        if ($server->icon_path) {
            try {
                $this->disk($server->icon_storage_type ?? 'local', $server->icon_s3_storage_id)
                    ->delete($server->icon_path);
            } catch (RuntimeException) {
            }
        }

        if ($save) {
            $server->forceFill([
                'icon_path' => null,
                'icon_storage_type' => null,
                'icon_s3_storage_id' => null,
            ])->save();
        }
    }
}
