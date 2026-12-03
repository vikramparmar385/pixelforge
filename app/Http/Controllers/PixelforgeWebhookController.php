<?php

namespace App\Http\Controllers;

use App\Actions\ApplyGenerationSnapshot;
use App\Models\Generation;
use App\Models\WebhookEvent;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PixelforgeWebhookController extends Controller
{
    // Reject signatures older than this, so a captured request can't be replayed later.
    private const SIGNATURE_TOLERANCE_SECONDS = 300;

    public function __invoke(Request $request, ApplyGenerationSnapshot $applySnapshot): Response
    {
        abort_unless($this->hasValidSignature($request), 400, 'Invalid signature.');

        $event = $request->json()->all();

        if ($event['type'] === 'ping') {
            return response()->noContent();
        }

        // One transaction for "remember the event" and "apply it": if applying fails,
        // the event row is rolled back too, we answer 500, and Pixelforge's retry
        // gets a clean second chance. A row only exists if the event was handled.
        DB::transaction(function () use ($event, $applySnapshot) {
            $inserted = WebhookEvent::insertOrIgnore([
                'event_id' => $event['id'],
                'type' => $event['type'],
                'payload' => json_encode($event),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if ($inserted === 0) {
                return; // same event delivered again: already handled
            }

            $snapshot = $event['data']['object'];

            // Matched by our uuid from metadata, not Pixelforge's id: the webhook can
            // arrive before the submit job has saved that id.
            $generation = Generation::where('uuid', $snapshot['metadata']['generation_uuid'] ?? null)->first();

            if (! $generation) {
                // Not created by this app (e.g. a test request made by hand). Acknowledge
                // it so Pixelforge stops retrying.
                Log::warning('Pixelforge webhook for unknown generation', ['event_id' => $event['id']]);

                return;
            }

            $applySnapshot->handle($generation, $snapshot);
        });

        return response()->noContent();
    }

    /**
     * Header looks like "t=1762351409,v1=<hex>". The signature is an HMAC-SHA256 of
     * "<t>.<raw body>" with our signing secret. It must be the raw body: re-encoding
     * parsed JSON can change whitespace or key order and break the match.
     */
    private function hasValidSignature(Request $request): bool
    {
        $parts = [];
        foreach (explode(',', (string) $request->header('Pixelforge-Signature')) as $part) {
            [$key, $value] = array_pad(explode('=', $part, 2), 2, null);
            $parts[$key] = $value;
        }

        $timestamp = $parts['t'] ?? null;
        $signature = $parts['v1'] ?? null;

        if (! $timestamp || ! $signature || ! ctype_digit($timestamp)) {
            return false;
        }

        if (abs(time() - (int) $timestamp) > self::SIGNATURE_TOLERANCE_SECONDS) {
            return false;
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$request->getContent(), config('pixelforge.webhook_secret'));

        // Constant-time comparison, so response timing leaks nothing about the signature.
        return hash_equals($expected, $signature);
    }
}
