<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('background_jobs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('generation_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('type');
            $table->string('status')->default('pending');
            $table->uuid('queue_uuid')->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->text('progress')->nullable();
            $table->string('failure_code')->nullable();
            $table->text('failure_message')->nullable();
            $table->timestampTz('queued_at');
            $table->timestampTz('available_at')->nullable();
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('finished_at')->nullable();
            $table->timestampTz('failed_at')->nullable();
            $table->timestamps();
            $table->index(['generation_id', 'id'], 'background_jobs_generation_latest_index');
            $table->index(['user_id', 'id'], 'background_jobs_user_latest_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('background_jobs');
    }
};
