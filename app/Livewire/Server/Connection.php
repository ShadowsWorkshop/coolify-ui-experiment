<?php

namespace App\Livewire\Server;

use App\Actions\IntegrationToken\CreateIntegrationToken;
use App\Actions\Server\ConfigureCloudflared;
use App\Actions\Server\UpdateCloudflared;
use App\Actions\Server\UsePrivateKey;
use App\Exceptions\DnsRecordConflictException;
use App\Models\IntegrationToken;
use App\Models\Server;
use App\Rules\ValidHostname;
use App\Services\CloudflareTunnelService;
use App\Support\ServerRouteCheck;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Renderless;

/**
 * The Connection page of a server (/server/{uuid}/connection): how Coolify reaches the server over SSH (address,
 * port, timeout, user, SSH key), the Route check (routeCheckStep()) and the validation. It shares the form and the validation of the General
 * page (Show). The team's SSH keys are managed in Keys & Tokens > Private Keys. The Security section (the SSH host key)
 * is the HostKey component. The Cloudflare Tunnel connection type is set up here too (setUpCloudflareTunnel()).
 */
class Connection extends Show
{
    public bool $isWaitingForConnectionCheck = false;

    #[Locked]
    public ?int $connectionCheckDeadline = null;

    #[Locked]
    public bool $wasFunctionalBeforeConnectionCheck = false;

    /**
     * A DNS record on the SSH hostname that blocks the CNAME of the tunnel, until the user confirms its replacement.
     *
     * @var array{record_id: string, current: string, hostname: string, token_id: int}|null
     */
    #[Locked]
    public ?array $cloudflareDnsConflict = null;

    /**
     * A host key change queues a connection check. Poll until it changes the server state, at most for one minute.
     */
    public function waitForConnectionCheck(): void
    {
        $this->authorize('update', $this->server);
        $this->refreshServer();
        $this->wasFunctionalBeforeConnectionCheck = $this->server->isFunctional();
        $this->connectionCheckDeadline = now()->addMinute()->timestamp;
        $this->isWaitingForConnectionCheck = true;
    }

    public function pollConnectionCheck(): void
    {
        $this->authorize('update', $this->server);
        if (! $this->isWaitingForConnectionCheck) {
            return;
        }
        $this->refreshServer();
        if ($this->server->isFunctional() !== $this->wasFunctionalBeforeConnectionCheck) {
            // Load the page again: the navbar and the sidebar show the old status.
            $this->redirectRoute('server.connection', ['server_uuid' => $this->server->uuid], navigate: true);

            return;
        }
        if (now()->timestamp >= $this->connectionCheckDeadline) {
            $this->isWaitingForConnectionCheck = false;
            $this->connectionCheckDeadline = null;
        }
    }

    private function refreshServer(): void
    {
        $this->server->refresh();
        $this->server->settings->refresh();
    }

    public function getListeners()
    {
        return parent::getListeners() + [
            'hostKeySettingsChanged' => 'waitForConnectionCheck',
            "echo-private:team.{$this->server->team_id},CloudflareTunnelConfigured" => 'reloadPage',
        ];
    }

    /**
     * Loads the page again: the tunnel is up (or gone), so the connection type, the address and the top bar change.
     */
    public function reloadPage(): void
    {
        $this->redirectRoute('server.connection', ['server_uuid' => $this->server->uuid], navigate: true);
    }

    /**
     * The Cloudflare Tunnel of this server, for the page: on or off, how it was set up, its SSH hostname and token.
     *
     * @return array{enabled: bool, method: string, hostname: string, tokenId: string}
     */
    public function cloudflareTunnelState(): array
    {
        $settings = $this->server->settings;
        $token = filled($settings->cloudflare_tunnel_integration_token_id)
            ? IntegrationToken::query()->where('team_id', $this->server->team_id)->find($settings->cloudflare_tunnel_integration_token_id)
            : null;
        $method = match (true) {
            filled($settings->cloudflare_tunnel_id) => 'api',
            $token?->provider === 'cloudflare_tunnel' => 'token',
            default => 'manual',
        };

        return [
            'enabled' => (bool) $settings->is_cloudflare_tunnel,
            'method' => $method,
            'hostname' => $settings->is_cloudflare_tunnel ? (string) $this->server->ip : '',
            'tokenId' => $token ? (string) $token->id : '',
        ];
    }

