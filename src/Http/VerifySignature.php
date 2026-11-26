<?php

namespace BaseOS\Connect\Http;

use BaseOS\Connect\Signer;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifySignature
{
    public function handle(Request $request, Closure $next): Response
    {
        $secret = (string) config('baseos-connect.secret');
        if ($secret === '') {
            return response()->json(['ok' => false, 'error' => [
                'code' => 'auth.connection_unknown', 'message' => 'Website chưa kết nối Base OS.', 'retryable' => false,
            ]], 401);
        }

        $ok = Signer::verify(
            (string) $request->getContent(),
            $secret,
            (string) $request->header('webhook-id'),
            (int) $request->header('webhook-timestamp'),
            (string) $request->header('webhook-signature'),
        );
        $connection = (string) config('baseos-connect.connection_id');
        $header = (string) $request->header('baseos-connection');

        if (! $ok || ($header !== '' && $connection !== '' && ! hash_equals($connection, $header))) {
            return response()->json(['ok' => false, 'error' => [
                'code' => 'auth.signature_invalid', 'message' => 'Chữ ký không hợp lệ.', 'retryable' => false,
            ]], 401);
        }

        return $next($request);
    }
}
