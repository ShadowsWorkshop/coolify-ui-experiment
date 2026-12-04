<?php

namespace App\Livewire\Server\Proxy;

use App\Actions\Proxy\ApplyTraefikRoutes;
use App\Actions\Proxy\ApplyTraefikSettings;
use App\Actions\Proxy\CheckTraefikTargets;
use App\Enums\ProxyTypes;
use App\Models\Server;
use App\Support\ProxyOverview;
use App\Support\TraefikRoutes;
use App\Support\TraefikSettings;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The form of a custom route of Proxy › Routing (App\Support\TraefikRoutes): a dialog with a sidebar whose sections
 * follow what a person wants to do (where the route goes, its domains, paths, who can open it, what happens when an
 * address fails, limits, headers, advanced). A route sends a hostname to addresses, redirects it, or is a TCP or UDP
 * port. It opens on the event `route-editor-open` (id: the route to change; none: a new route). Save writes the
 * dynamic file (Traefik uses it at once) and sends `routes-changed`. A TCP or UDP port that the proxy does not have
 * yet is added to Proxy › Configuration; the proxy opens it after a restart.
 */
class RouteEditor extends Component
{
    use AuthorizesRequests;

    public Server $server;

    public bool $open = false;

    /** The route in the form; null: a new one. */
    public ?string $routeId = null;

    public array $form = [];

    /** Who can open the route: everyone, password (the users), login (a login service). */
    public string $access = 'everyone';

    /** The users of basic auth: [['name', 'password' (new, write-only), 'hash' (saved)]]. */
    public array $users = [];

    /** "Check target": [['url' => …, 'up' => bool]], or null before a check. */
    public ?array $checked = null;

    public function mount(Server $server): void
    {
        $this->server = $server;
        $this->authorize('view', $server);
        $this->form = TraefikRoutes::blank();
    }

    #[On('route-editor-open')]
    public function edit(?string $id = null, ?string $type = null): void
    {
        $this->authorize('update', $this->server);
        if ($this->server->proxyType() !== ProxyTypes::TRAEFIK->value) {
            return;
        }
        $route = TraefikRoutes::find($this->server, $id);
        $this->routeId = $route['id'] ?? null;
        $route ??= [...TraefikRoutes::blank(), 'type' => in_array($type, TraefikRoutes::TYPES, true) ? $type : 'forward'];
        $this->users = array_map(fn ($user) => ['name' => $user['name'], 'password' => '', 'hash' => $user['hash']], $route['users']);
        $this->access = filled($route['auth_url']) ? 'login' : ($route['users'] !== [] ? 'password' : 'everyone');
        $this->form = [...$route, 'users' => [], 'port' => $route['port'] ?: '',
            'weights' => array_map(fn ($index) => (int) ($route['weights'][$index] ?? 1), array_keys(array_values($route['targets'])))];
        $this->checked = null;
        $this->open = true;
        $this->dispatch('route-editor-opened');
    }

    /** The row keys that other routes of the proxy use: of resources and of the other custom routes. */
    private function taken(): array
    {
        $data = ProxyOverview::data($this->server);
        $rows = $data['routes'] === null ? [] : ProxyOverview::rows($data['routes'], $data['certificates'], ProxyOverview::resources($this->server));

        return collect($rows)->reject(fn ($row) => $this->routeId !== null && collect($row['routers'])->contains(fn ($router) => TraefikRoutes::idOf($router) === $this->routeId))->pluck('key')
            ->merge(collect(TraefikRoutes::for($this->server))->reject(fn ($route) => $route['id'] === $this->routeId)->flatMap(fn ($route) => TraefikRoutes::keys($route)))->unique()->values()->all();
    }

    /**
     * The entry point of a TCP or UDP route: https for TLS on the HTTPS port, else a port of Proxy › Configuration with
     * that protocol. A new port is added there (managed file only). Returns [name, added].
     *
     * @throws ValidationException
     */
    private function entryPoint(array $route): array
    {
        $settings = TraefikSettings::for($this->server);
        $port = (int) $route['port'];
        if ($port === (int) $settings['http_port']) {
            throw ValidationException::withMessages(['port' => 'Port '.$port.' is for HTTP. Use another port.']);
        }
        if ($port === (int) $settings['https_port']) {
            if ($route['type'] !== 'tcp' || $route['tls'] === 'none') {
                throw ValidationException::withMessages(['port' => 'Port '.$port.' is for HTTPS. A TCP route can share it only with TLS and a hostname. Use another port, or choose TLS.']);
            }

            return ['https', false];
        }
        $existing = collect($settings['entrypoints'])->first(fn ($entry) => (int) $entry['port'] === $port && $entry['protocol'] === $route['type']);
        if ($existing) {
            return [$existing['name'], false];
        }
        if (TraefikSettings::mode($this->server) !== 'managed') {
            throw ValidationException::withMessages(['port' => 'The proxy has no '.strtoupper($route['type']).' port '.$port.'. Add it to docker-compose.yml on Config Files, or set File management to Managed by Coolify.']);
        }
        $name = $route['type'].'-'.$port;
        $settings['entrypoints'][] = ['name' => $name, 'port' => $port, 'protocol' => $route['type']];
        ApplyTraefikSettings::run($this->server, $settings, null, 'Port '.$port.'/'.$route['type'].' for a route');

        return [$name, true];
    }

