<?php
// Step-2 checks, run with: wp eval-file tests/wp-step2.php (plugin need not be active).
use YOOtheme\Config;
use YOOtheme\Url;
use function YOOtheme\app;

$dir = WP_PLUGIN_DIR . '/yooedge-images-poc';
require_once $dir . '/src/TransformUrl.php';
require_once $dir . '/src/ResolveListener.php';
if (!is_plugin_active('yooedge-images-poc/yooedge-images-poc.php')) {
    app()->load($dir . '/bootstrap.php');
}

$src = 'image:/wp-content/uploads/2026/12/test-image-1.jpg?thumbnail=768,480&type=webp,85&cachekey=abc';
$config = app(Config::class);
$fail = 0;
$check = function (string $name, bool $ok, string $url) use (&$fail) {
    $fail += $ok ? 0 : 1;
    printf("%s %s\n     %s\n", $ok ? 'PASS' : 'FAIL', $name, $url);
};
$isEdge = fn(string $u) => str_contains($u, '/cdn-cgi/image/');

$_SERVER['HTTP_X_YOOEDGE_POC'] = '1';

$config->set('~theme.image_urls', false);
$u = (string) Url::to($src);
$check('default URLs -> edge', $isEdge($u), $u);

$config->set('~theme.image_urls', true);
$u = (string) Url::to($src);
$check('cache-friendly URLs on -> edge', $isEdge($u), $u);
$config->set('~theme.image_urls', false);

$config->set('app.isCustomizer', true);
$u = (string) Url::to($src);
$check('customizer -> native fallback', !$isEdge($u), $u);
$config->set('app.isCustomizer', false);

unset($_SERVER['HTTP_X_YOOEDGE_POC']);
$u = (string) Url::to($src);
$check('no header -> native fallback', !$isEdge($u), $u);

echo $fail ? "$fail failed\n" : "all passed\n";
