<?php

namespace App\Livewire\Server\CaCertificate;

use App\Helpers\SslHelper;
use App\Jobs\RegenerateSslCertJob;
use App\Models\Application;
use App\Models\LocalFileVolume;
use App\Models\LocalPersistentVolume;
use App\Models\Server;
use App\Models\Service;
use App\Models\ServiceApplication;
use App\Models\ServiceDatabase;
use App\Models\SslCertificate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

class Show extends Component
{
    use AuthorizesRequests;
    use WithPagination;

    /** Rows per page of the Used by table. */
    public int $perPage = 10;

    public function updatedPerPage(): void
    {
        $this->perPage = max(1, min(100, $this->perPage));
        $this->resetPage();
    }

    #[Locked]
    public Server $server;

    public ?SslCertificate $caCertificate = null;

    /** The panel under the cards: '' (none), 'view' (the PEM text) or 'replace' (use your own certificate). */
    public string $panel = '';

    public $certificateContent = '';

    public ?Carbon $certificateValidUntil = null;

    /** On the Advanced page: only the two islands, without the page shell. */
    #[Locked]
    public bool $embedded = false;

    public function mount(string $server_uuid)
    {
        try {
            $this->server = Server::ownedByCurrentTeam()->whereUuid($server_uuid)->firstOrFail();
            $this->loadCaCertificate();
        } catch (\Throwable $e) {
            return redirect()->route('server.index');
        }

    }

    public function loadCaCertificate()
    {
        $this->caCertificate = $this->server->sslCertificates()->where('is_ca_certificate', true)->first();

        if ($this->caCertificate) {
            $this->certificateContent = $this->caCertificate->ssl_certificate;
            $this->certificateValidUntil = $this->caCertificate->valid_until;
        }
    }

    public function showPanel(string $panel): void
    {
        if (! in_array($panel, ['view', 'replace'], true)) {
            return;
        }
        $this->panel = $panel;
        // Use your own: start with an empty field (the current certificate is in View certificate).
        if ($panel === 'replace') {
            $this->certificateContent = '';
        }
    }

    public function closePanel(): void
    {
        $this->panel = '';
        // Drop unsaved text.
        $this->loadCaCertificate();
    }

    /** The CA certificate as a file (public; the private key never leaves Coolify). */
    public function downloadCertificate(): ?StreamedResponse
    {
        $this->authorize('view', $this->server);
        $certificate = (string) $this->caCertificate?->ssl_certificate;
        if ($certificate === '') {
            return null;
        }

        return response()->streamDownload(function () use ($certificate): void {
            echo $certificate;
        }, 'coolify-ca.crt', ['Content-Type' => 'application/x-x509-ca-cert']);
    }

    /**
     * The apps and services on this server that mount the CA file: as a host file mount or a directory mount of their
     * persistent storage, or in their Docker Compose file. With the path inside the container.
     *
     * @return list<array{resource: Model, name: string, kind: string, href: ?string, path: string, via: string}>
     */
    private function mountingResources(): array
    {
        $onServer = fn (?Model $resource): bool => (int) data_get($resource, 'destination.server_id', data_get($resource, 'service.destination.server_id', -1)) === $this->server->id;
        $owner = fn (Model $resource): Model => $resource instanceof ServiceApplication || $resource instanceof ServiceDatabase ? $resource->service : $resource;
        $rows = [];
        $mounts = LocalFileVolume::query()->where('is_host_file', true)->where('fs_path', 'like', '%coolify-ca.crt%')->get()
            ->concat(LocalPersistentVolume::query()->where('host_path', 'like', '%coolify-ca.crt%')->get());
        foreach ($mounts as $volume) {
            $resource = $volume->resource;
            if ($resource && $onServer($resource)) {
                $parent = $owner($resource);
                $rows[$parent::class.$parent->id] = ['resource' => $parent, 'name' => (string) $parent->name, 'kind' => $parent instanceof Service ? 'Service' : 'Application',
                    'href' => method_exists($parent, 'link') ? $parent->link() : null, 'path' => (string) $volume->mount_path, 'via' => 'Persistent storage'];
            }
        }
        foreach ([Application::class, Service::class] as $model) {
            foreach ($model::query()->where('docker_compose_raw', 'like', '%coolify-ca.crt%')->get() as $resource) {
                if (! $onServer($resource) || isset($rows[$resource::class.$resource->id])) {
                    continue;
                }
                preg_match('/coolify-ca\.crt:([^:\s\'"]+)/', (string) $resource->docker_compose_raw, $match);
                $rows[$resource::class.$resource->id] = ['resource' => $resource, 'name' => (string) $resource->name, 'kind' => $resource instanceof Service ? 'Service' : 'Application',
                    'href' => method_exists($resource, 'link') ? $resource->link() : null, 'path' => $match[1] ?? '/etc/ssl/certs/coolify-ca.crt', 'via' => 'Docker Compose'];
            }
        }

        return array_values($rows);
    }

