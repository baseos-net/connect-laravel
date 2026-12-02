<?php

namespace BaseOS\Connect\Support;

/**
 * Multi-connection credentials for shared Laravel hubs (many BaseOS projects → one codebase).
 *
 * Storage: JSON under storage/app/baseos-connect/credentials.json (configurable).
 * BC: if the file is empty, fall back to BASEOS_CONNECTION_ID + BASEOS_CONNECT_SECRET from config/env.
 */
final class CredentialStore
{
    public const ATTR_CONNECTION_ID = 'baseos.connection_id';

    private bool $booted = false;

    public function __construct(
        private ?string $path = null,
    ) {}

    public function path(): string
    {
        if ($this->path !== null && $this->path !== '') {
            return $this->path;
        }

        $configured = (string) config('baseos-connect.credentials_path', '');
        if ($configured !== '') {
            return $configured;
        }

        return storage_path('app/baseos-connect/credentials.json');
    }

    /**
     * @return array<string, array{secret: string, protocol?: string, api_base?: string, updated_at?: string}>
     */
    public function all(): array
    {
        $this->boot();
        $data = $this->read();

        return is_array($data['connections'] ?? null) ? $data['connections'] : [];
    }

    public function count(): int
    {
        return count($this->all());
    }

    public function hasAny(): bool
    {
        return $this->count() > 0;
    }

    /**
     * @return array{secret: string, protocol?: string, api_base?: string, updated_at?: string}|null
     */
    public function get(string $connectionId): ?array
    {
        $connectionId = trim($connectionId);
        if ($connectionId === '') {
            return null;
        }
        $all = $this->all();

        return isset($all[$connectionId]) && is_array($all[$connectionId]) ? $all[$connectionId] : null;
    }

    public function secret(string $connectionId): ?string
    {
        $row = $this->get($connectionId);
        $secret = is_array($row) ? (string) ($row['secret'] ?? '') : '';

        return $secret !== '' ? $secret : null;
    }

    /**
     * Resolve which connection+secret to use for an inbound request.
     *
     * @return array{id: string, secret: string}|null
     */
    public function resolve(?string $headerConnectionId): ?array
    {
        $this->boot();
        $header = trim((string) $headerConnectionId);
        $all = $this->all();

        if ($header !== '') {
            $secret = $this->secret($header);

            return $secret !== null ? ['id' => $header, 'secret' => $secret] : null;
        }

        // Single-connection BC: allow missing header when exactly one credential exists.
        if (count($all) === 1) {
            $id = (string) array_key_first($all);
            $secret = (string) ($all[$id]['secret'] ?? '');

            return $secret !== '' ? ['id' => $id, 'secret' => $secret] : null;
        }

        return null;
    }

    public function put(
        string $connectionId,
        #[\SensitiveParameter] string $secret,
        ?string $protocol = null,
        ?string $apiBase = null,
    ): void {
        $connectionId = trim($connectionId);
        if ($connectionId === '' || $secret === '') {
            throw new \InvalidArgumentException('connection_id and secret are required.');
        }

        $this->boot();
        $data = $this->read();
        $connections = is_array($data['connections'] ?? null) ? $data['connections'] : [];
        $prev = is_array($connections[$connectionId] ?? null) ? $connections[$connectionId] : [];

        $connections[$connectionId] = array_filter([
            'secret' => $secret,
            'protocol' => $protocol ?? ($prev['protocol'] ?? null),
            'api_base' => $apiBase ?? ($prev['api_base'] ?? null),
            'updated_at' => now()->toIso8601String(),
        ], static fn ($v) => $v !== null && $v !== '');

        $data['version'] = 1;
        $data['connections'] = $connections;
        $this->write($data);
    }

    public function remove(string $connectionId): bool
    {
        $this->boot();
        $data = $this->read();
        $connections = is_array($data['connections'] ?? null) ? $data['connections'] : [];
        if (! isset($connections[$connectionId])) {
            return false;
        }
        unset($connections[$connectionId]);
        $data['connections'] = $connections;
        $this->write($data);

        return true;
    }

