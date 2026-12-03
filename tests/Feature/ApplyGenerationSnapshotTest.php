<?php

use App\Actions\ApplyGenerationSnapshot;
use App\Enums\GenerationStatus;
use App\Models\CreditTransaction;
use App\Models\Generation;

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
