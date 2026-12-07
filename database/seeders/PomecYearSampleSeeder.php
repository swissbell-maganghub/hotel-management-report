<?php

namespace Database\Seeders;

use App\Models\DepartmentReport;
use App\Models\PomecImport;
use App\Models\PomecRecord;
use App\Models\ReportHistory;
use App\Models\User;
use App\Services\PomecExcelService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Data CONTOH POMEC Januari–September dan Desember 2026, supaya grafik bulanan dan tab Perbandingan punya setahun penuh
 * (Oktober dari file asli, November dari PomecNovemberSampleSeeder).
 * Pola harian ditiru dari data Oktober (hasil impor file asli), lalu diberi faktor musim per bulan dan variasi harian.
 * Bulan yang sudah lewat (termasuk impor asli yang masih menunggu) disetujui HOD lalu GM, jadi ikut tampil di dashboard GM.
 * Bulan yang belum lewat (Desember, untuk demo) tetap Menunggu HOD.
 * Tidak dipanggil DatabaseSeeder. Jalankan: php artisan db:seed --class=PomecYearSampleSeeder
 * Utilitas yang sudah punya data asli di suatu bulan dilewati, dan seeder ini aman dijalankan berulang.
 */
class PomecYearSampleSeeder extends Seeder
{
    // Faktor musim Makassar: musim hujan (Des–Mar) lebih sejuk, kemarau (Jul–Okt) AC bekerja lebih keras;
    // genset lebih sering menyala saat musim hujan (listrik PLN lebih sering padam).
    private const SEASON = [
        // Desember: musim hujan sekaligus musim liburan (okupansi tinggi): air & gas dapur naik, genset sering menyala.
        'electricity' => [1 => 0.95, 0.90, 0.92, 0.95, 0.98, 1.02, 1.06, 1.08, 1.05, 12 => 1.00],
        'water' => [1 => 1.00, 0.93, 0.95, 0.97, 0.99, 1.03, 1.07, 1.05, 1.01, 12 => 1.08],
        'gas' => [1 => 1.00, 0.90, 0.95, 0.95, 1.00, 1.05, 1.10, 1.00, 0.95, 12 => 1.15],
        'solar' => [1 => 1.20, 1.25, 1.15, 0.95, 0.85, 0.80, 0.85, 0.90, 0.95, 12 => 1.20],
    ];

