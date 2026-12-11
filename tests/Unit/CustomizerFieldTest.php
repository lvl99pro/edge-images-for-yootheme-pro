<?php

declare(strict_types=1);

use YooEdge\CustomizerField;

it('inserts the field right after Image URLs', function () {
    $out = CustomizerField::insert(['image_quality' => [], 'image_urls' => [], 'highlight' => []]);

    expect(array_keys($out))->toBe(['image_quality', 'image_urls', 'edge_images', 'highlight']);
});

it('is idempotent and appends when Image URLs is missing', function () {
    $once = CustomizerField::insert(['image_urls' => [], 'x' => []]);

    expect(array_keys(CustomizerField::insert($once)))->toBe(['image_urls', 'edge_images', 'x'])
        ->and(array_keys(CustomizerField::insert(['x' => []])))->toBe(['x', 'edge_images']);
});

it('offers off, test and on', function () {
    expect(array_values(CustomizerField::field()['options']))->toBe(['', 'test', 'on']);
});
