<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('credit_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('generation_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('kind');
            $table->decimal('amount', 20, 9);
            $table->uuid('idempotency_uuid')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'idempotency_uuid']);
        });

        DB::statement('CREATE UNIQUE INDEX credit_entries_one_charge_per_generation ON credit_entries (generation_id) WHERE generation_id IS NOT NULL');
        DB::statement("ALTER TABLE credit_entries ADD CONSTRAINT credit_entries_kind_amount_check CHECK ((kind = 'purchase' AND amount > 0 AND generation_id IS NULL AND idempotency_uuid IS NOT NULL) OR (kind = 'charge' AND amount < 0 AND generation_id IS NOT NULL AND idempotency_uuid IS NULL))");
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_entries');
    }
};
