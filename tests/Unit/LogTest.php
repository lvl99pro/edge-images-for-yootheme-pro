<?php

declare(strict_types=1);

use YooEdge\Log;
use YooEdge\Mode;
use YooEdge\OriginFallback;

/** Runs $test with a private marker dir and the PHP error log redirected to a temp file. */
function edgeWithLog(callable $test): void
{
    $dir = sys_get_temp_dir() . '/edge-log-' . bin2hex(random_bytes(4));
    mkdir($dir);
    $log = $dir . '/php-error.log';
    $previous = (string) ini_get('error_log');
    ini_set('error_log', $log);

    try {
        $test($dir, $log);
    } finally {
        ini_set('error_log', $previous);
        array_map('unlink', glob($dir . '/*') ?: []);
        rmdir($dir);
    }
}

it('writes one line per throttle window', function () {
    edgeWithLog(function (string $dir, string $log) {
        expect(Log::warnThrottled('e', ['a' => 1], 60, $dir))->toBeTrue()
            ->and(Log::warnThrottled('e', ['a' => 2], 60, $dir))->toBeFalse()
            ->and(substr_count((string) file_get_contents($log), '"event":"e"'))->toBe(1);
    });
});

it('keeps the line when a field is not valid UTF-8', function () {
    edgeWithLog(function (string $dir, string $log) {
        Log::warn('bad', ['path' => "/a\xffb.png"]);
        expect((string) file_get_contents($log))->toContain('"event":"bad"');
    });
});

it('clips long visitor data', function () {
    expect(strlen(Log::clip(str_repeat('a', 5000))))->toBeLessThan(210);
});

it('does not log the plugin\'s own zone check', function () {
    edgeWithLog(function (string $dir) {
        expect(OriginFallback::log('/a.png', ['HTTP_USER_AGENT' => 'edge-images-zone-check'], $dir))->toBeFalse()
            ->and(OriginFallback::log('/a.png', ['HTTP_USER_AGENT' => 'curl'], $dir))->toBeTrue();
    });
});

it('keeps test-header responses out of shared caches', function () {
    expect(Mode::testResponseHeaders([]))->toBe([])
        ->and(Mode::testResponseHeaders([Mode::TEST_HEADER => '1']))->toBe(['Cache-Control' => 'private, no-store', 'Vary' => 'X-Edge-Images']);
});
