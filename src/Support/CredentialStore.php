<?php

namespace BaseOS\Connect\Support;

/**
 * Multi-connection credentials for shared Laravel hubs (many BaseOS projects → one codebase).
 *
 * Storage: JSON under storage/app/baseos-connect/credentials.json (configurable).
 *
 * Mỗi connection lưu kèm site_url + receiver_url (1.3.0): hello / baseos:doctor dùng đúng
 * địa chỉ của từng website, không suy ra từ APP_URL dùng chung.
 *
 * Ghi file dùng khóa flock (credentials.json.lock) để pair (CLI) và rotate (PHP-FPM)
 * chạy song song không làm mất cập nhật của nhau.
 *
 * BC: if the file is empty, fall back to BASEOS_CONNECTION_ID + BASEOS_CONNECT_SECRET from config/env.
 */
final class CredentialStore
{
    public const ATTR_CONNECTION_ID = 'baseos.connection_id';

    public const ATTR_SECRET = 'baseos.secret';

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
     * @return array<string, array{secret: string, protocol?: string, api_base?: string, site_url?: string, receiver_url?: string, updated_at?: string}>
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
     * @return array{secret: string, protocol?: string, api_base?: string, site_url?: string, receiver_url?: string, updated_at?: string}|null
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

    /** Website (site_url) đã ghép với connection này; null với kết nối cũ chưa có thông tin. */
    public function siteUrl(string $connectionId): ?string
    {
        $row = $this->get($connectionId);
        $site = is_array($row) ? trim((string) ($row['site_url'] ?? '')) : '';

        return $site !== '' ? $site : null;
    }

    public function receiverUrl(string $connectionId): ?string
    {
        $row = $this->get($connectionId);
        $receiver = is_array($row) ? trim((string) ($row['receiver_url'] ?? '')) : '';

        return $receiver !== '' ? $receiver : null;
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
        ?string $siteUrl = null,
        ?string $receiverUrl = null,
    ): void {
        $connectionId = trim($connectionId);
        if ($connectionId === '' || $secret === '') {
            throw new \InvalidArgumentException('connection_id and secret are required.');
        }

        $this->boot();
        $normalizedSite = $siteUrl !== null && trim($siteUrl) !== '' ? SiteUrl::normalize($siteUrl) : null;

        $this->withLock(function () use ($connectionId, $secret, $protocol, $apiBase, $siteUrl, $receiverUrl, $normalizedSite): void {
            $data = $this->read();
            $connections = is_array($data['connections'] ?? null) ? $data['connections'] : [];
            $prev = is_array($connections[$connectionId] ?? null) ? $connections[$connectionId] : [];

            // Ghép lại cùng tên miền (site_url) → đè kết nối cũ của đúng tên miền đó, không để rác trong store.
            if ($normalizedSite !== null) {
                foreach ($connections as $existingId => $row) {
                    if ($existingId === $connectionId || ! is_array($row)) {
                        continue;
                    }
                    $existingSite = (string) ($row['site_url'] ?? '');
                    if ($existingSite !== '' && SiteUrl::sameSite($existingSite, $normalizedSite)) {
                        unset($connections[$existingId]);
                    }
                }
            }

            $connections[$connectionId] = array_filter([
                'secret' => $secret,
                'protocol' => $protocol ?? ($prev['protocol'] ?? null),
                'api_base' => $apiBase ?? ($prev['api_base'] ?? null),
                'site_url' => $normalizedSite ?? $siteUrl ?? ($prev['site_url'] ?? null),
                'receiver_url' => $receiverUrl ?? ($prev['receiver_url'] ?? null),
                'updated_at' => now()->toIso8601String(),
            ], static fn ($v) => $v !== null && $v !== '');

            $data['version'] = 2;
            $data['connections'] = $connections;
            $this->write($data);
        });
    }

