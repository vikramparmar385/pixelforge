<?php

namespace App\Models;

use App\Enums\GenerationStatus;
use Database\Factories\GenerationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'user_id', 'uuid', 'pixelforge_id', 'status',
    'prompt', 'size', 'quality', 'reference_images',
    'estimated_min_charge', 'estimated_max_charge',
    'rate_input_text_tokens', 'rate_input_image_tokens', 'rate_output_tokens', 'rate_reasoning_tokens',
    'input_text_tokens', 'input_image_tokens', 'output_tokens', 'reasoning_tokens',
    'provider_cost', 'error_code', 'error_message',
    'image_url', 'image_url_expires_at', 'started_at', 'completed_at',
])]
class Generation extends Model
{
    /** @use HasFactory<GenerationFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'status' => GenerationStatus::class,
            'reference_images' => 'array',
            'image_url_expires_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The user's charge for this generation; only exists once it has succeeded. */
    public function charge(): HasOne
    {
        return $this->hasOne(CreditTransaction::class)->where('type', CreditTransaction::TYPE_GENERATION);
    }
}
