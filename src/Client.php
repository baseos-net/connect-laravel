<?php

namespace BaseOS\Connect;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Gọi Base OS từ website: device flow, ghép mã, hello đã ký.
 */
final class Client
{
    public const VERSION = '1.1.1';

    public function __construct(
        private string $apiBase,
    ) {
        $this->apiBase = rtrim($apiBase, '/');
    }

    public function api(): string
    {
        return $this->apiBase;
    }

    /** @return array<string, mixed> */
    public function deviceCode(string $siteUrl, string $receiverUrl, string $flavor = 'laravel'): array
    {
        $res = Http::acceptJson()->asJson()->timeout(20)->post($this->apiBase.'/device/code', [
            'site_url' => $siteUrl,
            'receiver_url' => $receiverUrl,
            'flavor' => $flavor,
        ]);
        $this->throwUnless($res, 201);

        return (array) $res->json();
    }

    /**
     * @return array{state: string, interval?: int, credentials?: array<string, mixed>, message?: string}
     */
    public function deviceToken(string $deviceCode, string $receiverUrl): array
    {
        $res = Http::acceptJson()->asJson()->timeout(20)->post($this->apiBase.'/device/token', [
            'device_code' => $deviceCode,
            'receiver_url' => $receiverUrl,
            'receiver_version' => self::VERSION,
            'protocol_supported' => ['2.1', '2.0'],
        ]);

        if ($res->successful()) {
            return ['state' => 'approved', 'credentials' => (array) $res->json()];
        }

        // 5xx / HTML proxy (Cloudflare…) — coi như tạm lỗi, CLI tiếp tục chờ thay vì dừng ngay.
        if ($res->serverError() || $res->status() === 0) {
            return [
                'state' => 'slow_down',
                'interval' => 5,
                'message' => (string) ($res->json('error.message') ?? $res->json('message') ?? ('HTTP '.$res->status())),
            ];
        }

        return [
            'state' => (string) $res->json('error.code', 'error'),
            'interval' => (int) $res->json('error.interval', 3),
            'message' => (string) ($res->json('error.message') ?? $res->json('message') ?? ('HTTP '.$res->status())),
        ];
    }

    /** @return array<string, mixed> */
    public function pair(string $code, string $siteUrl, string $receiverUrl): array
    {
        $res = Http::acceptJson()->asJson()->timeout(20)->post($this->apiBase.'/pair', [
            'pair_code' => $code,
            'site_url' => $siteUrl,
            'receiver_url' => $receiverUrl,
            'flavor' => 'laravel',
            'receiver_version' => self::VERSION,
            'protocol_supported' => ['2.1', '2.0'],
        ]);
        $this->throwUnless($res, 200);

        return (array) $res->json();
    }

    /** @return array<string, mixed> */
    public function hello(string $connectionId, string $secret, string $siteUrl, string $receiverUrl): array
    {
        $body = json_encode([
            'flavor' => 'laravel',
            'receiver_version' => self::VERSION,
            'protocol_supported' => ['2.1', '2.0'],
            'features' => ['post.upsert', 'post.set_state', 'post.fetch'],
            'cms' => ['name' => 'laravel', 'version' => app()->version()],
            'site_url' => $siteUrl,
            'receiver_url' => $receiverUrl,
            'timezone' => config('app.timezone'),
            'server_time' => now()->toIso8601String(),
        ], JSON_THROW_ON_ERROR);

        $signed = Signer::sign($body, $secret);
        $res = Http::acceptJson()->timeout(20)->withHeaders([
            'webhook-id' => $signed['id'],
            'webhook-timestamp' => (string) $signed['timestamp'],
            'webhook-signature' => $signed['signature'],
            'baseos-connection' => $connectionId,
            'baseos-protocol' => '2.1',
        ])->withBody($body, 'application/json')->post($this->apiBase.'/hello');
        $this->throwUnless($res, 200);

        return (array) $res->json();
    }

    private function throwUnless(Response $res, int $expected): void
    {
        if ($res->status() === $expected || ($expected === 200 && $res->successful())) {
            return;
        }
        $message = $res->json('error.message') ?? $res->json('message') ?? ('HTTP '.$res->status());

        throw new \RuntimeException((string) $message);
    }
}
