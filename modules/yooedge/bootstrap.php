<?php

declare(strict_types=1);

namespace YooEdge;

// Loaded by YOOtheme inside Joomla or WordPress only.
defined('_JEXEC') || defined('ABSPATH') || exit();

return [
    'events' => [
        // Higher priority runs first; YOOtheme's LoadImageUrl uses 10.
        'url.resolve' => [ResolveListener::class => ['resolve', 20]],
        // Outside YOOtheme's router middleware (30), so it sees the image response.
        'app.request' => [CacheHeaders::class => ['handle', 40]],
        // After YOOtheme's own customizer.init listeners have built the Advanced panel.
        'customizer.init' => [CustomizerField::class => ['@handle', -10]],
    ],
];