    // Dicatat per kiriman atau per ganti tabung (angka bulat), jadi pola harian disalin apa adanya.
    private const AS_IS = ['Air Tangki', 'Gas LPG Dapur'];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new \RuntimeException('Data contoh tidak boleh dibuat di server produksi.');
        }

        $source = PomecRecord::with('import')
            ->whereDate('reading_date', '>=', '2026-10-01')
            ->whereDate('reading_date', '<=', '2026-10-31')
            ->whereHas('import', fn ($q) => $q->where('original_filename', 'not like', 'CONTOH%'))
            ->orderBy('reading_date')
            ->get();

        if ($source->isEmpty()) {
            $this->command?->warn('Belum ada data Oktober 2026. Impor dulu file Oktober di tab POMEC.');

            return;
        }

        $hod = User::where('role', User::ROLE_HOD)->whereHas('department', fn ($q) => $q->where('code', 'ENG'))->first();
        $gm = User::where('role', User::ROLE_GM)->first();
        $created = [];

        DB::transaction(function () use ($source, &$created): void {
            foreach (array_keys(self::SEASON['electricity']) as $month) {
                $period = sprintf('2026-%02d', $month);
                $days = Carbon::parse("{$period}-01")->daysInMonth;

                foreach ($source->groupBy('utility_type') as $type => $records) {
                    // Contoh lama dari seeder ini diganti; data asli (bukan contoh) tidak disentuh.
                    $key = hash('sha256', "sample-{$type}-{$period}");
                    PomecImport::where('file_hash_sha256', $key)->get()->each(function (PomecImport $import): void {
                        $import->report?->histories()->delete();
                        $import->report?->delete();
                        $import->records()->delete();
                        $import->delete();
                    });
                    $hasRealData = PomecRecord::where('utility_type', $type)
                        ->whereDate('reading_date', '>=', "{$period}-01")
                        ->whereDate('reading_date', '<=', "{$period}-{$days}")
                        ->exists();
                    if ($hasRealData) {
                        $this->command?->warn("{$type} {$period}: sudah ada data, dilewati.");

                        continue;
                    }

                    $rows = $records
                        ->filter(fn (PomecRecord $record) => (int) $record->reading_date->format('d') <= $days)
                        ->map(fn (PomecRecord $record) => $this->toMonth($record, $period, self::SEASON[$type][$month]))
                        ->values();
                    if ($rows->isEmpty()) {
                        continue;
                    }
                    // Bulan yang belum selesai (demo) dicatat diunggah hari ini, bukan di masa depan.
                    $committedAt = Carbon::parse("{$period}-{$days} 10:00", 'Asia/Makassar')->addDay()->min(now());
                    $import = PomecImport::create([
                        'batch_code' => 'POMEC-'.PomecRecord::TYPES[$type]['prefix'].'-'.str_replace('-', '', $period).'-CONTOH',
                        'utility_type' => $type,
                        'period_month' => $period,
                        'original_filename' => "CONTOH {$type} ".Carbon::parse("{$period}-01")->locale('id')->translatedFormat('F Y').' (seeder)',
                        'file_hash_sha256' => $key,
                        'total_rows' => $rows->count(),
                        'total_usage' => round($rows->sum('total_usage'), 2),
                        'total_cost' => PomecRecord::TYPES[$type]['cost'] ? round($rows->sum('cost'), 2) : null,
                        'ppj_rate' => $records->first()->import->ppj_rate,
                        'status' => 'committed',
                        'uploaded_by' => $records->first()->import->uploaded_by,
                        'committed_at' => $committedAt,
                    ]);
                    $import->records()->createMany($rows->all());
                    $created[] = $import->id;
                }
            }
        });

        // Laporan HOD untuk tiap batch baru, lalu ditandai sudah disetujui (bulan-bulan ini sudah lewat).
        app(PomecExcelService::class)->syncReports();
        // Hanya bulan yang sudah lewat yang disetujui; bulan berjalan/masa depan tetap Menunggu HOD.
        // Termasuk laporan POMEC lain dari bulan lalu yang masih menunggu (mis. impor Oktober asli,
        // contoh November), supaya dashboard GM (hanya data final) punya data sampai bulan lalu.
        DepartmentReport::whereNotNull('pomec_import_id')
            ->where(fn ($q) => $q->whereIn('pomec_import_id', $created)
                ->orWhereIn('status', [DepartmentReport::STATUS_SUBMITTED, DepartmentReport::STATUS_IN_REVIEW]))
            ->with('pomecImport')->get()
            ->filter(fn (DepartmentReport $report) => Carbon::parse("{$report->pomecImport->period_month}-01")->endOfMonth()->isPast())
            ->each(function (DepartmentReport $report) use ($hod, $gm): void {
                // Alur lengkap: disetujui HOD sehari setelah dikirim, lalu disetujui GM (final) sehari kemudian.
                $submitted = $report->pomecImport->committed_at;
                $reviewed = $submitted->copy()->addDay();
                $approved = $reviewed->copy()->addDay();
                $report->update([
                    'status' => DepartmentReport::STATUS_APPROVED,
                    'submitted_at' => $submitted,
                    'reviewed_by' => $hod?->id,
                    'reviewed_at' => $reviewed,
                    'review_note' => 'Data contoh (seeder): disetujui otomatis.',
                    'approved_by' => $gm?->id,
                    'approved_at' => $approved,
                ]);
                ReportHistory::create([
                    'department_report_id' => $report->id,
                    'user_id' => $gm?->id ?? $report->created_by,
                    'from_status' => DepartmentReport::STATUS_REVIEWED,
                    'to_status' => DepartmentReport::STATUS_APPROVED,
                    'action' => 'approved',
                    'note' => 'Data contoh (seeder): disetujui GM otomatis.',
                    'created_at' => $approved,
                ]);
                ReportHistory::create([
                    'department_report_id' => $report->id,
                    'user_id' => $hod?->id ?? $report->created_by,
                    'from_status' => DepartmentReport::STATUS_SUBMITTED,
                    'to_status' => DepartmentReport::STATUS_REVIEWED,
                    'action' => 'reviewed',
                    'note' => 'Data contoh (seeder): disetujui otomatis.',
                    'created_at' => $reviewed,
                ]);
            });

        $this->command?->info(count($created).' batch contoh 2026 dibuat (bulan yang sudah lewat langsung disetujui).');
    }

    private function toMonth(PomecRecord $record, string $period, float $season): array
    {
        $date = $period.$record->reading_date->format('-d');
        // Faktor musim x variasi harian 0,92–1,08 yang selalu sama untuk meter dan tanggal yang sama.
        $factor = in_array($record->meter_name, self::AS_IS, true)
            ? 1
            : $season * (0.92 + (crc32("{$record->meter_name}|{$date}") % 17) / 100);
        $scale = fn ($value) => $value === null ? null : round($value * $factor, 2);
        $lwbp = $scale($record->lwbp_value);
        $wbp = $scale($record->wbp_value);
        $usage = $lwbp === null ? $scale($record->total_usage) : round($lwbp + $wbp, 2);

        return [
            'utility_type' => $record->utility_type,
            'reading_date' => $date,
            'meter_name' => $record->meter_name,
            'lwbp_value' => $lwbp,
            'wbp_value' => $wbp,
            'water_m3' => $record->utility_type === 'water' ? $usage : null,
            'total_usage' => $usage,
            'cost' => $record->cost !== null
                ? $scale($record->cost)
                : ($usage !== null ? PomecRecord::defaultCostFor($record->utility_type, (float) $usage) : null),
            'lwbp_cost' => $scale($record->lwbp_cost),
            'wbp_cost' => $scale($record->wbp_cost),
            // Sama dengan rumus impor, jadi tanggal yang sama tidak bisa terhitung dua kali.
            'transaction_hash' => hash('sha256', "{$record->utility_type}|{$date}|{$record->meter_name}"),
            'notes' => 'Data contoh (seeder)',
            ...$record->only(PomecRecord::GAS_STOCK),
        ];
    }
}
