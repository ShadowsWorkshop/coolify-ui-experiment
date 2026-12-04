<?php

namespace App\Livewire\Project\Application\Preview;

use App\Models\Application;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Attributes\Validate;
use Livewire\Component;
use Spatie\Url\Url;

class Form extends Component
{
    use AuthorizesRequests;

    public Application $application;

    #[Validate('required')]
    public string $previewUrlTemplate;

    public function mount()
    {
        try {
            // The field holds the template as stored (with {{domain}}); the page shows an example address next to it.
            $this->previewUrlTemplate = $this->application->preview_url_template;
        } catch (\Throwable $e) {
            return handleError($e, $this);
        }
    }

    public function submit()
    {
        try {
            $this->authorize('update', $this->application);
            $this->resetErrorBag();
            $this->validate();
            $this->application->preview_url_template = str_replace(' ', '', $this->previewUrlTemplate);
            $this->application->save();
            $this->previewUrlTemplate = $this->application->preview_url_template;
            $this->dispatch('success', 'Preview address saved.');
        } catch (\Throwable $e) {
            return handleError($e, $this);
        }
    }

    public function resetToDefault()
    {
        try {
            $this->authorize('update', $this->application);
            $this->application->preview_url_template = '{{pr_id}}.{{domain}}';
            $this->previewUrlTemplate = $this->application->preview_url_template;
            $this->application->save();
            $this->dispatch('success', 'Preview address saved.');
        } catch (\Throwable $e) {
            return handleError($e, $this);
        }
    }

    public function generateRealUrl()
    {
        if (data_get($this->application, 'fqdn')) {
            $firstFqdn = str($this->application->fqdn)->before(',');
            $url = Url::fromString($firstFqdn);
            $host = $url->getHost();
            $this->previewUrlTemplate = str($this->application->preview_url_template)->replace('{{domain}}', $host);
        }
    }
}
