<?php

declare(strict_types=1);

namespace YooEdge;

/**
 * Decides, before any URL is built, whether Cloudflare can transform an original.
 * Measured on a live zone (2026-12-11): over 100 MP fails with err=9413, AVIF input with
 * err=9520 (Enterprise only), unreadable files with err=9412. YOOtheme's GD handles the first two,
 * so they stay with YOOtheme instead of relying on `onerror=redirect`, which would send the
 * full-size original to the browser.
 */
final class SourceGuard
{
    public const MAX_PIXELS = 100_000_000;
    public const MAX_BYTES = 100 * 1024 * 1024;

    /** @var array<string, bool> per-request memo: a page reuses one original many times */
    private static array $memo = [];

    public static function allows(string $file): bool
    {
        return self::$memo[$file] ??= self::check($file);
    }

    public static function reset(): void
    {
        self::$memo = [];
    }

    private static function check(string $file): bool
    {
        if (in_array(strtolower(pathinfo($file, PATHINFO_EXTENSION)), ['avif', 'svg', 'svgz'], true)) {
            return false;
        }

        $bytes = is_file($file) ? filesize($file) : false;

        if ($bytes === false || $bytes > self::MAX_BYTES) {
            return false;
        }

        // Reads the header only. Sniffs the real type, so a renamed AVIF is caught too.
        $info = @getimagesize($file);

        if ($info === false || $info[2] === IMAGETYPE_AVIF) {
            return false;
        }

        return $info[0] * $info[1] <= self::MAX_PIXELS;
    }
}
