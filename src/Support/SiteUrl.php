<?php

namespace BaseOS\Connect\Support;

/**
 * Chuẩn hoá địa chỉ website khi ghép (1.3.0).
 *
 * Mỗi website trong hub cần một site_url riêng — không dùng chung APP_URL.
 */
final class SiteUrl
{
    /**
     * scheme://host[:port] (không path, không dấu / cuối). Null nếu không hợp lệ.
     */
    public static function normalize(string $raw): ?string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }
        if (! preg_match('#^https?://#i', $raw)) {
            $raw = 'https://'.$raw;
        }

        $parts = parse_url($raw);
        if (! is_array($parts) || empty($parts['host'])) {
            return null;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? 'https'));
        $host = strtolower((string) $parts['host']);
        $port = isset($parts['port']) ? ':'.$parts['port'] : '';

        return $scheme.'://'.$host.$port;
    }

    /**
     * Địa chỉ nhận lệnh (receiver) = site + receiver_path, ví dụ https://brand.com/baseos.
     */
    public static function receiverFor(string $siteUrl, ?string $receiverPath = null): string
    {
        $path = ltrim((string) ($receiverPath ?? config('baseos-connect.receiver_path', '/baseos')), '/');

        return rtrim($siteUrl, '/').'/'.$path;
    }

    /**
     * Hai URL thuộc cùng một website (bỏ www.; giữ cổng với localhost/127.0.0.1).
     */
    public static function sameSite(string $a, string $b): bool
    {
        $ka = self::scopeKey($a);
        $kb = self::scopeKey($b);

        return $ka !== null && $kb !== null && $ka === $kb;
    }

    public static function scopeKey(string $raw): ?string
    {
        $normalized = self::normalize($raw);
        if ($normalized === null) {
            return null;
        }
        $parts = parse_url($normalized) ?: [];
        $host = strtolower((string) ($parts['host'] ?? ''));
        $host = preg_replace('/^www\./', '', $host) ?: $host;
        if ($host === '') {
            return null;
        }
        if (in_array($host, ['localhost', '127.0.0.1'], true)) {
            $port = isset($parts['port']) ? ':'.$parts['port'] : '';

            return $host.$port;
        }

        return $host;
    }
}
