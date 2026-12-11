<?php

/**
 * Minimal dependency-free tests for TransformUrl. Run: php tests/TransformUrlTest.php
 */

declare(strict_types=1);

require __DIR__ . '/../src/TransformUrl.php';

use YooEdgeImages\TransformUrl;

$failures = 0;
$check = static function (string $name, mixed $actual, mixed $expected) use (&$failures): void {
    if ($actual === $expected) {
        echo "ok   {$name}\n";
        return;
    }
    $failures++;
    echo "FAIL {$name}\n  expected: " . var_export($expected, true) . "\n  actual:   " . var_export($actual, true) . "\n";
};

$url = static function (string $path): ?string {
    $m = TransformUrl::map($path);
    return $m === null ? null : TransformUrl::build($m['options'], '/' . $m['file']);
};

$check(
    'thumbnail + webp',
    $url('image:/wp-content/uploads/a.jpg?thumbnail=768,512,,center,center&type=webp,85&cachekey=abc'),
    '/cdn-cgi/image/width=768,height=512,fit=cover,format=webp,quality=85/wp-content/uploads/a.jpg',
);
$check(
    'thumbnail orientation flag is not a mirror (size already swapped)',
    $url('image:/a.jpg?thumbnail=400,300,1,left,top&cachekey=x'),
    '/cdn-cgi/image/width=400,height=300,fit=cover,gravity=0x0/a.jpg',
);
$check(
    'fractional sizes are rounded',
    $url('image:/a.png?thumbnail=1366,910.6667&type=avif,85&cachekey=x'),
    '/cdn-cgi/image/width=1366,height=911,fit=cover,format=avif,quality=85/a.png',
);
$check(
    'crop',
    $url('image:/a.jpg?crop=200,100,right,bottom&cachekey=x'),
    '/cdn-cgi/image/width=200,height=100,fit=crop,gravity=1x1/a.jpg',
);
$check('resize with plain background', $url('image:/a.jpg?resize=300,0,crop&cachekey=x'), '/cdn-cgi/image/width=300,fit=scale-down/a.jpg');
$check('resize with colour background falls back', $url('image:/a.jpg?resize=300,300,ffffff&cachekey=x'), null);
$check('rotate 90 (GD counter-clockwise -> Cloudflare 270)', $url('image:/a.jpg?rotate=90,transparent&type=webp,80&cachekey=x'), '/cdn-cgi/image/rotate=270,format=webp,quality=80/a.jpg');
$check('rotate 180', $url('image:/a.jpg?rotate=180,transparent&cachekey=x'), '/cdn-cgi/image/rotate=180/a.jpg');
$check('rotate 45 falls back', $url('image:/a.jpg?rotate=45,transparent&cachekey=x'), null);
$check('unknown operation falls back', $url('image:/a.jpg?sharpen=2&cachekey=x'), null);
$check('remote source falls back', $url('image:/https://example.com/a.jpg?thumbnail=10,10&cachekey=x'), null);
$check('no operations falls back', $url('image:/a.jpg?cachekey=x'), null);
$check('not an image path', $url('wp-content/uploads/a.jpg'), null);
$check('unsupported format falls back', $url('image:/a.jpg?type=gif,80&cachekey=x'), null);

echo $failures === 0 ? "\nall passed\n" : "\n{$failures} failed\n";
exit($failures === 0 ? 0 : 1);
