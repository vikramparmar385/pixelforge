<?php

return [

    'base_url' => env('PIXELFORGE_BASE_URL', 'https://pixelforge.promptedit.dev/v1'),
    'api_key' => env('PIXELFORGE_API_KEY'),
    'webhook_secret' => env('PIXELFORGE_WEBHOOK_SECRET'),

    // Users pay Pixelforge's cost plus this percentage.
    'markup_percent' => 25,

    /*
    | Published pricing, copied from GET /v1/pricing. Only used for the estimate
    | shown before submitting. The actual charge always uses the rates and usage
    | Pixelforge returns on the generation itself.
    */

    // US dollars per 1M tokens, as strings so they never pass through a float.
    'rates' => [
        'input_text_tokens' => '5.00',
        'input_image_tokens' => '10.00',
        'output_tokens' => '40.00',
        'reasoning_tokens' => '12.50',
    ],

    'characters_per_text_token' => 4,

    // The real text token count is within this percentage of the estimate, either way.
    'text_token_variance_percent' => 15,

    'tokens_per_reference_image' => 765,

    // Exact output tokens by quality, then size.
    'output_tokens' => [
        'low' => ['1024x1024' => 280, '1536x1024' => 420, '1024x1536' => 420],
        'medium' => ['1024x1024' => 1100, '1536x1024' => 1650, '1024x1536' => 1650],
        'high' => ['1024x1024' => 4300, '1536x1024' => 6450, '1024x1536' => 6450],
    ],

    // Reasoning tokens vary per generation, always within this range.
    'reasoning_tokens' => [
        'low' => ['min' => 0, 'max' => 500],
        'medium' => ['min' => 200, 'max' => 2000],
        'high' => ['min' => 1000, 'max' => 8000],
    ],

];
