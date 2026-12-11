<?php

declare(strict_types=1);

namespace YooEdge;

/**
 * One JSON object per line in the PHP error log. Never pass secrets; cut visitor data short
 * (self::clip) and throttle events a visitor can trigger (self::warnThrottled).
 */
final class Log
{
    /** @param array<string, scalar|null> $fields */
    public static function warn(string $event, array $fields = []): void
    {
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- the plugin's structured operational log (one JSON line per event), not debug output.
        error_log((string) json_encode(
            ['level' => 'WARN', 'plugin' => 'edge-images', 'event' => $event] + $fields,
            JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR,
        ));
    }

    /**
     * At most one line per event every $seconds for the whole site (a marker file in the system
     * temp dir), so anonymous requests cannot flood the log.
     *
     * @param array<string, scalar|null> $fields
     */
    public static function warnThrottled(string $event, array $fields, int $seconds = 60, ?string $dir = null): bool
    {
        $marker = rtrim($dir ?? sys_get_temp_dir(), '/') . '/edge-images-' . md5(__DIR__ . $event) . '.log-marker';
        $last = is_file($marker) ? filemtime($marker) : false;

        if ($last !== false && time() - $last < $seconds) {
            return false;
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_touch, PluginCheck.CodeAnalysis.WriteFile.PluginDirectoryWrite -- throttle marker in the system temp dir; __DIR__ only feeds the hash. Shared with Joomla.
        @touch($marker);
        self::warn($event, $fields);

        return true;
    }

    public static function clip(string $value, int $max = 200): string
    {
        return strlen($value) > $max ? substr($value, 0, $max) . '…' : $value;
    }
}
