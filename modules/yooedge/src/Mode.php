<?php

declare(strict_types=1);

namespace YooEdge;

/**
 * The customizer setting `~theme.edge_images`: '' (off, default), 'test' or 'on'.
 * Test mode lets an admin compare both outputs on the live site: only requests that carry the
 * X-Edge-Images header get Cloudflare URLs.
 */
final class Mode
{
    public const OFF = '';
    public const TEST = 'test';
    public const ON = 'on';
    public const CONFIG_KEY = '~theme.edge_images';
    public const TEST_HEADER = 'HTTP_X_EDGE_IMAGES';

    /** @param array<string, mixed> $server usually $_SERVER */
    public static function active(mixed $setting, array $server, bool $isCustomizer): bool
    {
        // The customizer previews unsaved changes; YOOtheme marks those URLs `cache=false`.
        if ($isCustomizer) {
            return false;
        }

        return match ($setting) {
            self::ON => true,
            self::TEST => !empty($server[self::TEST_HEADER]),
            default => false,
        };
    }
}
