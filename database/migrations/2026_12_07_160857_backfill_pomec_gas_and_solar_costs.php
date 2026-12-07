<?php

use App\Models\PomecImport;
use App\Models\PomecRecord;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Isi biaya default pada data POMEC Gas LPG (Rp 900.000/tabung) & Solar Genset (Rp 15.000/liter)
     * yang sebelumnya belum memiliki nilai biaya, lalu perbarui total_cost di tabel pomec_imports.
     */
    public function up(): void
    {
        if (! Schema::hasTable('pomec_records') || ! Schema::hasTable('pomec_imports')) {
            return;
        }

        foreach (['gas', 'solar'] as $utilityType) {
            $unitPrice = PomecRecord::TYPES[$utilityType]['unit_price'] ?? null;
            if ($unitPrice === null) {
                continue;
            }

            DB::table('pomec_records')
                ->where('utility_type', $utilityType)
                ->whereNull('cost')
                ->update([
                    'cost' => DB::raw('ROUND(COALESCE(total_usage, 0) * '.(float) $unitPrice.', 2)'),
                    'updated_at' => now(),
                ]);

            PomecImport::query()
                ->where('utility_type', $utilityType)
                ->chunkById(100, function ($imports): void {
                    foreach ($imports as $import) {
                        $totalCost = DB::table('pomec_records')
                            ->where('pomec_import_id', $import->id)
                            ->sum('cost');

                        DB::table('pomec_imports')
                            ->where('id', $import->id)
                            ->update([
                                'total_cost' => round((float) $totalCost, 2),
                                'updated_at' => now(),
                            ]);
                    }
                });
        }
    }

    public function down(): void
    {
        // Data backfill tidak dihapus mundur agar biaya yang mungkin sudah diedit manual tetap aman.
    }
};
