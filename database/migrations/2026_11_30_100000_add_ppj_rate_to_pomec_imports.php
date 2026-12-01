<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Tarif PPJ listrik dibaca dari file PLN tiap bulan (baris "ppj 10%" = D48*10%), mis. 0.1000.
        // Disimpan per batch supaya perubahan tarif tidak mengubah hitungan bulan-bulan lama.
        Schema::table('pomec_imports', function (Blueprint $table) {
            $table->decimal('ppj_rate', 6, 4)->nullable()->after('total_cost');
        });
    }

    public function down(): void
    {
        Schema::table('pomec_imports', function (Blueprint $table) {
            $table->dropColumn('ppj_rate');
        });
    }
};
