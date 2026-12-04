<?php

namespace App\Livewire\Server\Proxy;

use App\Actions\Proxy\DeleteTraefikAcmeBackup;
use App\Actions\Proxy\DeleteTraefikCertificate;
use App\Actions\Proxy\GetTraefikCertificates;
use App\Actions\Proxy\ListTraefikAcmeBackups;
use App\Actions\Proxy\RestoreTraefikAcmeBackup;
use App\Jobs\RestartProxyJob;
use App\Models\Server;
use App\Support\ProxyOverview;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Proxy › TLS certificates of a Traefik server: what to fix (certificates that expire, domains without one), the
 * certificates of acme.json with the routes that use them, and the acme.json backups. The data is shared with
 * Proxy › Overview (App\Support\ProxyOverview::data).
 */
class Certificates extends Component
{
    use AuthorizesRequests;
    use WithPagination;

    public const SHOW = ['all' => 'All certificates', 'problem' => 'Need a check', 'unused' => 'Not used', 'ok' => 'Valid'];

    public Server $server;

    #[Url]
    public string $show = 'all';

    #[Url]
    public string $search = '';

    public int $perPage = 10;

    /** Default of the "Restart the proxy now" option in the acme.json restore dialog. */
    public bool $restartProxyAfterAcmeRestore = true;

