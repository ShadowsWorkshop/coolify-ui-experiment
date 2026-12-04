<?php

namespace App\Livewire\Project\Application;

use App\Models\Application;
use App\Services\ApplicationIconStorageService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Icon field of the application General page (x-icon-upload): upload and remove. The icon replaces the build
 * logo of the application in the breadcrumb, the resource lists and the dashboard (resource_logo()).
 */
class Icon extends Component
{
    use AuthorizesRequests;
    use WithFileUploads;

    public Application $application;

    public $icon;

    public function mount(Application $application): void
    {
        $this->authorize('view', $application);
        $this->application = $application;
    }

    public function uploadIcon(ApplicationIconStorageService $iconStorage): bool
    {
        try {
            $this->authorize('update', $this->application);
            $this->validate([
                'icon' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120', 'dimensions:max_width=6000,max_height=6000'],
            ]);
            $iconStorage->storeApplication($this->application, $this->icon);
            $this->reset('icon');
            $this->application->refresh();
            $this->dispatch('success', 'Application icon updated.');

            return true;
        } catch (\Throwable $e) {
            handleError($e, $this);

            return false;
        }
    }

    public function removeIcon(ApplicationIconStorageService $iconStorage): void
    {
        try {
            $this->authorize('update', $this->application);
            $iconStorage->deleteApplication($this->application);
            $this->application->refresh();
            $this->dispatch('success', 'Application icon removed.');
        } catch (\Throwable $e) {
            handleError($e, $this);
        }
    }

    public function render()
    {
        return view('livewire.project.application.icon');
    }
}
