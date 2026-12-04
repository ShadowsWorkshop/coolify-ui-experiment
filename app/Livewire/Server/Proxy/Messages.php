<?php

namespace App\Livewire\Server\Proxy;

use App\Models\Server;
use App\Support\ProxyLog;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * "Proxy messages" of Proxy › Overview: Traefik's own warnings and errors of a time span, grouped by kind (a row opens
 * what it means and its newest lines). The log is read over SSH after the page has loaded (wire:init).
 */
class Messages extends Component
{
    use AuthorizesRequests;
    use WithPagination;

    public Server $server;

    #[Url]
    public string $within = '24h';

    /** Page size (the page is the query value `groups`). */
    public int $groupsPerPage = 10;

    public bool $ready = false;

    public function mount(Server $server): void
    {
        $this->server = $server;
        $this->authorize('view', $server);
    }

    public function loadMessages(): void
    {
        $this->ready = true;
    }

    public function updated(string $property): void
    {
        $this->within = array_key_exists($this->within, ProxyLog::WITHIN) ? $this->within : '24h';
        $this->groupsPerPage = max(1, min(100, $this->groupsPerPage));
        if (in_array($property, ['within', 'groupsPerPage'], true)) {
            $this->resetPage('groups');
        }
    }

    public function refresh(): void
    {
        cache()->forget("server:{$this->server->id}:proxy-log:{$this->within}");
    }

    public function render(): View
    {
        $log = $this->ready ? ProxyLog::read($this->server, $this->within) : ['messages' => [], 'read_at' => null, 'ok' => true];

        // By kind and text (numbers and addresses out, so repeats group).
        $groups = collect($log['messages'])->groupBy(fn ($m) => $m['kind']['key'].'|'.$m['group'])->map(fn ($lines) => [
            'key' => md5($lines[0]['kind']['key'].$lines[0]['text']),
            'kind' => $lines[0]['kind'],
            'level' => $lines->contains('level', 'error') ? 'error' : 'warn',
            'note' => $lines[0]['note'],
            'text' => $lines[0]['text'],
            'count' => $lines->count(),
            'last' => $lines[0]['at'],
            'lines' => $lines->take(5)->values()->all(),
        ])->sortByDesc(fn ($g) => [$g['level'] === 'error', $g['count']])->values();
        $page = max(1, min($this->getPage('groups'), (int) ceil(max(1, $groups->count()) / $this->groupsPerPage)));

        return view('livewire.server.proxy.messages', [
            'ok' => $log['ok'],
            'messageGroups' => new LengthAwarePaginator($groups->forPage($page, $this->groupsPerPage)->values(), $groups->count(), $this->groupsPerPage, $page),
        ]);
    }
}
