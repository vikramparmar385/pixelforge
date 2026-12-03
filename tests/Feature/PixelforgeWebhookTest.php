<?php

use App\Enums\GenerationStatus;
use App\Models\CreditTransaction;
use App\Models\Generation;
use App\Models\WebhookEvent;

beforeEach(function () {
    config(['pixelforge.webhook_secret' => 'whsec_test']);
});

/**
 * Send a webhook the way Pixelforge does: raw JSON body, signed "<t>.<body>".
 */
function sendWebhook(array $event, ?int $timestamp = null, string $secret = 'whsec_test')
{
    $body = json_encode($event);
    $timestamp ??= time();
    $signature = hash_hmac('sha256', "{$timestamp}.{$body}", $secret);

    return test()->call('POST', '/webhooks/pixelforge', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_PIXELFORGE_SIGNATURE' => "t={$timestamp},v1={$signature}",
    ], $body);
}

function webhookEvent(string $id, Generation $generation, string $status): array
{
    return [
        'id' => $id,
        'object' => 'event',
        'type' => "generation.{$status}",
        'created_at' => '2026-11-04T14:03:29Z',
        'data' => ['object' => snapshot($generation, $status)],
    ];
}

test('a signed succeeded event completes the generation and charges the user', function () {
    $generation = Generation::factory()->create(['status' => GenerationStatus::Queued]);

    sendWebhook(webhookEvent('evt_1', $generation, 'succeeded'))->assertNoContent();

    expect($generation->refresh()->status)->toBe(GenerationStatus::Succeeded)
        ->and($generation->charge->amount)->toBe(-381_887_500);
});

test('the same event delivered twice is recorded once', function () {
    $generation = Generation::factory()->create(['status' => GenerationStatus::Queued]);

    sendWebhook(webhookEvent('evt_1', $generation, 'succeeded'))->assertNoContent();
    sendWebhook(webhookEvent('evt_1', $generation, 'succeeded'))->assertNoContent();

    expect(WebhookEvent::count())->toBe(1)
        ->and(CreditTransaction::count())->toBe(1);
});

test('a processing event arriving after succeeded is ignored', function () {
    $generation = Generation::factory()->create(['status' => GenerationStatus::Queued]);

    sendWebhook(webhookEvent('evt_2', $generation, 'succeeded'))->assertNoContent();
    sendWebhook(webhookEvent('evt_1', $generation, 'processing'))->assertNoContent();

    expect($generation->refresh()->status)->toBe(GenerationStatus::Succeeded);
});

test('a webhook can arrive before the submit job has saved the pixelforge id', function () {
    $generation = Generation::factory()->create(); // still pending, no pixelforge_id

    sendWebhook(webhookEvent('evt_1', $generation, 'processing'))->assertNoContent();

    expect($generation->refresh()->status)->toBe(GenerationStatus::Processing)
        ->and($generation->pixelforge_id)->toBe('gen_test123');
});

test('rejects a bad signature', function () {
    $generation = Generation::factory()->create();

    sendWebhook(webhookEvent('evt_1', $generation, 'succeeded'), secret: 'whsec_wrong')->assertStatus(400);

    expect(WebhookEvent::count())->toBe(0);
});

test('rejects a signature older than five minutes', function () {
    $generation = Generation::factory()->create();

    sendWebhook(webhookEvent('evt_1', $generation, 'succeeded'), timestamp: time() - 301)->assertStatus(400);
});

test('acknowledges ping events', function () {
    sendWebhook(['id' => 'evt_ping', 'object' => 'event', 'type' => 'ping', 'data' => []])->assertNoContent();
});
