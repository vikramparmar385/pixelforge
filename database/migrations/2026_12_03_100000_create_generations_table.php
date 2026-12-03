<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * All money columns are integer nanodollars ($1 = 1_000_000_000).
 * Pixelforge costs are exact to 9 decimal places, so this stores them with no rounding.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('generations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            // Sent as the Idempotency-Key and in metadata. Not the auto-increment id:
            // keys are per Pixelforge account, which local and production share.
            $table->uuid('uuid')->unique();

            // gen_... id, null until Pixelforge accepts the request.
            $table->string('pixelforge_id')->nullable()->unique();

            $table->string('status')->index();

            // What the user asked for.
            $table->text('prompt');
            $table->string('size');
            $table->string('quality');
            $table->json('reference_images');

            // Estimate shown before submitting (user price, markup included).
            $table->unsignedBigInteger('estimated_min_charge');
            $table->unsignedBigInteger('estimated_max_charge');

            // Rates are fixed by Pixelforge when the generation is created, so we keep
            // the ones it returns. Nanodollars per 1M tokens, as Pixelforge quotes them.
            $table->unsignedBigInteger('rate_input_text_tokens')->nullable();
            $table->unsignedBigInteger('rate_input_image_tokens')->nullable();
            $table->unsignedBigInteger('rate_output_tokens')->nullable();
            $table->unsignedBigInteger('rate_reasoning_tokens')->nullable();

            // Token usage, known only once the generation has succeeded.
            $table->unsignedInteger('input_text_tokens')->nullable();
            $table->unsignedInteger('input_image_tokens')->nullable();
            $table->unsignedInteger('output_tokens')->nullable();
            $table->unsignedInteger('reasoning_tokens')->nullable();

            // What Pixelforge charged us. The user's charge lives in credit_transactions.
            $table->unsignedBigInteger('provider_cost')->nullable();

            $table->string('error_code')->nullable();
            $table->text('error_message')->nullable();

            $table->text('image_url')->nullable();
            $table->timestamp('image_url_expires_at')->nullable();

            // Pixelforge's timestamps. /v1/usage bills on the UTC day of completed_at.
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('generations');
    }
};
