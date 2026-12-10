<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('powerpro_daily_metrics', function (Blueprint $table) {
            // Pada RS, kolom Variance berisi selisih absolut (rupiah/kamar) hingga ratusan juta.
            $table->decimal('mtd_var_pct', 18, 2)->nullable()->change();
            $table->decimal('ytd_var_pct', 18, 2)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('powerpro_daily_metrics', function (Blueprint $table) {
            $table->decimal('mtd_var_pct', 10, 2)->nullable()->change();
            $table->decimal('ytd_var_pct', 10, 2)->nullable()->change();
        });
    }
};
