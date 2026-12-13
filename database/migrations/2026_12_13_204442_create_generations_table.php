<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('generations', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('retry_of_generation_id')->nullable()->constrained('generations')->restrictOnDelete();
            $table->uuid('submission_uuid');
            $table->string('provider_id')->nullable()->unique();
            $table->text('prompt');
            $table->string('size');
            $table->string('quality');
            $table->json('reference_images');
            $table->string('status')->default('queued');
            $table->boolean('stalled')->default(false);
            $table->json('quote_rates');
            $table->json('locked_rates')->nullable();
            $table->decimal('markup_percentage', 20, 9);
            $table->json('minimum_tokens');
            $table->json('nominal_tokens');
            $table->json('maximum_tokens');
            $table->decimal('minimum_provider_cost', 20, 9);
            $table->decimal('nominal_provider_cost', 20, 9);
            $table->decimal('maximum_provider_cost', 20, 9);
            $table->decimal('minimum_user_charge', 20, 9);
            $table->decimal('nominal_user_charge', 20, 9);
            $table->decimal('maximum_user_charge', 20, 9);
            $table->json('usage')->nullable();
            $table->decimal('actual_provider_cost', 20, 9)->nullable();
            $table->decimal('actual_user_charge', 20, 9)->nullable();
            $table->text('image_url')->nullable();
            $table->timestampTz('image_url_expires_at')->nullable();
            $table->string('provider_error_code')->nullable();
            $table->timestampTz('submitted_at')->nullable();
            $table->timestampTz('accepted_at')->nullable();
            $table->timestampTz('provider_created_at')->nullable();
            $table->timestampTz('provider_started_at')->nullable();
            $table->timestampTz('provider_completed_at')->nullable();
            $table->timestampTz('completed_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'submission_uuid']);
            $table->index(['user_id', 'created_at', 'id'], 'generations_user_history_index');
            $table->index(['status', 'id'], 'generations_active_capacity_index');
            $table->index('created_at', 'generations_daily_accepted_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('generations');
    }
};