    public function updatedShow(): void
    {
        $this->show = array_key_exists($this->show, self::SHOW) ? $this->show : 'all';
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedPerPage(): void
    {
        $this->perPage = max(1, min(100, $this->perPage));
        $this->resetPage();
    }

    public function refresh(): void
    {
        ProxyOverview::forget($this->server);
    }

    /** Moves an attention item to the Ignored list (the same list as the server Overview). */
    public function ignoreAttention(string $key): void
    {
        $this->authorize('update', $this->server);
        if (! collect($this->attention()['items'])->contains('key', $key)) {
            return;
        }
        $ignored = (array) ($this->server->settings->ignored_attention ?? []);
        $ignored[$key] = ['at' => now()->toIso8601String(), 'by' => auth()->user()?->name];
        $this->server->settings->update(['ignored_attention' => $ignored]);
    }

    public function restoreAttention(string $key): void
    {
        $this->authorize('update', $this->server);
        $ignored = (array) ($this->server->settings->ignored_attention ?? []);
        unset($ignored[$key]);
        $this->server->settings->update(['ignored_attention' => $ignored ?: null]);
    }

    /**
     * @param  array<int, string>  $selectedActions  checkbox ids selected in the restore dialog
     */
    public function restoreTraefikAcmeBackup(string $backupName, string $password = '', array $selectedActions = []): void
    {
        try {
            $this->authorize('manageProxy', $this->server);
            RestoreTraefikAcmeBackup::run($this->server, $backupName);
            auditLog('ui.proxy.acme_backup_restored', [
                'team_id' => $this->server->team_id,
                'server_uuid' => $this->server->uuid,
                'server_name' => $this->server->name,
                'backup' => $backupName,
            ]);
            ProxyOverview::forget($this->server);

            // A running Traefik keeps its certificates in memory and can write them back to acme.json.
            if (in_array('restartProxyAfterAcmeRestore', $selectedActions, true)) {
                RestartProxyJob::dispatch($this->server);
                auditLog('ui.proxy.restarted', [
                    'team_id' => $this->server->team_id,
                    'server_uuid' => $this->server->uuid,
                    'server_name' => $this->server->name,
                ]);
                $this->dispatch('refreshServerShow');
                $this->dispatch('success', 'acme.json restored. The proxy is restarting to load the restored certificates.');

                return;
            }

            $this->dispatch('refreshServerShow');
            $this->dispatch('success', 'acme.json restored. Restart the proxy to load the restored certificates.');
        } catch (\Throwable $e) {
            handleError($e, $this);
        }
    }

    public function deleteTraefikAcmeBackup(string $backupName, string $password = ''): void
    {
        try {
            $this->authorize('manageProxy', $this->server);
            DeleteTraefikAcmeBackup::run($this->server, $backupName);
            auditLog('ui.proxy.acme_backup_deleted', [
                'team_id' => $this->server->team_id,
                'server_uuid' => $this->server->uuid,
                'server_name' => $this->server->name,
                'backup' => $backupName,
            ]);
            $this->dispatch('success', 'acme.json backup deleted.');
        } catch (\Throwable $e) {
            handleError($e, $this);
        }
    }

    public function deleteTraefikCertificate(string $certificateId, string $password = ''): void
    {
        try {
            $this->authorize('update', $this->server);
            $this->certificatesDeleted(DeleteTraefikCertificate::run($this->server, [$certificateId]));
            $this->dispatch('success', 'TLS certificate deleted. Restart Traefik to remove it from the running proxy.');
        } catch (\Throwable $e) {
            handleError($e, $this);
        }
    }

    /**
     * Renew now: Traefik has no command for it. Coolify saves acme.json as a backup, removes the certificate from it and
     * restarts the proxy; Traefik then requests a new certificate at the next request to the domain.
     */
    public function renewTraefikCertificate(string $certificateId, string $password = ''): void
    {
        try {
            $this->authorize('update', $this->server);
            $deleted = DeleteTraefikCertificate::run($this->server, [$certificateId]);
            $this->certificatesDeleted($deleted);
            RestartProxyJob::dispatch($this->server);
            auditLog('ui.proxy.certificate_renewed', [
                'team_id' => $this->server->team_id,
                'server_uuid' => $this->server->uuid,
                'server_name' => $this->server->name,
                'domain' => $deleted[0]['main_domain'] ?? null,
            ]);
            $this->dispatch('success', 'The proxy is restarting. Traefik requests a new certificate for '.($deleted[0]['main_domain'] ?? 'the domain').' at its next request.');
        } catch (\Throwable $e) {
            handleError($e, $this);
        }
    }

    /** Deletes the certificates that no route and no resource on the server uses, so Traefik stops renewing them. */
    public function deleteUnusedTraefikCertificates(string $password = ''): void
    {
        try {
            $this->authorize('update', $this->server);
            $unusedIds = collect(GetTraefikCertificates::run($this->server))->where('in_use', false)->pluck('id')->all();
            if ($unusedIds === []) {
                ProxyOverview::forget($this->server);
                $this->dispatch('info', 'No unused TLS certificates found.');

                return;
            }

            $deleted = DeleteTraefikCertificate::run($this->server, $unusedIds);
            $this->certificatesDeleted($deleted);
            $this->dispatch('success', count($deleted).' unused TLS certificates deleted. Restart Traefik to remove them from the running proxy.');
        } catch (\Throwable $e) {
            handleError($e, $this);
        }
    }

    /** @param array<int, array{main_domain: string, resolver: string}> $certificates */
    private function certificatesDeleted(array $certificates): void
    {
        foreach ($certificates as $certificate) {
            auditLog('ui.proxy.certificate_deleted', [
                'team_id' => $this->server->team_id,
                'server_uuid' => $this->server->uuid,
                'server_name' => $this->server->name,
                'domain' => $certificate['main_domain'],
                'resolver' => $certificate['resolver'],
            ]);
        }
        ProxyOverview::forget($this->server);
        $this->dispatch('refreshServerShow');
    }

    private function routeRows(): ?array
    {
        $data = ProxyOverview::data($this->server);

        return $data['routes'] === null ? null : ProxyOverview::rows($data['routes'], $data['certificates'], ProxyOverview::resources($this->server));
    }

    /** The certificate items of Proxy › Overview: expiring certificates and domains without one. */
    private function attention(?array $rows = null, ?array $certificates = null): array
    {
        $rows ??= $this->routeRows();
        $all = ProxyOverview::attention($this->server, $rows, $certificates ?? ProxyOverview::data($this->server)['certificates'], true);
        $only = fn (array $items) => collect($items)
            ->filter(fn ($item) => str_starts_with($item['key'], 'proxy-certificate-expires:') || str_starts_with($item['key'], 'proxy-no-certificate:'))
            // This page is where the certificates are: no link back to it.
            ->map(fn ($item) => str_starts_with($item['key'], 'proxy-certificate-expires:') ? [...$item, 'href' => route('server.proxy.logs', ['server_uuid' => $this->server->uuid]), 'link' => 'Open proxy logs'] : $item)
            ->values()->all();

        return ['items' => $only($all['items']), 'ignored' => $only($all['ignored'])];
    }

    public function render(): View
    {
        // Nothing of another team's server: not even a read over SSH.
        $data = Gate::allows('view', $this->server) ? ProxyOverview::data($this->server) : ['routes' => null, 'certificates' => [], 'checked_at' => now()->toIso8601String()];
        $routeRows = $data['routes'] === null ? null : ProxyOverview::rows($data['routes'], $data['certificates'], ProxyOverview::resources($this->server));
        $all = collect(ProxyOverview::certificateRows($data['certificates'], $routeRows));
        $counts = collect(self::SHOW)->map(fn ($label, $key) => $key === 'all' ? $all->count() : $all->where('state.filter', $key)->count())->all();
        $term = mb_strtolower(trim($this->search));
        $shown = $all
            ->filter(fn ($row) => $this->show === 'all' || $row['state']['filter'] === $this->show)
            ->filter(fn ($row) => $term === '' || str_contains(mb_strtolower(implode(' ', [$row['main_domain'], ...$row['sans'], ...collect($row['routes'])->pluck('resource.name')->filter()->all()])), $term))
            ->values();
        $page = max(1, min($this->getPage(), (int) ceil(max(1, $shown->count()) / $this->perPage)));
        $backups = [];
        if (Gate::allows('manageProxy', $this->server)) {
            $backups = rescue(fn () => ListTraefikAcmeBackups::run($this->server), [], false);
        }

        return view('livewire.server.proxy.certificates', [
            'certificates' => $all->all(),
            'counts' => $counts,
            'unused' => $all->where('state.filter', 'unused')->values(),
            'shown' => new LengthAwarePaginator($shown->forPage($page, $this->perPage)->values(), $shown->count(), $this->perPage, $page),
            'attention' => $data['routes'] === null && $data['certificates'] === [] ? ['items' => [], 'ignored' => []] : $this->attention($routeRows, $data['certificates']),
            'checkedAt' => $data['checked_at'],
            'backups' => $backups,
            'backupDirectory' => ListTraefikAcmeBackups::directory($this->server),
        ]);
    }
}
