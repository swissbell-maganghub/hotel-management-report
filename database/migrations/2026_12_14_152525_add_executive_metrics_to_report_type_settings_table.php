<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Angka yang dipasang IT Admin di Executive Dashboard (daftar kunci metrik per jenis laporan).
     */
    public function up(): void
    {
        Schema::table('report_type_settings', function (Blueprint $table) {
            $table->json('executive_metrics')->nullable()->after('requires_approval');
        });
    }

    public function down(): void
    {
        Schema::table('report_type_settings', function (Blueprint $table) {
            $table->dropColumn('executive_metrics');
        });
    }
};