    public function save(): void
    {
        try {
            $this->authorize('update', $this->server);
            $routes = collect(TraefikRoutes::for($this->server));
            $exists = $this->routeId !== null && $routes->contains('id', $this->routeId);
            // A new password is stored as a bcrypt hash (the form of htpasswd, which Traefik reads); a user without a new one keeps the saved hash.
            $users = $this->access !== 'password' ? [] : collect($this->users)->filter(fn ($user) => filled($user['name'] ?? null))
                ->map(fn ($user) => ['name' => $user['name'], 'hash' => filled($user['password'] ?? null) ? password_hash((string) $user['password'], PASSWORD_BCRYPT) : (string) ($user['hash'] ?? '')])->values()->all();
            if ($this->access === 'password' && $users === []) {
                throw ValidationException::withMessages(['users' => 'Add a user with a password, or let everyone open the route.']);
            }
            if ($this->access === 'login' && blank($this->form['auth_url'] ?? null)) {
                throw ValidationException::withMessages(['auth_url' => 'Type the address of the login service, or let everyone open the route.']);
            }
            $input = [...$this->form, 'id' => $exists ? $this->routeId : null, 'users' => $users, 'auth_url' => $this->access === 'login' ? ($this->form['auth_url'] ?? '') : ''];
            $route = TraefikRoutes::validate($input, $this->taken());
            $added = false;
            if (TraefikRoutes::isStream($route)) {
                [$route['entry_point'], $added] = $this->entryPoint($route);
            }

            ApplyTraefikRoutes::run($this->server, $exists ? $routes->map(fn ($other) => $other['id'] === $this->routeId ? $route : $other)->all() : [...$routes->all(), $route]);
            auditLog('ui.server.proxy.route_saved', ['team_id' => $this->server->team_id, 'server_uuid' => $this->server->uuid, 'server_name' => $this->server->name, 'host' => $route['host'], 'type' => $route['type']]);
            $this->open = false;
            $this->dispatch('routes-changed');
            if ($added) {
                $this->dispatch('refreshServerShow');
                $this->dispatch('warning', 'Route saved. Port '.$route['port'].'/'.$route['type'].' is new: restart the proxy to open it.');

                return;
            }
            $down = $route['enabled'] && $route['type'] !== 'udp' && $route['type'] !== 'redirect'
                ? CheckTraefikTargets::run($this->server, array_values(array_filter([...$route['targets'], ...array_column($route['paths'], 'target'), $route['fallback']])))
                : [];
            if ($down !== []) {
                $this->dispatch('warning', 'Saved, but '.implode(' and ', $down).' did not answer from this server. Check the address and that it runs.');
            } elseif (! $route['enabled']) {
                $this->dispatch('success', 'Saved. The route is off: Traefik does not use it.');
            } else {
                $this->dispatch('success', $exists ? 'Route saved. Traefik uses it at once.' : 'Route added. Traefik uses it at once.');
            }
        } catch (ValidationException $e) {
            $this->dispatch('error', collect($e->errors())->flatten()->first());
        } catch (\Throwable $e) {
            handleError($e, $this);
        }
    }

    /** "Check target": asks each address of the form from inside the proxy container. */
    public function check(): void
    {
        $this->authorize('update', $this->server);
        $stream = in_array($this->form['type'] ?? null, ['tcp', 'udp'], true);
        $pattern = $stream ? '/^[A-Za-z0-9._-]+:\d{1,5}$/' : '/^(https?|h2c):\/\/[A-Za-z0-9._-]+(:\d{1,5})?(\/[A-Za-z0-9._~\/-]*)?$/';
        $targets = collect([...(array) ($this->form['targets'] ?? []), ...($stream ? [] : [...array_column((array) ($this->form['paths'] ?? []), 'target'), $this->form['fallback'] ?? ''])])
            ->map(fn ($target) => rtrim(trim((string) $target), '/'))->filter(fn ($target) => preg_match($pattern, $target))->unique()->values()->all();
        if ($targets === [] || ($this->form['type'] ?? null) === 'udp') {
            $this->checked = [];

            return;
        }
        $down = CheckTraefikTargets::run($this->server, $targets);
        $this->checked = array_map(fn ($target) => ['url' => $target, 'up' => ! in_array($target, $down, true)], $targets);
    }

