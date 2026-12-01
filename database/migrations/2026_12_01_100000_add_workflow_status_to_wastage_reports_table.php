<?php

// [WASTAGE-REPORT] Migration for POMEC-style HOD verification status workflow on wastage_reports
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wastage_reports', function (Blueprint $table) {
            $table->string('status', 20)->default('submitted')->after('source_type');
            $table->timestamp('submitted_at')->nullable()->after('imported_at');
            $table->foreignId('reviewed_by')->nullable()->after('submitted_at')->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable()->after('reviewed_by');
            $table->text('review_note')->nullable()->after('reviewed_at');

            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::table('wastage_reports', function (Blueprint $table) {
            $table->dropIndex(['status']);
            $table->dropConstrainedForeignId('reviewed_by');
            $table->dropColumn(['status', 'submitted_at', 'reviewed_at', 'review_note']);
        });
    }
};
