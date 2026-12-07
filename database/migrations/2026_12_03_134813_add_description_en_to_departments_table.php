<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Deskripsi departemen berbahasa Inggris, mengikuti pola description_en pada template laporan.
     */
    public function up(): void
    {
        Schema::table('departments', function (Blueprint $table) {
            $table->string('description_en')->nullable()->after('description');
        });

        $descriptions = [
            'ENG' => 'Building maintenance, POMEC utilities (LWBP/WBP electricity, water), and hotel equipment.',
            'FIN' => 'Cash reconciliation, card settlement, receivables, and daily financial reports.',
            'FNB' => 'Restaurant outlet and banquet sales, and daily guest covers.',
            'FO' => 'Room occupancy, check-in/out, reservations, and VIP guest service.',
            'HK' => 'Room readiness, cleaning status, and linen inventory.',
            'HR' => 'Staff attendance, shift schedules, recruitment, and employee training.',
            'SLS' => 'Sales activity, group inquiries, corporate accounts, and revenue pipeline.',
        ];

        foreach ($descriptions as $code => $description) {
            DB::table('departments')->where('code', $code)->update(['description_en' => $description]);
        }
    }

    public function down(): void
    {
        Schema::table('departments', function (Blueprint $table) {
            $table->dropColumn('description_en');
        });
    }
};
