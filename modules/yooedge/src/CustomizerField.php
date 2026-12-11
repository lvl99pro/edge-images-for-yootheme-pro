<?php

declare(strict_types=1);

namespace YooEdge;

use YOOtheme\Config;
use YOOtheme\Path;
use YOOtheme\Storage;
use YOOtheme\Url;

use function YOOtheme\app;

/** Adds the setting to Settings → Advanced, right below YOOtheme's own "Image URLs". */
final class CustomizerField
{
    public const NAME = 'edge_images';
    /** Public site root URL, set by the CMS adapters (YOOtheme only keeps the base path). */
    public const SITE_URL_KEY = 'edgeimages.siteUrl';
    private const FIELDS = 'customizer.panels.advanced.fields';
    public const CACHE_NEEDS_PRETTY_URLS = 'Cache mode is inactive on this site: it needs WordPress permalinks'
        . ' or Joomla SEF URLs with URL rewriting.';

    public function __construct(private Config $config) {}

    public function handle(): void
    {
        $fields = $this->config->get(self::FIELDS);

        if (!is_array($fields)) {
            return;
        }

        $fields = self::insert($fields);
        $fields[self::NAME]['description'] .= ' ' . ZoneCheck::describe($this->zoneStatus())
            . ' ' . UsageMeter::describe(UsageMeter::usage(ResolveListener::usageDir($this->config), time()));

        if (!$this->config->get(Mode::PRETTY_URLS_KEY)) {
            $fields[self::NAME]['description'] .= ' ' . self::CACHE_NEEDS_PRETTY_URLS;
        }
        $this->config->set(self::FIELDS, $fields);
    }

    /** @return array{ok: bool|null, reason: string, at: int, fresh: bool} */
    private function zoneStatus(): array
    {
        $storage = app(Storage::class);
        $cached = $storage->get(ZoneCheck::STORAGE_KEY);
        $image = self::absolute(
            (string) Url::to(Path::relative('~', '~assets/images/element-image-placeholder.png')),
            (string) $this->config->get(self::SITE_URL_KEY, ''),
        );
        $status = ZoneCheck::status(is_array($cached) ? $cached : null, ZoneCheck::probeUrl($image), [Http::class, 'get'], time());

        if ($status['fresh']) {
            $storage->set(ZoneCheck::STORAGE_KEY, ['ok' => $status['ok'], 'reason' => $status['reason'], 'at' => $status['at']]);

            if ($status['ok'] === false) {
                Log::warn('zone_check_failed', ['reason' => $status['reason']]);
            }
        }

        return $status;
    }

    /** Url::to returns a path; complete it with the site's scheme and host. */
    public static function absolute(string $url, string $siteUrl): string
    {
        if (!str_starts_with($url, '/') || str_starts_with($url, '//')) {
            return $url;
        }

        $base = Urls::parse($siteUrl);

        return isset($base['scheme'], $base['host'])
            ? "{$base['scheme']}://{$base['host']}" . (isset($base['port']) ? ":{$base['port']}" : '') . $url
            : $url;
    }

    /**
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    public static function insert(array $fields): array
    {
        $out = [];

        foreach ($fields as $name => $field) {
            if ($name !== self::NAME) {
                $out[$name] = $field;
            }

            if ($name === 'image_urls') {
                $out[self::NAME] = self::field();
            }
        }

        return $out + [self::NAME => self::field()];
    }

    /** @return array<string, mixed> */
    public static function field(): array
    {
        return [
            'label' => 'Edge Images',
            'description' => 'Test/On serve resized images through Cloudflare Image Transformations instead of'
                . ' generating them on this server; enable Transformations for the zone in Cloudflare first.'
                . ' Test only changes requests that send the X-Edge-Images header.'
                . ' Cache keeps YOOtheme\'s images but gives each one a stable URL that any CDN or page cache'
                . ' can keep for a year.',
            'type' => 'select',
            'options' => [
                'Off' => Mode::OFF,
                'Test (X-Edge-Images header only)' => Mode::TEST,
                'On' => Mode::ON,
                'Cache (stable, long-lived image URLs)' => Mode::CACHE,
            ],
        ];
    }
}
