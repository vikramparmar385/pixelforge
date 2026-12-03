<?php

namespace App\Services;

use App\Support\Money;
use RuntimeException;

/**
 * All amounts are integer nanodollars.
 *
 * Token types use Pixelforge's own keys everywhere:
 * input_text_tokens, input_image_tokens, output_tokens, reasoning_tokens.
 */
class Pricing
{
    private const TOKENS_PER_RATE_UNIT = 1_000_000; // rates are quoted per 1M tokens

    /**
     * Price range the user will pay, shown before submitting.
     * The prompt length and reasoning are only known after the generation,
     * so we price the lowest and highest possible token counts.
     *
     * @return array{min: int, max: int}
     */
    public function estimate(string $prompt, string $size, string $quality, int $referenceImageCount): array
    {
        $rates = $this->publishedRates();

        // Pixelforge counts Unicode characters, so mb_strlen rather than strlen.
        $textTokens = (int) ceil(mb_strlen($prompt) / config('pixelforge.characters_per_text_token'));
        $variance = config('pixelforge.text_token_variance_percent');

        $common = [
            'input_image_tokens' => $referenceImageCount * config('pixelforge.tokens_per_reference_image'),
            'output_tokens' => config("pixelforge.output_tokens.{$quality}.{$size}"),
        ];

        $lowest = $common + [
            'input_text_tokens' => intdiv($textTokens * (100 - $variance), 100), // round down
            'reasoning_tokens' => config("pixelforge.reasoning_tokens.{$quality}.min"),
        ];

        $highest = $common + [
            'input_text_tokens' => (int) ceil($textTokens * (100 + $variance) / 100), // round up
            'reasoning_tokens' => config("pixelforge.reasoning_tokens.{$quality}.max"),
        ];

        return [
            'min' => $this->userCharge($this->providerCost($rates, $lowest)),
            'max' => $this->userCharge($this->providerCost($rates, $highest)),
        ];
    }

    /**
     * Exactly what Pixelforge charges: sum of tokens x rate, no rounding.
     *
     * @param  array<string, int>  $rates  nanodollars per 1M tokens
     * @param  array<string, int>  $usage  token counts
     */
    public function providerCost(array $rates, array $usage): int
    {
        $total = 0;

        foreach ($rates as $tokenType => $ratePerMillion) {
            $total += $usage[$tokenType] * $ratePerMillion;
        }

        // Pixelforge's costs are exact to the nanodollar. If this ever left a
        // remainder, the rates have changed shape and we refuse to guess.
        if ($total % self::TOKENS_PER_RATE_UNIT !== 0) {
            throw new RuntimeException('Provider cost is not a whole number of nanodollars.');
        }

        return intdiv($total, self::TOKENS_PER_RATE_UNIT);
    }

    /**
     * What the user pays: provider cost plus markup, rounded UP to the nanodollar,
     * so we never undercharge. Integer maths only: ceil(a / b) == intdiv(a + b - 1, b).
     */
    public function userCharge(int $providerCost): int
    {
        $percent = 100 + config('pixelforge.markup_percent');

        return intdiv($providerCost * $percent + 99, 100);
    }

    /**
     * Published rates from config, in nanodollars per 1M tokens.
     *
     * @return array<string, int>
     */
    public function publishedRates(): array
    {
        return array_map(Money::parseUsd(...), config('pixelforge.rates'));
    }
}
