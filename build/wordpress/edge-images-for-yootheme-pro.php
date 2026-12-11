<?php
/**
 * Plugin Name: Edge Images for YOOtheme Pro
 * Description: Serves YOOtheme Pro's resized images through Cloudflare Image Transformations instead of generating them on your server. Not affiliated with YOOtheme GmbH.
 * Version: {{VERSION}}
 * License: MIT
 * License URI: https://opensource.org/license/mit
 * Text Domain: edge-images-for-yootheme-pro
 * Requires at least: 6.4
 * Requires PHP: 8.1
 */

defined('ABSPATH') || exit();

use YooEdge\CustomizerField;
use YooEdge\Mode;
use YooEdge\OriginFallback;
use YOOtheme\Application;
use YOOtheme\Config;

use function YOOtheme\app;

require __DIR__ . '/vendor/autoload.php';

// A /cdn-cgi/image/ request reached WordPress: Cloudflare is not transforming. Serve the original.
add_action('plugins_loaded', function () {
    foreach (Mode::testResponseHeaders($_SERVER) as $name => $value) {
        header("{$name}: {$value}");
    }

    $target = OriginFallback::target((string) ($_SERVER['REQUEST_URI'] ?? ''));

    if ($target === null) {
        return;
    }

    OriginFallback::log($target, $_SERVER);
    nocache_headers();
    wp_safe_redirect($target, 302, 'Edge Images for YOOtheme Pro');
    exit();
}, 0);

// Based on the YOOtheme Starter Plugin entry file (MIT, see NOTICE).
add_action('after_setup_theme', function () {
    // YOOtheme Pro is not the active theme: stay inert.
    if (!class_exists(Application::class, false)) {
        return;
    }

    Application::getInstance()->load(__DIR__ . '/modules/*/bootstrap.php');
    app(Config::class)->set(CustomizerField::SITE_URL_KEY, home_url('/'));
}, 20);
