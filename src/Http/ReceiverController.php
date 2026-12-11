<?php

namespace BaseOS\Connect\Http;

use BaseOS\Connect\Client;
use BaseOS\Connect\Contracts\ContentHandler;
use BaseOS\Connect\Exceptions\ReceiverException;
use BaseOS\Connect\Support\CredentialStore;
use BaseOS\Connect\Support\SiteSchema;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class ReceiverController
{
    public function health(): JsonResponse
    {
        /** @var CredentialStore $store */
        $store = app(CredentialStore::class);
        $connected = $store->hasAny();
        $model = (string) config('baseos-connect.eloquent.model');
        $warnings = [];
        if (! $connected) {
            $warnings[] = [
                'code' => 'config.not_paired',
                'message' => 'Receiver chạy nhưng website chưa ghép với Base OS.',
                'hint' => 'Chạy php artisan baseos:connect (hoặc baseos:pair) rồi deploy lại.',
                'fix' => null,
            ];
        }
        if ($model === '') {
            $warnings[] = [
                'code' => 'config.model_missing',
                'message' => 'Chưa đặt BASEOS_CONNECT_MODEL — bài chỉ phát event ContentReceived.',
                'hint' => 'Thêm vào .env rồi php artisan config:clear.',
                'fix' => 'BASEOS_CONNECT_MODEL="App\\\\Models\\\\Article"',
            ];
        } elseif (! class_exists($model)) {
            $warnings[] = [
                'code' => 'config.model_missing',
                'message' => 'BASEOS_CONNECT_MODEL không trỏ tới class tồn tại: '.$model,
                'hint' => 'Đặt đúng tên model Eloquent trên website, nhớ quote và \\\\ trong .env.',
                'fix' => 'BASEOS_CONNECT_MODEL="App\\\\Models\\\\Article"',
            ];
        }

        return response()->json([
            'ok' => $connected,
            'connected' => $connected,
            'connection_count' => $store->count(),
            'flavor' => 'laravel',
            'receiver_version' => Client::VERSION,
            'protocol_supported' => ['2.1', '2.0'],
            'features' => [
                'post.upsert', 'post.set_state', 'post.fetch', 'post.find',
                'site.resolve_url', 'site.schema', 'connection.rotate', 'fields_mask',
                'multi_connection', 'apply_report',
            ],
            'warnings' => $warnings,
            'time' => now()->toIso8601String(),
        ]);
    }

    public function commands(Request $request, ContentHandler $handler): JsonResponse
    {
        $envelope = (array) $request->json()->all();
        $id = (string) ($envelope['id'] ?? '');
        $type = (string) ($envelope['type'] ?? '');
        $data = (array) ($envelope['data'] ?? []);
        $idem = (string) ($envelope['idempotency_key'] ?? '');

        // Idempotency theo từng connection: cùng key ở hai website không được trả nhầm kết quả của nhau.
        $connectionId = (string) $request->attributes->get(CredentialStore::ATTR_CONNECTION_ID, '');
        $idemKey = $idem !== '' ? $this->idempotencyCacheKey($connectionId, $idem) : '';

        if ($idemKey !== '' && ($cached = Cache::get($idemKey))) {
            return response()->json($cached);
        }
        if (! empty($envelope['expires_at']) && strtotime((string) $envelope['expires_at']) < time()) {
            return response()->json(['id' => $id, 'ok' => false, 'error' => [
                'code' => 'command.expired', 'message' => 'Lệnh hết hạn.', 'retryable' => true,
            ]]);
        }

        // Secret của đúng connection đã xác thực chữ ký (không dùng secret đơn của config).
        $secret = (string) ($request->attributes->get(CredentialStore::ATTR_SECRET) ?: config('baseos-connect.secret'));

        try {
            $result = match ($type) {
                'site.health' => $this->health()->getData(true),
                'site.verify' => ['challenge_signature' => hash_hmac('sha256', (string) ($data['challenge'] ?? ''), $secret)],
                'post.upsert' => $handler->upsert($data),
                'post.set_state' => $handler->setState((string) ($data['remote_id'] ?? ''), (string) ($data['state'] ?? 'draft')),
                'post.fetch' => $handler->fetch((string) ($data['remote_id'] ?? '')),
                'post.find' => method_exists($handler, 'find')
                    ? $handler->find($data)
                    : throw new ReceiverException('protocol.unsupported_command', 'Handler không hỗ trợ post.find.'),
                'site.resolve_url' => method_exists($handler, 'resolveUrl')
                    ? $handler->resolveUrl($data)
                    : throw new ReceiverException('protocol.unsupported_command', 'Handler không hỗ trợ site.resolve_url.'),
                'site.schema' => method_exists($handler, 'schema')
                    ? $handler->schema($data)
                    : SiteSchema::describe(),
                'connection.rotate' => method_exists($handler, 'rotateSecret')
                    ? $handler->rotateSecret($data + ['_connection_id' => $connectionId])
                    : $this->rotateInMemory($data, $connectionId),
                default => throw new ReceiverException('protocol.unsupported_command', 'Lệnh không hỗ trợ: '.$type),
            };
            $response = ['id' => $id, 'ok' => true, 'result' => $result];
        } catch (ReceiverException $e) {
            $response = ['id' => $id, 'ok' => false, 'error' => [
                'code' => $e->errorCode, 'message' => $e->getMessage(), 'retryable' => $e->retryable,
            ]];
        } catch (\Throwable $e) {
            report($e);
            $response = ['id' => $id, 'ok' => false, 'error' => [
                'code' => 'receiver.error', 'message' => mb_substr($e->getMessage(), 0, 300), 'retryable' => true,
            ]];
        }

        if ($idemKey !== '' && $response['ok']) {
            Cache::put($idemKey, $response, now()->addDay());
        }

        return response()->json($response);
    }

    protected function idempotencyCacheKey(string $connectionId, string $idem): string
    {
        return 'baseos-connect:idem:'.hash('sha256', $connectionId.'|'.$idem);
    }

    /** @param  array<string, mixed>  $data */
    protected function rotateInMemory(array $data, string $connectionId = ''): array
    {
        $new = (string) ($data['new_secret'] ?? '');
        if ($new === '' || strlen($new) < 16) {
            throw new ReceiverException('post.invalid', 'new_secret không hợp lệ.');
        }

        if ($connectionId !== '') {
            app(CredentialStore::class)->put(
                $connectionId,
                $new,
                (string) config('baseos-connect.protocol', '2.1'),
                (string) config('baseos-connect.api_base', '') ?: null,
            );
        }

        config(['baseos-connect.secret' => $new]);

        return ['ok' => true, 'rotated' => true, 'persisted' => $connectionId !== ''];
    }
}
