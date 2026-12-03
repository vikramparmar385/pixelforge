<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('webhook_events', function (Blueprint $table) {
            $table->id();

            // evt_... id. The unique index is what makes a redelivery a no-op.
            $table->string('event_id')->unique();
            $table->string('type');
            $table->json('payload');

            // A row is inserted in the same transaction that processes the event,
            // so a row existing means the event was handled.
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_events');
    }
};