    public function addPath(): void
    {
        if (count($this->form['paths'] ?? []) < TraefikRoutes::MAX_PATHS) {
            $this->form['paths'][] = ['path' => '', 'target' => '', 'strip' => false];
        }
    }

    public function addHeader(string $kind): void
    {
        if (in_array($kind, ['request_headers', 'response_headers'], true)) {
            $this->form[$kind][] = ['name' => '', 'value' => ''];
        }
    }

    public function addUser(): void
    {
        $this->users[] = ['name' => '', 'password' => '', 'hash' => ''];
    }

    /** Removes a row of a list of the form (a path rule, a header, a user). */
    public function removeRow(string $list, int $index): void
    {
        if ($list === 'users') {
            array_splice($this->users, $index, 1);
        } elseif (in_array($list, ['paths', 'request_headers', 'response_headers'], true) && isset($this->form[$list][$index])) {
            array_splice($this->form[$list], $index, 1);
        }
    }

    /** The configuration of the form as it is now (not saved yet); '' when a field is not right yet. */
    private function draft(array $settings, ?string $resolver): string
    {
        try {
            $users = $this->access !== 'password' ? [] : collect($this->users)->filter(fn ($user) => filled($user['name'] ?? null))
                ->map(fn ($user) => ['name' => $user['name'], 'hash' => filled($user['hash'] ?? null) ? $user['hash'] : '$2y$10$'.str_repeat('x', 53)])->values()->all();
            $route = TraefikRoutes::validate([...$this->form, 'id' => $this->routeId ?? 'preview', 'users' => $users, 'auth_url' => $this->access === 'login' ? ($this->form['auth_url'] ?? '') : '']);
            if (TraefikRoutes::isStream($route)) {
                $port = (int) $route['port'];
                $existing = collect($settings['entrypoints'])->first(fn ($entry) => (int) $entry['port'] === $port && $entry['protocol'] === $route['type']);
                $route['entry_point'] = $port === (int) $settings['https_port'] ? 'https' : ($existing['name'] ?? $route['type'].'-'.$port);
            }

            return TraefikRoutes::preview($route, $resolver, $settings['trusted_ips']);
        } catch (\Throwable) {
            return '';
        }
    }

    public function render(): View
    {
        $saved = TraefikRoutes::find($this->server, $this->routeId);
        $serverResolver = $this->server->traefikCertificateResolver();
        $settings = $this->open ? TraefikSettings::for($this->server) : TraefikSettings::defaults();
        $certificate = null;
        $resolvers = collect();
        if ($this->open) {
            $resolvers = collect($settings['resolvers'])->pluck('name')->push($serverResolver)->push($this->form['resolver'] ?? null)->filter(fn ($name) => filled($name) && $name !== 'none')->unique()->values();
            $certificate = $saved && ! TraefikRoutes::isStream($saved) && $saved['protocol'] !== 'http' ? ProxyOverview::certificateFor($saved['host'], ProxyOverview::data($this->server)['certificates']) : null;
        }
        $managed = $this->open && TraefikSettings::mode($this->server) === 'managed';

        return view('livewire.server.proxy.route-editor', [
            'saved' => $saved,
            'certificate' => $certificate,
            'serverResolver' => $serverResolver,
            'resolverOptions' => [
                ['value' => '', 'label' => $serverResolver ? 'As Routing behavior ('.$serverResolver.')' : 'As Routing behavior (none)'],
                ...$resolvers->map(fn ($name) => ['value' => $name, 'label' => $name])->all(),
                ['value' => 'none', 'label' => 'None: your own certificate'],
            ],
            // What Proxy › Configuration does for every request already: the form does not offer it again.
            'global' => [
                'compress' => $managed && $settings['compress'],
                'security_headers' => $managed && $settings['security_headers'],
                'rate_limit' => $managed && filled($settings['rate_limit']) ? (int) $settings['rate_limit'] : null,
                'front' => $settings['front'],
            ],
            // The ports of the proxy, for a TCP or UDP route.
            'ports' => collect($settings['entrypoints'])->map(fn ($entry) => $entry['port'].'/'.$entry['protocol'])->prepend($settings['https_port'].'/tcp (HTTPS, with TLS)')->all(),
            'preview' => $this->open ? $this->draft($settings, $serverResolver) : '',
            'savedPreview' => $saved && $this->open ? TraefikRoutes::preview($saved, $serverResolver, $settings['trusted_ips']) : '',
        ]);
    }
}
