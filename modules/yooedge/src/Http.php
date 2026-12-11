<?php

declare(strict_types=1);

namespace YooEdge;

/**
 * Minimal GET without redirects or credentials, for the zone check only. The request itself is
 * made by the CMS's HTTP API (WordPress: wp_remote_get, Joomla: HttpFactory), registered by each
 * adapter with self::useTransport(), so the shared core carries no HTTP client of its own.
 */
final class Http
{
    public const USER_AGENT = 'edge-images-zone-check';
    public const MAX_BODY = 65536;

    /** @var (callable(string, int): array{status: int, type: string, body: string, error: string})|null */
    private static $transport = null;

    /** @param (callable(string, int): array{status: int, type: string, body: string, error: string})|null $transport */
    public static function useTransport(?callable $transport): void
    {
        self::$transport = $transport;
    }

    /** @return array{status: int, type: string, body: string, error: string} */
    public static function get(string $url, int $timeout = 3): array
    {
        if (self::$transport === null) {
            return ['status' => 0, 'type' => '', 'body' => '', 'error' => 'no HTTP client registered by the CMS adapter'];
        }

        $response = (self::$transport)($url, $timeout);
        $response['body'] = substr($response['body'], 0, self::MAX_BODY);

        return $response;
    }
}
