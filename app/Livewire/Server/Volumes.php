<?php

namespace App\Livewire\Server;

use App\Models\LocalPersistentVolume;
use App\Models\Server;
use App\Models\ServiceApplication;
use App\Models\ServiceDatabase;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Docker > Volumes (/server/{uuid}/volumes): every Docker volume of the server, who uses it and its size, and the
 * backup compression limit (SettingsSection, part backups). Reading the volumes runs commands on the server, so the
 * list loads after the page renders.
 */
class Volumes extends Component
{
    use AuthorizesRequests;
    use WithPagination;

    private const SORT_COLUMNS = ['name', 'type', 'resource', 'used', 'size', 'created'];

    public Server $server;

    /** @var list<array<string, mixed>> Volumes read from the server. Deletion checks against this list. */
    #[Locked]
    public array $volumes = [];

    public ?array $usage = null;

    public bool $loaded = false;

    public string $search = '';

    public string $sort = 'name_asc';

    public int $perPage = 10;

    public function mount(string $server_uuid)
    {
        try {
            $this->server = Server::ownedByCurrentTeam()->whereUuid($server_uuid)->firstOrFail();
            $this->authorize('view', $this->server);
        } catch (\Throwable) {
            return redirect()->route('server.index');
        }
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

    public function setSort(string $sort): void
    {
        if (preg_match('/^(\w+)_(asc|desc)$/', $sort, $matches) && in_array($matches[1], self::SORT_COLUMNS, true)) {
            $this->sort = $sort;
            $this->resetPage();
        }
    }

    public function load(): void
    {
        try {
            $this->authorize('view', $this->server);
            if (! $this->server->isFunctional()) {
                return;
            }
            $inspected = format_docker_command_output_to_json(instant_remote_process(
                ["docker volume ls -q | xargs -r docker volume inspect --format '{{json .}}'"], $this->server, false
            ));
            $sizes = collect(json_decode((string) instant_remote_process(
                ["docker system df -v --format '{{json .Volumes}}'"], $this->server, false
            ), true) ?: [])->keyBy('Name');
            $mounts = $this->mountsByVolume();
            $owners = $this->ownersByVolume($inspected->pluck('Name')->filter()->all());

            $this->volumes = $inspected
                ->filter(fn ($volume) => filled(data_get($volume, 'Name')))
                ->map(function ($volume) use ($sizes, $mounts, $owners) {
                    $name = (string) data_get($volume, 'Name');
                    $labels = (array) (data_get($volume, 'Labels') ?? []);
                    $owner = $owners[$name] ?? null;
                    $type = match (true) {
                        $owner !== null || collect(array_keys($labels))->contains(fn ($key) => str_starts_with($key, 'coolify.')) => 'Managed by Coolify',
                        (bool) preg_match('/^[0-9a-f]{64}$/', $name) => 'Anonymous',
                        default => 'Unmanaged',
                    };
                    $size = (string) data_get($sizes->get($name), 'Size', '');
                    $created = (string) data_get($volume, 'CreatedAt', '');

                    return [
                        'name' => $name,
                        'type' => $type,
                        'resource' => $owner,
                        'containers' => $mounts[$name] ?? [],
                        'used' => implode(', ', array_unique(array_column($mounts[$name] ?? [], 'container'))),
                        'size' => $size === '' || $size === 'N/A' ? null : $size,
                        'size_bytes' => self::sizeToBytes($size),
                        'driver' => (string) data_get($volume, 'Driver'),
                        'mountpoint' => (string) data_get($volume, 'Mountpoint'),
                        'created' => $created,
                        'created_at' => strtotime($created) ?: 0,
                        'labels' => $labels,
                    ];
                })
                ->values()
                ->all();
            $row = format_docker_command_output_to_json(
                instant_remote_process(["docker system df --format '{{json .}}'"], $this->server, false)
            )->firstWhere('Type', 'Local Volumes');
            $this->usage = $row ? ['size' => data_get($row, 'Size'), 'reclaimable' => data_get($row, 'Reclaimable')] : null;
        } catch (\Throwable $e) {
            handleError($e, $this);
        } finally {
            $this->loaded = true;
        }
    }

    public function refreshVolumes(): void
    {
        $this->load();
        $this->dispatch('success', 'Volumes refreshed.');
    }

    public function delete(string $name): void
    {
        try {
            $this->authorize('update', $this->server);
            $volume = collect($this->volumes)->firstWhere('name', $name);
            if (! $volume) {
                throw new \RuntimeException('Unknown volume, refresh the page and try again.');
            }
            if ($volume['resource'] !== null) {
                throw new \RuntimeException("This volume holds the data of {$volume['resource']['name']}. Delete it from that resource.");
            }
            if ($volume['containers'] !== []) {
                throw new \RuntimeException("This volume is used by {$volume['used']}. Remove those containers first.");
            }
            instant_remote_process(['docker volume rm '.escapeshellarg($name)], $this->server);
            auditLog('ui.server.docker_volume_deleted', [
                'team_id' => $this->server->team_id,
                'server_uuid' => $this->server->uuid,
                'server_name' => $this->server->name,
                'volume' => $name,
            ]);
            $this->dispatch('success', "Deleted {$name}.");
            $this->load();
        } catch (\Throwable $e) {
            handleError($e, $this);
        }
    }

    /**
     * The containers that mount each volume, with the path inside the container.
     *
     * @return array<string, list<array{container: string, path: string}>>
     */
    private function mountsByVolume(): array
    {
        $output = instant_remote_process(
            ["docker ps -aq | xargs -r docker container inspect --format '{{.Name}}{{range .Mounts}}{{if eq .Type \"volume\"}}|{{.Name}}={{.Destination}}{{end}}{{end}}' 2>/dev/null || true"],
            $this->server,
            false
        );
        $mounts = [];
        foreach (explode("\n", (string) $output) as $line) {
            $parts = explode('|', trim($line));
            $container = ltrim(array_shift($parts), '/');
            foreach ($parts as $part) {
                [$volume, $path] = array_pad(explode('=', $part, 2), 2, '');
                if ($volume !== '' && $container !== '') {
                    $mounts[$volume][] = ['container' => $container, 'path' => $path];
                }
            }
        }

        return $mounts;
    }

    /**
     * The Coolify resource that keeps its data in each volume (persistent storage of a resource of this team).
     *
     * @param  list<string>  $names
     * @return array<string, array{name: string, link: ?string, path: string}>
     */
    private function ownersByVolume(array $names): array
    {
        if ($names === []) {
            return [];
        }

        return LocalPersistentVolume::query()->whereIn('name', $names)->with('resource')->get()
            ->mapWithKeys(function (LocalPersistentVolume $volume) {
                $resource = $volume->resource;
                if ($resource instanceof ServiceApplication || $resource instanceof ServiceDatabase) {
                    $resource = $resource->service;
                }
                if (! $resource || (int) data_get($resource, 'environment.project.team_id') !== (int) $this->server->team_id) {
                    return [];
                }

                return [$volume->name => [
                    'name' => (string) $resource->name,
                    'link' => method_exists($resource, 'link') ? $resource->link() : null,
                    'path' => (string) $volume->mount_path,
                ]];
            })
            ->all();
    }

    /** Docker prints sizes with decimal units, for example "512kB", "52.5MB" or "1.2GB". */
    private static function sizeToBytes(string $size): int
    {
        if (! preg_match('/^([\d.]+)\s*([kKMGTP]?)B$/', trim($size), $matches)) {
            return 0;
        }
        $exponent = strpos('KMGTP', strtoupper($matches[2]));

        return (int) round((float) $matches[1] * 1000 ** ($matches[2] === '' ? 0 : $exponent + 1));
    }

    public function render()
    {
        [$column, $direction] = explode('_', $this->sort, 2) + [1 => 'asc'];
        $value = match ($column) {
            'size' => fn (array $volume) => $volume['size_bytes'],
            'created' => fn (array $volume) => $volume['created_at'],
            'resource' => fn (array $volume) => $volume['resource']['name'] ?? '',
            'type', 'used' => fn (array $volume) => $volume[$column],
            default => fn (array $volume) => $volume['name'],
        };
        $search = trim($this->search);
        $volumes = collect($this->volumes)
            ->when($search !== '', fn ($list) => $list->filter(fn (array $volume) => str($volume['name'].' '.($volume['resource']['name'] ?? '').' '.$volume['used'])
                ->contains($search, ignoreCase: true)))
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->sortBy($value, SORT_NATURAL | SORT_FLAG_CASE, $direction === 'desc');
        $this->perPage = max(1, min(100, $this->perPage));
        $page = max(1, min((int) $this->getPage(), max(1, (int) ceil($volumes->count() / $this->perPage))));

        return view('livewire.server.volumes', [
            'rows' => new LengthAwarePaginator($volumes->forPage($page, $this->perPage)->values(), $volumes->count(), $this->perPage, $page),
        ]);
    }
}
