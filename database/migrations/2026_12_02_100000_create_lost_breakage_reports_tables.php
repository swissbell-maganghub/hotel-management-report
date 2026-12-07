<?php

// [LOST-BREAKAGE] Migrasi tabel batch & catatan harian Lost & Breakage serta relasi ke department_reports

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lost_breakage_reports', function (Blueprint $table) {
            $table->id();
            $table->string('report_code', 50)->unique();
            $table->string('period_month', 7)->index();
            $table->unsignedInteger('total_lost_qty')->default(0);
            $table->unsignedInteger('total_breakage_qty')->default(0);
            $table->unsignedInteger('total_qty')->default(0);
            $table->decimal('total_value', 14, 2)->default(0);
            $table->string('original_filename')->nullable();
            $table->string('file_hash_sha256', 64)->nullable()->unique();
            $table->string('source_type', 30)->default('excel_import');
            $table->string('status', 20)->default('submitted')->index();
            $table->foreignId('imported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('imported_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('lost_breakage_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lost_breakage_report_id')->constrained('lost_breakage_reports')->cascadeOnDelete();
            $table->string('record_code', 50)->unique();
            $table->date('record_date')->index();
            $table->string('category', 30)->index();
            $table->string('outlet', 80);
            $table->string('item_name', 120);
            $table->unsignedInteger('lost_qty')->default(0);
            $table->unsignedInteger('breakage_qty')->default(0);
            $table->unsignedInteger('total_qty')->default(0);
            $table->decimal('unit_price', 12, 2)->default(0);
            $table->decimal('total_value', 14, 2)->default(0);
            $table->string('cause', 255)->nullable();
            $table->string('notes', 255)->nullable();
            $table->timestamps();
        });

        Schema::table('department_reports', function (Blueprint $table) {
            $table->foreignId('lost_breakage_report_id')
                ->nullable()
                ->after('wastage_report_id')
                ->constrained('lost_breakage_reports')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('department_reports', function (Blueprint $table) {
            $table->dropConstrainedForeignId('lost_breakage_report_id');
        });
        Schema::dropIfExists('lost_breakage_records');
        Schema::dropIfExists('lost_breakage_reports');
    }
};
