<?php

declare(strict_types=1);

namespace YooEdgeImages;

use YOOtheme\Config;

use function YOOtheme\app;

/**
 * `url.resolve` middleware that runs before YOOtheme's LoadImageUrl (priority 10).
 * Mappable `image:/` paths become Cloudflare transformation URLs; everything else
 * (and anything we cannot express) goes to `$next`, i.e. YOOtheme's own pipeline.
 */
final class ResolveListener
{
    /** PoC only: rewrite when this request header is present, so other sandbox users are unaffected. */
    public const POC_HEADER = 'HTTP_X_YOOEDGE_POC';

    /**
     * @param array<string, mixed> $parameters
     */
    public static function resolve(string $path, array $parameters, ?bool $secure, callable $next): ?string
    {
        if (
            !str_starts_with($path, TransformUrl::PREFIX) ||
            empty($_SERVER[self::POC_HEADER]) ||
            app(Config::class)->get('app.isCustomizer')
        ) {
            return $next($path, $parameters, $secure);
        }

        $mapped = TransformUrl::map($path);

        if ($mapped === null) {
            return $next($path, $parameters, $secure);
        }

        // Resolve the ORIGINAL file through the rest of the chain to get its public path.
        $origin = $next($mapped['file'], [], $secure);

        if (!$origin) {
            return $next($path, $parameters, $secure);
        }

        $originPath = parse_url($origin, PHP_URL_PATH) ?: $origin;

        return TransformUrl::build($mapped['options'], $originPath);
    }
}
