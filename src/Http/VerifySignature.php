<?php

namespace BaseOS\Connect\Http;

use BaseOS\Connect\Signer;
use BaseOS\Connect\Support\CredentialStore;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifySignature
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var CredentialStore $store */
        $store = app(CredentialStore::class);

        if (! $store->hasAny()) {
            return response()->json(['ok' => false, 'error' => [
                'code' => 'auth.connection_unknown', 'message' => 'Website chưa kết nối Base OS.', 'retryable' => false,
            ]], 401);
        }

        $header = (string) $request->header('baseos-connection');
        $resolved = $store->resolve($header !== '' ? $header : null);

        if ($resolved === null) {
            return response()->json(['ok' => false, 'error' => [
                'code' => 'auth.signature_invalid', 'message' => 'Chữ ký không hợp lệ.', 'retryable' => false,
            ]], 401);
        }

        $ok = Signer::verify(
            (string) $request->getContent(),
            $resolved['secret'],
            (string) $request->header('webhook-id'),
            (int) $request->header('webhook-timestamp'),
            (string) $request->header('webhook-signature'),
        );

        if (! $ok) {
            return response()->json(['ok' => false, 'error' => [
                'code' => 'auth.signature_invalid', 'message' => 'Chữ ký không hợp lệ.', 'retryable' => false,
            ]], 401);
        }

        $request->attributes->set(CredentialStore::ATTR_CONNECTION_ID, $resolved['id']);
        $request->attributes->set(CredentialStore::ATTR_SECRET, $resolved['secret']);

        // Keep runtime config aligned for handlers that still read config('baseos-connect.secret').
        config([
            'baseos-connect.connection_id' => $resolved['id'],
            'baseos-connect.secret' => $resolved['secret'],
        ]);

        return $next($request);
    }
}
