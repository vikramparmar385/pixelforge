<?php

namespace App\Actions;

use App\Enums\GenerationStatus;
use App\Models\CreditTransaction;
use App\Models\Generation;
use App\Services\Pricing;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The only place a generation's status changes after Pixelforge has seen it.
 * Used by the submit job, the webhook and the poller, with the generation object
 * Pixelforge sent (a "snapshot" of its state at that moment).
 *
 * Two rules:
 *  1. Forward only. A snapshot is applied only if its status ranks higher than the
 *     current one, so stale, out-of-order or repeated snapshots change nothing.
 *  2. The charge is written only on the move into "succeeded", inside the same
 *     transaction, so it can happen at most once.
 */
class ApplyGenerationSnapshot
{
    public function __construct(private Pricing $pricing) {}

    /**
     * @param  array<string, mixed>  $snapshot  Pixelforge's generation object, decoded from JSON
     */
    public function handle(Generation $generation, array $snapshot): void
    {
        DB::transaction(function () use ($generation, $snapshot) {
            // Re-read under a lock so two concurrent callers (webhook + poller, or two
            // duplicate deliveries) cannot both see the old status and both apply.
            $generation = Generation::whereKey($generation->id)->lockForUpdate()->firstOrFail();

            $newStatus = GenerationStatus::from($snapshot['status']);

            if ($newStatus->rank() <= $generation->status->rank()) {
                return; // stale or already applied
            }

            $generation->status = $newStatus;
            $generation->pixelforge_id = $snapshot['id'];
            $generation->started_at = $this->parseTime($snapshot['started_at'] ?? null);
            $generation->completed_at = $this->parseTime($snapshot['completed_at'] ?? null);

            // Rates are fixed when Pixelforge creates the generation; keep its copy.
            foreach ($snapshot['rates'] as $tokenType => $rate) {
                $generation->{"rate_{$tokenType}"} = Money::parseUsd($rate);
            }

            if ($newStatus === GenerationStatus::Succeeded) {
                $this->recordSuccess($generation, $snapshot);
            }

            if ($newStatus === GenerationStatus::Failed) {
                $generation->error_code = $snapshot['error']['code'] ?? 'unknown';
                $generation->error_message = $snapshot['error']['message'] ?? null;
            }

            $generation->save();
        });
    }

    /**
     * @param  array<string, mixed>  $snapshot
     */
    private function recordSuccess(Generation $generation, array $snapshot): void
    {
        $usage = $snapshot['usage'];

        $generation->input_text_tokens = $usage['input_text_tokens'];
        $generation->input_image_tokens = $usage['input_image_tokens'];
        $generation->output_tokens = $usage['output_tokens'];
        $generation->reasoning_tokens = $usage['reasoning_tokens'];

        $generation->image_url = $snapshot['image_url'];
        $generation->image_url_expires_at = $this->parseTime($snapshot['image_url_expires_at']);

        $rates = [
            'input_text_tokens' => $generation->rate_input_text_tokens,
            'input_image_tokens' => $generation->rate_input_image_tokens,
            'output_tokens' => $generation->rate_output_tokens,
            'reasoning_tokens' => $generation->rate_reasoning_tokens,
        ];

        $generation->provider_cost = $this->pricing->providerCost($rates, $usage);

        // The unique index on (generation_id, type) is a last line of defence:
        // a second charge would throw and roll this whole transaction back.
        CreditTransaction::create([
            'user_id' => $generation->user_id,
            'generation_id' => $generation->id,
            'type' => CreditTransaction::TYPE_GENERATION,
            'amount' => -$this->pricing->userCharge($generation->provider_cost),
        ]);
    }

    private function parseTime(?string $value): ?CarbonImmutable
    {
        return $value ? CarbonImmutable::parse($value)->utc() : null;
    }
}
