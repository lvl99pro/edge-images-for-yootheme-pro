<?php

declare(strict_types=1);

use YooEdge\Http;
use YooEdge\Urls;

afterEach(fn() => Http::useTransport(null));

it('reports a missing CMS HTTP client instead of failing', function () {
    $r = Http::get('https://example.com/');

    expect($r['status'])->toBe(0)->and($r['error'])->toContain('no HTTP client');
});

it('passes URL and timeout to the CMS transport and caps the body', function () {
    $seen = [];
    Http::useTransport(function (string $url, int $timeout) use (&$seen): array {
        $seen = [$url, $timeout];

        return ['status' => 200, 'type' => 'application/json', 'body' => str_repeat('x', Http::MAX_BODY + 10), 'error' => ''];
    });

    $r = Http::get('https://example.com/cdn-cgi/image/width=1/p.png', 3);

    expect($seen)->toBe(['https://example.com/cdn-cgi/image/width=1/p.png', 3])
        ->and($r['status'])->toBe(200)
        ->and(strlen($r['body']))->toBe(Http::MAX_BODY);
});

it('parses URLs like parse_url', function () {
    expect(Urls::parse('https://example.com:8443/a/b?x=1', PHP_URL_PATH))->toBe('/a/b')
        ->and(Urls::parse('https://example.com:8443/a')['port'] ?? null)->toBe(8443)
        ->and(Urls::parse('/cdn-cgi/image/w=1/p.png', PHP_URL_HOST))->toBeNull();
});
