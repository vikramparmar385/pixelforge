<?php

namespace App\Jobs;

use App\Actions\ApplyGenerationSnapshot;
use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Services\PixelforgeClient;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Throwable;

/**
 * Sends a pending generation to Pixelforge, waiting and retrying while Pixelforge
 * is rate limited, at its concurrency limit, or overloaded.
 */
class SubmitGeneration implements ShouldQueue
{
    use Queueable;

    // Retry for at most this long, then give up and mark the generation failed.
    private const GIVE_UP_AFTER_MINUTES = 15;

    private const MAX_DELAY_SECONDS = 60;

    public function __construct(public Generation $generation) {}

    public function retryUntil(): DateTimeInterface
    {
        return now()->addMinutes(self::GIVE_UP_AFTER_MINUTES);
    }

    public function handle(PixelforgeClient $pixelforge, ApplyGenerationSnapshot $applySnapshot): void
    {
        $this->generation->refresh();

        // Already accepted (a webhook may even have arrived first): nothing to do.
        if ($this->generation->status !== GenerationStatus::Pending) {
            return;
        }

        try {
            $response = $pixelforge->createGeneration($this->generation);
        } catch (ConnectionException) {
            // We don't know if Pixelforge received it. Retrying is safe because the
            // Idempotency-Key makes a second request return the same generation.
            $this->release($this->delay(retryAfter: 2));

            return;
        }

        if ($response->status() === 202) {
            $applySnapshot->handle($this->generation, $response->json());

            return;
        }

        if ($this->isTemporary($response)) {
            $this->release($this->delay(retryAfter: (int) $response->header('Retry-After')));

            return;
        }

        // Anything else won't succeed on retry (content policy, validation, daily limit...).
        $this->markFailed(
            $response->json('error.code') ?? 'http_'.$response->status(),
            $response->json('error.message') ?? 'Pixelforge rejected the request.',
        );
    }

    /**
     * Called by Laravel when we run out of time or something unexpected throws.
     */
    public function failed(?Throwable $exception): void
    {
        $this->markFailed('pixelforge_unavailable', 'Pixelforge stayed busy, so we gave up. You were not charged.');
    }

    private function isTemporary(Response $response): bool
    {
        // daily_limit_exceeded is a 429 too, but it won't clear until the next UTC day.
        if ($response->json('error.code') === 'daily_limit_exceeded') {
            return false;
        }

        return $response->status() === 429 || $response->serverError();
    }

    /**
     * Wait at least as long as Pixelforge asks, doubling with each attempt, capped.
     */
    private function delay(int $retryAfter): int
    {
        $backoff = max($retryAfter, 1) * 2 ** ($this->attempts() - 1);

        return min($backoff, self::MAX_DELAY_SECONDS);
    }

    private function markFailed(string $code, string $message): void
    {
        // Only fail it if it is still pending, so we never overwrite a real result.
        Generation::whereKey($this->generation->id)
            ->where('status', GenerationStatus::Pending)
            ->update([
                'status' => GenerationStatus::Failed,
                'error_code' => $code,
                'error_message' => $message,
            ]);
    }
}
