<?php

use App\Support\Health\Requirements;

it('turns php.ini sizes into bytes', function (string $ini, int $bytes) {
    expect(Requirements::bytes($ini))->toBe($bytes);
})->with([
    ['256M', 268435456],
    ['1G', 1073741824],
    ['512K', 524288],
    ['512k', 524288],
    ['20971520', 20971520],
    [' 24m ', 25165824],
]);

it('treats -1 as unlimited', function () {
    expect(Requirements::bytes('-1'))->toBe(PHP_INT_MAX);
});
