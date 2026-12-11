<?php

declare(strict_types=1);

namespace YooEdge;

/**
 * Maps a YOOtheme image query (`image:/<file>?<ops>&cachekey=…`) to Cloudflare
 * Image Transformations options. Pure function: no YOOtheme or WordPress dependency,
 * so it can be shared with Bifrost and unit-tested in isolation. Verified against a live
 * Cloudflare zone (2026-12-11): sizes, focal points, crop, rotate, flip and formats match GD.
 */
final class TransformUrl
{
    public const PREFIX = 'image:/';

    private const X = ['left' => '0', 'center' => '0.5', 'right' => '1'];
    private const Y = ['top' => '0', 'center' => '0.5', 'bottom' => '1'];

    /**
     * Cloudflare's WebP encoder at the same quality number gives ~15 % larger files than GD.
     * Measured on the Woolberry pilot (2026-12-11, 30 images): q-5 gives 0.87x GD bytes with a
     * median pixel difference of 1.53 vs 1.43 at the same number. 100 stays 100 (lossless).
     */
    public const WEBP_QUALITY_OFFSET = -5;

    /**
     * @return array{file: string, options: array<string, string>, version: string}|null null = not mappable, let YOOtheme handle it
     */
    public static function map(string $path): ?array
    {
        if (!str_starts_with($path, self::PREFIX) || !str_contains($path, '?')) {
            return null;
        }

        [$file, $query] = explode('?', substr($path, strlen(self::PREFIX)), 2);
        parse_str($query, $ops);
        // YOOtheme's cachekey hashes the file, the operations and the file's mtime: kept as the
        // source version, so replacing an image under the same name gives a new URL.
        $key = $ops['cachekey'] ?? '';
        $version = is_string($key) && preg_match('/^[0-9a-f]{1,64}$/', $key) === 1 ? $key : '';
        unset($ops['cachekey'], $ops['cache']);

        if ($file === '' || str_contains($file, '://')) {
            return null; // remote sources stay with YOOtheme
        }

        $options = [];

        foreach ($ops as $name => $value) {
            if (!is_string($value)) {
                return null; // array-style query (`a[]=…`) is never produced by YOOtheme
            }

            $args = explode(',', $value);
            $mapped = match ($name) {
                'thumbnail' => self::thumbnail($args),
                'crop' => self::crop($args),
                'resize' => self::resize($args),
                'flip' => self::flip($args),
                'rotate' => self::rotate($args),
                'type' => self::type($args),
                default => null,
            };

            if ($mapped === null) {
                return null; // unknown or unsupported operation: fall back
            }

            $options += $mapped;
        }

        return $options ? ['file' => $file, 'options' => $options, 'version' => $version] : null;
    }

    /**
     * Builds `/cdn-cgi/image/<options>/<origin path>[?v=<version>]`. The version is part of the
     * source URL, under which Cloudflare caches the original and all its variants.
     *
     * @param array<string, string> $options
     */
    public static function build(array $options, string $originPath, string $version = ''): string
    {
        $parts = [];

        foreach ($options as $key => $value) {
            $parts[] = "{$key}={$value}";
        }

        return '/cdn-cgi/image/' . implode(',', $parts) . '/' . ltrim($originPath, '/')
            . ($version !== '' ? '?v=' . $version : '');
    }

    /**
     * @param list<string> $a W,H,flip,x,y
     * @return array<string, string>|null
     */
    private static function thumbnail(array $a): ?array
    {
        $size = self::size($a[0] ?? '', $a[1] ?? '');

        if ($size === null) {
            return null;
        }

        // $a[2] ("flip") is NOT a mirror: it swaps W/H to follow the source orientation, and the
        // URL already carries the swapped size (ImageQuery::thumbnail), so it is ignored here.
        return $size + ['fit' => 'cover'] + self::gravity($a[3] ?? 'center', $a[4] ?? 'center');
    }

    /**
     * @param list<string> $a W,H,x,y
     * @return array<string, string>|null
     */
    private static function crop(array $a): ?array
    {
        $size = self::size($a[0] ?? '', $a[1] ?? '');

        return $size === null
            ? null
            : $size + ['fit' => 'crop'] + self::gravity($a[2] ?? 'center', $a[3] ?? 'center');
    }

    /**
     * @param list<string> $a W,H,background
     * @return array<string, string>|null
     */
    private static function resize(array $a): ?array
    {
        $size = self::size($a[0] ?? '', $a[1] ?? '');

        if ($size === null) {
            return null;
        }

        // 'crop' background = plain scale; anything else would need pad + colour mapping.
        return ($a[2] ?? 'crop') === 'crop' ? $size + ['fit' => 'scale-down'] : null;
    }

    /**
     * @param list<string> $a h,v
     * @return array<string, string>
     */
    private static function flip(array $a): array
    {
        $flip = (!empty($a[0]) ? 'h' : '') . (!empty($a[1]) ? 'v' : '');

        return $flip === '' ? [] : ['flip' => $flip];
    }

    /**
     * @param list<string> $a angle,background
     * @return array<string, string>|null
     */
    private static function rotate(array $a): ?array
    {
        $angle = ((int) ($a[0] ?? 0) % 360 + 360) % 360;

        return match ($angle) {
            0 => [],
            // GD rotates counter-clockwise, Cloudflare clockwise (verified on a live zone).
            90, 180, 270 => ['rotate' => (string) (360 - $angle)],
            default => null,
        };
    }

    /**
     * @param list<string> $a format,quality
     * @return array<string, string>|null
     */
    private static function type(array $a): ?array
    {
        $format = strtolower($a[0] ?? '');

        if (!in_array($format, ['webp', 'avif', 'jpeg', 'jpg', 'png'], true)) {
            return null;
        }

        $out = ['format' => $format === 'jpg' ? 'jpeg' : $format];

        if (ctype_digit($a[1] ?? '')) {
            $quality = (int) $a[1];

            if ($out['format'] === 'webp' && $quality < 100) {
                $quality = max(1, $quality + self::WEBP_QUALITY_OFFSET);
            }

            $out['quality'] = (string) $quality;
        }

        return $out;
    }

    /** @return array<string, string>|null */
    private static function size(string $w, string $h): ?array
    {
        $w = (int) round((float) $w);
        $h = (int) round((float) $h);

        if ($w <= 0 && $h <= 0) {
            return null;
        }

        return array_filter(['width' => $w > 0 ? (string) $w : '', 'height' => $h > 0 ? (string) $h : '']);
    }

    /** @return array<string, string> */
    private static function gravity(string $x, string $y): array
    {
        $x = self::X[$x] ?? '0.5';
        $y = self::Y[$y] ?? '0.5';

        return $x === '0.5' && $y === '0.5' ? [] : ['gravity' => "{$x}x{$y}"];
    }
}
