<?php

namespace App\Services;

use App\Models\Project;
use Illuminate\Http\UploadedFile;
use RuntimeException;

class ProjectIconStorageService extends AvatarStorageService
{
    public function storeProject(Project $project, UploadedFile $upload): void
    {
        $contents = $this->isSmallPng($upload) ? file_get_contents($upload->getRealPath()) : $this->compress($upload);

        $this->storeProjectContents($project, $contents);
    }

    /**
     * Stores an icon that is already processed (the browser's transparent PNG or a compressed JPEG), for
     * example one from a server transfer bundle. The file name follows the contents: icon.png or icon.jpg.
     */
    public function storeProjectContents(Project $project, string $contents): void
    {
        $settings = instanceSettings();
        $storageType = $settings->avatar_storage_type === 's3' && $settings->avatar_s3_storage_id ? 's3' : 'local';
        $s3StorageId = $storageType === 's3' ? $settings->avatar_s3_storage_id : null;
        $disk = $this->disk($storageType, $s3StorageId);
        // The uuid is a path segment, so it must not leave the project-icons directory.
        if (preg_match('/\A[a-zA-Z0-9_-]+\z/', (string) $project->uuid) !== 1) {
            throw new RuntimeException('Unable to store the project icon: the project UUID is not valid.');
        }
        $path = "project-icons/{$project->uuid}/icon.".(self::imageType($contents) === 'image/png' ? 'png' : 'jpg');

        if (! $disk->put($path, $contents)) {
            throw new RuntimeException('Unable to store the project icon.');
        }

        $oldStorageType = $project->icon_storage_type;
        $oldS3StorageId = $project->icon_s3_storage_id;
        $oldPath = $project->icon_path;

        $project->forceFill([
            'icon_path' => $path,
            'icon_storage_type' => $storageType,
            'icon_s3_storage_id' => $s3StorageId,
        ])->save();

        if ($oldPath && ($oldPath !== $path || $oldStorageType !== $storageType || $oldS3StorageId !== $s3StorageId)) {
            $this->disk($oldStorageType ?? 'local', $oldS3StorageId)->delete($oldPath);
        }
    }

    public function projectContents(Project $project): ?string
    {
        if (! $project->icon_path) {
            return null;
        }

        try {
            $disk = $this->disk($project->icon_storage_type ?? 'local', $project->icon_s3_storage_id);
        } catch (RuntimeException) {
            return null;
        }

        return $disk->exists($project->icon_path) ? $disk->get($project->icon_path) : null;
    }

    public function deleteProject(Project $project): void
    {
        if ($project->icon_path) {
            try {
                $this->disk($project->icon_storage_type ?? 'local', $project->icon_s3_storage_id)
                    ->delete($project->icon_path);
            } catch (RuntimeException) {
            }
        }

        $project->forceFill([
            'icon_path' => null,
            'icon_storage_type' => null,
            'icon_s3_storage_id' => null,
        ])->save();
    }
}
