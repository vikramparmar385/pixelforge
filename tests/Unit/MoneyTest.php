<?php

use App\Support\Money;

test('parses dollar strings into nanodollars', function () {
    expect(Money::parseUsd('12.50'))->toBe(12_500_000_000)
        ->and(Money::parseUsd('0.046125000'))->toBe(46_125_000)
        ->and(Money::parseUsd('5'))->toBe(5_000_000_000)
        ->and(Money::parseUsd('0.000000001'))->toBe(1);
});

test('rejects amounts it cannot represent exactly', function (string $amount) {
    Money::parseUsd($amount);
})->throws(InvalidArgumentException::class)->with(['1.0000000001', '-1.00', 'abc', '1e3', '']);

test('formats nanodollars for display, rounding half up', function () {
    expect(Money::formatUsd(57_656_250))->toBe('$0.0577')
        ->and(Money::formatUsd(57_650_000))->toBe('$0.0577')
        ->and(Money::formatUsd(57_649_999))->toBe('$0.0576')
        ->and(Money::formatUsd(1_234_500_000_000, 2))->toBe('$1234.50')
        ->and(Money::formatUsd(-57_656_250))->toBe('-$0.0577');
});

test('formats the exact 9 decimal string /v1/usage uses', function () {
    expect(Money::toExactUsd(46_125_000))->toBe('0.046125000')
        ->and(Money::toExactUsd(373_875_000))->toBe('0.373875000');
});
