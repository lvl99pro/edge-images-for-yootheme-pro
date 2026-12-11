<?php

declare(strict_types=1);

namespace YooEdge;

/**
 * Counts the unique Cloudflare transformations the site's pages ask for, per calendar month (UTC),
 * the way Cloudflare bills them: one per source image + parameters, ignoring `format` and `quality`.
 *
 * Every image on a rendered page counts, in every mode (Off included), so the number is known before
 * transform mode is switched on. It is an upper bound: a browser downloads one width of a srcset.
 *
 * Storage: one file per month next to YOOtheme's image cache folder (which "Clear Cache" empties), one 12-hex-char hash per line (no
 * paths). Writes append only new hashes under an exclusive lock; most page views only read.
 */
final class UsageMeter
{
    public const FREE_PLAN = 5000;
    /** Stop recording past this many keys (file stays under ~300 KB). */
    public const CAP = 20000;
    public const DIR = 'edge-images';
    /** Options that do not make a transformation unique (Cloudflare pricing), plus our own flag. */
    private const IGNORED = ['format', 'quality', 'onerror'];

    /** @var array<string, true> keys seen in this request */
    private static array $pending = [];
    private static bool $hooked = false;

    /** @param array<string, string> $options */
    public static function key(string $file, array $options): string
    {
        $options = array_diff_key($options, array_flip(self::IGNORED));
        ksort($options);

        return substr(hash('sha256', ltrim($file, '/') . '?' . http_build_query($options)), 0, 12);
    }

    /** Collects a key; the shutdown handler writes them once per request. */
    public static function collect(string $key, string $dir): void
    {
        self::$pending[$key] = true;

        if (!self::$hooked) {
            self::$hooked = true;
            register_shutdown_function(static function () use ($dir): void {
                try {
                    self::flush($dir, time());
                } catch (\Throwable $e) {
                    Log::warnThrottled('usage_meter_failed', ['error' => Log::clip($e->getMessage()), 'dir' => Log::clip($dir)], 3600);
                }
            });
        }
    }

    /** Writes the pending keys to this month's file. Returns how many were new. */
    public static function flush(string $dir, int $now): int
    {
        $keys = array_keys(self::$pending);
        self::$pending = [];

        return $keys === [] ? 0 : self::record($keys, $dir, $now);
    }

    /**
     * @param list<string> $keys
     */
    public static function record(array $keys, string $dir, int $now): int
    {
        $file = self::file($dir, $now);

        // Cheap path: most page views add nothing new.
        $known = self::read($file);
        if (array_diff($keys, array_keys($known)) === [] || count($known) >= self::CAP) {
            return 0;
        }

        // Plain PHP file calls on purpose: concurrent page views append to the same file, which
        // needs flock(); WP_Filesystem has no locking, and this core is shared with Joomla.
        // phpcs:disable WordPress.WP.AlternativeFunctions
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new \RuntimeException('cannot create the usage directory');
        }

        $isNew = !is_file($file);
        $handle = fopen($file, 'c+');
        if ($handle === false) {
            throw new \RuntimeException('cannot open the usage file');
        }

        try {
            flock($handle, LOCK_EX);
            $known = self::parse((string) stream_get_contents($handle));
            $new = array_slice(array_values(array_diff(array_unique($keys), array_keys($known))), 0, max(0, self::CAP - count($known)));

            if ($new !== []) {
                fseek($handle, 0, SEEK_END);
                fwrite($handle, implode("\n", $new) . "\n");
                fflush($handle);
            }
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
        // phpcs:enable WordPress.WP.AlternativeFunctions

        if ($isNew) {
            self::prune($dir, $now);
        }

        return count($new);
    }

    /**
     * @return array{count: int, capped: bool, month: string}
     */
    public static function usage(string $dir, int $now): array
    {
        $count = count(self::read(self::file($dir, $now)));

        return ['count' => $count, 'capped' => $count >= self::CAP, 'month' => gmdate('Y-m', $now)];
    }

    /**
     * One line for the customizer field description.
     *
     * @param array{count: int, capped: bool, month: string} $usage
     */
    public static function describe(array $usage): string
    {
        $count = number_format($usage['count']);
        $text = "Usage {$usage['month']} (UTC): up to {$count}" . ($usage['capped'] ? '+' : '')
            . ' unique transformations on pages rendered this month (Cloudflare Free plan: '
            . number_format(self::FREE_PLAN) . '/month; format and quality do not count).';

        if ($usage['count'] >= self::FREE_PLAN) {
            $text .= ' Over the free allowance: new sizes fall back to the original image unless the zone has Images Paid.';
        } elseif ($usage['count'] >= (int) (self::FREE_PLAN * 0.8)) {
            $text .= ' Close to the free allowance.';
        }

        return $text;
    }

    public static function file(string $dir, int $now): string
    {
        return rtrim($dir, '/') . '/usage-' . gmdate('Y-m', $now) . '.txt';
    }

    /** @return array<string, true> */
    private static function read(string $file): array
    {
        $data = is_file($file) ? file_get_contents($file) : '';

        return self::parse($data === false ? '' : $data);
    }

    /** @return array<string, true> */
    private static function parse(string $data): array
    {
        $keys = [];
        foreach (explode("\n", $data) as $line) {
            if (preg_match('/^[0-9a-f]{12}$/', $line) === 1) {
                $keys[$line] = true;
            }
        }

        return $keys;
    }

    /** Keeps this month and the previous one. */
    private static function prune(string $dir, int $now): void
    {
        $keep = [self::file($dir, $now), self::file($dir, strtotime('first day of last month', $now) ?: $now)];

        foreach (glob(rtrim($dir, '/') . '/usage-*.txt') ?: [] as $old) {
            if (!in_array($old, $keep, true)) {
                // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- shared with Joomla; a file this class wrote.
                unlink($old);
            }
        }
    }
}
