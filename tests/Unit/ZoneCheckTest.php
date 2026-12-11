<?php

declare(strict_types=1);

use YooEdge\ZoneCheck;

function edgeResponse(int $status, string $type = '', string $body = '', string $error = ''): array
{
    return ['status' => $status, 'type' => $type, 'body' => $body, 'error' => $error];
}

it('builds the probe URL on the same host', function () {
    expect(ZoneCheck::probeUrl('https://example.com:8443/sub/wp-content/themes/yootheme/assets/images/p.png'))
        ->toBe('https://example.com:8443/cdn-cgi/image/width=1,format=json/sub/wp-content/themes/yootheme/assets/images/p.png')
        ->and(ZoneCheck::probeUrl('/wp-content/p.png'))->toBeNull()
        ->and(ZoneCheck::probeUrl('ftp://example.com/p.png'))->toBeNull();
});

it('passes only on 200 with a JSON object', function () {
    expect(ZoneCheck::interpret(edgeResponse(200, 'application/json', '{"width":1}'))['ok'])->toBeTrue()
        ->and(ZoneCheck::interpret(edgeResponse(200, 'image/png', 'PNG'))['ok'])->toBeFalse()
        ->and(ZoneCheck::interpret(edgeResponse(200, 'application/json', 'nope'))['ok'])->toBeFalse();
});

it('explains why it failed', function (array $response, string $needle) {
    $r = ZoneCheck::interpret($response);

    expect($r['ok'])->toBeFalse()->and($r['reason'])->toContain($needle);
})->with([
    'origin fallback redirect' => [edgeResponse(302), 'turn on Image Transformations'],
    'not found at origin' => [edgeResponse(404, 'text/html'), 'turn on Image Transformations'],
    'server error' => [edgeResponse(502), 'HTTP 502'],
    'cannot reach itself' => [edgeResponse(0, '', '', 'Connection timed out'), 'could not reach itself'],
]);

it('reuses a recent success, backs off failures, rechecks stale results', function () {
    $calls = 0;
    $get = function () use (&$calls) {
        $calls++;

        return edgeResponse(200, 'application/json', '{}');
    };

    $recent = ZoneCheck::status(['ok' => true, 'reason' => 'r', 'at' => 1000], 'https://x/cdn-cgi/image/a/b.png', $get, 1000 + 60);
    expect($recent['fresh'])->toBeFalse()->and($calls)->toBe(0);

    $backoff = ZoneCheck::status(['ok' => false, 'reason' => 'r', 'at' => 1000], 'https://x/cdn-cgi/image/a/b.png', $get, 1001);
    expect($backoff['fresh'])->toBeFalse()->and($backoff['ok'])->toBeFalse()->and($calls)->toBe(0);

    ZoneCheck::status(['ok' => false, 'reason' => 'r', 'at' => 1000], 'https://x/cdn-cgi/image/a/b.png', $get, 1000 + ZoneCheck::TTL_FAIL);
    ZoneCheck::status(['ok' => true, 'reason' => 'r', 'at' => 1000], 'https://x/cdn-cgi/image/a/b.png', $get, 1000 + ZoneCheck::TTL_OK);
    expect($calls)->toBe(2);
});

it('reports an unknown site URL without calling out', function () {
    $s = ZoneCheck::status(null, null, fn() => throw new RuntimeException('no call expected'), 5);

    expect($s['ok'])->toBeNull()->and(ZoneCheck::describe($s))->toContain('not checked');
});

it('escapes the reason, which can quote remote data', function () {
    $text = ZoneCheck::describe(['ok' => false, 'reason' => "SSL: subject '<img src=x onerror=alert(1)>'", 'at' => 0, 'fresh' => true]);
    expect($text)->not->toContain('<img')->and($text)->toContain('&lt;img');
});
