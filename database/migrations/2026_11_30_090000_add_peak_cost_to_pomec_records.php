<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Listrik: biaya LWBP dan WBP terpisah (kolom Rp di file PLN), sebelum PPJ. Null untuk utilitas lain
        // dan untuk data lama yang belum diisi ulang dari file (php artisan pomec:sync-reports).
        Schema::table('pomec_records', function (Blueprint $table) {
            $table->decimal('lwbp_cost', 15, 2)->nullable()->after('cost');
            $table->decimal('wbp_cost', 15, 2)->nullable()->after('lwbp_cost');
        });
    }

    public function down(): void
    {
        Schema::table('pomec_records', function (Blueprint $table) {
            $table->dropColumn(['lwbp_cost', 'wbp_cost']);
        });
    }
};
