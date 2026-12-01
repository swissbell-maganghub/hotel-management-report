<?php

use App\Services\WastageExcelService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Wastage Report masuk alur laporan yang sama dengan POMEC: tiap laporan Wastage punya
 * satu Laporan Departemen F&B (Staf -> HOD -> GM, riwayat, antrean GM).
 * Status di wastage_reports tetap ada sebagai cerminan status laporannya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('department_reports', function (Blueprint $table) {
            $table->foreignId('wastage_report_id')->nullable()->after('pomec_import_id')
                ->constrained('wastage_reports')->nullOnDelete();
        });

        Schema::table('wastage_reports', function (Blueprint $table) {
            $table->foreignId('approved_by')->nullable()->after('review_note')->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable()->after('approved_by');
        });

        // Alur lama berhenti di persetujuan HOD, jadi laporan yang sudah disetujui dianggap final.
        DB::table('wastage_reports')->where('status', 'reviewed')->update([
            'status' => 'approved',
            'approved_at' => DB::raw('reviewed_at'),
        ]);

        app(WastageExcelService::class)->syncReports();
    }

    public function down(): void
    {
        DB::table('department_reports')->whereNotNull('wastage_report_id')->get(['id'])->each(function ($report) {
            DB::table('report_histories')->where('department_report_id', $report->id)->delete();
            DB::table('department_reports')->where('id', $report->id)->delete();
        });
        DB::table('wastage_reports')->where('status', 'approved')->update(['status' => 'reviewed']);

        Schema::table('wastage_reports', function (Blueprint $table) {
            $table->dropConstrainedForeignId('approved_by');
            $table->dropColumn('approved_at');
        });
        Schema::table('department_reports', function (Blueprint $table) {
            $table->dropConstrainedForeignId('wastage_report_id');
        });
    }
};
