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
        Schema::table('application_settings', function (Blueprint $table) {
            $table->decimal('markup_percentage', 20, 2)->default('0')->change();
        });

        Schema::table('generations', function (Blueprint $table) {
            $table->decimal('markup_percentage', 20, 2)->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('application_settings', function (Blueprint $table) {
            $table->decimal('markup_percentage', 20, 9)->default('0')->change();
        });

        Schema::table('generations', function (Blueprint $table) {
            $table->decimal('markup_percentage', 20, 9)->change();
        });
    }
};