    /**
     * Sets up the Cloudflare Tunnel of the server, in one of three ways:
     * - api: Coolify creates the tunnel and its DNS record, then runs cloudflared (a Cloudflare API token of the team
     *   with the Tunnel capability);
     * - token: Coolify runs cloudflared with a saved tunnel token, or with a new one ($tokenId "new") that it first
     *   saves for the team, so that other servers can use the same tunnel;
     * - manual: cloudflared runs already; Coolify connects through the SSH hostname.
     * Returns what happened, for the page: started (the log opens; the page loads again when the tunnel is healthy),
     * enabled (manual), conflict (a DNS record to replace first), invalid or error (a toast says why).
     *
     * @return array{status: string, current?: string}
     */
    public function setUpCloudflareTunnel(CloudflareTunnelService $tunnels, string $method, string $hostname, ?string $tokenId = null, ?string $newToken = null): array
    {
        try {
            $this->authorize('update', $this->server);
            $this->server->assertNotTransferredAway();
            if ($this->server->isLocalhost() || $this->server->settings->is_cloudflare_tunnel) {
                $this->dispatch('error', 'This server cannot set up a Cloudflare Tunnel now. Disable the tunnel first.');

                return ['status' => 'error'];
            }

            $hostname = $this->normalizeHostname($hostname);
            $input = ['method' => $method, 'hostname' => $hostname, 'tokenId' => $tokenId, 'newToken' => $newToken];
            $rules = ['method' => ['required', 'in:api,token,manual'], 'hostname' => ['required', 'string', new ValidHostname]];
            if ($method === 'api' || ($method === 'token' && $tokenId !== 'new')) {
                $rules['tokenId'] = ['required', 'integer'];
            } elseif ($method === 'token') {
                $rules['newToken'] = ['required', 'string'];
            }
            $validator = Validator::make($input, $rules, [], [
                'hostname' => 'SSH hostname',
                'tokenId' => $method === 'api' ? 'Cloudflare API token' : 'tunnel token',
                'newToken' => 'new tunnel token',
            ]);
            if ($validator->fails()) {
                $this->dispatch('error', $validator->errors()->first());

                return ['status' => 'invalid'];
            }

            return match ($method) {
                'api' => $this->setUpWithApiToken($tunnels, $tokenId, $hostname),
                'token' => $this->setUpWithTunnelToken($tokenId, $newToken, $hostname),
                'manual' => $this->useOwnTunnel($hostname),
            };
        } catch (\Throwable $e) {
            handleError($e, $this);

            return ['status' => 'error'];
        }
    }

    /**
     * Replaces the DNS record that blocked the API setup, then sets up the tunnel again.
     *
     * @return array{status: string, current?: string}
     */
    public function replaceCloudflareDnsRecord(CloudflareTunnelService $tunnels): array
    {
        try {
            $this->authorize('update', $this->server);
            $conflict = $this->cloudflareDnsConflict;
            $this->cloudflareDnsConflict = null;
            $token = $conflict === null ? null : $this->cloudflareTokens('cloudflare')->firstWhere('id', $conflict['token_id']);
            if ($conflict === null || $token === null) {
                $this->dispatch('error', 'The DNS conflict is no longer available. Set up the tunnel again.');

                return ['status' => 'error'];
            }

            return $this->startApiSetup($tunnels, $token, $conflict['hostname'], $conflict);
        } catch (\Throwable $e) {
            handleError($e, $this);

            return ['status' => 'error'];
        }
    }

