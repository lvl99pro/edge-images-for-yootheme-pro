<?php

declare(strict_types=1);

use YooEdge\Mode;

it('is off by default and for unknown values', function (mixed $setting) {
    expect(Mode::active($setting, [Mode::TEST_HEADER => '1'], false))->toBeFalse();
})->with([null, '', 'yes', true]);

it('is on for every request when on', function () {
    expect(Mode::active('on', [], false))->toBeTrue();
});

it('in test mode only applies to requests with the header', function () {
    expect(Mode::active('test', [], false))->toBeFalse()
        ->and(Mode::active('test', [Mode::TEST_HEADER => '1'], false))->toBeTrue();
});

it('never applies in the customizer', function () {
    expect(Mode::active('on', [], true))->toBeFalse();
});

it('cache mode needs the setting and pretty image URLs', function () {
    expect(Mode::cache('cache', true))->toBeTrue()
        ->and(Mode::cache('cache', false))->toBeFalse()
        ->and(Mode::cache('on', true))->toBeFalse()
        ->and(Mode::cache('', true))->toBeFalse();
});

it('cache mode is not transform mode', function () {
    expect(Mode::active('cache', [Mode::TEST_HEADER => '1'], false))->toBeFalse();
});
