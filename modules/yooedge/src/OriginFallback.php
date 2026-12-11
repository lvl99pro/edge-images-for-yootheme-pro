<?php

declare(strict_types=1);

namespace YooEdge;

/**
 * A `/cdn-cgi/image/…` request only reaches this server when Cloudflare did not handle it:
 * transformations are off for the zone, or the site is not proxied by Cloudflare. Instead of a
 * broken image, the adapters redirect to the original file and log a warning.
 */
final class OriginFallback
{
    private const PREFIX = '/cdn-cgi/image/';

    /** @return string|null same-host absolute path of the original, or null when not ours */
    public static function target(string $requestUri): ?string
    {
        $path = Urls::parse($requestUri, PHP_URL_PATH);

        if (!is_string($path) || !str_starts_with($path, self::PREFIX)) {
            return null;
        }

        $rest = substr($path, strlen(self::PREFIX));
        $slash = strpos($rest, '/');

        if ($slash === false) {
            return null;
        }

        // ltrim + single leading slash: never `//host`, so the redirect cannot leave this site.
        $target = '/' . ltrim(substr($rest, $slash + 1), '/');

        if (
            str_contains($target, '\\')
            || preg_match('#(^|/)\.\.?(/|$)#', rawurldecode($target))
            || !preg_match('/\.(jpe?g|png|gif|webp|avif)$/i', $target)
        ) {
            return null;
        }

        return $target;
    }

    /**
     * Logs the fallback, throttled and clipped (anonymous visitors can trigger it); skips the
     * plugin's own zone check, which lands here by design while Transformations are off.
     *
     * @param array<string, mixed> $server
     */
    public static function log(string $target, array $server, ?string $dir = null): bool
    {
        if (($server['HTTP_USER_AGENT'] ?? '') === Http::USER_AGENT) {
            return false;
        }

        return Log::warnThrottled('origin_fallback', [
            'path' => Log::clip($target),
            'hint' => 'enable Image Transformations for this zone',
        ], 60, $dir);
    }
}