    /**
     * The facts of the CA certificate, read from the stored PEM.
     *
     * @return array{name: string, organization: ?string, subject: string, selfSigned: bool, issuer: string, validFrom: ?Carbon, validUntil: ?Carbon, key: ?string, bits: ?int, signature: ?string, version: ?int, isCa: bool, keyUsage: ?string, fingerprint: ?string, serial: ?string}|null
     */
    public static function details(?string $pem): ?array
    {
        if (blank($pem) || ! ($parsed = @openssl_x509_parse($pem))) {
            return null;
        }
        $key = @openssl_pkey_get_public($pem);
        $info = $key ? openssl_pkey_get_details($key) : null;
        $keyText = match ($info['type'] ?? null) {
            OPENSSL_KEYTYPE_RSA => 'RSA '.$info['bits'],
            OPENSSL_KEYTYPE_EC => 'EC '.strtoupper(str_replace(['prime256v1', 'secp384r1', 'secp521r1'], ['P-256', 'P-384', 'P-521'], (string) data_get($info, 'ec.curve_name', $info['bits']))),
            default => null,
        };
        $fingerprint = @openssl_x509_fingerprint($pem, 'sha256');

        $dn = fn (array $parts): string => collect($parts)->map(fn ($value, $key) => $key.'='.(is_array($value) ? implode('+', $value) : $value))->implode(', ');

        return [
            'name' => (string) data_get($parsed, 'subject.CN', ''),
            'organization' => data_get($parsed, 'subject.O'),
            'subject' => $dn((array) data_get($parsed, 'subject', [])),
            'selfSigned' => data_get($parsed, 'subject') == data_get($parsed, 'issuer'),
            'issuer' => $dn((array) data_get($parsed, 'issuer', [])),
            'bits' => isset($info['bits']) ? (int) $info['bits'] : null,
            'signature' => data_get($parsed, 'signatureTypeSN'),
            'version' => isset($parsed['version']) ? (int) $parsed['version'] + 1 : null,
            'isCa' => str_contains((string) data_get($parsed, 'extensions.basicConstraints', ''), 'CA:TRUE'),
            'keyUsage' => data_get($parsed, 'extensions.keyUsage'),
            'validFrom' => isset($parsed['validFrom_time_t']) ? Carbon::createFromTimestamp($parsed['validFrom_time_t']) : null,
            'validUntil' => isset($parsed['validTo_time_t']) ? Carbon::createFromTimestamp($parsed['validTo_time_t']) : null,
            'key' => $keyText,
            'fingerprint' => $fingerprint ? implode(':', str_split(strtoupper($fingerprint), 2)) : null,
            'serial' => data_get($parsed, 'serialNumberHex'),
        ];
    }

