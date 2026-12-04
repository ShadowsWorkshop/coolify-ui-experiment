<?php

namespace App\Livewire\Server\Proxy;

use App\Actions\Proxy\ApplyTraefikSettings;
use App\Actions\Proxy\GetTraefikRunningSettings;
use App\Actions\Proxy\SaveProxyErrorPages;
use App\Models\Server;
use App\Support\TraefikDnsEnv;
use App\Support\TraefikDnsProviders;
use App\Support\TraefikFeatures;
use App\Support\TraefikSettings;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

/**
 * Proxy › Configuration for Traefik, in the layout of the Connection page: at the left "Traefik configuration" (the
 * values that every server has: version, web ports, logs; a draft, saved with the floating bar) and "Traefik features"
 * (what is on or added, one block for each kind, with "Add features": a dialog with every feature, as an integrations
 * page); at the right the flow of a request with the saved settings. $settings is the draft, $saved is what the server
 * has. A feature turns on at once or has a small form in a dialog. Each save writes docker-compose.yml and
 * dynamic/coolify-global.yaml (ApplyTraefikSettings); the proxy uses it after a restart. While the file is managed
 * manually (Config Files › Static configuration), the settings are off. The pages that visitors see (TraefikFeatures::PAGES)
 * are features too; they are stored on the server, and the error and maintenance pages also work with a manual file.
 */
class TraefikConfiguration extends Component
{
    use AuthorizesRequests;

    /** One-click features: the settings that "Add" sets, and the ones that "Remove" sets. */
    private const SWITCH = [
        'cloudflare' => [['front' => 'cloudflare', 'proxy_protocol' => false], ['front' => 'none']],
        'ownproxy' => [null, ['front' => 'none', 'proxy_protocol' => false]],
        'redirect' => [['redirect_https' => true], ['redirect_https' => false]],
        'tlsalpn' => [['resolvers.0.challenge' => 'tls'], ['resolvers.0.challenge' => 'http']],
        'ratelimit' => [null, ['rate_limit' => null, 'rate_burst' => null]],
        'headers' => [null, ['security_headers' => false]],
        'hsts' => [null, ['hsts' => false]],
        'buffering' => [null, ['max_body_mb' => null, 'max_header_kb' => null, 'h2_streams' => 250]],
        'http3' => [['http3' => true], ['http3' => false]],
        'compress' => [['compress' => true], ['compress' => false]],
        'accesslog' => [['access_log' => true], ['access_log' => false]],
        'metrics' => [['runtime_metrics' => true], ['runtime_metrics' => false]],
        'dashboard' => [null, ['dashboard' => false]],
        'timeouts' => [null, ['read_timeout' => null, 'write_timeout' => null, 'idle_timeout' => null]],
    ];

    /** The lists that hold one row for each added thing: feature => settings key. */
    private const LISTS = ['port' => 'entrypoints', 'flag' => 'flags', 'volume' => 'volumes', 'publish' => 'ports'];

    private const FORMS = ['ownproxy', 'port', 'certificates', 'ratelimit', 'timeouts', 'plugin', 'flag', 'volume', 'publish', 'env', 'dashboard', 'web', 'tls', 'hsts', 'headers', 'buffering', 'page'];

    /** Rate limit presets: key => [name, line, icon, average a second, burst]. */
    public const RATE_PRESETS = [
        'relaxed' => ['Relaxed', 'For busy sites and APIs', 'globe', 500, 1000],
        'normal' => ['Normal', 'For most sites', 'shield-star', 100, 200],
        'strict' => ['Strict', 'For a small site or a login page', 'lock', 20, 40],
        'custom' => ['Custom', 'Your own numbers', 'sliders', null, null],
    ];

    public Server $server;

    /** The draft. */
    public array $settings = [];

    /** What the server has (the page compares the draft with it). */
    public array $saved = [];

    /** "Add features": the dialog with every feature. */
    public bool $catalog = false;

    /** The form of a feature: the dialog, which feature (and which row of it), and its fields. */
    public bool $dialog = false;

    public string $editing = '';

    public ?int $editingIndex = null;

    /** The plugin that the form changes (a plugin is named, not numbered); null: a new one. */
    public ?string $editingKey = null;

    public array $form = [];

    public function mount(Server $server): void
    {
        $this->server = $server;
        $this->authorize('view', $server);
        $this->settings = $this->saved = TraefikSettings::for($server);
        // A link can open a page feature (Proxy › Routing: ?feature=errorpage).
        $feature = request()->query('feature');
        if (is_string($feature) && isset(TraefikFeatures::PAGES[$feature]) && ! $server->isSwarm() && auth()->user()?->can('update', $server)) {
            $this->open('page', $feature);
        }
    }

    /** The draft as settings: a typed version as an image, an empty field as no value. */
    private function draft(): array
    {
        $settings = $this->settings;
        // A typed version: v3.6.4 or 3.6.4 is the image of Traefik; anything with a : is an image of its own.
        $image = trim((string) ($settings['image'] ?? ''));
        if ($image !== '' && ! str_contains($image, ':') && preg_match('/^v?\d/', $image)) {
            $image = 'traefik:'.(str_starts_with($image, 'v') ? $image : 'v'.$image);
        }
        $settings['image'] = $image;
        foreach (['read_timeout', 'write_timeout', 'idle_timeout', 'dashboard_port', 'rate_limit', 'rate_burst', 'max_body_mb', 'max_header_kb'] as $key) {
            $settings[$key] = blank($settings[$key] ?? null) ? null : $settings[$key];
        }
        foreach ($settings['resolvers'] as $index => $resolver) {
            foreach (['email', 'ca_url', 'dns_provider', 'dns_delay'] as $key) {
                $settings['resolvers'][$index][$key] = blank($resolver[$key] ?? null) ? null : $resolver[$key];
            }
        }

        return TraefikSettings::normalize([...$settings, 'mode' => 'managed']);
    }

