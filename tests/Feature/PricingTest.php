<?php

use App\Services\Pricing;

test('matches the worked example in the Pixelforge docs', function () {
    // High quality, 1536x1024, 400 character prompt, 2 reference images,
    // highest text and reasoning counts: provider cost $0.373875.
    $cost = (new Pricing)->providerCost((new Pricing)->publishedRates(), [
        'input_text_tokens' => 115,
        'input_image_tokens' => 1530,
        'output_tokens' => 6450,
        'reasoning_tokens' => 8000,
    ]);

    expect($cost)->toBe(373_875_000);
});

test('calculates the exact cost of the succeeded example in the docs', function () {
    $cost = (new Pricing)->providerCost((new Pricing)->publishedRates(), [
        'input_text_tokens' => 12,
        'input_image_tokens' => 765,
        'output_tokens' => 6450,
        'reasoning_tokens' => 3184,
    ]);

    // 60_000 + 7_650_000 + 258_000_000 + 39_800_000 nanodollars
    expect($cost)->toBe(305_510_000);
});

test('adds the 25% markup and rounds up to the nanodollar', function () {
    $pricing = new Pricing;

    expect($pricing->userCharge(373_875_000))->toBe(467_343_750) // exact, nothing to round
        ->and($pricing->userCharge(1))->toBe(2)                  // 1.25 rounds up to 2
        ->and($pricing->userCharge(4))->toBe(5)                  // exact
        ->and($pricing->userCharge(0))->toBe(0);
});

test('estimates a range whose top matches the docs worked example', function () {
    $estimate = (new Pricing)->estimate(str_repeat('a', 400), '1536x1024', 'high', 2);

    expect($estimate['max'])->toBe((new Pricing)->userCharge(373_875_000))
        ->and($estimate['min'])->toBeLessThan($estimate['max']);
});

test('the lowest estimate uses 15% fewer text tokens and minimum reasoning', function () {
    $estimate = (new Pricing)->estimate(str_repeat('a', 400), '1024x1024', 'low', 0);

    // 85 text tokens x 5000 + 280 output x 40000 + 0 reasoning
    $providerMin = 85 * 5000 + 280 * 40000;

    expect($estimate['min'])->toBe((new Pricing)->userCharge($providerMin));
});
