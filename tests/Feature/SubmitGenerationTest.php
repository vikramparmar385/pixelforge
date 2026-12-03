<?php

use App\Enums\GenerationStatus;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

/**
 * Arguments for Http::response(): body, status, headers.
 */
function pixelforgeError(int $status, string $code, array $headers = []): array
{
    return [['error' => ['type' => 'x', 'code' => $code, 'message' => "Pixelforge says {$code}"]], $status, $headers];
}

test('submitting a prompt saves a pending generation and queues the job', function () {
    Queue::fake();
    $user = User::factory()->create();

    $this->actingAs($user)->post('/generations', [
        'prompt' => 'A lighthouse',
        'size' => '1024x1024',
        'quality' => 'low',
        'reference_images' => [],
    ])->assertRedirect('/generations');

    $generation = $user->generations()->sole();
    expect($generation->status)->toBe(GenerationStatus::Pending)
        ->and($generation->estimated_min_charge)->toBeLessThan($generation->estimated_max_charge);
    Queue::assertPushed(SubmitGeneration::class);
});

test('an accepted request stores the queued generation, sending our uuid as the idempotency key', function () {
    $generation = Generation::factory()->create();
    Http::fake(['*/generations' => Http::response(snapshot($generation, 'queued'), 202)]);

    app()->call([new SubmitGeneration($generation), 'handle']);

    expect($generation->refresh()->status)->toBe(GenerationStatus::Queued)
        ->and($generation->pixelforge_id)->toBe('gen_test123')
        ->and($generation->rate_output_tokens)->toBe(40_000_000_000);

    Http::assertSent(fn (Request $request) => $request->header('Idempotency-Key')[0] === $generation->uuid
        && $request['metadata']['generation_uuid'] === $generation->uuid);
});

test('overloaded and rate limited responses are retried later', function (array $response) {
    $generation = Generation::factory()->create();
    Http::fake(['*/generations' => Http::response(...$response)]);

    $job = (new SubmitGeneration($generation))->withFakeQueueInteractions();
    app()->call([$job, 'handle']);

    $job->assertReleased();
    expect($generation->refresh()->status)->toBe(GenerationStatus::Pending);
})->with([
    'overloaded' => [pixelforgeError(503, 'overloaded', ['Retry-After' => '2'])],
    'concurrency limit' => [pixelforgeError(429, 'concurrency_limit_exceeded', ['Retry-After' => '5'])],
    'rate limit' => [pixelforgeError(429, 'rate_limit_exceeded', ['Retry-After' => '10'])],
]);

test('rejections that will not clear by retrying fail the generation for free', function (array $response, string $code) {
    $generation = Generation::factory()->create();
    Http::fake(['*/generations' => Http::response(...$response)]);

    $job = (new SubmitGeneration($generation))->withFakeQueueInteractions();
    app()->call([$job, 'handle']);

    $job->assertNotReleased();
    expect($generation->refresh()->status)->toBe(GenerationStatus::Failed)
        ->and($generation->error_code)->toBe($code)
        ->and($generation->charge)->toBeNull();
})->with([
    'content policy' => [pixelforgeError(400, 'content_policy_violation'), 'content_policy_violation'],
    'daily limit' => [pixelforgeError(429, 'daily_limit_exceeded'), 'daily_limit_exceeded'],
]);

test('the job can be pushed onto a real queue', function () {
    // Serialising the job calls retryUntil(); this caught a return type bug.
    Http::fake(['*/generations' => Http::response(['error' => ['code' => 'overloaded']], 503)]);

    // Tests default to the sync queue, which never serialises, so use the real one.
    SubmitGeneration::dispatch(Generation::factory()->create())->onConnection('database');

    expect(DB::table('jobs')->count())->toBe(1);
});

test('the job does nothing if the generation was already accepted', function () {
    $generation = Generation::factory()->create(['status' => GenerationStatus::Queued]);
    Http::fake();

    app()->call([new SubmitGeneration($generation), 'handle']);

    Http::assertNothingSent();
});