    /** The settings, validated. */
    private function collect(): array
    {
        $settings = $this->draft();
        $rules = collect(TraefikSettings::rules())->mapWithKeys(fn ($rule, $key) => ['settings.'.$key => $rule])->all();
        // The rules name sibling fields: with the prefix too.
        $rules['settings.https_port'] = ['required', 'integer', 'between:1,65535', 'different:settings.http_port'];
        $rules['settings.resolvers.*.ca_url'] = ['nullable', 'required_if:settings.resolvers.*.ca,custom', 'url:https'];
        $rules['settings.resolvers.*.dns_provider'][1] = 'required_if:settings.resolvers.*.challenge,dns';
        Validator::make(['settings' => $settings], $rules, [
            'settings.resolvers.*.dns_provider.required_if' => 'Choose your DNS provider.',
            'settings.resolvers.*.ca_url.required_if' => 'Give the address of the ACME server.',
            'settings.resolvers.*.name.distinct' => 'Another resolver has this name.',
            'settings.entrypoints.*.name.required' => 'Give the port a name.',
            'settings.entrypoints.*.name.regex' => 'The name of a port starts with a letter and has lowercase letters, digits and - only.',
            'settings.entrypoints.*.name.not_in' => 'This name is taken by Traefik. Use another one.',
            'settings.entrypoints.*.name.distinct' => 'Another port has this name.',
            'settings.entrypoints.*.port.not_in' => 'Traefik uses this port itself. Use another one.',
            'settings.headers.*.name.regex' => 'A header name has letters, digits and - only, for example X-Frame-Options.',
            'settings.headers.*.name.distinct' => 'This header is in the list twice.',
            'settings.headers.*.value.not_regex' => 'A header value is one line.',
            'settings.flags.*.regex' => 'A start flag looks like --name=value, without spaces.',
            'settings.volumes.*.regex' => 'Write it as /path/on/server:/path/in/traefik (add :ro for read-only).',
            'settings.ports.*.regex' => 'Write it as 8443:8443 (add /udp for UDP).',
            'settings.trusted_ips.*.regex' => 'An address looks like 203.0.113.5 or 203.0.113.0/24.',
        ], ['settings.http_port' => 'HTTP port', 'settings.https_port' => 'HTTPS port', 'settings.image' => 'version',
            'settings.entrypoints.*.name' => 'name', 'settings.entrypoints.*.port' => 'port', 'settings.resolvers.*.name' => 'name', 'settings.resolvers.*.email' => 'email',
            'settings.resolvers.*.ca_url' => 'address of the ACME server', 'settings.read_timeout' => 'read timeout', 'settings.write_timeout' => 'write timeout',
            'settings.idle_timeout' => 'idle timeout', 'settings.max_body_mb' => 'largest upload', 'settings.max_header_kb' => 'largest headers',
            'settings.h2_streams' => 'HTTP/2 streams', 'settings.entrypoints.*.host_port' => 'port of the server', 'settings.headers.*.value' => 'value'])->validate();

        return $settings;
    }

    /** Saves the draft and writes the files. False: nothing was saved (the draft stays as it is). */
    private function write(?array $env = null, string $done = 'Saved. Restart the proxy to use it.'): bool
    {
        try {
            $this->authorize('update', $this->server);
            if (TraefikSettings::mode($this->server) !== 'managed') {
                $this->dispatch('error', 'The file is managed manually. Set File management to Managed by Coolify on Config Files first.');

                return false;
            }
            ApplyTraefikSettings::run($this->server, $this->collect(), $env);
            auditLog('ui.server.proxy.configuration_saved', ['team_id' => $this->server->team_id, 'server_uuid' => $this->server->uuid, 'server_name' => $this->server->name, 'change' => 'traefik settings']);
            $this->settings = $this->saved = TraefikSettings::for($this->server->refresh());
            $this->dispatch('refreshServerShow');
            $this->dispatch('success', $done);

            return true;
        } catch (ValidationException $e) {
            $this->dispatch('error', collect($e->errors())->flatten()->first());

            return false;
        } catch (\Throwable $e) {
            handleError($e, $this);

            return false;
        }
    }

    /** Changes the draft and saves it; when the save fails, the change is taken back. */
    private function change(callable $change, string $done = 'Saved. Restart the proxy to use it.', ?array $env = null): bool
    {
        $before = $this->settings;
        $change();
        if ($this->write($env, $done)) {
            return true;
        }
        $this->settings = $before;

        return false;
    }

    /** "Save changes" of the floating bar: the whole draft. A wrong value stays in its field, to correct it. */
    public function apply(): void
    {
        $this->write();
    }