    /**
     * Turns the tunnel off: removes cloudflared (and, for a tunnel that Coolify made, the tunnel and its DNS record),
     * and connects to the previous address again.
     */
    public function disableCloudflareTunnel(CloudflareTunnelService $tunnels)
    {
        try {
            $this->authorize('update', $this->server);
            $this->server->assertNotTransferredAway();
            $settings = $this->server->settings;
            if (filled($settings->cloudflare_tunnel_id)) {
                foreach ($tunnels->tearDown($this->server) as $warning) {
                    $this->dispatch('warning', $warning);
                }
            } else {
                remote_process(['docker rm -f coolify-cloudflared'], $this->server, ignore_errors: true, timeout: 10);
            }
            $settings->refresh();
            $settings->is_cloudflare_tunnel = false;
            $settings->cloudflare_tunnel_integration_token_id = null;
            $settings->save();
            auditLog('ui.server.cloudflare_tunnel.disabled', $this->tunnelAuditContext());
            if ($this->server->ip_previous) {
                $this->server->update(['ip' => $this->server->ip_previous]);
                $this->dispatch('success', 'Cloudflare Tunnel disabled. Coolify connects to the previous address again.');
            } else {
                $this->dispatch('warning', 'Cloudflare Tunnel disabled. Enter the real address of the server in Direct configuration.');
            }
            $this->reloadPage();
        } catch (\Throwable $e) {
            return handleError($e, $this);
        }
    }

    /**
     * Pulls the latest cloudflared image and starts it again.
     */
    public function updateCloudflared()
    {
        try {
            $this->authorize('update', $this->server);
            $activity = UpdateCloudflared::run($this->server);
            auditLog('ui.server.cloudflare_tunnel.update_started', $this->tunnelAuditContext());
            $this->dispatch('cloudflare-tunnel-log');
            $this->dispatch('activityMonitor', $activity->id);
        } catch (\Throwable $e) {
            return handleError($e, $this);
        }
    }

    /**
     * Integration tokens of the server's team (not the session team) that can run a tunnel: Cloudflare API tokens
     * with the Tunnel capability ("cloudflare"), or saved tunnel tokens ("cloudflare_tunnel").
     *
     * @return Collection<int, IntegrationToken>
     */
    public function cloudflareTokens(string $provider): Collection
    {
        return IntegrationToken::query()
            ->where('team_id', $this->server->team_id)
            ->where('provider', $provider)
            ->orderBy('name')
            ->get()
            ->filter(fn (IntegrationToken $token): bool => $token->hasCapability('tunnel'))
            ->values();
    }

    /**
     * @return array{status: string, current?: string}
     */
    private function setUpWithApiToken(CloudflareTunnelService $tunnels, ?string $tokenId, string $hostname): array
    {
        $token = $this->cloudflareTokens('cloudflare')->firstWhere('id', (int) $tokenId);
        if ($token === null) {
            $this->dispatch('error', 'Select a Cloudflare API token of this team with the Cloudflare Tunnel capability.');

            return ['status' => 'invalid'];
        }
        $this->cloudflareDnsConflict = null;

        return $this->startApiSetup($tunnels, $token, $hostname);
    }

    /**
     * @return array{status: string}
     */
    private function setUpWithTunnelToken(?string $tokenId, ?string $newToken, string $hostname): array
    {
        if ($tokenId === 'new') {
            $this->authorize('create', IntegrationToken::class);
            // Saved for the team under the hostname as its name; the Integration tokens page can rename it.
            $token = CreateIntegrationToken::run($this->server->team_id, 'cloudflare_tunnel', $hostname, trim((string) $newToken), ['tunnel']);
            auditLog('ui.integration_token.created', [
                'team_id' => $token->team_id,
                'integration_token_uuid' => $token->uuid,
                'integration_token_name' => $token->name,
                'provider' => $token->provider,
            ]);
        } else {
            $token = $this->cloudflareTokens('cloudflare_tunnel')->firstWhere('id', (int) $tokenId);
            if ($token === null) {
                $this->dispatch('error', 'Select a saved tunnel token of this team, or paste a new one.');

                return ['status' => 'invalid'];
            }
        }

        $activity = ConfigureCloudflared::run($this->server, $token->token, $hostname);
        $this->server->settings->update(['cloudflare_tunnel_integration_token_id' => $token->id]);
        auditLog('ui.server.cloudflare_tunnel.configuration_started', $this->tunnelAuditContext([
            'ssh_domain' => $hostname,
            'integration_token_uuid' => $token->uuid,
        ]));
        $this->dispatch('cloudflare-tunnel-log');
        $this->dispatch('activityMonitor', $activity->id);

        return ['status' => 'started'];
    }

