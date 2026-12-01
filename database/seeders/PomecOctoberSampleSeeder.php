<?php

namespace Database\Seeders;

use App\Models\PomecImport;
use App\Models\PomecRecord;
use App\Models\User;
use App\Services\PomecExcelService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Data CONTOH POMEC Oktober 2026 untuk keempat utilitas (Listrik, Air, Gas LPG, Solar Genset).
 * Jalankan: php artisan db:seed --class=PomecOctoberSampleSeeder
 */
class PomecOctoberSampleSeeder extends Seeder
{
    private const REPLACEABLE = [
        'sample-electricity-2026-10',
        'sample-water-2026-10',
        'sample-gas-2026-10',
        'sample-solar-2026-10',
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new \RuntimeException('Data contoh tidak boleh dibuat di server produksi.');
        }

        $uploaderId = User::whereIn('email', ['staff.eng@swissbel.local', 'hod.eng@swissbel.local', 'it.admin@swissbel.local'])
            ->orderByRaw("CASE email WHEN 'staff.eng@swissbel.local' THEN 1 WHEN 'hod.eng@swissbel.local' THEN 2 ELSE 3 END")
            ->value('id')
            ?? User::query()->value('id');

        if (! $uploaderId) {
            $this->command?->warn('Tidak ada user di database. Jalankan CoreSystemSeeder terlebih dahulu.');

            return;
        }

        $payloads = [
            'electricity' => $this->buildElectricityRows(),
            'water' => $this->buildWaterRows(),
            'gas' => $this->buildGasRows(),
            'solar' => $this->buildSolarRows(),
        ];

        DB::transaction(function () use ($payloads, $uploaderId): void {
            PomecImport::whereIn('file_hash_sha256', array_map(fn (string $key) => hash('sha256', $key), self::REPLACEABLE))
                ->get()
                ->each(function (PomecImport $import): void {
                    $import->report?->delete();
                    $import->records()->delete();
                    $import->delete();
                });

            foreach ($payloads as $type => $rows) {
                $hasRealData = PomecRecord::where('utility_type', $type)
                    ->whereDate('reading_date', '>=', '2026-10-01')
                    ->whereDate('reading_date', '<=', '2026-10-31')
                    ->exists();

                if ($hasRealData) {
                    $this->command?->warn("{$type}: sudah ada data Oktober 2026 non-contoh, dilewati.");

                    continue;
                }

                $meta = PomecRecord::TYPES[$type];
                $import = PomecImport::create([
                    'batch_code' => "POMEC-{$meta['prefix']}-202610-CONTOH",
                    'utility_type' => $type,
                    'period_month' => '2026-10',
                    'original_filename' => "CONTOH_{$type}_oktober_2026_dummy.xlsx",
                    'file_hash_sha256' => hash('sha256', "sample-{$type}-2026-10"),
                    'total_rows' => count($rows),
                    'total_usage' => round(collect($rows)->sum('total_usage'), 2),
                    'total_cost' => $meta['cost'] ? round(collect($rows)->sum('cost'), 2) : null,
                    'status' => 'committed',
                    'uploaded_by' => $uploaderId,
                    'committed_at' => now(),
                ]);

                $import->records()->createMany($rows);
                $this->command?->info("{$type}: " . count($rows) . ' baris dummy Oktober 2026 dibuat.');
            }
        });

