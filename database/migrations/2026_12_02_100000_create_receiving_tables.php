<?php

// [RECEIVING-ANALYSIS] Penerimaan barang milik Finance: batch per periode, dokumen, item, dan alokasi akun.
// Bentuknya header–lines (bukan satu tabel datar seperti Wastage) karena satu dokumen berisi banyak item.
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('receiving_batches', function (Blueprint $table) {
            $table->id();
            $table->string('batch_code', 50)->unique(); // RCV-202610
            $table->string('period_month', 7); // YYYY-MM
            $table->string('status', 20)->default('draft'); // draft|submitted|in_review|reviewed|approved|returned
            $table->decimal('total_amount', 16, 2)->default(0);
            $table->unsignedInteger('document_count')->default(0);
            $table->unsignedInteger('item_count')->default(0);
            $table->unsignedInteger('supplier_count')->default(0);
            $table->string('source_type', 20)->default('import'); // import|sample|demo|manual
            $table->foreignId('department_report_id')->nullable()->constrained('department_reports')->nullOnDelete();
            $table->string('original_filename')->nullable();
            $table->string('file_hash_sha256', 64)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->index(['period_month', 'status']);
        });

        Schema::create('receiving_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('receiving_batch_id')->constrained('receiving_batches')->cascadeOnDelete();
            $table->string('doc_serial', 20); // 62043 (kolom "Number")
            $table->string('doc_number', 60); // SC/1026/052 (kolom "Document")
            $table->date('doc_date');
            $table->string('store_code', 20)->nullable();
            $table->string('cost_center', 20)->nullable();
            $table->string('supplier_code', 20)->nullable();
            $table->string('supplier_name');
            $table->decimal('subtotal', 16, 2)->default(0);
            $table->string('source_type', 20)->default('import'); // import|sample|demo
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['receiving_batch_id', 'doc_number']);
            $table->index('doc_date');
            $table->index(['supplier_code', 'supplier_name']);
            $table->index(['store_code', 'cost_center']);
        });

        Schema::create('receiving_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('receiving_document_id')->constrained('receiving_documents')->cascadeOnDelete();
            $table->unsignedSmallInteger('line_no')->default(1);
            $table->string('part_number', 40)->nullable();
            $table->string('item_name');
            $table->string('po_number', 40)->nullable();
            $table->decimal('qty_f', 12, 3)->default(0); // Qty (F)
            $table->string('unit_f', 20)->nullable();
            $table->decimal('qty_l', 12, 3)->default(0); // Qty (L) = loose/eceran, unit sama
            $table->string('unit_l', 20)->nullable();
            $table->decimal('quantity', 12, 3)->default(0); // qty_f + qty_l
            $table->decimal('price', 16, 2)->default(0);
            $table->decimal('amount', 16, 2)->default(0); // quantity * price
            $table->string('cost_group', 20)->nullable(); // F601 (food), B103 (beverage)
            $table->timestamps();

            $table->index('part_number');
            $table->index('item_name');
        });

        Schema::create('receiving_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('receiving_batch_id')->constrained('receiving_batches')->cascadeOnDelete();
            $table->foreignId('receiving_document_id')->nullable()->constrained('receiving_documents')->nullOnDelete();
            $table->string('allocation_type', 20); // direct_used|inventory
            $table->string('group_code', 20)->nullable(); // F601, B103
            $table->string('group_name')->nullable(); // Beef, Mineral Water
            $table->string('account_code', 30);
            $table->string('account_name')->nullable();
            $table->string('dept_code', 10)->nullable();
            $table->string('cost_code', 10)->nullable();
            $table->decimal('debit', 16, 2)->default(0);
            $table->timestamps();

            $table->index('allocation_type');
            $table->index('account_code');
        });

        // Tautan balik, sama seperti wastage_report_id: laporan departemen adalah sumber status.
        Schema::table('department_reports', function (Blueprint $table) {
            $table->foreignId('receiving_batch_id')->nullable()->after('wastage_report_id')
                ->constrained('receiving_batches')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('department_reports', function (Blueprint $table) {
            $table->dropConstrainedForeignId('receiving_batch_id');
        });

        Schema::dropIfExists('receiving_allocations');
        Schema::dropIfExists('receiving_items');
        Schema::dropIfExists('receiving_documents');
        Schema::dropIfExists('receiving_batches');
    }
};
