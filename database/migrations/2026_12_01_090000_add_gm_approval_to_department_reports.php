<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Alur 3 tingkat: Staff -> HOD (reviewed = disetujui HOD) -> GM (approved = final).
        Schema::table('department_reports', function (Blueprint $table) {
            $table->foreignId('approved_by')->nullable()->after('review_note')->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable()->after('approved_by');
        });

        // Di alur lama "reviewed" adalah status akhir: dijadikan final supaya antrean GM tidak dibanjiri laporan lama.
        $now = now();
        DB::table('department_reports')->where('status', 'reviewed')->orderBy('id')->each(function ($report) use ($now): void {
            DB::table('department_reports')->where('id', $report->id)->update([
                'status' => 'approved',
                'approved_at' => $report->reviewed_at ?? $now,
            ]);
            DB::table('report_histories')->insert([
                'department_report_id' => $report->id,
                'user_id' => $report->reviewed_by ?? $report->created_by,
                'from_status' => 'reviewed',
                'to_status' => 'approved',
                'action' => 'approved',
                'note' => 'Dimigrasikan dari alur lama: persetujuan HOD dianggap final.',
                'created_at' => $now,
            ]);
        });
    }

    public function down(): void
    {
        DB::table('department_reports')->where('status', 'approved')->update(['status' => 'reviewed']);
        Schema::table('department_reports', function (Blueprint $table) {
            $table->dropConstrainedForeignId('approved_by');
            $table->dropColumn('approved_at');
        });
    }
};
