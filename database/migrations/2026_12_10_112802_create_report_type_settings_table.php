<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Import Access di Data Hub: siapa yang mengimpor tiap jenis laporan dan apakah perlu approval HOD.
     * Tanpa baris = default (IT Admin saja, langsung terbit).
     */
    public function up(): void
    {
        Schema::create('report_type_settings', function (Blueprint $table) {
            $table->id();
            $table->string('report_type', 20)->unique();
            $table->string('importer', 20)->default('it_admin');
            $table->boolean('requires_approval')->default(false);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_type_settings');
    }
};
