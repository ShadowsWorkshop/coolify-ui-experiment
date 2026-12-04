<?php

namespace App\Livewire\Server\Proxy;

use App\Enums\ProxyTypes;
use App\Models\Server;
use App\Support\ProxyLog;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Proxy › Errors: every warning and error that Traefik wrote in a time span, a page at a time (a row opens below itself,
 * as Recent activity). Proxy › Overview groups them by kind (Messages).
 */
class Errors extends Component
{
    use AuthorizesRequests;
    use WithPagination;

    public const LEVEL = ['all' => 'All levels', 'error' => 'Errors', 'warn' => 'Warnings'];

    public Server $server;

    #[Url]
    public string $within = '24h';

    #[Url]
    public string $level = 'all';

    #[Url]
    public string $search = '';

    public int $perPage = 10;

    public function mount(string $server_uuid): void
    {
        $this->server = Server::ownedByCurrentTeam()->whereUuid($server_uuid)->firstOrFail();
        $this->authorize('view', $this->server);
    }

    public function updated(string $property): void
    {
        $this->within = array_key_exists($this->within, ProxyLog::WITHIN) ? $this->within : '24h';
        $this->level = array_key_exists($this->level, self::LEVEL) ? $this->level : 'all';
        $this->perPage = max(1, min(100, $this->perPage));
        if (in_array($property, ['within', 'level', 'search', 'perPage'], true)) {
            $this->resetPage();
        }
    }

    public function refresh(): void
    {
        cache()->forget("server:{$this->server->id}:proxy-log:{$this->within}");
    }

    public function render(): View
    {
        $traefik = $this->server->proxyType() === ProxyTypes::TRAEFIK->value && $this->server->isFunctional();
        $log = $traefik ? ProxyLog::read($this->server, $this->within) : ['requests' => [], 'messages' => [], 'read_at' => now()->toIso8601String(), 'ok' => false];

        $messages = collect($log['messages']);
        $term = mb_strtolower(trim($this->search));
        $shown = $messages
            ->filter(fn ($m) => $this->level === 'all' || $m['level'] === $this->level)
            ->filter(fn ($m) => $term === '' || str_contains(mb_strtolower($m['text'].' '.implode(' ', $m['fields'])), $term))
            ->values();
        $page = max(1, min($this->getPage(), (int) ceil(max(1, $shown->count()) / $this->perPage)));

        return view('livewire.server.proxy.errors', [
            'traefik' => $traefik,
            'ok' => $log['ok'],
            'levelCounts' => ['all' => $messages->count(), 'error' => $messages->where('level', 'error')->count(), 'warn' => $messages->where('level', 'warn')->count()],
            'shown' => new LengthAwarePaginator($shown->forPage($page, $this->perPage)->values(), $shown->count(), $this->perPage, $page),
        ]);
    }
}
