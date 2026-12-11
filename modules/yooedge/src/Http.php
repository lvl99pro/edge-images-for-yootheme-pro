<?php

declare(strict_types=1);

namespace YooEdge;

/** Minimal GET without redirects or credentials, for the zone check only. */
final class Http
{
    public const USER_AGENT = 'edge-images-zone-check';

    /** @return array{status: int, type: string, body: string, error: string} */
    public static function get(string $url, int $timeout = 3): array
    {
        if (!function_exists('curl_init')) {
            return ['status' => 0, 'type' => '', 'body' => '', 'error' => 'the PHP curl extension is missing'];
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => $timeout,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
            CURLOPT_USERAGENT => self::USER_AGENT,
        ]);
        $body = curl_exec($ch);
        $error = $body === false ? curl_error($ch) : '';

        return [
            'status' => (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE),
            'type' => (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE),
            'body' => is_string($body) ? substr($body, 0, 65536) : '',
            'error' => $error,
        ];
    }
}