    /**
     * cloudflared runs already (the user set it up): Coolify connects through the SSH hostname from now on.
     *
     * @return array{status: string}
     */
    private function useOwnTunnel(string $hostname): array
    {
        $this->server->settings->update(['is_cloudflare_tunnel' => true]);
        $this->server->update(['ip' => $hostname]);
        auditLog('ui.server.cloudflare_tunnel.enabled', $this->tunnelAuditContext(['ssh_domain' => $hostname]));
        $this->dispatch('success', 'Cloudflare Tunnel enabled. Coolify connects through the SSH hostname.');
        $this->reloadPage();

        return ['status' => 'enabled'];
    }

    /**
     * @param  array{record_id: string, current: string}|null  $confirmedConflict
     * @return array{status: string, current?: string}
     */
    private function startApiSetup(CloudflareTunnelService $tunnels, IntegrationToken $token, string $hostname, ?array $confirmedConflict = null): array
    {
        try {
            $activity = $tunnels->setUp($this->server, $token, $hostname, $confirmedConflict);
            auditLog('ui.server.cloudflare_tunnel.api_configuration_started', $this->tunnelAuditContext([
                'ssh_domain' => $hostname,
                'integration_token_uuid' => $token->uuid,
            ]));
            $this->dispatch('cloudflare-tunnel-log');
            $this->dispatch('activityMonitor', $activity->id);

            return ['status' => 'started'];
        } catch (DnsRecordConflictException $e) {
            $this->cloudflareDnsConflict = [
                'record_id' => $e->providerRecordId,
                'current' => $e->currentValue,
                'hostname' => $hostname,
                'token_id' => $token->id,
            ];

            return ['status' => 'conflict', 'current' => $e->currentValue];
        } catch (LockTimeoutException) {
            $this->dispatch('error', "Another DNS change for {$hostname} is in progress. Try again in a few seconds.");

            return ['status' => 'error'];
        }
    }

    private function normalizeHostname(string $hostname): string
    {
        return str($hostname)->replace(['https://', 'http://'], '')->replace('/', '')->trim()->lower()->value();
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    private function tunnelAuditContext(array $context = []): array
    {
        return array_merge([
            'team_id' => $this->server->team_id,
            'server_uuid' => $this->server->uuid,
            'server_name' => $this->server->name,
        ], $context);
    }

    /**
     * "Test connection": one SSH check with the current settings, without the full validation.
     */
    public function checkConnection()
    {
        try {
            $this->authorize('update', $this->server);
            Server::throttleValidation($this->server->team_id, $this->server->ip);
            ['uptime' => $uptime, 'error' => $error] = $this->server->validateConnection();
            if ($uptime) {
                $this->dispatch('success', 'Server is reachable.');
                $this->dispatch('refreshServerShow');
            } else {
                $this->dispatch('error', UsePrivateKey::unreachableMessage($error));

                return;
            }
        } catch (\Throwable $e) {
            return handleError($e, $this);
        }
    }

    /**
     * Route check: runs one part of the connection check ("resolve", "reach", "login", in this order) and returns
     * the rows of its steps (ServerRouteCheck). A part that cannot run returns a failed row, so that the page shows
     * the cause at the step. Renderless: it only returns data, so the page is not rendered again.
     *
     * @return list<array<string, mixed>>
     */
    #[Renderless]
    public function routeCheckStep(string $part): array
    {
        try {
            $this->authorize('update', $this->server);
            if (! $this->server->refresh()->canBeValidated()) {
                throw new \RuntimeException('This server was transferred to another Coolify instance.');
            }
            $rows = (new ServerRouteCheck($this->server))->part($part);
            if (collect($rows)->contains('state', 'fail')) {
                $this->dispatch('connectionFailuresChanged')->to(ConnectionFailures::class);
            }
            if ($part === 'login') {
                // The check changes the reachability of the server: the top bar shows it.
                $this->dispatch('refreshServerShow')->to(Navbar::class);
            }

            return $rows;
        } catch (\Throwable $e) {
            return [['key' => ServerRouteCheck::firstStepOf($part), 'state' => 'fail', 'kind' => 'error', 'message' => $e->getMessage()]];
        }
    }

    public function render()
    {
        return view('livewire.server.connection');
    }
}
