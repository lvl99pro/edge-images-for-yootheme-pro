<?php

declare(strict_types=1);

namespace YooEdge;

/** parse_url for the shared core: WordPress's wrapper when it is loaded, PHP's otherwise (Joomla, tests). */
final class Urls
{
    /** @return ($component is -1 ? array{scheme?: string, host?: string, port?: int<0, 65535>, user?: string, pass?: string, path?: string, query?: string, fragment?: string}|false : int|string|null|false) */
    public static function parse(string $url, int $component = -1): mixed
    {
        if (function_exists('wp_parse_url')) {
            return wp_parse_url($url, $component);
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Joomla and tests; WordPress takes the branch above.
        return parse_url($url, $component);
    }
}
