<?php

namespace App\Support;

use App\Models\Server;

/**
 * What to fix about the security of a server, for Security › Overview: the security items of the server Overview
 * (App\Support\ServerHealth: host key, updates, reboot, vulnerabilities) and the items of the exposure check (ports
 * at risk, SSH password login, Login Guard), the operating system support and the CA certificate. The same shape and
 * the same "ignore" list (server setting ignored_attention) as ServerHealth, so an item ignored here is ignored there.
 *
 * Coolify cannot see a firewall in front of the server (a cloud firewall, an IP allow list). Items that such a
 * firewall can make harmless say so, and "External firewall" as Login Guard removes the SSH login items.
 */
final class ServerSecurityAttention
{
    /** The keys of the ServerHealth items that are about security. */
    public const HEALTH_KEYS = ['host-key', 'patch-check', 'patches', 'reboot', 'host-scan', 'host-critical', 'images'];

    /**
     * @return array{items: list<array{key: string, tone: string, icon: string, title: string, reason: string, href: ?string, link: ?string}>, ignored: list<array{key: string, tone: string, icon: string, title: string, reason: string, href: ?string, link: ?string, ignored: array{at: ?string, by: ?string}}>}
     */
    public static function for(Server $server): array
    {
        $settings = $server->settings;
        $route = ['server_uuid' => $server->uuid];
        $health = ServerHealth::for($server);
        $items = collect([...$health->items, ...$health->ignored])
            ->filter(fn (array $item) => in_array($item['key'], self::HEALTH_KEYS, true))
            ->map(fn (array $item) => collect($item)->except('ignored')->all())
            ->values()->all();
        $add = function (string $key, string $tone, string $icon, string $title, string $reason, ?string $href, ?string $link) use (&$items): void {
            $items[] = compact('key', 'tone', 'icon', 'title', 'reason', 'href', 'link');
        };

        $scan = $server->hostScan()->first(['id', 'server_id', 'eol']);
        if (filled($scan?->eol)) {
            $add('os-eol', 'error', 'monitor', 'Operating system is at its end of life', trim(data_get($scan->eol, 'name').' '.data_get($scan->eol, 'version')).' gets no more security updates. Move to a supported release.',
                $server->isFunctional() ? route('server.security.vulnerabilities', $route) : null, 'Open Vulnerabilities');
        }

        $ca = $server->sslCertificates()->where('is_ca_certificate', true)->first(['id', 'valid_until']);
        if ($ca?->valid_until !== null && now()->addDays(30)->gt($ca->valid_until)) {
            $expired = now()->gt($ca->valid_until);
            $add('ca', $expired ? 'error' : 'warning', 'shield-star', $expired ? 'CA certificate expired' : 'CA certificate expires soon',
                ($expired ? 'Expired ' : 'Expires ').$ca->valid_until->diffForHumans().'. Databases with SSL on this server use it. Regenerate it.',
                route('server.ca-certificate', $route), 'Open CA certificate');
        }

        $guardHref = route('server.security.login-guard', $route);
        if (! is_array($settings->exposure_check_result)) {
            if (filled($settings->exposure_check_error)) {
                $add('exposure-check', 'warning', 'network', 'Port check failed', str($settings->exposure_check_error)->limit(160)->value(), '#server-open-ports-section', 'See ports');
            }
        } else {
            $risks = collect(ServerExposure::ports($server))->where('state', 'fail');
            if ($risks->contains('port', 2375)) {
                $add('docker-api', 'error', 'docker', 'Docker API is open to all networks', 'Any machine that can reach port 2375 controls Docker on this server, without a password. Close the port or use TLS.', '#server-open-ports-section', 'See ports');
            }
            $databases = $risks->where('port', '!=', 2375);
            if ($databases->isNotEmpty()) {
                $list = $databases->map(fn (array $port) => $port['port'].($port['service'] ? ' ('.$port['service'].')' : ''))->unique()->implode(', ');
                $add('ports', 'warning', 'network', $databases->count().' database '.str('port')->plural($databases->count()).' open to all networks',
                    $list.'. Any machine that can reach this server can try to log in. Ignore this if a firewall in front of the server blocks '.($databases->count() === 1 ? 'it' : 'them').'.',
                    '#server-open-ports-section', 'See ports');
            }

            $ssh = ServerExposure::ssh($server);
            $fail2ban = ServerExposure::fail2ban($server);
            if ($settings->login_guard === 'fail2ban' && ! ($fail2ban['running'] && $fail2ban['jail'])) {
                $add('login-guard', 'warning', 'lock', 'Login Guard is not running', 'fail2ban does not run on the server, so nothing blocks password guessing.', $guardHref, 'Open Login Guard');
            }
            if ($ssh !== null && $ssh['password'] && ! ServerExposure::sshGuarded($server)) {
                $root = $ssh['root'] === 'yes';
                $failed = (int) ($ssh['failed_logins'] ?? 0);
                $add('ssh-password', $root ? 'error' : 'warning', 'keys', $root ? 'Root can log in over SSH with a password' : 'SSH password login is on',
                    'Anyone who can reach the SSH port can guess passwords.'.($failed > 0 ? ' '.number_format($failed).' failed '.str('login')->plural($failed).' in the last 24 hours.' : '')
                        .' Use SSH keys only, or choose a Login Guard.',
                    $guardHref, 'Open Login Guard');
            }
        }

        // Most urgent first, as ServerHealth: error (blocking), warning (needs work), info (optional).
        $rank = ['error' => 0, 'warning' => 1, 'info' => 2];
        usort($items, fn (array $a, array $b): int => $rank[$a['tone']] <=> $rank[$b['tone']]);

        $ignoredKeys = (array) ($settings->ignored_attention ?? []);
        $ignored = [];
        foreach ($items as $index => $item) {
            if (isset($ignoredKeys[$item['key']])) {
                $ignored[] = [...$item, 'ignored' => (array) $ignoredKeys[$item['key']]];
                unset($items[$index]);
            }
        }

        return ['items' => array_values($items), 'ignored' => $ignored];
    }
}
