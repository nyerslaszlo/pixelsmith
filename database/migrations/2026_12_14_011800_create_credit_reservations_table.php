<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('credit_reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('generation_id')->unique()->constrained()->restrictOnDelete();
            $table->decimal('maximum_amount', 20, 9);
            $table->decimal('actual_amount', 20, 9)->nullable();
            $table->string('state')->default('active');
            $table->timestampTz('reserved_at');
            $table->timestampTz('settled_at')->nullable();
            $table->timestampTz('released_at')->nullable();
            $table->timestamps();
        });

        DB::statement('CREATE INDEX credit_reservations_user_active_amount ON credit_reservations (user_id) INCLUDE (maximum_amount) WHERE state = \'active\'');
        DB::statement('ALTER TABLE credit_reservations ADD CONSTRAINT credit_reservations_amounts_check CHECK (maximum_amount >= 0 AND (actual_amount IS NULL OR (actual_amount >= 0 AND actual_amount <= maximum_amount)))');
        DB::statement("ALTER TABLE credit_reservations ADD CONSTRAINT credit_reservations_state_check CHECK ((state = 'active' AND actual_amount IS NULL AND settled_at IS NULL AND released_at IS NULL) OR (state = 'settled' AND actual_amount IS NOT NULL AND settled_at IS NOT NULL AND released_at IS NOT NULL) OR (state = 'released' AND actual_amount = 0 AND settled_at IS NULL AND released_at IS NOT NULL))");
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_reservations');
    }
};