    /**
     * The rows of the Used by table: the databases whose certificate the CA signed, then the apps and services that
     * mount the CA file. With the facts of the details panel of a row.
     *
     * @param  list<array<string, mixed>>  $signed
     * @param  list<array<string, mixed>>  $mounting
     * @return list<array<string, mixed>>
     */
    private function usedBy(array $signed, array $mounting, string $caPath): array
    {
        $rows = [];
        foreach ($signed as $row) {
            $until = $row['validUntil'];
            $tone = ! $until ? 'neutral' : (now()->gt($until) ? 'error' : (now()->addDays(30)->gt($until) ? 'warning' : 'success'));
            $rows[] = [
                'key' => 'database-'.md5($row['name'].$row['commonName']), 'kind' => 'database', 'resource' => $row['resource'], 'name' => $row['name'], 'type' => $row['type'],
                'use' => 'Its SSL certificate, signed by the CA', 'tone' => $tone,
                'status' => $until ? ($tone === 'error' ? 'Expired '.$until->diffForHumans() : 'Valid until '.$until->toFormattedDateString()) : 'No date',
                'facts' => array_values(array_filter([
                    ['Certificate', $row['commonName']],
                    $until ? ['Valid until', $until->toDayDateTimeString().' UTC'] : null,
                    $row['verified'] === null ? null : ['Signature', $row['verified'] ? 'Checks out with this CA' : 'Does not check out with this CA. Regenerate the certificate of the database.'],
                    $row['host'] !== '' ? ['Host', $row['host']] : null,
                ])),
                'href' => $row['href'], 'link' => 'Open database',
            ];
        }
        foreach ($mounting as $row) {
            $rows[] = [
                'key' => 'app-'.md5($row['kind'].$row['name'].$row['path']), 'kind' => 'app', 'resource' => $row['resource'], 'name' => $row['name'], 'type' => $row['kind'],
                'use' => 'Checks database certificates', 'tone' => null, 'status' => 'Mounted at '.$row['path'],
                'facts' => [['File on the server', $caPath], ['Path in the container', $row['path']], ['Mounted with', $row['via']]],
                'href' => $row['href'], 'link' => 'Open '.strtolower($row['kind']),
            ];
        }

        return $rows;
    }

    /**
     * The database certificates that this CA signed on the server, soonest expiry first.
     *
     * @return list<array{name: string, type: string, href: ?string, commonName: string, validUntil: ?Carbon, verified: ?bool}>
     */
    private function signedCertificates(): array
    {
        $caKey = $this->caCertificate ? @openssl_pkey_get_public((string) $this->caCertificate->ssl_certificate) : false;

        return $this->server->sslCertificates()->where('is_ca_certificate', false)->orderBy('valid_until')->get()
            ->map(function (SslCertificate $certificate) use ($caKey): array {
                $resource = $certificate->database;

                return [
                    'name' => (string) ($resource?->name ?? 'Deleted resource'),
                    'type' => $resource ? str(class_basename($resource))->after('Standalone')->replace(['Postgresql', 'Mysql', 'Mariadb', 'Mongodb', 'Keydb', 'Dragonfly', 'Clickhouse'], ['PostgreSQL', 'MySQL', 'MariaDB', 'MongoDB', 'KeyDB', 'Dragonfly', 'ClickHouse'])->value() : '',
                    'href' => $resource && method_exists($resource, 'link') ? $resource->link() : null,
                    'commonName' => (string) $certificate->common_name,
                    'validFrom' => ($from = data_get(@openssl_x509_parse((string) $certificate->ssl_certificate), 'validFrom_time_t')) ? Carbon::createFromTimestamp($from) : null,
                    'validUntil' => $certificate->valid_until,
                    // Whether this CA really signed it: the signature checks out with the public key of the CA.
                    'verified' => $caKey ? @openssl_x509_verify((string) $certificate->ssl_certificate, $caKey) === 1 : null,
                    'resource' => $resource,
                    'host' => (string) ($resource?->uuid ?? ''),
                ];
            })->all();
    }

