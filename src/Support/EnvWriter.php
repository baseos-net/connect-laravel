<?php

namespace BaseOS\Connect\Support;

final class EnvWriter
{
    /**
     * Ghi / cập nhật biến trong .env (giữ nguyên các dòng khác).
     *
     * @param  array<string, string>  $values
     */
    public static function put(string $path, array $values): bool
    {
        if (! is_file($path) || ! is_writable($path)) {
            return false;
        }

        $content = (string) file_get_contents($path);
        foreach ($values as $key => $value) {
            $line = $key.'='.self::quote($value);
            $pattern = '/^'.preg_quote($key, '/').'=.*$/m';
            if (preg_match($pattern, $content)) {
                $content = (string) preg_replace($pattern, str_replace(['\\', '$'], ['\\\\', '\\$'], $line), $content);
            } else {
                $content = rtrim($content, "\n")."\n".$line."\n";
            }
        }

        return file_put_contents($path, $content) !== false;
    }

    private static function quote(string $value): string
    {
        return preg_match('/[\s#"\']/', $value) ? '"'.addcslashes($value, '"\\').'"' : $value;
    }
}
