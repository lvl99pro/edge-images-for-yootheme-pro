<?php

declare(strict_types=1);

namespace YooEdge;

/** One JSON object per line in the PHP error log. Never pass secrets or visitor data. */
final class Log
{
    /** @param array<string, scalar|null> $fields */
    public static function warn(string $event, array $fields = []): void
    {
        error_log((string) json_encode(
            ['level' => 'WARN', 'plugin' => 'edge-images', 'event' => $event] + $fields,
            JSON_UNESCAPED_SLASHES,
        ));
    }
}
