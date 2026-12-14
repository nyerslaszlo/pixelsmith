<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('DROP INDEX credit_entries_one_charge_per_generation');
        DB::statement('ALTER TABLE credit_entries DROP CONSTRAINT credit_entries_kind_amount_check');
        DB::statement('CREATE INDEX credit_entries_generation_kind ON credit_entries (generation_id, kind) WHERE generation_id IS NOT NULL');
        DB::statement("ALTER TABLE credit_entries ADD CONSTRAINT credit_entries_kind_amount_check CHECK ((kind = 'purchase' AND amount > 0 AND generation_id IS NULL AND idempotency_uuid IS NOT NULL) OR (kind = 'charge' AND amount < 0 AND generation_id IS NOT NULL AND idempotency_uuid IS NULL) OR (kind = 'charge_reversal' AND amount > 0 AND generation_id IS NOT NULL AND idempotency_uuid IS NULL))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE credit_entries DROP CONSTRAINT credit_entries_kind_amount_check');
        DB::statement('DROP INDEX credit_entries_generation_kind');
        DB::statement('CREATE UNIQUE INDEX credit_entries_one_charge_per_generation ON credit_entries (generation_id) WHERE generation_id IS NOT NULL');
        DB::statement("ALTER TABLE credit_entries ADD CONSTRAINT credit_entries_kind_amount_check CHECK ((kind = 'purchase' AND amount > 0 AND generation_id IS NULL AND idempotency_uuid IS NOT NULL) OR (kind = 'charge' AND amount < 0 AND generation_id IS NOT NULL AND idempotency_uuid IS NULL))");
    }
};