    /**
     * Import single-slot env credentials into the JSON store when the store is empty.
     */
    public function boot(): void
    {
        if ($this->booted) {
            return;
        }
        $this->booted = true;

        $path = $this->path();
        if (is_file($path)) {
            $data = $this->read();
            if (! empty($data['connections']) && is_array($data['connections'])) {
                return;
            }
        }

        $id = (string) config('baseos-connect.connection_id', '');
        $secret = (string) config('baseos-connect.secret', '');
        if ($id === '' || $secret === '') {
            return;
        }

        $dir = dirname($path);
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        $this->write([
            'version' => 1,
            'connections' => [
                $id => array_filter([
                    'secret' => $secret,
                    'protocol' => (string) config('baseos-connect.protocol', '2.1') ?: null,
                    'api_base' => (string) config('baseos-connect.api_base', '') ?: null,
                    'updated_at' => now()->toIso8601String(),
                ], static fn ($v) => $v !== null && $v !== ''),
            ],
        ]);
    }

    /**
     * Persist a newly paired connection and update shared .env keys (API/protocol).
     * Does not overwrite BASEOS_CONNECTION_ID / SECRET once the store already has other ids
     * (avoids clobbering the “primary” env slot used by older tooling).
     *
     * @param  array{connection_id: string, secret: string, protocol?: string, api_base?: string}  $cred
     */
    public function upsertFromPair(array $cred, bool $writeEnv = true): void
    {
        $id = trim((string) ($cred['connection_id'] ?? ''));
        $secret = (string) ($cred['secret'] ?? '');
        $protocol = (string) ($cred['protocol'] ?? '2.1');
        $apiBase = (string) ($cred['api_base'] ?? config('baseos-connect.api_base', ''));

        $beforeCount = $this->count();
        $this->put($id, $secret, $protocol, $apiBase !== '' ? $apiBase : null);

        config([
            'baseos-connect.protocol' => $protocol,
            'baseos-connect.api_base' => $apiBase !== '' ? $apiBase : config('baseos-connect.api_base'),
        ]);

        if (! $writeEnv) {
            return;
        }

        $env = [
            'BASEOS_CONNECT_API' => $apiBase !== '' ? $apiBase : (string) config('baseos-connect.api_base'),
            'BASEOS_CONNECT_PROTOCOL' => $protocol,
        ];

        // First credential (or env still empty): keep single-slot env in sync for BC.
        $envId = (string) config('baseos-connect.connection_id', '');
        $envSecret = (string) config('baseos-connect.secret', '');
        if ($beforeCount === 0 || $envId === '' || $envSecret === '') {
            $env['BASEOS_CONNECTION_ID'] = $id;
            $env['BASEOS_CONNECT_SECRET'] = $secret;
            config([
                'baseos-connect.connection_id' => $id,
                'baseos-connect.secret' => $secret,
            ]);
        }

        EnvWriter::put(base_path('.env'), $env);
    }

    /**
     * @return array{version?: int, connections?: array<string, mixed>}
     */
    private function read(): array
    {
        $path = $this->path();
        if (! is_file($path)) {
            return ['version' => 1, 'connections' => []];
        }
        $raw = @file_get_contents($path);
        if ($raw === false || $raw === '') {
            return ['version' => 1, 'connections' => []];
        }
        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : ['version' => 1, 'connections' => []];
    }

    /** @param  array{version?: int, connections?: array<string, mixed>}  $data */
    private function write(array $data): void
    {
        $path = $this->path();
        $dir = dirname($path);
        if (! is_dir($dir)) {
            // 0775: CLI (root/deploy) and PHP-FPM (www) must both read/write the hub store.
            if (! @mkdir($dir, 0775, true) && ! is_dir($dir)) {
                throw new \RuntimeException('Cannot create credential store directory: '.$dir);
            }
        }

        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            throw new \RuntimeException('Cannot encode credential store.');
        }

        $tmp = $path.'.tmp.'.getmypid();
        if (@file_put_contents($tmp, $json.PHP_EOL, LOCK_EX) === false) {
            throw new \RuntimeException('Cannot write credential store: '.$path);
        }
        // 0664 so the web user can read credentials written by root/CLI pair.
        @chmod($tmp, 0664);
        if (! @rename($tmp, $path)) {
            @unlink($tmp);
            throw new \RuntimeException('Cannot replace credential store: '.$path);
        }
        @chmod($path, 0664);
        @chmod($dir, 0775);
    }
}
