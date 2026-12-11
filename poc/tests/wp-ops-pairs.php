<?php
// Emits native (GD) and edge URLs for operations page 541 does not use, as two HTML-ish lists
// for cloudflare/compare.py. Run: wp eval-file wp-ops-pairs.php native|edge
use YOOtheme\Url;
use function YOOtheme\app;

$dir = WP_PLUGIN_DIR . '/yooedge-images-poc';
require_once $dir . '/src/TransformUrl.php';
require_once $dir . '/src/ResolveListener.php';
app()->load($dir . '/bootstrap.php');

$img = 'image:/wp-content/uploads/2026/12/test-image-1.jpg';
$ops = [
    'thumbnail=400,300,,left,top', 'thumbnail=400,300,,right,bottom', 'thumbnail=300,400,,center,top',
    'thumbnail=400,300,1,center,center', 'crop=300,200,left,top', 'crop=300,200,right,bottom',
    'rotate=90,transparent', 'rotate=180,transparent', 'flip=1,0', 'flip=0,1', 'resize=300,0,crop',
];
if (($args[0] ?? '') === 'edge') {
    $_SERVER['HTTP_X_YOOEDGE_POC'] = '1';
}
foreach ($ops as $i => $op) {
    printf("<img data-op=\"%s\" src=\"%s\">\n", $op, Url::to("$img?$op&cachekey=ops$i"));
}
