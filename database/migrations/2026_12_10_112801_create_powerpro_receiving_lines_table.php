<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Fact table Receiving Report di Data Hub: satu baris per item dokumen penerimaan.
     */
    public function up(): void
    {
        Schema::create('powerpro_receiving_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('report_upload_id')->constrained('report_uploads')->cascadeOnDelete();
            $table->string('document_serial', 30);
            $table->string('document_number', 60);
            $table->date('document_date');
            $table->string('store_code', 30)->nullable();
            $table->string('cost_center', 30)->nullable();
            $table->string('supplier_code', 30)->nullable();
            $table->string('supplier_name', 190);
            $table->string('part_number', 60);
            $table->string('item_name', 190);
            $table->string('po_number', 60)->nullable();
            $table->string('cost_group', 30)->nullable();
            $table->decimal('qty_f', 18, 3)->default(0);
            $table->string('unit_f', 30)->nullable();
            $table->decimal('qty_l', 18, 3)->default(0);
            $table->string('unit_l', 30)->nullable();
            $table->decimal('quantity', 18, 3)->default(0);
            $table->decimal('price', 18, 2)->default(0);
            $table->decimal('amount', 18, 2)->default(0);
            $table->boolean('has_issue')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index('document_date');
            $table->index('supplier_name');
            $table->index(['report_upload_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('powerpro_receiving_lines');
    }
};
