<?php

declare(strict_types=1);

use YooEdge\OriginFallback;

it('redirects a /cdn-cgi/image/ request to its original', function (string $uri, string $target) {
    expect(OriginFallback::target($uri))->toBe($target);
})->with([
    ['/cdn-cgi/image/width=300,fit=cover,onerror=redirect/wp-content/uploads/a.jpg', '/wp-content/uploads/a.jpg'],
    ['/cdn-cgi/image/format=webp/images/headers/maple.jpg?x=1', '/images/headers/maple.jpg'],
    ['/cdn-cgi/image/width=1/sub/dir/My%20Photo.PNG', '/sub/dir/My%20Photo.PNG'],
    'a double slash stays on this site' => ['/cdn-cgi/image/w=1//evil.example/a.jpg', '/evil.example/a.jpg'],
]);

it('ignores anything that is not a safe same-site image path', function (string $uri) {
    expect(OriginFallback::target($uri))->toBeNull();
})->with([
    'other path' => ['/wp-content/uploads/a.jpg'],
    'no options segment' => ['/cdn-cgi/image/a.jpg'],
    'traversal' => ['/cdn-cgi/image/w=1/wp-content/../wp-config.jpg'],
    'encoded traversal' => ['/cdn-cgi/image/w=1/wp-content/%2e%2e/x.jpg'],
    'not an image' => ['/cdn-cgi/image/w=1/wp-config.php'],
    'backslash' => ['/cdn-cgi/image/w=1/a\\b.jpg'],
]);
