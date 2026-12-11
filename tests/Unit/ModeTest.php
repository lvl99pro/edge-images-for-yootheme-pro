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