    public function saveCaCertificate()
    {
        try {
            $this->authorize('manageCaCertificate', $this->server);
            if (! $this->certificateContent) {
                throw new \Exception('Certificate content cannot be empty.');
            }

            $parsedCert = openssl_x509_read($this->certificateContent);
            if (! $parsedCert) {
                throw new \Exception('Invalid certificate format.');
            }

            if (! openssl_x509_export($parsedCert, $cleanedCertificate)) {
                throw new \Exception('Failed to process certificate.');
            }
            $this->certificateContent = $cleanedCertificate;

            if ($this->caCertificate) {
                if (! openssl_x509_check_private_key($this->certificateContent, $this->caCertificate->ssl_private_key)) {
                    throw new \Exception('This certificate does not match the CA private key of this server. Coolify signs database certificates with that key, so clients would fail with a certificate signature error.');
                }

                $this->caCertificate->ssl_certificate = $this->certificateContent;
                $this->caCertificate->save();
                auditLog('ui.server.ca_certificate.updated', $this->auditContext());

                $this->loadCaCertificate();
                $this->panel = '';

                $this->writeCertificateToServer();

                dispatch(new RegenerateSslCertJob(
                    server_id: $this->server->id,
                    force_regeneration: true
                ));
            }
            $this->dispatch('success', 'CA Certificate saved successfully.');
        } catch (\Throwable $e) {
            return handleError($e, $this);
        }
    }

    public function regenerateCaCertificate()
    {
        try {
            $this->authorize('manageCaCertificate', $this->server);
            SslHelper::generateSslCertificate(
                commonName: 'Coolify CA Certificate',
                serverId: $this->server->id,
                isCaCertificate: true,
                validityDays: 10 * 365
            );
            auditLog('ui.server.ca_certificate.regenerated', $this->auditContext());

            $this->loadCaCertificate();

            $this->writeCertificateToServer();

            dispatch(new RegenerateSslCertJob(
                server_id: $this->server->id,
                force_regeneration: true
            ));

            $this->loadCaCertificate();
            $this->dispatch('success', 'CA Certificate regenerated successfully.');
        } catch (\Throwable $e) {
            return handleError($e, $this);
        }
    }

    private function writeCertificateToServer()
    {
        $commands = SslHelper::caCertificateFileCommands($this->certificateContent);

        remote_process($commands, $this->server);
    }

    /**
     * Identifies the server only. Certificate and key contents must never reach the audit log.
     *
     * @return array<string, mixed>
     */
    private function auditContext(): array
    {
        return [
            'team_id' => $this->server->team_id,
            'server_uuid' => $this->server->uuid,
            'server_name' => $this->server->name,
        ];
    }

    public function render()
    {
        $caPath = config('constants.coolify.base_config_path').'/ssl/coolify-ca.crt';
        $signed = $this->signedCertificates();
        $mounting = $this->mountingResources();
        $usedBy = $this->usedBy($signed, $mounting, $caPath);
        $this->perPage = max(1, min(100, $this->perPage));
        $page = max(1, min((int) $this->getPage(), max(1, (int) ceil(count($usedBy) / $this->perPage))));
        if ($page !== $this->getPage()) {
            $this->setPage($page);
        }

        return view($this->embedded ? 'livewire.server.ca-certificate.sections' : 'livewire.server.ca-certificate.show', [
            'details' => self::details($this->caCertificate?->ssl_certificate),
            'signed' => $signed,
            'mounting' => $mounting,
            'usedBy' => new LengthAwarePaginator(array_slice($usedBy, ($page - 1) * $this->perPage, $this->perPage), count($usedBy), $this->perPage, $page),
            'caPath' => $caPath,
            // Whether the stored certificate and the stored CA key belong together (Coolify signs with that key).
            'keyMatches' => $this->caCertificate ? @openssl_x509_check_private_key((string) $this->caCertificate->ssl_certificate, (string) $this->caCertificate->ssl_private_key) : null,
        ]);
    }
}
