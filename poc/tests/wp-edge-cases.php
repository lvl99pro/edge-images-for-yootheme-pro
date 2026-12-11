<?php
// Edge cases for the live Cloudflare test (images under uploads/yooedge-test/, see README).
// Run: wp eval-file wp-edge-cases.php native|edge  -> <img data-op=…> lines for cloudflare/compare.py
use YOOtheme\Url;
use function YOOtheme\app;

$dir = WP_PLUGIN_DIR . '/yooedge-images-poc';
require_once $dir . '/src/TransformUrl.php';
require_once $dir . '/src/ResolveListener.php';
app()->load($dir . '/bootstrap.php');

$t = 'image:/wp-content/uploads/yooedge-test/';
$cases = [
    "{$t}alpha.png?thumbnail=400,300",
    "{$t}alpha.png?thumbnail=400,300&type=webp,100",
    "{$t}alpha.png?thumbnail=400,300&type=avif,85",
    'image:/wp-content/uploads/2026/12/test-image-1.jpg?thumbnail=768,480&type=avif,75',
    'image:/wp-content/uploads/2026/12/test-image-1.jpg?thumbnail=1600,1000&type=avif,75',
    "{$t}large.jpg?thumbnail=1920,1080&type=webp,85",
    "{$t}large.jpg?thumbnail=1920,1080",
    "{$t}huge-110mp.jpg?thumbnail=1920,1080&type=webp,85",
    "{$t}wide-13000.jpg?thumbnail=1300,40",
    "{$t}photo.avif?thumbnail=800,500&type=webp,85",
    "{$t}broken.jpg?thumbnail=400,300",
];
if (($args[0] ?? '') === 'edge') {
    $_SERVER['HTTP_X_YOOEDGE_POC'] = '1';
}
foreach ($cases as $i => $case) {
    printf("<img data-op=\"%s\" src=\"%s\">\n", basename($case), Url::to("$case&cachekey=edge$i"));
}
