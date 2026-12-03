<?php

namespace App\Models;

use App\Enums\GenerationStatus;
use Carbon\CarbonImmutable;
use Database\Factories\GenerationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Money columns are integer nanodollars; rates are nanodollars per 1M tokens.
 *
 * @property int $id
 * @property int $user_id
 * @property string $uuid
 * @property string|null $pixelforge_id
 * @property GenerationStatus $status
 * @property string $prompt
 * @property string $size
 * @property string $quality
 * @property list<string> $reference_images
 * @property int $estimated_min_charge
 * @property int $estimated_max_charge
 * @property int|null $rate_input_text_tokens
 * @property int|null $rate_input_image_tokens
 * @property int|null $rate_output_tokens
 * @property int|null $rate_reasoning_tokens
 * @property int|null $input_text_tokens
 * @property int|null $input_image_tokens
 * @property int|null $output_tokens
 * @property int|null $reasoning_tokens
 * @property int|null $provider_cost
 * @property string|null $error_code
 * @property string|null $error_message
 * @property string|null $image_url
 * @property CarbonImmutable|null $image_url_expires_at
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable|null $completed_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read User $user
 * @property-read CreditTransaction|null $charge
 */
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

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The user's charge for this generation; only exists once it has succeeded.
     *
     * @return HasOne<CreditTransaction, $this>
     */
    public function charge(): HasOne
    {
        return $this->hasOne(CreditTransaction::class)->where('type', CreditTransaction::TYPE_GENERATION);
    }
}
