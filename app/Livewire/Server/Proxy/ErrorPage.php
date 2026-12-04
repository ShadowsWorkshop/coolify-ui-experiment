<?php

namespace App\Livewire\Server\Proxy;

use App\Actions\Proxy\SaveProxyErrorPages;
use App\Models\Server;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Component;

/**
 * "Error page" of Proxy › Config Files, for Caddy (Traefik has them as features on Proxy › Configuration): the error page
 * and the maintenance page in an editable file browser. The pages can hold private content, so only people who can
 * change the server get them.
 */
class ErrorPage extends Component
{
    use AuthorizesRequests;

    /** File => its key in $pages (a file name has a dot, which Livewire reads as a path). */
    public const KEYS = ['503.html' => 'page_503', 'maintenance.html' => 'maintenance'];

    public Server $server;

    /** @var array<string, string> key => the text in the editor */
    public array $pages = [];

    /** The file that the "Use the page of Coolify" confirmation is for. */
    public string $resetFile = '';

    public function mount(Server $server): void
    {
        $this->server = $server;
        $this->authorize('view', $server);
        if ($this->canUpdate()) {
            foreach (self::KEYS as $file => $key) {
                $this->pages[$key] = $server->proxyErrorPageText($file);
            }
        }
    }

    protected function rules(): array
    {
        return ['pages.*' => ['nullable', 'string', proxyPageSizeRule('custom error page')]];
    }

    private function canUpdate(): bool
    {
        return auth()->user()?->can('update', $this->server) ?? false;
    }

    /** One Save for every edited file. */
    public function save(): void
    {
        try {
            $this->authorize('update', $this->server);
            $this->validate();
            $changes = [];
            foreach (self::KEYS as $file => $key) {
                $changes[$file] = $this->server->proxyErrorPageValue($file, (string) ($this->pages[$key] ?? ''));
            }
            $this->store($changes);
            $this->dispatch('success', 'Pages saved.');
        } catch (\Throwable $e) {
            handleError($e, $this);
        }
    }

    /** The confirmation of a file's "Use the page of Coolify" (the file is in $resetFile). */
    public function useCoolifyPage(): void
    {
        try {
            $this->authorize('update', $this->server);
            if (! isset(self::KEYS[$this->resetFile])) {
                return;
            }
            $this->store([$this->resetFile => null]);
            $this->dispatch('success', 'Default page restored.');
        } catch (\Throwable $e) {
            handleError($e, $this);
        }
    }

    /** @param  array<string, ?string>  $changes */
    private function store(array $changes): void
    {
        SaveProxyErrorPages::run($this->server, $changes);
        foreach (array_keys($changes) as $file) {
            $this->pages[self::KEYS[$file]] = $this->server->proxyErrorPageText($file);
        }
        $this->dispatch('refreshServerShow');
    }

    public function render(): View
    {
        $canUpdate = $this->canUpdate();
        $files = $canUpdate ? collect(self::KEYS)->map(fn ($key) => (string) ($this->pages[$key] ?? ''))->all() : [];

        return view('livewire.server.proxy.error-page', [
            'canUpdate' => $canUpdate,
            'swarm' => $this->server->isSwarm(),
            'errorPageUsed' => $this->server->usesProxyErrorPage(),
            'files' => $files,
            'models' => collect(self::KEYS)->map(fn ($key) => 'pages.'.$key)->all(),
            'custom' => collect(array_keys(self::KEYS))->filter(fn ($file) => $this->server->proxyErrorPageSaved($file) !== null)->values()->all(),
            'root' => $this->server->proxyErrorPagesPath(),
        ]);
    }
}
