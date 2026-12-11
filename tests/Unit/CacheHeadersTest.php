<?php

declare(strict_types=1);

use YooEdge\CacheHeaders;

$query = ['src' => 'wp-content/uploads/a.jpg', 'thumbnail' => '600,400', 'hash' => 'abc'];

it('marks generated variants on the pretty URL immutable', function () use ($query) {
    expect(CacheHeaders::applies('GET', '/wp-content/uploads/yootheme/cache/c6/a-c6d9c4e5.webp', $query, 200, 'image/webp'))->toBeTrue();
});

it('marks generated variants on the route URL immutable', function (array $route) use ($query) {
    expect(CacheHeaders::applies('GET', '/index.php', $route + $query, 200, 'image/jpeg'))->toBeTrue();
})->with([
    'WordPress' => [['yootheme' => 'cache/c6/a-c6d9c4e5.jpg']],
    'Joomla' => [['p' => 'cache/c6/a-c6d9c4e5.jpg']],
]);

it('leaves other responses alone', function (string $path, array $q, int $status, string $type) {
    expect(CacheHeaders::applies('GET', $path, $q, $status, $type))->toBeFalse();
})->with([
    'not the image route' => ['/sample-page/', $query, 200, 'image/webp'],
    'no hash' => ['/media/yootheme/cache/c6/a.webp', ['src' => 'a.jpg'], 200, 'image/webp'],
    'customizer preview' => ['/media/yootheme/cache/c6/a.webp', $query + ['cache' => 'false'], 200, 'image/webp'],
    'redirect to the original' => ['/media/yootheme/cache/c6/a.webp', $query, 302, ''],
    'error' => ['/media/yootheme/cache/c6/a.webp', $query, 400, 'text/html'],
    'other route' => ['/index.php', ['p' => 'customizer'] + $query, 200, 'image/png'],
]);

it('never marks a HEAD answer, which has no body', function () use ($query) {
    expect(CacheHeaders::applies('HEAD', '/media/yootheme/cache/c6/a.webp', $query, 200, 'image/webp'))->toBeFalse();
});