        app(PomecExcelService::class)->syncReports();
    }

    private function buildElectricityRows(): array
    {
        $rows = [];
        for ($day = 1; $day <= 31; $day++) {
            $date = sprintf('2026-10-%02d', $day);
            $isWeekend = Carbon::parse($date)->isWeekend();
            $boost = $isWeekend ? 1.12 : 1.0;

            foreach ([
                ['meter' => 'PLN Gedung', 'lwbp_base' => 1760, 'wbp_base' => 455],
                ['meter' => 'PLN Laundry', 'lwbp_base' => 265, 'wbp_base' => 68],
            ] as $cfg) {
                $jitter = 0.92 + (crc32("{$cfg['meter']}|{$date}") % 17) / 100;
                $lwbp = round($cfg['lwbp_base'] * $boost * $jitter, 2);
                $wbp = round($cfg['wbp_base'] * $boost * $jitter, 2);
                $usage = round($lwbp + $wbp, 2);
                $cost = round(($lwbp * 1035) + ($wbp * 1550), 2);

                $rows[] = [
                    'utility_type' => 'electricity',
                    'reading_date' => $date,
                    'meter_name' => $cfg['meter'],
                    'lwbp_value' => $lwbp,
                    'wbp_value' => $wbp,
                    'water_m3' => null,
                    'total_usage' => $usage,
                    'cost' => $cost,
                    'transaction_hash' => hash('sha256', "electricity|{$date}|{$cfg['meter']}"),
                    'notes' => $isWeekend ? 'Weekend occupancy tinggi (dummy)' : 'Operasi normal (dummy)',
                ];
            }
        }

        return $rows;
    }

    private function buildWaterRows(): array
    {
        $rows = [];
        $tankDays = [4 => 16.0, 10 => 24.0, 17 => 16.0, 24 => 24.0, 30 => 16.0];

        for ($day = 1; $day <= 31; $day++) {
            $date = sprintf('2026-10-%02d', $day);
            $isWeekend = Carbon::parse($date)->isWeekend();
            $boost = $isWeekend ? 1.14 : 1.0;

            foreach ([
                ['meter' => 'PDAM Gedung', 'base' => 78],
                ['meter' => 'PDAM Laundry', 'base' => 23],
            ] as $cfg) {
                $jitter = 0.90 + (crc32("{$cfg['meter']}|{$date}") % 21) / 100;
                $usage = round($cfg['base'] * $boost * $jitter, 2);
                $cost = round($usage * 14500, 2);

                $rows[] = [
                    'utility_type' => 'water',
                    'reading_date' => $date,
                    'meter_name' => $cfg['meter'],
                    'lwbp_value' => null,
                    'wbp_value' => null,
                    'water_m3' => $usage,
                    'total_usage' => $usage,
                    'cost' => $cost,
                    'transaction_hash' => hash('sha256', "water|{$date}|{$cfg['meter']}"),
                    'notes' => $isWeekend ? 'Okupansi akhir pekan (dummy)' : 'Operasi normal (dummy)',
                ];
            }

            if (isset($tankDays[$day])) {
                $tankUsage = $tankDays[$day];
                $rows[] = [
                    'utility_type' => 'water',
                    'reading_date' => $date,
                    'meter_name' => 'Air Tangki',
                    'lwbp_value' => null,
                    'wbp_value' => null,
                    'water_m3' => $tankUsage,
                    'total_usage' => $tankUsage,
                    'cost' => round($tankUsage * 18500, 2),
                    'transaction_hash' => hash('sha256', "water|{$date}|Air Tangki"),
                    'notes' => 'Pengisian tangki cadangan (dummy)',
                ];
            }
        }

        return $rows;
    }

    private function buildGasRows(): array
    {
        $rows = [];
        for ($day = 1; $day <= 31; $day++) {
            $date = sprintf('2026-10-%02d', $day);
            $isWeekend = Carbon::parse($date)->isWeekend();
            $cylinders = $isWeekend
                ? (3 + (crc32("gas|{$date}") % 3))
                : (2 + (crc32("gas|{$date}") % 2));

            $rows[] = [
                'utility_type' => 'gas',
                'reading_date' => $date,
                'meter_name' => 'Gas LPG Dapur',
                'lwbp_value' => null,
                'wbp_value' => null,
                'water_m3' => null,
                'total_usage' => (float) $cylinders,
                'cost' => null,
                'transaction_hash' => hash('sha256', "gas|{$date}|Gas LPG Dapur"),
                'notes' => $isWeekend ? 'Shift kitchen + event banquet (dummy)' : 'Shift kitchen reguler (dummy)',
            ];
        }

        return $rows;
    }

    private function buildSolarRows(): array
    {
        $rows = [];
        $stock = 3200.0;
        $runDays = [3 => 45.0, 10 => 110.0, 17 => 40.0, 24 => 95.0, 31 => 42.0];

        for ($day = 1; $day <= 31; $day++) {
            $date = sprintf('2026-10-%02d', $day);
            if ($day === 18) {
                $stock += 500.0; // Refill tangki solar
            }
            $usage = $runDays[$day] ?? 0.0;
            $stock = max(0.0, $stock - $usage);

            $remark = match (true) {
                $usage >= 90 => 'Backup pemadaman PLN + test beban',
                $usage > 0 => 'Pemanasan rutin genset mingguan',
                $day === 18 => 'Refill stok tangki +500 L',
                default => 'Standby normal',
            };

            $rows[] = [
                'utility_type' => 'solar',
                'reading_date' => $date,
                'meter_name' => 'Solar Genset',
                'lwbp_value' => null,
                'wbp_value' => null,
                'water_m3' => null,
                'total_usage' => $usage,
                'cost' => null,
                'transaction_hash' => hash('sha256', "solar|{$date}|Solar Genset"),
                'notes' => "Stok {$stock} L; {$remark} (dummy)",
            ];
        }

        return $rows;
    }
}
