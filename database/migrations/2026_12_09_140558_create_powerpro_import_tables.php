<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_upload_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->unsignedInteger('total_files')->default(0);
            $table->string('status', 30)->default('pending'); // pending|processing|completed|partial_failed|failed
            $table->timestamps();

            $table->index(['department_id', 'status']);
            $table->index(['uploaded_by', 'created_at']);
        });

        Schema::create('report_uploads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_id')->nullable()->constrained('report_upload_batches')->cascadeOnDelete();
            $table->foreignId('department_id')->constrained('departments')->restrictOnDelete();
            $table->string('report_type', 20); // DRR|RS (extensible for RECEIVING)
            $table->date('report_date')->nullable();
            $table->date('period_start')->nullable();
            $table->date('period_end')->nullable();
            $table->string('original_filename');
            $table->string('stored_path');
            $table->string('file_hash', 64); // SHA-256
            $table->unsignedSmallInteger('version')->default(1);
            $table->string('status', 30)->default('draft'); // draft|waiting_approval|approved|revision_needed|superseded
            $table->string('parse_status', 20)->default('completed'); // pending|processing|completed|failed
            $table->text('parse_error')->nullable();
            $table->json('parsed_summary')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->timestamps();

            $table->index(['report_type', 'report_date', 'status']);
            $table->index(['report_type', 'period_start', 'period_end', 'status'], 'report_uploads_type_period_status_idx');
            $table->index(['department_id', 'status']);
            $table->index('file_hash');
        });

        Schema::create('powerpro_daily_metrics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('report_upload_id')->constrained('report_uploads')->cascadeOnDelete();
            $table->string('report_type', 20); // DRR|RS (terpisah: nett DRR vs incl. 10% SC RS)
            $table->date('report_date');
            $table->string('section', 100);
            $table->string('metric_key', 120);
            $table->string('metric_label', 150);
            $table->string('row_type', 20)->default('detail'); // detail|subtotal|grand_total
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->decimal('today_val', 18, 2)->nullable();
            $table->decimal('mtd_val', 18, 2)->nullable();
            $table->decimal('mtd_budget', 18, 2)->nullable();
            $table->decimal('mtd_var_pct', 10, 2)->nullable();
            $table->decimal('ytd_val', 18, 2)->nullable();
            $table->decimal('ytd_budget', 18, 2)->nullable();
            $table->decimal('ytd_var_pct', 10, 2)->nullable();
            $table->timestamps();

            $table->index(['report_upload_id', 'row_type']);
            $table->index(['report_type', 'report_date', 'metric_key'], 'powerpro_metrics_type_date_key_idx');
            $table->index(['report_type', 'section', 'row_type'], 'powerpro_metrics_type_section_row_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('powerpro_daily_metrics');
        Schema::dropIfExists('report_uploads');
        Schema::dropIfExists('report_upload_batches');
    }
};
