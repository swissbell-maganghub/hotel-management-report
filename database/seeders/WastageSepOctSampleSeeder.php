<?php

namespace Database\Seeders;

use App\Models\User;
use App\Models\WastageRecord;
use App\Models\WastageReport;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Data CONTOH Food Waste (Wastage Report) bulan September & Oktober 2026.
 * Mengikuti pola incremental: otomatis melewati tanggal yang sudah ada di database agar bebas duplikat.
 * Jalankan: php artisan db:seed --class=WastageSepOctSampleSeeder
 */
class WastageSepOctSampleSeeder extends Seeder
{
    private const REPLACEABLE = [
        'sample-wastage-2026-09',
        'sample-wastage-2026-10',
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new \RuntimeException('Data contoh tidak boleh dibuat di server produksi.');
        }

        $importerId = User::whereIn('email', ['staff.fnb@swissbel.local', 'hod.fnb@swissbel.local', 'it.admin@swissbel.local'])
            ->orderByRaw("CASE email WHEN 'staff.fnb@swissbel.local' THEN 1 WHEN 'hod.fnb@swissbel.local' THEN 2 ELSE 3 END")
            ->value('id')
            ?? User::query()->value('id');

        if (! $importerId) {
            $this->command?->warn('Tidak ada user di database. Jalankan CoreSystemSeeder terlebih dahulu.');

            return;
        }

        DB::transaction(function () use ($importerId): void {
            // Hapus batch contoh lama agar seeder bersifat idempotent
            WastageReport::whereIn('file_hash_sha256', array_map(fn (string $k) => hash('sha256', $k), self::REPLACEABLE))
                ->get()
                ->each(function (WastageReport $report): void {
                    $report->records()->delete();
                    $report->delete();
                });

            $months = [
                '2026-09' => [
                    'code' => 'WST-202609-CONTOH',
                    'filename' => 'CONTOH_wastage_september_2026_dummy.xlsx',
                    'hash_key' => 'sample-wastage-2026-09',
                    'efficiency' => 1.00,
                    'events' => [
                        '2026-09-06' => 'Wedding Banquet Ballroom',
                        '2026-09-18' => 'Government Gala Dinner',
                        '2026-09-25' => 'Corporate Conference',
                    ],
                    'notes' => 'Data dummy Food Waste bulan September 2026',
                ],
                '2026-10' => [
                    'code' => 'WST-202610-CONTOH',
                    'filename' => 'CONTOH_wastage_oktober_2026_dummy.xlsx',
                    'hash_key' => 'sample-wastage-2026-10',
                    'efficiency' => 0.88, // ~12% lebih hemat untuk menunjukkan progres pengurangan waste
                    'events' => [
                        '2026-10-10' => 'Wedding Reception Ballroom',
                        '2026-10-21' => 'Regional Summit Banquet',
                        '2026-10-28' => 'Annual Corporate Dinner',
                    ],
                    'notes' => 'Data dummy Food Waste bulan Oktober 2026',
                ],
            ];

            $runningYtdKg = 0.0;
            $runningYtdCover = 0;

            foreach ($months as $periodMonth => $cfg) {
                $start = Carbon::createFromFormat('Y-m-d', "{$periodMonth}-01");
                $daysInMonth = $start->daysInMonth;

                $existingDates = WastageRecord::whereBetween('record_date', [
                    $start->format('Y-m-d'),
                    $start->copy()->endOfMonth()->format('Y-m-d'),
                ])
                    ->pluck('record_date')
                    ->map(fn ($d) => Carbon::parse($d)->format('Y-m-d'))
                    ->flip()
                    ->all();

                $rows = [];
                for ($day = 1; $day <= $daysInMonth; $day++) {
                    $date = sprintf('%s-%02d', $periodMonth, $day);
                    if (isset($existingDates[$date])) {
                        continue;
                    }

                    $carbonDate = Carbon::parse($date);
                    $isWeekend = $carbonDate->isWeekend();
                    $eventNote = $cfg['events'][$date] ?? null;

                    $seed = crc32("wastage|{$date}");
                    $coverBase = $isWeekend ? 690 : 540;
                    if ($eventNote !== null) {
                        $coverBase += 155;
                    }
                    $covers = $coverBase + ($seed % 95);

                    $volBoost = ($isWeekend ? 1.15 : 1.0) * ($eventNote !== null ? 1.18 : 1.0) * $cfg['efficiency'];
                    $jitter = fn (string $k, float $base): float => round(
                        $base * $volBoost * (0.85 + (crc32("{$k}|{$date}") % 31) / 100),
                        1
                    );

                    $bLunch = $jitter('lunch', 1.4);
                    $bDinner = $jitter('dinner', 1.6);
                    $bGravity = $jitter('gravity', 0.8);
                    $pButcher = $jitter('butcher', 1.1);
                    $pMain = $jitter('main', 5.2);
                    $pPastry = $jitter('pastry', 4.8);
                    $pCold = $jitter('cold', 2.2);
                    $plate = $jitter('plate', 2.4);
                    $breakfast = $jitter('breakfast', 3.9);

                    $totalKg = round(
                        $bLunch + $bDinner + $bGravity + $pButcher + $pMain + $pPastry + $pCold + $plate + $breakfast,
                        2
                    );
                    $kgPerCover = $covers > 0 ? round($totalKg / $covers, 4) : 0.0;

                    $runningYtdKg = round($runningYtdKg + $totalKg, 2);
                    $runningYtdCover += $covers;

                    $rows[] = [
                        'record_date' => $date,
                        'buffet_lunch' => $bLunch,
                        'buffet_dinner' => $bDinner,
                        'buffet_gravity' => $bGravity,
                        'prep_butcher' => $pButcher,
                        'prep_main_kitchen' => $pMain,
                        'prep_pastry' => $pPastry,
                        'prep_cold_kitchen' => $pCold,
                        'plate_waste' => $plate,
                        'breakfast_cafe' => $breakfast,
                        'total_kg' => $totalKg,
                        'covers' => $covers,
                        'ytd_kg' => $runningYtdKg,
                        'ytd_cover' => $runningYtdCover,
                        'kg_per_cover' => $kgPerCover,
                        'notes' => $eventNote,
                    ];
                }

                if (empty($rows)) {
                    $this->command?->warn("{$periodMonth}: seluruh tanggal sudah terisi, dilewati.");

                    continue;
                }

                $sumKg = round((float) collect($rows)->sum('total_kg'), 2);
                $sumCovers = (int) collect($rows)->sum('covers');
                $avgRatio = $sumCovers > 0 ? round($sumKg / $sumCovers, 4) : 0.0;
                $lastRow = end($rows);

                $report = WastageReport::create([
                    'report_code' => $cfg['code'],
                    'period_month' => $periodMonth,
                    'total_wastage_kg' => $sumKg,
                    'total_cover' => $sumCovers,
                    'kg_per_cover' => $avgRatio,
                    'ytd_kg' => $lastRow['ytd_kg'],
                    'ytd_cover' => $lastRow['ytd_cover'],
                    'original_filename' => $cfg['filename'],
                    'file_hash_sha256' => hash('sha256', $cfg['hash_key']),
                    'source_type' => 'excel_import',
                    'imported_by' => $importerId,
                    'imported_at' => now(),
                    'notes' => $cfg['notes'],
                ]);

                $report->records()->createMany($rows);
                $this->command?->info("{$periodMonth}: " . count($rows) . " hari dummy Wastage dibuat ({$sumKg} KG, {$sumCovers} covers).");
            }
        });
    }
}
