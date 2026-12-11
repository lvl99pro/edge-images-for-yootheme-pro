<?php

declare(strict_types=1);

use YooEdge\ResolveListener;
use YooEdge\SourceGuard;

beforeEach(function () {
    SourceGuard::reset();
    $this->file = edgeTmpFile('rl.png', edgePngHeader(40, 30));
});

it('builds a Cloudflare URL with the onerror safety net', function () {
    $url = ResolveListener::rewrite(
        'image:/wp-content/uploads/a.jpg?thumbnail=20,10&type=webp,85&cachekey=x',
        fn() => $this->file,
        fn(string $f) => "https://example.com/sub/$f",
    );

    expect($url)->toBe('/cdn-cgi/image/width=20,height=10,fit=cover,format=webp,quality=85,onerror=redirect/sub/wp-content/uploads/a.jpg');
});

it('falls back when the guard rejects the original or the origin URL is unknown', function () {
    $path = 'image:/a.jpg?thumbnail=20,10&cachekey=x';

    expect(ResolveListener::rewrite($path, fn() => '/missing.jpg', fn() => '/a.jpg'))->toBeNull()
        ->and(ResolveListener::rewrite($path, fn() => $this->file, fn() => null))->toBeNull()
        ->and(ResolveListener::rewrite($path, fn() => $this->file, fn() => 'https://example.com/'))->toBeNull();
});
