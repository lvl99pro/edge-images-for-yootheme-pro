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

    expect($url)->toBe('/cdn-cgi/image/width=20,height=10,fit=cover,format=webp,quality=80,onerror=redirect/sub/wp-content/uploads/a.jpg');
});

it('keeps YOOtheme\'s cachekey as the source version, so a replaced image gets a new URL', function () {
    $rewrite = fn(string $key) => ResolveListener::rewrite(
        "image:/wp-content/uploads/a.jpg?thumbnail=20,10&cachekey={$key}",
        fn() => $this->file,
        fn(string $f) => "https://example.com/$f",
    );

    expect($rewrite('1a2b3c4d'))->toBe('/cdn-cgi/image/width=20,height=10,fit=cover,onerror=redirect/wp-content/uploads/a.jpg?v=1a2b3c4d')
        ->and($rewrite('9f8e7d6c'))->not->toBe($rewrite('1a2b3c4d'));
});

it('falls back when the guard rejects the original or the origin URL is unknown', function () {
    $path = 'image:/a.jpg?thumbnail=20,10&cachekey=x';

    expect(ResolveListener::rewrite($path, fn() => '/missing.jpg', fn() => '/a.jpg'))->toBeNull()
        ->and(ResolveListener::rewrite($path, fn() => $this->file, fn() => null))->toBeNull()
        ->and(ResolveListener::rewrite($path, fn() => $this->file, fn() => 'https://example.com/'))->toBeNull();
});
