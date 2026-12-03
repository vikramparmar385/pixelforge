<?php

namespace App\Http\Controllers;

use App\Enums\GenerationStatus;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use App\Services\Pricing;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class GenerationController extends Controller
{
    private const SIZES = ['1024x1024', '1536x1024', '1024x1536'];

    private const QUALITIES = ['low', 'medium', 'high'];

    public function index(Request $request): Response
    {
        $generations = $request->user()->generations()
            ->with('charge')
            ->latest('id')
            ->limit(50)
            ->get()
            ->map(fn (Generation $generation) => $this->present($generation));

        return Inertia::render('Generations', [
            'generations' => $generations,
            'sizes' => self::SIZES,
            'qualities' => self::QUALITIES,
        ]);
    }

    public function estimate(Request $request, Pricing $pricing): JsonResponse
    {
        $input = $request->validate([
            // Character count, not the prompt itself, to keep the URL short.
            'characters' => ['required', 'integer', 'min:0', 'max:4000'],
            'size' => ['required', Rule::in(self::SIZES)],
            'quality' => ['required', Rule::in(self::QUALITIES)],
            'images' => ['required', 'integer', 'min:0', 'max:4'],
        ]);

        $estimate = $pricing->estimate(
            str_repeat('x', $input['characters']), $input['size'], $input['quality'], $input['images'],
        );

        return response()->json([
            'min' => Money::formatUsd($estimate['min']),
            'max' => Money::formatUsd($estimate['max']),
        ]);
    }

    public function store(Request $request, Pricing $pricing): RedirectResponse
    {
        // Mirrors Pixelforge's own rules, so users see errors here rather than
        // a failed generation later.
        $input = $request->validate([
            'prompt' => ['required', 'string', 'max:4000'],
            'size' => ['required', Rule::in(self::SIZES)],
            'quality' => ['required', Rule::in(self::QUALITIES)],
            'reference_images' => ['array', 'max:4'],
            'reference_images.*' => ['url:http,https'],
        ]);

        $referenceImages = $input['reference_images'] ?? [];
        $estimate = $pricing->estimate($input['prompt'], $input['size'], $input['quality'], count($referenceImages));

        $generation = $request->user()->generations()->create([
            'uuid' => (string) Str::uuid(),
            'status' => GenerationStatus::Pending,
            'prompt' => $input['prompt'],
            'size' => $input['size'],
            'quality' => $input['quality'],
            'reference_images' => $referenceImages,
            'estimated_min_charge' => $estimate['min'],
            'estimated_max_charge' => $estimate['max'],
        ]);

        SubmitGeneration::dispatch($generation);

        return to_route('generations.index');
    }

    /**
     * Shape a generation for the page, with money already formatted.
     *
     * @return array<string, mixed>
     */
    private function present(Generation $generation): array
    {
        return [
            'id' => $generation->id,
            'status' => $generation->status->value,
            'prompt' => $generation->prompt,
            'size' => $generation->size,
            'quality' => $generation->quality,
            'reference_image_count' => count($generation->reference_images),
            'estimate' => Money::formatUsd($generation->estimated_min_charge)
                .' – '.Money::formatUsd($generation->estimated_max_charge),
            // The charge is stored as a negative ledger amount; show what the user paid.
            'charged' => $generation->charge ? Money::formatUsd(-$generation->charge->amount) : null,
            'charged_exact' => $generation->charge ? Money::toExactUsd(-$generation->charge->amount) : null,
            'image_url' => $generation->image_url,
            'image_expired' => $generation->image_url_expires_at?->isPast() ?? false,
            'error_code' => $generation->error_code,
            'error_message' => $generation->error_message,
            'created_at' => $generation->created_at->toIso8601String(),
        ];
    }
}