    /** Opens "how to use it" of a thing that has no form (an added port: its container labels). */
    public function show(string $id): void
    {
        $this->editing = 'details';
        $this->editingIndex = null;
        $this->form = ['id' => $id];
        $this->dialog = true;
    }

    /** "Add" in the catalog: a simple feature turns on, the others open their form. */
    public function add(string $feature): void
    {
        // A DNS provider: the wildcard form with it chosen.
        if (str_starts_with($feature, 'wildcard:')) {
            $provider = substr($feature, 9);
            if (isset(TraefikDnsProviders::ALL[$provider])) {
                $this->open('certificates', 0, 'dns');
                $this->form['dns_provider'] = $provider;
                $this->form['rows'] = $this->credentialRows($provider);
            }

            return;
        }
        if (isset(TraefikFeatures::PAGES[$feature])) {
            if ($this->pageBlocked($feature)) {
                $this->dispatch('error', TraefikFeatures::PAGE_NEEDS_MANAGED);
            } else {
                $this->open('page', $feature);
            }
        } elseif ($feature === 'wildcard') {
            $this->open('certificates', 0, 'dns');
        } elseif ($feature === 'resolver') {
            $this->open('certificates');
        } elseif (isset(self::SWITCH[$feature][0])) {
            $on = function () use ($feature) {
                foreach (self::SWITCH[$feature][0] as $key => $value) {
                    data_set($this->settings, $key, $value);
                }
            };
            if ($this->change($on, TraefikFeatures::catalog()[$feature][3].' is on. Restart the proxy to use it.')) {
                $this->dispatch('traefik-added', id: $feature === 'tlsalpn' ? 'certificates:0' : $feature);
            }
        } elseif (in_array($feature, self::FORMS, true)) {
            $this->open($feature);
        }
    }

    /** "Remove" in a row. $index: the row of a list (a port, a flag), or the name of a plugin. */
    public function remove(string $feature, int|string|null $index = null): void
    {
        $this->dialog = false;
        if ($feature === 'page') {
            $this->storePage((string) $index, null, 'Removed. Visitors get the page of Coolify.');

            return;
        }
        $s = $this->settings;
        if (isset(self::SWITCH[$feature])) {
            foreach (self::SWITCH[$feature][1] as $key => $value) {
                data_set($s, $key, $value);
            }
        } elseif (isset(self::LISTS[$feature]) && is_int($index) && isset($s[self::LISTS[$feature]][$index])) {
            array_splice($s[self::LISTS[$feature]], $index, 1);
        } elseif ($feature === 'certificates' && is_int($index) && $index > 0 && isset($s['resolvers'][$index])) {
            array_splice($s['resolvers'], $index, 1);
        } elseif ($feature === 'plugin' && is_string($index) && $index !== '') {
            $s['flags'] = array_values(array_filter($s['flags'], fn ($flag) => ! TraefikFeatures::isPluginFlag($flag, $index)));
        } else {
            return;
        }
        $this->change(fn () => $this->settings = $s, 'Removed. Restart the proxy to use it.');
    }

    /**
     * Opens the form of a feature. $index: the row to change (a resolver, a port, a start option, a folder, a published
     * port; for a plugin its name); null: a new one.
     */
    public function open(string $feature, int|string|null $index = null, ?string $challenge = null): void
    {
        if (! in_array($feature, self::FORMS, true) || ($feature === 'page' && ! isset(TraefikFeatures::PAGES[$index]))) {
            return;
        }
        // The forms show saved secrets (variables, credentials): only for who can change them.
        $this->authorize('update', $this->server);
        $s = $this->saved;
        $row = is_int($index) && isset(self::LISTS[$feature]) ? ($s[self::LISTS[$feature]][$index] ?? null) : null;
        $plugin = $feature === 'plugin' && is_string($index) ? (TraefikFeatures::plugins($s['flags'])[$index] ?? null) : null;
        // The form takes the place of "Add features".
        $this->catalog = false;
        $this->form = match ($feature) {
            'ratelimit' => self::rateForm($s),
            'web' => ['which' => $index === 'https' ? 'https' : 'http', 'host' => $index === 'https' ? $s['https_port'] : $s['http_port']],
            'tls' => ['min' => $s['tls_min'], 'max' => $s['tls_max'] ?? '1.3'],
            'hsts' => ['max_age' => (string) $s['hsts_max_age'], 'subdomains' => $s['hsts_subdomains'] ? 'on' : 'off', 'preload' => $s['hsts_preload'] ? 'on' : 'off'],
            'headers' => ['rows' => $s['headers'] !== [] ? $s['headers'] : collect(TraefikSettings::DEFAULT_HEADERS)->map(fn ($value, $name) => ['name' => $name, 'value' => $value])->values()->all()],
            'buffering' => ['max_body_mb' => $s['max_body_mb'], 'max_header_kb' => $s['max_header_kb'], 'h2_streams' => $s['h2_streams']],
            'ownproxy' => ['trusted_ips' => $s['front'] === 'custom' ? $s['trusted_ips'] : [], 'proxy_protocol' => $s['front'] === 'custom' && $s['proxy_protocol'] ? 'on' : 'off'],
            'port' => is_array($row) ? [...Arr::only($row, ['name', 'port', 'protocol']), 'host_port' => $row['host_port'] ?? ''] : ['name' => '', 'port' => '', 'protocol' => 'tcp', 'host_port' => ''],
            'certificates' => $this->resolverForm($s, is_int($index) ? $index : null, $challenge),
            'timeouts' => Arr::only($s, ['read_timeout', 'write_timeout', 'idle_timeout']),
            'plugin' => $plugin !== null ? ['name' => $index, 'module' => $plugin['module'] ?? '', 'version' => $plugin['version'] ?? ''] : ['name' => '', 'module' => '', 'version' => ''],
            'volume' => self::volumeForm($row),
            'publish' => self::publishForm($row),
            'env' => ['rows' => $this->envRows()],
            'page' => $this->pageForm(TraefikFeatures::PAGES[$index][0]),
            'dashboard' => ['access' => $s['dashboard_access'], 'domain' => $s['dashboard_domain'] ?? '', 'port' => $s['dashboard_port'] ?: 8080,
                'user' => $s['dashboard_auth'] ? strstr($s['dashboard_auth'], ':', true) : 'admin', 'password' => ''],
            default => ['value' => is_string($row) ? $row : ''],
        };
        $this->editing = $feature;
        $this->editingIndex = match (true) {
            $feature === 'certificates' => is_int($index) && isset($s['resolvers'][$index]) ? $index : null,
            $row !== null => $index,
            default => null,
        };
        $this->editingKey = $plugin !== null || $feature === 'web' || $feature === 'page' ? $index : null;
        $this->dialog = true;
    }

