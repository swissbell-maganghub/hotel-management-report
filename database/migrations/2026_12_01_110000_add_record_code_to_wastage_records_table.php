<?php

// [WASTAGE-REPORT] Migration for unique ID Laporan (record_code) per WastageRecord row + backfill existing data
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wastage_records', function (Blueprint $table) {
            $table->string('record_code', 50)->nullable()->after('wastage_report_id');
            $table->unique('record_code');
        });

        $seqByDate = [];
        $rows = DB::table('wastage_records')
            ->select(['id', 'record_date', 'record_code'])
            ->orderBy('record_date')
            ->orderBy('id')
            ->get();

        foreach ($rows as $row) {
            if (! empty($row->record_code)) {
                continue;
            }
            $ymd = $row->record_date ? str_replace('-', '', substr((string) $row->record_date, 0, 10)) : date('Ymd');
            $seq = ($seqByDate[$ymd] ?? 0) + 1;
            $code = sprintf('WST-%s-%03d', $ymd, $seq);
            while (DB::table('wastage_records')->where('record_code', $code)->exists()) {
                $seq++;
                $code = sprintf('WST-%s-%03d', $ymd, $seq);
            }
            $seqByDate[$ymd] = $seq;
            DB::table('wastage_records')->where('id', $row->id)->update(['record_code' => $code]);
        }
    }

    public function down(): void
    {
        Schema::table('wastage_records', function (Blueprint $table) {
            $table->dropUnique(['record_code']);
            $table->dropColumn('record_code');
        });
    }
};
