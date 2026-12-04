<?php

namespace App\Services;

use App\Models\Application;
use Illuminate\Http\UploadedFile;
use RuntimeException;

/**
 * Application icons in the instance image storage (local `images` disk or the S3 storage of the instance
 * settings): application-icons/{uuid}/icon.png when the browser sent its 256px transparent PNG (kept as it is),
 * else a compressed JPEG at application-icons/{uuid}/icon.jpg, like the project icons.
 */
class ApplicationIconStorageService extends AvatarStorageService
{
    public function storeApplication(Application $application, UploadedFile $upload): void
    {
        $settings = instanceSettings();
        $storageType = $settings->avatar_storage_type === 's3' && $settings->avatar_s3_storage_id ? 's3' : 'local';
        $s3StorageId = $storageType === 's3' ? $settings->avatar_s3_storage_id : null;
        $disk = $this->disk($storageType, $s3StorageId);
        // The uuid is a path segment, so it must not leave the application-icons directory.
        if (preg_match('/\A[a-zA-Z0-9_-]+\z/', (string) $application->uuid) !== 1) {
            throw new RuntimeException('Unable to store the application icon: the application UUID is not valid.');
        }
        $png = $this->isSmallPng($upload);
        $path = "application-icons/{$application->uuid}/icon.".($png ? 'png' : 'jpg');
        $contents = $png ? file_get_contents($upload->getRealPath()) : $this->compress($upload);

        if (! $disk->put($path, $contents)) {
            throw new RuntimeException('Unable to store the application icon.');
        }

        $oldStorageType = $application->icon_storage_type;
        $oldS3StorageId = $application->icon_s3_storage_id;
        $oldPath = $application->icon_path;

        $application->forceFill([
            'icon_path' => $path,
            'icon_storage_type' => $storageType,
            'icon_s3_storage_id' => $s3StorageId,
        ])->save();

        if ($oldPath && ($oldPath !== $path || $oldStorageType !== $storageType || $oldS3StorageId !== $s3StorageId)) {
            $this->disk($oldStorageType ?? 'local', $oldS3StorageId)->delete($oldPath);
        }
    }

    public function applicationContents(Application $application): ?string
    {
        if (! $application->icon_path) {
            return null;
        }

        try {
            $disk = $this->disk($application->icon_storage_type ?? 'local', $application->icon_s3_storage_id);
        } catch (RuntimeException) {
            return null;
        }

        return $disk->exists($application->icon_path) ? $disk->get($application->icon_path) : null;
    }

    /**
     * Deletes the icon file. `$save`: also clears the columns (false while the application is deleted).
     */
    public function deleteApplication(Application $application, bool $save = true): void
    {
        if ($application->icon_path) {
            try {
                $this->disk($application->icon_storage_type ?? 'local', $application->icon_s3_storage_id)
                    ->delete($application->icon_path);
            } catch (RuntimeException) {
            }
        }

        if ($save) {
            $application->forceFill([
                'icon_path' => null,
                'icon_storage_type' => null,
                'icon_s3_storage_id' => null,
            ])->save();
        }
    }
}
