<?php

use App\Actions\ApplyGenerationSnapshot;
use App\Enums\GenerationStatus;
use App\Models\CreditTransaction;
use App\Models\Generation;

/**
 * A generation object as Pixelforge sends it, using the docs' succeeded example.
 */
function snapshot(Generation $generation, string $status, array $overrides = []): array
{
    $succeeded = $status === 'succeeded';

    return array_merge([
        'id' => 'gen_test123',
        'object' => 'generation',
        'status' => $status,
        'metadata' => ['generation_uuid' => $generation->uuid],
        'rates' => [
            'input_text_tokens' => '5.00',
            'input_image_tokens' => '10.00',
            'output_tokens' => '40.00',
            'reasoning_tokens' => '12.50',
        ],
        'usage' => $succeeded ? [
            'input_text_tokens' => 12,
            'input_image_tokens' => 765,
            'output_tokens' => 6450,
            'reasoning_tokens' => 3184,
            'total_tokens' => 10411,
        ] : null,
        'image_url' => $succeeded ? 'https://pixelforge.promptedit.dev/images/gen_test123.png' : null,
        'image_url_expires_at' => $succeeded ? '2026-11-05T14:03:29Z' : null,
        'error' => null,
        'created_at' => '2026-11-04T14:03:11Z',
        'started_at' => $status === 'queued' ? null : '2026-11-04T14:03:13Z',
        'completed_at' => $succeeded || $status === 'failed' ? '2026-11-04T14:03:29Z' : null,
    ], $overrides);
}

test('a succeeded snapshot records the exact provider cost and charges the user once', function () {
    $generation = Generation::factory()->create();

    app(ApplyGenerationSnapshot::class)->handle($generation, snapshot($generation, 'succeeded'));

    $generation->refresh();
    expect($generation->status)->toBe(GenerationStatus::Succeeded)
        ->and($generation->pixelforge_id)->toBe('gen_test123')
        ->and($generation->provider_cost)->toBe(305_510_000)
        ->and($generation->charge->amount)->toBe(-381_887_500); // 305_510_000 x 1.25
});

test('the same succeeded snapshot applied twice charges only once', function () {
    $generation = Generation::factory()->create();
    $apply = app(ApplyGenerationSnapshot::class);

    $apply->handle($generation, snapshot($generation, 'succeeded'));
    $apply->handle($generation, snapshot($generation, 'succeeded'));

    expect(CreditTransaction::count())->toBe(1);
});

test('a late processing snapshot cannot move a succeeded generation backwards', function () {
    $generation = Generation::factory()->create();
    $apply = app(ApplyGenerationSnapshot::class);

    $apply->handle($generation, snapshot($generation, 'succeeded'));
    $apply->handle($generation, snapshot($generation, 'processing'));

    expect($generation->refresh()->status)->toBe(GenerationStatus::Succeeded);
});

test('a generation can jump straight to succeeded if earlier events never arrive', function () {
    $generation = Generation::factory()->create();

    app(ApplyGenerationSnapshot::class)->handle($generation, snapshot($generation, 'succeeded'));

    expect($generation->refresh()->status)->toBe(GenerationStatus::Succeeded);
});

test('a failed generation is not charged', function () {
    $generation = Generation::factory()->create();

    app(ApplyGenerationSnapshot::class)->handle($generation, snapshot($generation, 'failed', [
        'error' => ['code' => 'generation_failed', 'message' => 'The model could not produce an image.'],
    ]));

    $generation->refresh();
    expect($generation->status)->toBe(GenerationStatus::Failed)
        ->and($generation->error_code)->toBe('generation_failed')
        ->and($generation->provider_cost)->toBeNull()
        ->and(CreditTransaction::count())->toBe(0);
});
