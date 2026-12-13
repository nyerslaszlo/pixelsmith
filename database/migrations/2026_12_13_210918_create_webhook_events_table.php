<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('provider_event_id')->unique();
            $table->string('type');
            $table->foreignId('generation_id')->nullable()->constrained()->restrictOnDelete();
            $table->json('payload');
            $table->timestampTz('signature_timestamp');
            $table->unsignedInteger('delivery_attempt')->nullable();
            $table->string('processing_state');
            $table->text('processing_error')->nullable();
            $table->timestampTz('received_at');
            $table->timestampTz('processed_at')->nullable();
            $table->timestamps();
            $table->index(['generation_id', 'id'], 'webhook_events_generation_receipts_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('webhook_events');
    }
};
