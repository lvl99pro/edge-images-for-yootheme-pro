<?php

declare(strict_types=1);

use YooEdge\UsageMeter;

function edgeUsageDir(): string
{
    $dir = sys_get_temp_dir() . '/edge-usage-' . bin2hex(random_bytes(4));
    mkdir($dir);

    return $dir;
}

function edgeRm(string $dir): void
{
    array_map('unlink', glob($dir . '/*') ?: []);
    rmdir($dir);
}

$dec = gmmktime(12, 0, 0, 12, 11, 2026);

it('counts a size once whatever the format and quality, as Cloudflare bills', function () {
    $a = UsageMeter::key('images/a.jpg', ['width' => '600', 'height' => '400', 'fit' => 'cover', 'format' => 'webp', 'quality' => '80', 'onerror' => 'redirect']);
    $b = UsageMeter::key('/images/a.jpg', ['fit' => 'cover', 'height' => '400', 'width' => '600', 'format' => 'avif']);
    $c = UsageMeter::key('images/a.jpg', ['width' => '1024', 'height' => '400', 'fit' => 'cover']);

    expect($a)->toBe($b)->not->toBe($c)->and($a)->toMatch('/^[0-9a-f]{12}$/');
});

it('records new keys once per month and reports usage', function () use ($dec) {
    $dir = edgeUsageDir();
    try {
        expect(UsageMeter::record(['aaaaaaaaaaaa', 'bbbbbbbbbbbb'], $dir, $dec))->toBe(2)
            ->and(UsageMeter::record(['aaaaaaaaaaaa', 'cccccccccccc'], $dir, $dec))->toBe(1)
            ->and(UsageMeter::record(['aaaaaaaaaaaa'], $dir, $dec))->toBe(0)
            ->and(UsageMeter::usage($dir, $dec))->toBe(['count' => 3, 'capped' => false, 'month' => '2026-12'])
            ->and(UsageMeter::usage($dir, gmmktime(0, 0, 0, 1, 2, 2027))['count'])->toBe(0);
    } finally {
        edgeRm($dir);
    }
});

it('keeps only this month and the previous one', function () use ($dec) {
    $dir = edgeUsageDir();
    try {
        UsageMeter::record(['aaaaaaaaaaaa'], $dir, gmmktime(0, 0, 0, 10, 5, 2026));
        UsageMeter::record(['aaaaaaaaaaaa'], $dir, gmmktime(0, 0, 0, 11, 5, 2026));
        UsageMeter::record(['aaaaaaaaaaaa'], $dir, $dec);

        expect(array_map('basename', glob($dir . '/usage-*.txt') ?: []))->toBe(['usage-2026-11.txt', 'usage-2026-12.txt']);
    } finally {
        edgeRm($dir);
    }
});

it('stops at the cap', function () use ($dec) {
    $dir = edgeUsageDir();
    try {
        $keys = array_map(fn(int $i) => sprintf('%012x', $i), range(1, UsageMeter::CAP + 5));
        UsageMeter::record($keys, $dir, $dec);

        expect(UsageMeter::usage($dir, $dec))->toMatchArray(['count' => UsageMeter::CAP, 'capped' => true])
            ->and(UsageMeter::record(['ffffffffffff'], $dir, $dec))->toBe(0);
    } finally {
        edgeRm($dir);
    }
});

it('ignores lines that are not keys', function () use ($dec) {
    $dir = edgeUsageDir();
    try {
        file_put_contents(UsageMeter::file($dir, $dec), "junk\n<script>\naaaaaaaaaaaa\n");
        expect(UsageMeter::usage($dir, $dec)['count'])->toBe(1);
    } finally {
        edgeRm($dir);
    }
});

it('explains the number and warns near and over the free allowance', function () {
    $base = ['capped' => false, 'month' => '2026-12'];

    expect(UsageMeter::describe(['count' => 1234] + $base))->toContain('up to 1,234 unique')->not->toContain('Close')
        ->and(UsageMeter::describe(['count' => 4200] + $base))->toContain('Close to the free allowance')
        ->and(UsageMeter::describe(['count' => 6000] + $base))->toContain('Over the free allowance')
        ->and(UsageMeter::describe(['count' => UsageMeter::CAP, 'capped' => true, 'month' => '2026-12']))->toContain('20,000+');
});