    public function remove(string $connectionId): bool
    {
        $this->boot();

        return (bool) $this->withLock(function () use ($connectionId): bool {
            $data = $this->read();
            $connections = is_array($data['connections'] ?? null) ? $data['connections'] : [];
            if (! isset($connections[$connectionId])) {
                return false;
            }
            unset($connections[$connectionId]);
            $data['connections'] = $connections;
            $this->write($data);

            return true;
        });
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

        $id = (string) config('baseos-connect.connection_id', '');
        $secret = (string) config('baseos-connect.secret', '');
        if ($id === '' || $secret === '') {
            return;
        }

        $this->withLock(function () use ($id, $secret): void {
            $data = $this->read();
            if (! empty($data['connections']) && is_array($data['connections'])) {
                return;
            }

            // Kết nối 1 slot cũ (env) không có site_url — baseos:doctor sẽ yêu cầu ghép lại với --site.
            $this->write([
                'version' => 2,
                'connections' => [
                    $id => array_filter([
                        'secret' => $secret,
                        'protocol' => (string) config('baseos-connect.protocol', '2.1') ?: null,
                        'api_base' => (string) config('baseos-connect.api_base', '') ?: null,
                        'updated_at' => now()->toIso8601String(),
                    ], static fn ($v) => $v !== null && $v !== ''),
                ],
            ]);
        });
    }

    /**
     * Persist a newly paired connection and update shared .env keys (API/protocol).
     * Does not overwrite BASEOS_CONNECTION_ID / SECRET once the store already has other ids
     * (avoids clobbering the “primary” env slot used by older tooling).
     *
     * @param  array{connection_id: string, secret: string, protocol?: string, api_base?: string, site_url?: string, receiver_url?: string}  $cred
     */
    public function upsertFromPair(array $cred, bool $writeEnv = true): void
    {
        $id = trim((string) ($cred['connection_id'] ?? ''));
        $secret = (string) ($cred['secret'] ?? '');
        $protocol = (string) ($cred['protocol'] ?? '2.1');
        $apiBase = (string) ($cred['api_base'] ?? config('baseos-connect.api_base', ''));
        $siteUrl = trim((string) ($cred['site_url'] ?? '')) ?: null;
        $receiverUrl = trim((string) ($cred['receiver_url'] ?? '')) ?: null;

        $beforeCount = $this->count();
        $this->put($id, $secret, $protocol, $apiBase !== '' ? $apiBase : null, $siteUrl, $receiverUrl);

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
     * Khóa độc quyền cho thao tác đọc-sửa-ghi. Không gọi lồng nhau (boot/put/remove).
     *
     * @template T
     *
     * @param  callable(): T  $fn
     * @return T
     */
    private function withLock(callable $fn): mixed
    {
        $path = $this->path();
        $dir = dirname($path);
        if (! is_dir($dir)) {
            // 0775: CLI (root/deploy) and PHP-FPM (www) must both read/write the hub store.
            if (! @mkdir($dir, 0775, true) && ! is_dir($dir)) {
                throw new \RuntimeException('Cannot create credential store directory: '.$dir);
            }
        }

        $lockPath = $path.'.lock';
        $isNew = ! is_file($lockPath);
        $handle = @fopen($lockPath, 'c');
        if ($handle === false) {
            throw new \RuntimeException('Cannot open credential store lock: '.$lockPath);
        }
        if ($isNew) {
            // CLI (root) và PHP-FPM (www) đều phải mở được khóa.
            @chmod($lockPath, 0666);
        }

        try {
            flock($handle, LOCK_EX);

            return $fn();
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /**
     * @return array{version?: int, connections?: array<string, mixed>}
     */
    private function read(): array
    {
        $path = $this->path();
        if (! is_file($path)) {
            return ['version' => 2, 'connections' => []];
        }
        $raw = @file_get_contents($path);
        if ($raw === false || $raw === '') {
            return ['version' => 2, 'connections' => []];
        }
        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : ['version' => 2, 'connections' => []];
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
