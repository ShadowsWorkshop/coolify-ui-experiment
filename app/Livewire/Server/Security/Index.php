<?php

namespace App\Livewire\Server\Security;

use App\Actions\Server\CheckExposure;
use App\Actions\Server\TerminateSshSession;
use App\Models\Server;
use App\Support\ServerExposure;
use App\Support\ServerSecurityAttention;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Security › Overview of a server: what to fix (App\Support\ServerSecurityAttention, with "ignore" as the server
 * Overview), the open ports and the open SSH sessions (App\Support\ServerExposure, from the exposure check over
 * SSH). The exposure check runs on load when it is older than five minutes, and with "Check now".
 */
class Index extends Component
{
    use AuthorizesRequests;
    use WithPagination;

    /** An exposure check older than this runs again when the page opens. */
    public const STALE_AFTER_MINUTES = 5;

    public Server $server;

    /** Rows per page of the Open ports and the SSH sessions tables (the shared page size menu). */
    public int $portsPerPage = 10;

    public int $sessionsPerPage = 10;

    public function mount(string $server_uuid)
    {
        try {
            $this->server = Server::ownedByCurrentTeam()->whereUuid($server_uuid)->firstOrFail();
        } catch (\Throwable) {
            return redirect()->route('server.index');
        }
        $this->authorize('update', $this->server);
    }

    public function updatedPortsPerPage(): void
    {
        $this->resetPage('portsPage');
    }

    public function updatedSessionsPerPage(): void
    {
        $this->resetPage('sessionsPage');
    }

    /** Runs on load (wire:init): checks again when the last check is old. */
    public function checkExposureIfStale(): void
    {
        $checkedAt = $this->server->settings->exposure_checked_at;
        if ($checkedAt === null || $checkedAt->lt(now()->subMinutes(self::STALE_AFTER_MINUTES))) {
            $this->checkExposure();
        }
    }

    public function checkExposure(): void
    {
        $this->authorize('update', $this->server);
        if (! $this->server->isFunctional()) {
            return;
        }
        CheckExposure::run($this->server);
        $this->server->settings->refresh();
    }

    /** Ends one SSH session of the last check. Not the connection of Coolify: Coolify opens it again at once. */
    public function terminateSession(int $pid): void
    {
        try {
            $this->authorize('update', $this->server);
            $session = collect(ServerExposure::sessions($this->server))->firstWhere('pid', $pid);
            if ($session === null || $session['coolify'] || ! $this->server->isFunctional()) {
                return;
            }
            $ended = TerminateSshSession::run($this->server, $pid, $session['user']);
            auditLog('ui.server.ssh_session.terminated', [
                'team_id' => $this->server->team_id,
                'server_uuid' => $this->server->uuid,
                'server_name' => $this->server->name,
                'user' => $session['user'],
                'from' => $session['from'],
            ]);
            $this->checkExposure();
            $this->dispatch($ended ? 'success' : 'info', $ended ? "The session of {$session['user']} ended." : 'The session was already gone.');
        } catch (\Throwable $e) {
            handleError($e, $this);
        }
    }

    /** Moves an attention item to the Ignored list (the same list as the server Overview). */
    public function ignoreAttention(string $key): void
    {
        $this->authorize('update', $this->server);
        if (! collect(ServerSecurityAttention::for($this->server)['items'])->contains('key', $key)) {
            return;
        }

        $ignored = (array) ($this->server->settings->ignored_attention ?? []);
        $ignored[$key] = ['at' => now()->toIso8601String(), 'by' => auth()->user()?->name];
        $this->server->settings->update(['ignored_attention' => $ignored]);
        $this->dispatch('refreshServerShow');
    }

    public function restoreAttention(string $key): void
    {
        $this->authorize('update', $this->server);
        $ignored = (array) ($this->server->settings->ignored_attention ?? []);
        unset($ignored[$key]);
        $this->server->settings->update(['ignored_attention' => $ignored ?: null]);
        $this->dispatch('refreshServerShow');
    }

    /** One page of rows, as the Recent activity table of the server Overview. */
    private function page(array $rows, int &$perPage, string $pageName): LengthAwarePaginator
    {
        $perPage = max(1, min(100, $perPage));
        $lastPage = max(1, (int) ceil(count($rows) / $perPage));
        $page = max(1, min((int) $this->getPage($pageName), $lastPage));
        if ($page !== (int) $this->getPage($pageName)) {
            $this->setPage($page, $pageName);
        }

        return new LengthAwarePaginator(array_slice($rows, ($page - 1) * $perPage, $perPage), count($rows), $perPage, $page, ['pageName' => $pageName]);
    }

    public function render(): View
    {
        $ports = ServerExposure::ports($this->server);

        return view('livewire.server.security.index', [
            'attention' => ServerSecurityAttention::for($this->server),
            'totalPorts' => count($ports),
            'ports' => $this->page($ports, $this->portsPerPage, 'portsPage'),
            'sessions' => $this->page(ServerExposure::sessions($this->server), $this->sessionsPerPage, 'sessionsPage'),
        ]);
    }
}
