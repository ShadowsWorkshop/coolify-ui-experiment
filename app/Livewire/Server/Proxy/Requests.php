<?php

namespace App\Livewire\Server\Proxy;

use App\Actions\Proxy\EnableTraefikAccessLog;
use App\Enums\ProxyTypes;
use App\Models\Server;
use App\Support\ProxyLog;
use App\Support\ProxyOverview;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Proxy › Requests, as n4-supervisor's Requests page: the access log of Traefik in a time span, newest first, a page at
 * a time; search (IP, path or hostname), a Hosts filter, a Status and Method filter, the span, and Live (page 1 again
 * every 5 s while the tab is visible). A row opens the request in a side sheet: its timing and every field.
 */
class Requests extends Component
{
    use AuthorizesRequests;
    use WithPagination;

    public const WITHIN = ['1h' => '1 h', '24h' => '24 h', '7d' => '7 d'];

    public const CLASSES = ['2xx', '3xx', '4xx', '5xx'];

    public const METHODS = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'HEAD'];

    public Server $server;

    #[Url(except: '24h')]
    public string $within = '24h';

    #[Url(except: [])]
    public array $status = [];

    #[Url(except: [])]
    public array $method = [];

    #[Url(except: [])]
    public array $hosts = [];

    #[Url(except: '')]
    public string $search = '';

    public bool $live = true;

    public int $perPage = 10;

    /** The request in the side sheet (its key), and whether the sheet is open. */
    public ?string $openKey = null;

    public bool $sheet = false;

    /** Set by openRequest for its render: the rows of the last read, so the sheet opens without a new read of the log. */
    protected bool $reuseLog = false;

    public function mount(string $server_uuid): void
    {
        $this->server = Server::ownedByCurrentTeam()->whereUuid($server_uuid)->firstOrFail();
        $this->authorize('view', $this->server);
    }

    public function updated(string $property): void
    {
        $this->within = array_key_exists($this->within, self::WITHIN) ? $this->within : '24h';
        $this->status = array_values(array_intersect($this->status, self::CLASSES));
        $this->method = array_values(array_intersect($this->method, self::METHODS));
        $this->perPage = in_array($this->perPage, [10, 20, 50, 100], true) ? $this->perPage : 10;
        if ($property !== 'sheet' && $property !== 'live') {
            $this->resetPage();
        }
    }

    public function toggle(string $group, string $value): void
    {
        if (! in_array($group, ['status', 'method', 'hosts'], true)) {
            return;
        }
        $this->{$group} = in_array($value, $this->{$group}, true)
            ? array_values(array_diff($this->{$group}, [$value]))
            : [...$this->{$group}, $value];
        $this->updated($group);
    }

    public function resetFilters(): void
    {
        $this->status = [];
        $this->method = [];
        $this->resetPage();
    }

    public function resetHosts(): void
    {
        $this->hosts = [];
        $this->resetPage();
    }

    public function toggleLive(): void
    {
        $this->live = ! $this->live;
    }

    /** A Summary tile: only this status class in the list (again, or null: all). */
    public function showStatus(?string $class = null): void
    {
        $this->status = $class !== null && in_array($class, self::CLASSES, true) && $this->status !== [$class] ? [$class] : [];
        $this->resetPage();
    }

    public function openRequest(string $key): void
    {
        $this->openKey = $key;
        $this->sheet = true;
        $this->reuseLog = true;
    }

    public function turnOnAccessLog(): void
    {
        try {
            $this->authorize('update', $this->server);
            if (EnableTraefikAccessLog::run($this->server)) {
                auditLog('ui.server.proxy.configuration_saved', ['team_id' => $this->server->team_id, 'server_uuid' => $this->server->uuid, 'server_name' => $this->server->name, 'change' => 'access log on']);
                $this->dispatch('refreshServerShow');
                $this->dispatch('success', 'Access log set to JSON. Restart the proxy to use it.');
            } else {
                $this->dispatch('info', 'The access log is in JSON already, or Coolify could not find the Traefik command list in the configuration.');
            }
        } catch (\Throwable $e) {
            handleError($e, $this);
        }
    }

    public static function key(array $request): string
    {
        return substr(md5(($request['at'] ?? '').'|'.$request['number'].'|'.$request['client'].'|'.$request['method'].'|'.$request['path'].'|'.$request['ms']), 0, 16);
    }

    public function render(): View
    {
        $traefik = $this->server->proxyType() === ProxyTypes::TRAEFIK->value && $this->server->isFunctional();
        $log = $traefik ? ProxyLog::read($this->server, $this->within, $this->reuseLog) : ['requests' => [], 'messages' => [], 'read_at' => now()->toIso8601String(), 'ok' => false, 'capped' => false];
        $data = $traefik ? ProxyOverview::data($this->server) : ['routes' => null, 'certificates' => []];
        $routers = ProxyLog::routers($data['routes'] === null ? null : ProxyOverview::rows($data['routes'], $data['certificates'], ProxyOverview::resources($this->server)));
        $all = collect($log['requests'])->map(function (array $request) use ($routers) {
            $route = $request['router'] ? ($routers[$request['router']] ?? null) : null;
            // The host the request asked for (JSON log); the Common Log Format has none: the route's host, if any.
            $host = $request['host'] ?? $route['host'] ?? null;

            return [...$request, 'key' => self::key($request), 'host' => $host, 'route' => $host ?? '—', 'resource' => $route['resource'] ?? null];
        });
        $hostOptions = $all->pluck('route')->unique()->sort()->values()->all();
        $term = mb_strtolower(trim($this->search));
        // The other filters first: the Summary counts these by status class, the list adds the status filter.
        $matching = $all
            ->filter(fn ($r) => $this->hosts === [] || in_array($r['route'], $this->hosts, true))
            ->filter(fn ($r) => $this->method === [] || in_array($r['method'], $this->method, true))
            ->filter(fn ($r) => $term === '' || str_contains(mb_strtolower($r['client'].' '.$r['path'].' '.$r['route']), $term))
            ->values();
        $shown = $matching->filter(fn ($r) => $this->status === [] || in_array(intdiv($r['status'], 100).'xx', $this->status, true))->values();
        $classCounts = collect(self::CLASSES)->mapWithKeys(fn ($class) => [$class => $matching->filter(fn ($r) => intdiv($r['status'], 100).'xx' === $class)->count()])->all();
        $page = max(1, min($this->getPage(), (int) ceil(max(1, $shown->count()) / $this->perPage)));
        $configuration = (string) $this->server->proxy->get('last_saved_proxy_configuration');

        return view('livewire.server.proxy.requests', [
            'traefik' => $traefik,
            'ok' => $log['ok'],
            'capped' => $log['capped'] ?? false,
            'readAt' => $log['read_at'],
            'hostOptions' => $hostOptions,
            'total' => $matching->count(),
            'classCounts' => $classCounts,
            'filtered' => $this->hosts !== [] || $this->status !== [] || $this->method !== [] || $term !== '',
            'shown' => new LengthAwarePaginator($shown->forPage($page, $this->perPage)->values(), $shown->count(), $this->perPage, $page),
            'current' => $this->openKey ? $all->firstWhere('key', $this->openKey) : null,
            'accessLogOff' => $traefik && $all->isEmpty() && $configuration !== '' && ! EnableTraefikAccessLog::isOn($configuration),
            // Lines without the host: the access log is in the Common Log Format.
            'withoutHosts' => $traefik && ! EnableTraefikAccessLog::isJson($configuration) && $all->contains('format', 'common'),
        ]);
    }
}