    /** The page dialog: the text, and the response headers of a page that can have them. */
    private function pageForm(string $file): array
    {
        $form = ['html' => $this->server->proxyErrorPageText($file)];
        if (array_key_exists($file, Server::PROXY_PAGE_DEFAULT_HEADERS)) {
            $form['rows'] = collect($this->server->proxyPageHeaders($file))->map(fn ($value, $name) => ['name' => $name, 'value' => $value])->values()->all();
        }

        return $form;
    }

    /**
     * The header rows of the page dialog as name => value. Null: an error was shown.
     *
     * @return array<string, string>|null
     */
    private function pageHeaders(): ?array
    {
        $headers = [];
        foreach ($this->form['rows'] ?? [] as $row) {
            $name = trim((string) ($row['name'] ?? ''));
            $value = trim((string) ($row['value'] ?? ''));
            if ($name === '') {
                continue;
            }
            if (! preg_match("/^[A-Za-z0-9!#$%&'*+.^_`|~-]+$/", $name) || preg_match('/[\x00-\x1F\x7F]/', $value)) {
                $this->dispatch('error', "The header \"{$name}\" is not valid.");

                return null;
            }
            if (in_array(strtolower($name), array_map('strtolower', array_keys($headers)), true)) {
                $this->dispatch('error', "The header \"{$name}\" is in the list two times.");

                return null;
            }
            $headers[$name] = $value;
        }

        return $headers;
    }

    /** A bad gateway or gateway timeout page changes the proxy file, which Coolify must manage for it. */
    private function pageBlocked(string $feature): bool
    {
        return TraefikFeatures::isGatewayPage($feature) && TraefikSettings::mode($this->server) !== 'managed';
    }

    /** Save of a page dialog. */
    private function savePage(): void
    {
        $feature = (string) $this->editingKey;
        $text = (string) ($this->form['html'] ?? '');
        try {
            Validator::make(['page' => $text], ['page' => ['nullable', 'string', proxyPageSizeRule('custom error page')]])->validate();
        } catch (ValidationException $e) {
            $this->dispatch('error', collect($e->errors())->flatten()->first());

            return;
        }
        if ($this->pageBlocked($feature)) {
            $this->dispatch('error', TraefikFeatures::PAGE_NEEDS_MANAGED);

            return;
        }
        if (blank($text)) {
            $this->dispatch('error', 'The page cannot be empty. Use Remove to go back to the page of Coolify.');

            return;
        }
        $headers = $this->pageHeaders();
        if ($headers === null) {
            return;
        }
        // Stored as it is, also when it equals the page of Coolify: "Add" must add the feature. Remove goes back.
        $this->storePage($feature, $text, 'Saved.', $headers);
    }

    /** Saves a page (null: the page of Coolify) and closes the dialog. The draft of the settings stays as it is. */
    /** @param  array<string, string>|null  $headers  null: the first headers of the page */
    private function storePage(string $feature, ?string $page, string $done, ?array $headers = null): void
    {
        $file = TraefikFeatures::PAGES[$feature][0] ?? null;
        if ($file === null) {
            return;
        }
        try {
            $this->authorize('update', $this->server);
            $restart = SaveProxyErrorPages::run($this->server, [$file => $page], array_key_exists($file, Server::PROXY_PAGE_DEFAULT_HEADERS) ? [$file => $headers] : []);
            $fresh = TraefikSettings::for($this->server->refresh());
            foreach (['gateway_pages', 'gateway_defined'] as $key) {
                $this->settings[$key] = $this->saved[$key] = $fresh[$key];
            }
            $this->dialog = false;
            $this->form = [];
            $this->dispatch('refreshServerShow');
            $this->dispatch('success', $restart ? rtrim($done, '.').'. Restart the proxy to use it.' : $done);
            if ($page !== null) {
                $this->dispatch('traefik-added', id: 'page:'.$feature);
            }
        } catch (\Throwable $e) {
            handleError($e, $this);
        }
    }

