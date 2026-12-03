<?php

namespace App\Console\Commands;

use App\Actions\ApplyGenerationSnapshot;
use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Services\PixelforgeClient;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;

/**
 * Webhook delivery is not guaranteed. This catches generations whose webhooks
 * never arrived by asking Pixelforge directly. Runs every minute (routes/console.php).
 */
class ReconcileGenerations extends Command
{
    protected $signature = 'generations:reconcile';

    protected $description = 'Poll Pixelforge for generations that have not been updated recently';

    // Normal generations finish in 5-30s ([slow] in 60-90s); after this long without
    // a change, a webhook has probably been lost.
    private const STALE_AFTER_MINUTES = 2;

    // Stay well inside the 60 requests/minute limit shared with the submit job.
    private const MAX_PER_RUN = 10;

    public function handle(PixelforgeClient $pixelforge, ApplyGenerationSnapshot $applySnapshot): void
    {
        $generations = Generation::whereIn('status', [GenerationStatus::Queued, GenerationStatus::Processing])
            ->whereNotNull('pixelforge_id')
            ->where('updated_at', '<', now()->subMinutes(self::STALE_AFTER_MINUTES))
            ->oldest('updated_at')
            ->limit(self::MAX_PER_RUN)
            ->get();

        foreach ($generations as $generation) {
            try {
                $response = $pixelforge->getGeneration($generation->pixelforge_id);
            } catch (ConnectionException) {
                continue; // try again next minute
            }

            if (! $response->successful()) {
                continue; // rate limited or overloaded: next run is the retry
            }

            $applySnapshot->handle($generation, $response->json());

            // Unchanged generations would otherwise be picked again every minute
            // ahead of others; touching moves them to the back of the line.
            $generation->refresh()->touch();
        }

        $this->info("Checked {$generations->count()} generation(s).");
    }
}
