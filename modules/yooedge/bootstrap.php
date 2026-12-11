<?php

declare(strict_types=1);

namespace YooEdge;

return [
    'events' => [
        // Higher priority runs first; YOOtheme's LoadImageUrl uses 10.
        'url.resolve' => [ResolveListener::class => ['resolve', 20]],
        // After YOOtheme's own customizer.init listeners have built the Advanced panel.
        'customizer.init' => [CustomizerField::class => ['@handle', -10]],
    ],
];
