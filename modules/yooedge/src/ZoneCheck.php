<?php

declare(strict_types=1);

namespace YooEdge;

/**
 * Asks Cloudflare, through the site's own public URL, for `format=json` metadata of a small image.
 * Only a zone with Image Transformations on answers 200 + JSON; anything else means the browser's
 * /cdn-cgi/image/ requests would end at the origin fallback. Advisory only: it never blocks the
 * setting, because some hosts cannot reach their own domain (false negatives).
 */
final class ZoneCheck
{
    public const STORAGE_KEY = 'edge_images.zone_check';
    public const TTL_OK = 3600;
    /** A failed check is repeated at most this often (each try can take up to 3 s). */
    public const TTL_FAIL = 300;

    /** @return string|null the probe URL, or null when the image URL has no scheme and host */
    public static function probeUrl(string $absoluteImageUrl): ?string
    {
        $parts = Urls::parse($absoluteImageUrl);

        if (!isset($parts['scheme'], $parts['host'], $parts['path']) || !in_array($parts['scheme'], ['http', 'https'], true)) {
            return null;
        }

        $port = isset($parts['port']) ? ":{$parts['port']}" : '';

        return "{$parts['scheme']}://{$parts['host']}{$port}/cdn-cgi/image/width=1,format=json/" . ltrim($parts['path'], '/');
    }

    /**
     * @param array{status: int, type: string, body: string, error: string} $response
     * @return array{ok: bool, reason: string}
     */
    public static function interpret(array $response): array
    {
        if ($response['error'] !== '') {
            return ['ok' => false, 'reason' => "the site could not reach itself ({$response['error']})"];
        }

        $status = $response['status'];

        if ($status === 200 && str_contains(strtolower($response['type']), 'json') && is_array(json_decode($response['body'], true))) {
            return ['ok' => true, 'reason' => 'Cloudflare transformed a test image'];
        }

        return ['ok' => false, 'reason' => match (true) {
            $status >= 300 && $status < 400, $status === 404 => 'the request reached this server: turn on Image Transformations for the zone, or proxy the site through Cloudflare',
            default => "unexpected answer (HTTP {$status})",
        }];
    }

    /**
     * Cached result, refreshed when missing, older than TTL_OK, or failed and older than TTL_FAIL
     * (so a fix shows within minutes without slowing every customizer load).
     *
     * @param array{ok?: bool, reason?: string, at?: int}|null $cached
     * @param callable(string): array{status: int, type: string, body: string, error: string} $get
     * @return array{ok: bool|null, reason: string, at: int, fresh: bool}
     */
    public static function status(?array $cached, ?string $probeUrl, callable $get, int $now): array
    {
        if (is_array($cached) && ($cached['ok'] ?? false) === true && $now - ($cached['at'] ?? 0) < self::TTL_OK) {
            return ['ok' => true, 'reason' => (string) ($cached['reason'] ?? ''), 'at' => (int) ($cached['at'] ?? 0), 'fresh' => false];
        }

        if (is_array($cached) && ($cached['ok'] ?? null) === false && $now - ($cached['at'] ?? 0) < self::TTL_FAIL) {
            return ['ok' => false, 'reason' => (string) ($cached['reason'] ?? ''), 'at' => (int) ($cached['at'] ?? 0), 'fresh' => false];
        }

        if ($probeUrl === null) {
            return ['ok' => null, 'reason' => 'not checked: the site URL is unknown in this request', 'at' => $now, 'fresh' => false];
        }

        return self::interpret($get($probeUrl)) + ['at' => $now, 'fresh' => true];
    }

    /**
     * One line for the customizer field description.
     *
     * @param array{ok: bool|null, reason: string, at: int, fresh: bool} $status
     */
    public static function describe(array $status): string
    {
        // YOOtheme renders field descriptions as HTML, and curl errors can quote remote data.
        $reason = htmlspecialchars($status['reason'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return match ($status['ok']) {
            true => "Zone check: OK — {$reason}.",
            false => "Zone check: not working — {$reason}.",
            default => "Zone check: {$reason}.",
        };
    }
}
