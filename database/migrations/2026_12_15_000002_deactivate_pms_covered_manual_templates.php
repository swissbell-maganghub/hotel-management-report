<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // FO-OCCUPANCY dan FNB-OUTLET sudah tercover otomatis oleh Room Statistic Report & F&B Sales Report di PMS Report.
        DB::table('report_templates')
            ->whereIn('code', ['FO-OCCUPANCY', 'FNB-OUTLET'])
            ->update(['is_active' => false]);
    }

    public function down(): void
    {
        DB::table('report_templates')
            ->whereIn('code', ['FO-OCCUPANCY', 'FNB-OUTLET'])
            ->update(['is_active' => true]);
    }
};
