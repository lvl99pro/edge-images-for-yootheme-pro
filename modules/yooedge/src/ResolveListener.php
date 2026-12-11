<?php

declare(strict_types=1);

namespace YooEdge;

use YOOtheme\Config;
use YOOtheme\Event;
use YOOtheme\Path;

use function YOOtheme\app;

/**
 * `url.resolve` listener at priority 20; YOOtheme's LoadImageUrl runs at 10 and the dispatcher
 * runs the highest priority first. Anything not mappable falls through to YOOtheme unchanged.
 */
final class ResolveListener
{
    /** @param array<string, mixed> $parameters */
    public static function resolve(string $path, array $parameters, ?bool $secure, callable $next): ?string
    {
        if (!str_starts_with($path, TransformUrl::PREFIX)) {
            return $next($path, $parameters, $secure);
        }

        $config = app(Config::class);

        // Quota estimate, in every mode: what transform mode would ask Cloudflare for.
        if (!$config->get('app.isCustomizer')) {
            self::meter($path, self::usageDir($config));
        }

        // Cache mode: YOOtheme's "cache-friendly URLs" keep one URL per variant before and after it
        // is generated, so the page HTML and the image can both be cached.
        if (Mode::cache($config->get(Mode::CONFIG_KEY), (bool) $config->get(Mode::PRETTY_URLS_KEY))) {
            $config->set('~theme.image_urls', true);

            return $next($path, $parameters, $secure);
        }

        $active = Mode::active($config->get(Mode::CONFIG_KEY), $_SERVER, (bool) $config->get('app.isCustomizer'));

        $url = $active
            ? self::rewrite(
                $path,
                static fn(string $file): string => Path::resolve('~', (string) Event::emit('image.resolve|filter', $file)),
                static fn(string $file): ?string => $next($file, [], $secure),
            )
            : null;

        return $url ?? $next($path, $parameters, $secure);
    }

    /**
     * Next to YOOtheme's image cache, not inside it: its "Clear Cache" button empties
     * image.cacheDir and ~theme/cache, which would reset the month's count.
     */
    public static function usageDir(Config $config): string
    {
        return dirname(Path::resolve((string) $config->get('image.cacheDir'))) . '/' . UsageMeter::DIR;
    }

    private static function meter(string $path, string $dir): void
    {
        $mapped = TransformUrl::map($path);

        if ($mapped !== null) {
            UsageMeter::collect(UsageMeter::key($mapped['file'], $mapped['options']), $dir);
        }
    }

    /**
     * Pure decision, unit-tested without YOOtheme.
     *
     * @param callable(string): string $localFile maps the image file to an absolute path
     * @param callable(string): ?string $originUrl maps the image file to its public URL
     */
    public static function rewrite(string $path, callable $localFile, callable $originUrl): ?string
    {
        $mapped = TransformUrl::map($path);

        if ($mapped === null || !SourceGuard::allows($localFile($mapped['file']))) {
            return null;
        }

        $origin = $originUrl($mapped['file']);
        $originPath = $origin ? Urls::parse($origin, PHP_URL_PATH) : null;

        if (!is_string($originPath) || $originPath === '' || $originPath === '/') {
            return null;
        }

        // Safety net for what the guard cannot see (quota exhausted, origin errors): Cloudflare
        // answers 307 to the original instead of an error.
        return TransformUrl::build($mapped['options'] + ['onerror' => 'redirect'], $originPath, $mapped['version']);
    }
}
