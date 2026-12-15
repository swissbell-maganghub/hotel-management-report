<?php

use App\Enums\PowerProReportType;
use App\Models\ReportMetric;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Master Metrik: satu baris per metrik tiap jenis laporan (nama, kelompok, satuan, penanda utama).
     * Terisi otomatis saat unggah; data yang sudah ada didaftarkan di sini.
     */
    public function up(): void
    {
        Schema::create('report_metrics', function (Blueprint $table) {
            $table->id();
            $table->string('report_type', 20);
            $table->string('metric_key', 120);
            $table->string('label', 150);
            $table->string('section', 100)->default('');
            $table->string('unit', 10)->default('number');
            $table->boolean('is_featured')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['report_type', 'metric_key']);
        });

        foreach (PowerProReportType::cases() as $type) {
            ReportMetric::register($type, DB::table('powerpro_daily_metrics')
                ->where('report_type', $type->value)
                ->orderByDesc('report_date')
                ->orderBy('sort_order')
                ->get()
                ->map(fn (object $row): array => (array) $row));
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('report_metrics');
    }
};
