<?php

namespace App\Services;

use App\Models\Generation;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Thin wrapper around the Pixelforge HTTP API. It returns the raw response and
 * leaves deciding what an error means to the caller.
 */
class PixelforgeClient
{
    public function createGeneration(Generation $generation): Response
    {
        return $this->request()
            // Same key on every retry, so a retry after a timeout can never create
            // (and bill) a second generation.
            ->withHeader('Idempotency-Key', $generation->uuid)
            ->post('/generations', [
                'prompt' => $generation->prompt,
                'size' => $generation->size,
                'quality' => $generation->quality,
                'reference_images' => $generation->reference_images,
                // Echoed back in every webhook, so we can find our row even if the
                // webhook arrives before we have saved Pixelforge's id.
                'metadata' => ['generation_uuid' => $generation->uuid],
            ]);
    }

    public function getGeneration(string $pixelforgeId): Response
    {
        return $this->request()->get("/generations/{$pixelforgeId}");
    }

    private function request(): PendingRequest
    {
        return Http::baseUrl(config('pixelforge.base_url'))
            ->withToken(config('pixelforge.api_key'))
            ->acceptJson()
            ->timeout(15);
    }
}
