<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Workspace memuat POMEC 13 bulan terakhir (max + filter reading_date) tanpa utility_type,
     * jadi index gabungan (utility_type, reading_date) tidak terpakai.
     */
    public function up(): void
    {
        Schema::table('pomec_records', function (Blueprint $table) {
            $table->index('reading_date');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('pomec_records', function (Blueprint $table) {
            $table->dropIndex(['reading_date']);
        });
    }
};
