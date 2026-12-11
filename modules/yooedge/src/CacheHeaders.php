<?php

declare(strict_types=1);

namespace YooEdge;

use YOOtheme\Config;
use YOOtheme\Http\Request;
use YOOtheme\Http\Response;

use function YOOtheme\app;

/**
 * Cache mode: YOOtheme's image route answers `max-age=600, must-revalidate`. The variant file name
 * carries a hash of the source, its operations and its mtime, so its content never changes: mark
 * the first (generated) response immutable for a year so CDNs and browsers keep it.
 */
final class CacheHeaders
{
    public const VALUE = 'public, max-age=31536000, immutable';

    /**
     * `app.request` middleware; it wraps YOOtheme's router, so it sees the final response.
     * `$request` stays untyped on purpose: a class-typed parameter makes YOOtheme resolve the
     * listener through its container, which shifts the arguments (as in its RouterMiddleware).
     *
     * @param Request $request
     * @param callable(Request): Response $next
     */
    public static function handle($request, callable $next): Response
    {
        $response = $next($request);
        $config = app(Config::class);

        if (
            Mode::cache($config->get(Mode::CONFIG_KEY), (bool) $config->get(Mode::PRETTY_URLS_KEY))
            && self::applies(
                $request->getMethod(),
                $request->getUri()->getPath(),
                $request->getQueryParams(),
                $response->getStatusCode(),
                $response->getHeaderLine('Content-Type'),
            )
        ) {
            // Joomla starts a session (Set-Cookie) on every request; Cloudflare answers BYPASS for a
            // response that sets a cookie, and an image needs no session. (Joomla still adds a
            // 15-minute Expires afterwards; Cache-Control max-age takes precedence over it.)
            if (!headers_sent()) {
                foreach (['Set-Cookie', 'Expires', 'Pragma'] as $header) {
                    header_remove($header);
                }
            }

            return $response->withHeader('Cache-Control', self::VALUE);
        }

        return $response;
    }

    /**
     * Pure decision, unit-tested without YOOtheme.
     *
     * @param array<string, mixed> $query
     */
    public static function applies(string $method, string $path, array $query, int $status, string $contentType): bool
    {
        $route = $query['p'] ?? $query['yootheme'] ?? '';
        $isImageRoute = str_contains($path, '/yootheme/cache/')
            || (is_string($route) && str_starts_with($route, 'cache/'));

        // A HEAD answer has no body; some caches would serve that empty body for a year.
        return $method === 'GET'
            && $isImageRoute
            && isset($query['src'], $query['hash'])
            // The customizer asks for uncached previews.
            && ($query['cache'] ?? '') !== 'false'
            && $status === 200
            && str_starts_with(strtolower($contentType), 'image/');
    }
}
