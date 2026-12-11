<?php

declare(strict_types=1);

use YooEdge\TransformUrl;

function edgeUrl(string $path): ?string
{
    $m = TransformUrl::map($path);

    return $m ? TransformUrl::build($m['options'], '/' . $m['file']) : null;
}

it('maps the operations YOOtheme emits (verified on a live zone)', function (string $in, ?string $out) {
    expect(edgeUrl($in))->toBe($out);
})->with([
    'thumbnail + webp' => ['image:/wp-content/uploads/a.jpg?thumbnail=768,512,,center,center&type=webp,85&cachekey=abc', '/cdn-cgi/image/width=768,height=512,fit=cover,format=webp,quality=80/wp-content/uploads/a.jpg'],
    'orientation flag is not a mirror' => ['image:/a.jpg?thumbnail=400,300,1,left,top&cachekey=x', '/cdn-cgi/image/width=400,height=300,fit=cover,gravity=0x0/a.jpg'],
    'fractional sizes are rounded' => ['image:/a.png?thumbnail=1366,910.6667&type=avif,85&cachekey=x', '/cdn-cgi/image/width=1366,height=911,fit=cover,format=avif,quality=85/a.png'],
    'crop with focal point' => ['image:/a.jpg?crop=200,100,right,bottom&cachekey=x', '/cdn-cgi/image/width=200,height=100,fit=crop,gravity=1x1/a.jpg'],
    'resize' => ['image:/a.jpg?resize=300,0,crop&cachekey=x', '/cdn-cgi/image/width=300,fit=scale-down/a.jpg'],
    'rotate 90 is clockwise 270' => ['image:/a.jpg?rotate=90,transparent&type=webp,80&cachekey=x', '/cdn-cgi/image/rotate=270,format=webp,quality=75/a.jpg'],
    'rotate 180' => ['image:/a.jpg?rotate=180,transparent&cachekey=x', '/cdn-cgi/image/rotate=180/a.jpg'],
    'flip both' => ['image:/a.jpg?flip=1,1&cachekey=x', '/cdn-cgi/image/flip=hv/a.jpg'],
    'jpg becomes jpeg' => ['image:/a.png?type=jpg,80&cachekey=x', '/cdn-cgi/image/format=jpeg,quality=80/a.png'],
    'webp lossless (100) is kept' => ['image:/a.png?type=webp,100&cachekey=x', '/cdn-cgi/image/format=webp,quality=100/a.png'],
    'avif quality unchanged' => ['image:/a.jpg?type=avif,75&cachekey=x', '/cdn-cgi/image/format=avif,quality=75/a.jpg'],
    'webp quality never below 1' => ['image:/a.jpg?type=webp,3&cachekey=x', '/cdn-cgi/image/format=webp,quality=1/a.jpg'],
    'cache flag is ignored' => ['image:/a.jpg?thumbnail=10,10&cachekey=x&cache=false', '/cdn-cgi/image/width=10,height=10,fit=cover/a.jpg'],
]);

it('falls back to YOOtheme for what it cannot map', function (string $in) {
    expect(TransformUrl::map($in))->toBeNull();
})->with([
    'resize with colour background' => ['image:/a.jpg?resize=300,300,ffffff&cachekey=x'],
    'rotate 45' => ['image:/a.jpg?rotate=45,transparent&cachekey=x'],
    'unknown operation' => ['image:/a.jpg?sharpen=2&cachekey=x'],
    'remote source' => ['image:/https://example.com/a.jpg?thumbnail=10,10&cachekey=x'],
    'no operations' => ['image:/a.jpg?cachekey=x'],
    'gif output' => ['image:/a.jpg?type=gif,80&cachekey=x'],
    'zero size' => ['image:/a.jpg?thumbnail=0,0&cachekey=x'],
    'array query' => ['image:/a.jpg?thumbnail[]=1&cachekey=x'],
    'not an image path' => ['/wp-content/a.jpg'],
]);

it('carries only a hexadecimal cachekey as the version', function (string $key, string $version) {
    expect(TransformUrl::map("image:/a.jpg?thumbnail=20,10&cachekey={$key}")['version'] ?? null)->toBe($version);
})->with([
    'xxh32' => ['1a2b3c4d', '1a2b3c4d'],
    'md5 (PHP < 8.1)' => ['0123456789abcdef0123456789abcdef', '0123456789abcdef0123456789abcdef'],
    'not hex' => ['x', ''],
    'injection attempt' => ['1a2b%26width%3D9000', ''],
]);

it('appends the version to the source path only when set', function () {
    expect(TransformUrl::build(['width' => '20'], '/a.jpg', 'abc123'))->toBe('/cdn-cgi/image/width=20/a.jpg?v=abc123')
        ->and(TransformUrl::build(['width' => '20'], '/a.jpg'))->toBe('/cdn-cgi/image/width=20/a.jpg');
});
