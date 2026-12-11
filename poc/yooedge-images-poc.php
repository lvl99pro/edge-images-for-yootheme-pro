<?php
/**
 * Plugin Name: YOOedge Images (PoC)
 * Description: Proof of concept — serve YOOtheme Pro generated image variants through Cloudflare Image Transformations instead of PHP/GD.
 * Version: 0.0.1
 * Requires PHP: 8.1
 * License: MIT
 * License URI: https://opensource.org/license/mit
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

require_once __DIR__ . '/src/TransformUrl.php';
require_once __DIR__ . '/src/ResolveListener.php';

// YOOtheme sets itself up on after_setup_theme (priority 10); load our module after it.
add_action(
    'after_setup_theme',
    static function (): void {
        if (!class_exists(YOOtheme\Application::class, false)) {
            return;
        }

        YOOtheme\Application::getInstance()->load(__DIR__ . '/bootstrap.php');
    },
    20,
);
