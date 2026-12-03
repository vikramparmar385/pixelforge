<?php

use App\Actions\ApplyGenerationSnapshot;
use App\Enums\GenerationStatus;
use App\Models\Generation;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Http;

test('a generation whose webhook never arrived is completed by polling', function () {
    $generation = Generation::factory()->create([
        'status' => GenerationStatus::Processing,
        'pixelforge_id' => 'gen_test123',
        'updated_at' => now()->subMinutes(5),
    ]);
    Http::fake(['*/generations/gen_test123' => Http::response(snapshot($generation, 'succeeded'))]);

    $this->artisan('generations:reconcile')->assertSuccessful();

    expect($generation->refresh()->status)->toBe(GenerationStatus::Succeeded)
        ->and($generation->charge)->not->toBeNull();
});

test('recently updated and finished generations are left alone', function () {
    Generation::factory()->create([
        'status' => GenerationStatus::Processing,
        'pixelforge_id' => 'gen_recent',
    ]);
    Generation::factory()->create([
        'status' => GenerationStatus::Succeeded,
        'pixelforge_id' => 'gen_done',
        'updated_at' => now()->subHour(),
    ]);
    Http::fake();

    $this->artisan('generations:reconcile')->assertSuccessful();

    Http::assertNothingSent();
});

test('the ledger index refuses a second charge even if the status guard is bypassed', function () {
    $generation = Generation::factory()->create(['pixelforge_id' => 'gen_test123']);
    app(ApplyGenerationSnapshot::class)->handle($generation, snapshot($generation, 'succeeded'));

    // Pretend the row looks stale and Pixelforge still reports succeeded.
    Generation::whereKey($generation->id)->update([
        'status' => GenerationStatus::Processing,
        'updated_at' => now()->subMinutes(5),
    ]);
    Http::fake(['*/generations/gen_test123' => Http::response(snapshot($generation, 'succeeded'))]);

    // Applying succeeded again would hit the ledger's unique index and roll back.
    expect(fn () => $this->artisan('generations:reconcile')->run())->toThrow(UniqueConstraintViolationException::class)
        ->and($generation->charge()->count())->toBe(1);
});

test('an error from Pixelforge is skipped until the next run', function () {
    $generation = Generation::factory()->create([
        'status' => GenerationStatus::Queued,
        'pixelforge_id' => 'gen_test123',
        'updated_at' => now()->subMinutes(5),
    ]);
    Http::fake(['*' => Http::response(['error' => ['code' => 'overloaded']], 503)]);

    $this->artisan('generations:reconcile')->assertSuccessful();

    expect($generation->refresh()->status)->toBe(GenerationStatus::Queued);
});
