<?php

declare(strict_types=1);

use YooEdge\SourceGuard;

beforeEach(fn() => SourceGuard::reset());

it('allows a normal image', function () {
    expect(SourceGuard::allows(edgeTmpFile('ok.png', edgePngHeader(20, 10))))->toBeTrue();
});

it('allows exactly 100 MP and rejects more (err=9413)', function () {
    expect(SourceGuard::allows(edgeTmpFile('100mp.png', edgePngHeader(10_000, 10_000))))->toBeTrue()
        ->and(SourceGuard::allows(edgeTmpFile('110mp.png', edgePngHeader(11_000, 10_000))))->toBeFalse();
});

it('rejects AVIF by extension and by content (err=9520)', function () {
    expect(SourceGuard::allows(edgeTmpFile('a.avif', edgePngHeader(10, 10))))->toBeFalse();

    if (!function_exists('imageavif')) {
        return;
    }
    $img = imagecreatetruecolor(8, 8);
    ob_start();
    imageavif($img);
    expect(SourceGuard::allows(edgeTmpFile('renamed-avif.jpg', (string) ob_get_clean())))->toBeFalse();
});

it('rejects SVG, unreadable and missing files', function () {
    expect(SourceGuard::allows(edgeTmpFile('a.svg', '<svg/>')))->toBeFalse()
        ->and(SourceGuard::allows(edgeTmpFile('broken.jpg', 'not an image')))->toBeFalse()
        ->and(SourceGuard::allows('/nonexistent/x.jpg'))->toBeFalse();
});
