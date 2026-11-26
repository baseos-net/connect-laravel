<?php

namespace BaseOS\Connect;

/**
 * Standard Webhooks HMAC — identical to Core + WordPress receiver (connect-spec).
 */
final class Signer
{
    public static function sign(string $payload, string $secret, ?string $id = null, ?int $timestamp = null): array
    {
        $id = $id ?: ('req_'.bin2hex(random_bytes(8)));
        $timestamp = $timestamp ?? time();
        $sig = base64_encode(hash_hmac('sha256', $id.'.'.$timestamp.'.'.$payload, $secret, true));

        return [
            'id' => $id,
            'timestamp' => $timestamp,
            'signature' => 'v1,'.$sig,
        ];
    }

    public static function verify(
        string $payload,
        string $secret,
        string $id,
        int $timestamp,
        string $signatureHeader,
        int $tolerance = 300,
    ): bool {
        if (abs(time() - $timestamp) > $tolerance) {
            return false;
        }

        $expected = base64_encode(hash_hmac('sha256', $id.'.'.$timestamp.'.'.$payload, $secret, true));
        foreach (preg_split('/\s+/', trim($signatureHeader)) ?: [] as $part) {
            if (! str_starts_with($part, 'v1,')) {
                continue;
            }
            if (hash_equals($expected, substr($part, 3))) {
                return true;
            }
        }

        return false;
    }
}
