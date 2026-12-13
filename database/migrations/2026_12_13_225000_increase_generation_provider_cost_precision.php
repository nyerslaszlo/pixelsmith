<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('generations', function (Blueprint $table) {
            $table->dropIndex('generations_daily_accepted_index');
            $table->index('accepted_at', 'generations_daily_accepted_index');
            $table->decimal('minimum_provider_cost', 38, 18)->change();
            $table->decimal('nominal_provider_cost', 38, 18)->change();
            $table->decimal('maximum_provider_cost', 38, 18)->change();
            $table->decimal('actual_provider_cost', 38, 18)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('generations', function (Blueprint $table) {
            $table->dropIndex('generations_daily_accepted_index');
            $table->index('created_at', 'generations_daily_accepted_index');
            $table->decimal('minimum_provider_cost', 20, 9)->change();
            $table->decimal('nominal_provider_cost', 20, 9)->change();
            $table->decimal('maximum_provider_cost', 20, 9)->change();
            $table->decimal('actual_provider_cost', 20, 9)->nullable()->change();
        });
    }
};
