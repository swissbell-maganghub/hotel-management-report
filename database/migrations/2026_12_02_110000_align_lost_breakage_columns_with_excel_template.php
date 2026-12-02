<?php

// [LOST-BREAKAGE] Menambahkan kolom sesuai template Excel 16 kolom asli Swiss-Belhotel

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lost_breakage_records', function (Blueprint $table) {
            $table->string('department_name', 60)->default('F&B')->after('record_date')->index();
            $table->string('location', 100)->default('')->after('department_name');
            $table->string('item_code', 40)->nullable()->after('location')->index();
            $table->string('lb_by', 100)->nullable()->after('cause');
            $table->string('reported_by', 100)->nullable()->after('lb_by');
            $table->string('verified_by', 100)->nullable()->after('reported_by');
            $table->string('action', 100)->nullable()->after('verified_by');
            $table->text('remarks')->nullable()->after('action');
            $table->string('month_label', 20)->nullable()->after('remarks');
            $table->string('row_fingerprint', 64)->nullable()->after('month_label')->index();
        });
    }

    public function down(): void
    {
        Schema::table('lost_breakage_records', function (Blueprint $table) {
            $table->dropColumn([
                'department_name',
                'location',
                'item_code',
                'lb_by',
                'reported_by',
                'verified_by',
                'action',
                'remarks',
                'month_label',
                'row_fingerprint',
            ]);
        });
    }
};
