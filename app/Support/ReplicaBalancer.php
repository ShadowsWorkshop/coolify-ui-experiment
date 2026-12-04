<?php

namespace App\Support;

use App\Models\Application;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * How the proxy shares the requests between the replicas of an application (Scaling page): the algorithm, a sticky
 * cookie and the passive health check, as the Load balancer of a proxy route (TraefikRoutes). Stored in
 * application_settings.replica_balancer and written as labels of the containers when the application has replicas.
 */
class ReplicaBalancer
{
    /** key => [name, line, icon]: the algorithms of the Load balancer of a proxy route. */
    public const STRATEGIES = [
        'wrr' => ['Round robin', 'Each container in turn. Good for most apps.', 'refresh'],
        'p2c' => ['Least busy', 'The container with fewer open requests. For requests of very different length.', 'bolt'],
        'hrw' => ['Same visitor, same container', 'The address of the visitor picks the container. No cookie needed.', 'profile'],
        'leasttime' => ['Fastest', 'The container that answers fastest now.', 'time-back'],
    ];

    /** The policy of Caddy for each algorithm. Caddy has no "fastest", so it uses the least busy container. */
    private const CADDY_POLICIES = ['wrr' => 'round_robin', 'p2c' => 'least_conn', 'hrw' => 'client_ip_hash', 'leasttime' => 'least_conn'];

    public const DEFAULTS = ['strategy' => 'wrr', 'sticky' => false, 'sticky_max_age' => 0, 'passive_failures' => 0, 'passive_window' => 10];

    /** @return array{strategy: string, sticky: bool, sticky_max_age: int, passive_failures: int, passive_window: int} */
    public static function of(Application $application): array
    {
        return self::normalize($application->settings?->replica_balancer);
    }

    /** @return array{strategy: string, sticky: bool, sticky_max_age: int, passive_failures: int, passive_window: int} */
    public static function normalize(?array $config): array
    {
        $config = [...self::DEFAULTS, ...array_intersect_key($config ?? [], self::DEFAULTS)];

        return [
            'strategy' => array_key_exists($config['strategy'], self::STRATEGIES) ? $config['strategy'] : 'wrr',
            'sticky' => (bool) $config['sticky'],
            'sticky_max_age' => max(0, (int) $config['sticky_max_age']),
            'passive_failures' => max(0, (int) $config['passive_failures']),
            'passive_window' => max(1, (int) $config['passive_window']),
        ];
    }

    /** Validation rules of the form, with the given prefix (for example "balancer."). */
    public static function rules(string $prefix): array
    {
        return [
            "{$prefix}strategy" => ['required', Rule::in(array_keys(self::STRATEGIES))],
            "{$prefix}sticky" => ['boolean'],
            "{$prefix}sticky_max_age" => ['integer', 'between:0,31536000'],
            "{$prefix}passive_failures" => ['integer', 'between:0,100'],
            "{$prefix}passive_window" => ['integer', 'between:1,3600'],
        ];
    }

    /**
     * The proxy labels with the load balancer options added to each service (Traefik) or reverse proxy (Caddy) of
     * the application. A label that is already set (custom labels) is kept.
     */
    public static function labels(Collection $labels, array $config): Collection
    {
        $config = self::normalize($config);
        $keyOf = fn ($label) => str((string) $label)->before('=')->lower()->value();
        $keys = $labels->map($keyOf)->flip();
        $extra = collect();
        foreach ($labels as $label) {
            $label = (string) $label;
            if (preg_match('/^traefik\.http\.services\.([^.=]+)\.loadbalancer\.server\.port=/i', $label, $match)) {
                $extra = $extra->merge(self::traefik($match[1], $config));
            } elseif (preg_match('/^(caddy(?:_\d+)?\.(?:[^=]*\.)?(?:\d+_)?reverse_proxy)=/', $label, $match)) {
                $extra = $extra->merge(self::caddy($match[1], $config));
            }
        }

        return $labels->merge($extra->reject(fn (string $label) => $keys->has($keyOf($label)))->values());
    }

    private static function traefik(string $service, array $config): array
    {
        $base = "traefik.http.services.{$service}.loadbalancer";
        $labels = [];
        if ($config['strategy'] !== 'wrr') {
            $labels[] = "{$base}.strategy={$config['strategy']}";
        }
        if ($config['sticky']) {
            $labels[] = "{$base}.sticky.cookie=true";
            $labels[] = "{$base}.sticky.cookie.name=".str_replace('-', '_', $service).'_sticky';
            $labels[] = "{$base}.sticky.cookie.httponly=true";
            if (str_starts_with($service, 'https')) {
                $labels[] = "{$base}.sticky.cookie.secure=true";
            }
            if ($config['sticky_max_age'] > 0) {
                $labels[] = "{$base}.sticky.cookie.maxage={$config['sticky_max_age']}";
            }
        }
        if ($config['passive_failures'] > 0) {
            $labels[] = "{$base}.passivehealthcheck.maxfailedattempts={$config['passive_failures']}";
            $labels[] = "{$base}.passivehealthcheck.failurewindow={$config['passive_window']}s";
        }

        return $labels;
    }

    private static function caddy(string $proxy, array $config): array
    {
        $labels = [];
        // Caddy has one policy: a sticky cookie takes the place of the algorithm.
        if ($config['sticky']) {
            $labels[] = "{$proxy}.lb_policy=cookie";
        } elseif ($config['strategy'] !== 'wrr') {
            $labels[] = "{$proxy}.lb_policy=".self::CADDY_POLICIES[$config['strategy']];
        }
        if ($config['passive_failures'] > 0) {
            $labels[] = "{$proxy}.fail_duration={$config['passive_window']}s";
            $labels[] = "{$proxy}.max_fails={$config['passive_failures']}";
        }

        return $labels;
    }
}
