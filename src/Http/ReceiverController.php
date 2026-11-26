<?php

namespace BaseOS\Connect\Http;

use BaseOS\Connect\Client;
use BaseOS\Connect\Contracts\ContentHandler;
use BaseOS\Connect\Exceptions\ReceiverException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class ReceiverController
{
    public function health(): JsonResponse
    {
        return response()->json([
            'ok' => filled(config('baseos-connect.connection_id')),
            'connected' => filled(config('baseos-connect.connection_id')),
            'flavor' => 'laravel',
            'receiver_version' => Client::VERSION,
            'protocol_supported' => ['2.1', '2.0'],
            'features' => ['post.upsert', 'post.set_state', 'post.fetch'],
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

        if ($idem !== '' && ($cached = Cache::get('baseos-connect:idem:'.$idem))) {
            return response()->json($cached);
        }
        if (! empty($envelope['expires_at']) && strtotime((string) $envelope['expires_at']) < time()) {
            return response()->json(['id' => $id, 'ok' => false, 'error' => [
                'code' => 'command.expired', 'message' => 'Lệnh hết hạn.', 'retryable' => true,
            ]]);
        }

        try {
            $result = match ($type) {
                'site.health' => $this->health()->getData(true),
                'site.verify' => ['challenge_signature' => hash_hmac('sha256', (string) ($data['challenge'] ?? ''), (string) config('baseos-connect.secret'))],
                'post.upsert' => $handler->upsert($data),
                'post.set_state' => $handler->setState((string) ($data['remote_id'] ?? ''), (string) ($data['state'] ?? 'draft')),
                'post.fetch' => $handler->fetch((string) ($data['remote_id'] ?? '')),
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

        if ($idem !== '' && $response['ok']) {
            Cache::put('baseos-connect:idem:'.$idem, $response, now()->addDay());
        }

        return response()->json($response);
    }
}