    /** What the open page dialog must say first: [title, text, link to Proxy › Routing]. */
    private function pageNote(): ?array
    {
        return match (true) {
            $this->editing !== 'page' => null,
            $this->editingKey === 'errorpage' && ! $this->server->usesProxyErrorPage() => ['Not used right now', 'Proxy › Routing sends requests without a route somewhere else, so visitors do not get this page.', true],
            $this->pageBlocked((string) $this->editingKey) => ['Not used right now', 'You manage the proxy file yourself, so Coolify cannot turn this page on. You can remove it here.', false],
            default => null,
        };
    }

    /** The dashboard form as settings: the way to reach it and its user (the password kept as a bcrypt hash). Null: an error was shown. */
    private function dashboardForm(array $s, array $f): ?array
    {
        $domain = ($f['access'] ?? 'port') === 'domain';
        $user = trim((string) ($f['user'] ?? ''));
        $password = (string) ($f['password'] ?? '');
        $savedUser = $s['dashboard_auth'] ? strstr($s['dashboard_auth'], ':', true) : null;
        $port = (int) ($f['port'] ?? 0);
        $host = strtolower(trim((string) ($f['domain'] ?? '')));
        $error = match (true) {
            $domain && ! preg_match('/^(?=.{1,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $host) => 'Give the domain of the dashboard, for example traefik.example.com.',
            ! $domain && ($port < 1 || $port > 65535) => 'The port is a number from 1 to 65535.',
            ! $domain && in_array($port, [(int) $s['http_port'], (int) $s['https_port']], true) => 'Your websites use this port. Choose another one.',
            ! $domain && in_array($port, array_map('intval', array_column($s['entrypoints'], 'port')), true) => 'One of your open ports uses this port. Choose another one.',
            ! preg_match('/^[^:\s]{1,64}$/', $user) => 'Give a user name without spaces or ":".',
            $password === '' && ($s['dashboard_auth'] === null || $user !== $savedUser) => 'Give a password for the user.',
            $password !== '' && strlen($password) < 8 => 'The password has 8 characters or more.',
            default => null,
        };
        if ($error !== null) {
            $this->dispatch('error', $error);

            return null;
        }
        $hash = $password !== '' ? password_hash($password, PASSWORD_BCRYPT) : substr($s['dashboard_auth'], strlen($savedUser) + 1);

        return ['dashboard' => true, 'dashboard_access' => $domain ? 'domain' : 'port', 'dashboard_domain' => $domain ? $host : null,
            'dashboard_port' => $domain ? $s['dashboard_port'] : $port, 'dashboard_auth' => $user.':'.$hash];
    }

    /** The rate limit form: the preset that has the saved numbers, else Custom. */
    private static function rateForm(array $s): array
    {
        $average = $s['rate_limit'] ?? 100;
        $burst = $s['rate_burst'] ?? $average * 2;
        $preset = collect(self::RATE_PRESETS)->search(fn ($preset) => $preset[3] === $average && $preset[4] === $burst) ?: 'custom';

        return ['preset' => $s['rate_limit'] === null ? 'normal' : $preset, 'average' => $average, 'burst' => $burst];
    }

    /** A preset of the rate limit: its numbers in the fields. */
    public function updatedFormPreset($preset): void
    {
        if (isset(self::RATE_PRESETS[$preset][3])) {
            $this->form['average'] = self::RATE_PRESETS[$preset][3];
            $this->form['burst'] = self::RATE_PRESETS[$preset][4];
        }
    }

    /** One more header row (Security headers); $name: a common header with its usual value. */
    public function addHeader(?string $name = null): void
    {
        $this->form['rows'][] = ['name' => $name ?? '', 'value' => TraefikFeatures::COMMON_HEADERS[$name] ?? ''];
    }

    public function removeHeader(int $index): void
    {
        if (isset($this->form['rows'][$index])) {
            array_splice($this->form['rows'], $index, 1);
        }
    }

    /** "/data/certs:/certs:ro" as the fields of its form. */
    private static function volumeForm(?string $volume): array
    {
        $parts = $volume === null ? [] : explode(':', $volume);
        $readOnly = in_array(end($parts), ['ro', 'rw'], true) ? array_pop($parts) : 'rw';

        return ['source' => $parts[0] ?? '', 'target' => $parts[1] ?? '', 'mode' => $volume === null ? 'ro' : $readOnly];
    }

    /** "8443:8443/udp" as the fields of its form. */
    private static function publishForm(?string $port): array
    {
        if ($port === null || ! preg_match('/^(\d+):(\d+)(\/udp)?$/', $port, $m)) {
            return ['host' => '', 'container' => '', 'protocol' => 'tcp'];
        }

        return ['host' => (int) $m[1], 'container' => (int) $m[2], 'protocol' => isset($m[3]) ? 'udp' : 'tcp'];
    }

    private function resolverForm(array $s, ?int $index, ?string $challenge): array
    {
        $resolver = $s['resolvers'][$index ?? -1] ?? null;
        if ($resolver === null) {
            $names = array_column($s['resolvers'], 'name');
            $number = count($names) + 1;
            while (in_array('resolver'.$number, $names, true)) {
                $number++;
            }
            $resolver = [...TraefikSettings::resolver('resolver'.$number), 'ca' => 'letsencrypt-staging'];
        }
        $form = Arr::only($resolver, ['name', 'email', 'ca', 'ca_url', 'challenge', 'dns_provider']);
        $form['challenge'] = $challenge ?? $form['challenge'];

        return [...$form, 'rows' => $this->credentialRows($form['dns_provider'])];
    }

    /**
     * The variables of a DNS provider (lego's list, TraefikDnsEnv), each with its saved value: the required ones first
     * (the known credentials of TraefikDnsProviders::CREDENTIALS, else lego's credentials). A provider that lego does
     * not list: one free row.
     */
    private function credentialRows(?string $provider): array
    {
        $vars = TraefikDnsEnv::ENV[$provider] ?? [];
        if ($vars === []) {
            return [['key' => '', 'label' => null, 'value' => '']];
        }
        $env = TraefikSettings::env($this->server);
        $known = TraefikDnsProviders::CREDENTIALS[$provider] ?? null;
        $rows = array_map(fn ($var) => ['key' => $var[0], 'label' => $var[0], 'help' => $var[1], 'required' => $known !== null ? isset($known[$var[0]]) : $var[2],
            'value' => (string) ($env[$var[0]] ?? '')], $vars);
        usort($rows, fn ($a, $b) => $b['required'] <=> $a['required']);

        return $rows;
    }

    /** The saved variables as rows of the form, and one empty row to add one. */
    private function envRows(): array
    {
        $rows = collect(TraefikSettings::env($this->server))->map(fn ($value, $key) => ['key' => $key, 'label' => null, 'value' => (string) $value])->values()->all();

        return [...$rows, ['key' => '', 'label' => null, 'value' => '']];
    }

    /** Another DNS provider: its credential fields. */
    public function updatedFormDnsProvider($provider): void
    {
        $this->form['rows'] = $this->credentialRows(is_string($provider) ? $provider : null);
    }

    public function addRow(): void
    {
        $this->form['rows'][] = ['key' => '', 'label' => null, 'value' => ''];
    }

    public function removeRow(int $index): void
    {
        if (isset($this->form['rows'][$index])) {
            array_splice($this->form['rows'], $index, 1);
        }
    }

    /**
     * The variables after the form. Environment variables: the rows are all of them. A DNS provider: its rows over the
     * saved ones (an emptied row deletes its variable). Null: a row has a wrong name or a required one is empty.
     */
    private function envWithRows(bool $all = false): ?array
    {
        $env = $all ? [] : TraefikSettings::env($this->server);
        $missing = collect($this->form['rows'] ?? [])->filter(fn ($row) => ($row['required'] ?? false) && trim((string) ($row['value'] ?? '')) === '')->pluck('key');
        if ($missing->isNotEmpty()) {
            $this->dispatch('error', 'Fill in '.$missing->implode(', ').'.');

            return null;
        }
        foreach ($this->form['rows'] ?? [] as $row) {
            $key = strtoupper(trim((string) ($row['key'] ?? '')));
            $value = (string) ($row['value'] ?? '');
            if ($value === '') {
                unset($env[$key]);

                continue;
            }
            if (! preg_match('/^[A-Z_][A-Z0-9_]*$/', $key)) {
                $this->dispatch('error', 'A variable name has letters, digits and _ only, for example CF_DNS_API_TOKEN.');

                return null;
            }
            $env[$key] = $value;
        }

        return $env;
    }

    /** "Save" or "Add" in the form of a feature. */
    public function saveForm(): void
    {
        if ($this->editing === 'page') {
            $this->savePage();

            return;
        }
        $s = $this->settings;
        $f = $this->form;
        $env = null;
        $text = fn (string $key) => trim((string) ($f[$key] ?? ''));
        switch ($this->editing) {
            case 'ratelimit':
                $average = (int) ($f['average'] ?? 0);
                $burst = (int) ($f['burst'] ?? 0);
                if ($average < 1 || $burst < $average) {
                    $this->dispatch('error', 'Give the requests a second (1 or more) and a burst that is not smaller.');

                    return;
                }
                $s = [...$s, 'rate_limit' => $average, 'rate_burst' => $burst === $average * 2 ? null : $burst];
                break;
            case 'web':
                $port = (int) ($f['host'] ?? 0);
                $other = $this->editingKey === 'https' ? $s['http_port'] : $s['https_port'];
                if ($port < 1 || $port > 65535 || $port === (int) $other || in_array($port, array_map(fn ($entry) => $entry['host_port'] ?? $entry['port'], $s['entrypoints']), true)) {
                    $this->dispatch('error', 'Choose a free port from 1 to 65535. The other web port and your own ports cannot use it.');

                    return;
                }
                $s[$this->editingKey === 'https' ? 'https_port' : 'http_port'] = $port;
                break;
            case 'tls':
                $versions = array_keys(TraefikSettings::TLS_VERSIONS);
                $min = in_array($f['min'] ?? null, $versions, true) ? $f['min'] : '1.2';
                $max = in_array($f['max'] ?? null, ['1.2', '1.3'], true) ? $f['max'] : '1.3';
                if (array_search($min, $versions, true) > array_search($max, $versions, true)) {
                    $this->dispatch('error', 'The oldest version cannot be newer than the newest one.');

                    return;
                }
                $s = [...$s, 'tls_min' => $min, 'tls_max' => $max === '1.3' ? null : $max];
                break;
            case 'hsts':
                $s = [...$s, 'hsts' => true, 'hsts_max_age' => (int) ($f['max_age'] ?? 31536000), 'hsts_subdomains' => ($f['subdomains'] ?? 'on') === 'on', 'hsts_preload' => ($f['preload'] ?? 'off') === 'on'];
                break;
            case 'headers':
                $rows = array_values(array_filter(array_map(fn ($row) => ['name' => trim((string) ($row['name'] ?? '')), 'value' => trim((string) ($row['value'] ?? ''))], $f['rows'] ?? []), fn ($row) => $row['name'] !== ''));
                if ($rows === []) {
                    $this->dispatch('error', 'Add a header, or turn Security headers off.');

                    return;
                }
                $s = [...$s, 'security_headers' => true, 'headers' => $rows];
                break;
            case 'buffering':
                $s = [...$s, 'max_body_mb' => $f['max_body_mb'] ?? null, 'max_header_kb' => $f['max_header_kb'] ?? null, 'h2_streams' => $f['h2_streams'] ?? 250];
                break;
            case 'ownproxy':
                $ips = array_values(array_filter(array_map('trim', (array) ($f['trusted_ips'] ?? []))));
                if ($ips === []) {
                    $this->dispatch('error', 'Add the address of your load balancer.');

                    return;
                }
                $s = [...$s, 'front' => 'custom', 'trusted_ips' => $ips, 'proxy_protocol' => ($f['proxy_protocol'] ?? 'off') === 'on'];
                break;
            case 'port':
                $this->putRow($s, 'entrypoints', [...Arr::only($f, ['name', 'port', 'protocol']), 'host_port' => blank($f['host_port'] ?? null) ? null : (int) $f['host_port']]);
                break;
            case 'certificates':
                $dns = ($f['challenge'] ?? 'http') === 'dns';
                $resolver = [...($s['resolvers'][$this->editingIndex ?? -1] ?? TraefikSettings::resolver()), ...Arr::only($f, ['email', 'ca', 'ca_url', 'challenge']),
                    'dns_provider' => $dns ? ($f['dns_provider'] ?? null) : null];
                if ($this->editingIndex === null) {
                    $s['resolvers'][] = [...$resolver, 'name' => strtolower($text('name'))];
                } else {
                    $s['resolvers'][$this->editingIndex] = $this->editingIndex === 0 ? $resolver : [...$resolver, 'name' => strtolower($text('name'))];
                }
                if ($dns && ($env = $this->envWithRows()) === null) {
                    return;
                }
                break;
            case 'timeouts':
                $s = [...$s, ...Arr::only($f, ['read_timeout', 'write_timeout', 'idle_timeout'])];
                break;
            case 'plugin':
                if (! preg_match('/^[a-z][a-zA-Z0-9-]*$/', $text('name')) || ! preg_match('/^[A-Za-z0-9._\/-]+\/[A-Za-z0-9._\/-]+$/', $text('module')) || ! preg_match('/^v?\d[0-9A-Za-z._-]*$/', $text('version'))) {
                    $this->dispatch('error', 'Give a short name (letters, digits, -), the module (github.com/owner/plugin) and the version (v1.2.3).');

                    return;
                }
                if ($text('name') !== $this->editingKey && isset(TraefikFeatures::plugins($s['flags'])[$text('name')])) {
                    $this->dispatch('error', 'A plugin with this name is in use. Remove it first, or use another name.');

                    return;
                }
                // A changed plugin: its old start options go, the new ones come at the end.
                if ($this->editingKey !== null) {
                    $s['flags'] = array_values(array_filter($s['flags'], fn ($flag) => ! TraefikFeatures::isPluginFlag($flag, $this->editingKey)));
                }
                array_push($s['flags'], '--experimental.plugins.'.$text('name').'.modulename='.$text('module'), '--experimental.plugins.'.$text('name').'.version='.$text('version'));
                break;
            case 'flag':
                if ($text('value') === '') {
                    $this->dispatch('error', 'Type the option, for example --ping=true.');

                    return;
                }
                $this->putRow($s, 'flags', str_starts_with($text('value'), '--') ? $text('value') : '--'.ltrim($text('value'), '-'));
                break;
            case 'volume':
                if (! str_starts_with($text('source'), '/') || ! str_starts_with($text('target'), '/')) {
                    $this->dispatch('error', 'Both paths start with /, for example /data/certs and /certs.');

                    return;
                }
                $this->putRow($s, 'volumes', $text('source').':'.$text('target').(($f['mode'] ?? 'ro') === 'ro' ? ':ro' : ''));
                break;
            case 'publish':
                $ports = [(int) ($f['host'] ?? 0), (int) ($f['container'] ?? 0)];
                if (min($ports) < 1 || max($ports) > 65535) {
                    $this->dispatch('error', 'Both ports are a number from 1 to 65535.');

                    return;
                }
                $this->putRow($s, 'ports', $ports[0].':'.$ports[1].(($f['protocol'] ?? 'tcp') === 'udp' ? '/udp' : ''));
                break;
            case 'env':
                if (($env = $this->envWithRows(all: true)) === null) {
                    return;
                }
                break;
            case 'dashboard':
                if (($dashboard = $this->dashboardForm($s, $f)) === null) {
                    return;
                }
                $s = [...$s, ...$dashboard];
                break;
            default:
                return;
        }
        $new = match ($this->editing) {
            'port' => 'port:'.($this->editingIndex ?? count($s['entrypoints']) - 1),
            'certificates' => 'certificates:'.($this->editingIndex ?? count($s['resolvers']) - 1),
            'flag' => 'flag:'.($this->editingIndex ?? count($s['flags']) - 1),
            'plugin' => 'plugin:'.$text('name'),
            'volume' => 'volume:'.($this->editingIndex ?? count($s['volumes']) - 1),
            'publish' => 'publish:'.($this->editingIndex ?? count($s['ports']) - 1),
            'web' => 'web:'.$this->editingKey,
            default => $this->editing,
        };
        if ($this->change(fn () => $this->settings = $s, env: $env)) {
            $this->dialog = false;
            $this->form = [];
            $this->dispatch('traefik-added', id: $new);
        }
    }

    /**
     * "Request flow": the way of a request with the settings the proxy runs with (read from its container; else the
     * ones Coolify kept at its start), and, when the saved ones give another way, with the saved ones (after a
     * restart). A flow: steps, settings, live (the proxy runs with them), head (one line).
     */
    private function flows(): array
    {
        $proxy = $this->server->proxy;
        $flow = fn (array $settings, bool $live, string $head) => ['steps' => TraefikFeatures::flow($settings), 'settings' => $settings, 'live' => $live, 'head' => $head];
        if ($proxy->get('status') !== 'running') {
            return ['running' => $flow($this->saved, false, 'Not running')];
        }
        $applied = $proxy->get('traefik_applied');
        $active = GetTraefikRunningSettings::run($this->server, $this->saved) ?? (is_array($applied) ? TraefikSettings::normalize($applied) : null);
        if ($active === null) {
            return ['running' => $flow($this->saved, ! $this->server->hasPendingProxyConfiguration(), $this->server->hasPendingProxyConfiguration() ? 'Restart the proxy to use these settings' : 'Running with the saved settings')];
        }
        $now = $flow($active, true, 'The proxy runs with these settings');
        $next = $flow($this->saved, false, 'Restart the proxy to use these settings');
        if ($now['steps'] === $next['steps']) {
            return ['running' => $flow($active, true, 'Running with the saved settings')];
        }

        return ['running' => $now, 'next' => $next];
    }

    /** The row of a list in the form: in its place when it is changed, at the end when it is new. */
    private function putRow(array &$s, string $list, mixed $value): void
    {
        if ($this->editingIndex !== null && isset($s[$list][$this->editingIndex])) {
            $s[$list][$this->editingIndex] = $value;
        } else {
            $s[$list][] = $value;
        }
    }

    public function render(): View
    {
        // Each line of Traefik (it gets the newest patch at a restart) and its newest exact version; the one in use too.
        $versions = collect(data_get(get_versions_data(), 'traefik', []))->filter(fn ($patch, $line) => is_string($line) && str_starts_with($line, 'v'))
            ->flatMap(fn ($patch, $line) => [
                ['value' => 'traefik:'.$line, 'label' => $line, 'description' => 'The newest '.$line.' at each restart'],
                ['value' => 'traefik:v'.ltrim((string) $patch, 'v'), 'label' => 'v'.ltrim((string) $patch, 'v'), 'description' => 'Only this version'],
            ])->values();
        $image = (string) ($this->settings['image'] ?? '');
        if ($image !== '' && ! $versions->contains('value', $image)) {
            $versions->prepend(['value' => $image, 'label' => str_replace('traefik:', '', $image)]);
        }
        $envKeys = array_keys(TraefikSettings::env($this->server));
        $mode = TraefikSettings::mode($this->server);
        $managed = $mode === 'managed';
        // The pages (not on Swarm). With a manual file they are the only features that work.
        $customPages = [];
        foreach ($this->server->isSwarm() ? [] : Server::PROXY_ERROR_PAGES as $file) {
            if (($page = $this->server->proxyErrorPageSaved($file)) !== null) {
                $customPages[$file] = strlen($page);
            }
        }
        $pageRows = $this->server->isSwarm() ? [] : TraefikFeatures::pageRows($customPages, $managed, $this->server->usesProxyErrorPage());
        $pageCards = $this->server->isSwarm() ? [] : TraefikFeatures::pageCards($customPages, $managed);
        $rows = [...($managed ? TraefikFeatures::rows($this->saved, $envKeys) : []), ...$pageRows];
        $data = [
            'mode' => $mode,
            'pageNote' => $this->pageNote(),
            'pageBlocked' => $this->editing === 'page' && $this->pageBlocked((string) $this->editingKey),
            'pageRoot' => $this->server->proxyErrorPagesPath(),
            'storedEnv' => $envKeys,
            'canUpdate' => auth()->user()?->can('update', $this->server) ?? false,
            'versions' => $versions->all(),
            'fields' => TraefikFeatures::fields(),
            'rows' => $rows,
            // "Traefik features": what is on or added, one block for each kind.
            'sections' => TraefikFeatures::sections($rows),
            // "Add features": every feature, with the ones that are on.
            'gallery' => [...($managed ? TraefikFeatures::gallery($this->saved, $envKeys) : []), ...$pageCards],
            // The flow at the right: the way of a request with the saved settings.

        ];
        $data['flows'] = $this->flows();

        return view('livewire.server.proxy.traefik-configuration', $data);
    }
}
