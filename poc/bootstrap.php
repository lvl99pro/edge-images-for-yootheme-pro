<?php

declare(strict_types=1);

use YooEdgeImages\ResolveListener;

return [
    'events' => [
        // Higher priority runs first (EventDispatcher uses krsort); YOOtheme's LoadImageUrl uses 10.
        'url.resolve' => [ResolveListener::class => ['resolve', 20]],
    ],
];
