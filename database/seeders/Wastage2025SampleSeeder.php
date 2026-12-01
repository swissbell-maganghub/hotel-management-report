<?php

// [WASTAGE-REPORT] Seeder data dummy Food Waste penuh tahun 2025 (Januari - Desember 2025)
namespace Database\Seeders;

use App\Models\User;
use App\Models\WastageRecord;
use App\Models\WastageReport;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Data CONTOH Food Waste (Wastage Report) tahun 2025 (Januari - Desember 2025, 365 hari).
 * Mengikuti pola incremental: otomatis melewati tanggal yang sudah ada di database agar bebas duplikat.
 * Jalankan: php artisan db:seed --class=Wastage2025SampleSeeder
 */
class Wastage2025SampleSeeder extends Seeder
{
    private const REPLACEABLE = [
        'sample-wastage-2025-01',
        'sample-wastage-2025-02',
        'sample-wastage-2025-03',
        'sample-wastage-2025-04',
        'sample-wastage-2025-05',
        'sample-wastage-2025-06',
        'sample-wastage-2025-07',
        'sample-wastage-2025-08',
        'sample-wastage-2025-09',
        'sample-wastage-2025-10',
        'sample-wastage-2025-11',
        'sample-wastage-2025-12',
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
            // Hapus batch contoh 2025 lama agar seeder bersifat idempotent tanpa menyentuh data 2026
            WastageReport::whereIn('file_hash_sha256', array_map(fn (string $k) => hash('sha256', $k), self::REPLACEABLE))
                ->get()
                ->each(function (WastageReport $report): void {
                    $report->records()->delete();
                    $report->delete();
                });

            $months = [
                '2025-01' => [
                    'slug' => 'januari',
                    'label' => 'Januari',
                    'efficiency' => 1.12,
                    'events' => [
                        '2025-01-01' => 'New Year Gala Dinner',
                        '2025-01-18' => 'Corporate Kickoff Summit',
                        '2025-01-29' => 'Lunar New Year Family Buffet',
                    ],
                ],
                '2025-02' => [
                    'slug' => 'februari',
                    'label' => 'Februari',
                    'efficiency' => 0.95,
                    'events' => [
                        '2025-02-14' => 'Romantic Dinner & Gravity Lounge',
                        '2025-02-22' => 'Regional Medical Seminar',
                    ],
                ],
                '2025-03' => [
                    'slug' => 'maret',
                    'label' => 'Maret',
                    'efficiency' => 1.10,
                    'events' => [
                        '2025-03-08' => 'Ramadan Iftar Buffet Opening',
                        '2025-03-21' => 'Corporate Buka Puasa Ballroom',
                        '2025-03-31' => 'Eid Al-Fitr Family Feast',
                    ],
                ],
                '2025-04' => [
                    'slug' => 'april',
                    'label' => 'April',
                    'efficiency' => 1.08,
                    'events' => [
                        '2025-04-02' => 'Lebaran Halal Bi Halal Banquet',
                        '2025-04-19' => 'Wedding Banquet Ballroom',
                    ],
                ],
                '2025-05' => [
                    'slug' => 'mei',
                    'label' => 'Mei',
                    'efficiency' => 0.96,
                    'events' => [
                        '2025-05-10' => 'Government Workshop Luncheon',
                        '2025-05-24' => 'Hospitality Forum Dinner',
                    ],
                ],
                '2025-06' => [
                    'slug' => 'juni',
                    'label' => 'Juni',
                    'efficiency' => 1.14,
                    'events' => [
                        '2025-06-07' => 'Eid Al-Adha Weekend Brunch',
                        '2025-06-20' => 'School Holiday Family Staycation',
                        '2025-06-28' => 'Grand Wedding Reception',
                    ],
                ],
                '2025-07' => [
                    'slug' => 'juli',
                    'label' => 'Juli',
                    'efficiency' => 1.15,
                    'events' => [
                        '2025-07-05' => 'Peak Holiday Buffet Surge',
                        '2025-07-17' => 'National Banking Conference',
                        '2025-07-26' => 'Makassar Waterfront Culinary Expo',
                    ],
                ],
                '2025-08' => [
                    'slug' => 'agustus',
                    'label' => 'Agustus',
                    'efficiency' => 1.09,
                    'events' => [
                        '2025-08-17' => 'Independence Day Gala Dinner',
                        '2025-08-29' => 'Government Gala Banquet',
                    ],
                ],
                '2025-09' => [
                    'slug' => 'september',
                    'label' => 'September',
                    'efficiency' => 0.98,
                    'events' => [
                        '2025-09-12' => 'Corporate Conference',
                        '2025-09-27' => 'Wedding Banquet Ballroom',
                    ],
                ],
                '2025-10' => [
                    'slug' => 'oktober',
                    'label' => 'Oktober',
                    'efficiency' => 0.94,
                    'events' => [
                        '2025-10-11' => 'Regional Trade Symposium',
                        '2025-10-25' => 'Annual Alumni Gala',
                    ],
                ],
                '2025-11' => [
                    'slug' => 'november',
                    'label' => 'November',
                    'efficiency' => 1.07,
                    'events' => [
                        '2025-11-08' => 'Makassar Anniversary Reception',
                        '2025-11-22' => 'Year-End Corporate Planning Summit',
                    ],
                ],
                '2025-12' => [
                    'slug' => 'desember',
                    'label' => 'Desember',
                    'efficiency' => 1.18,
                    'events' => [
                        '2025-12-13' => 'Corporate Year-End Gala Dinner',
                        '2025-12-25' => 'Christmas Festive Buffet',
                        '2025-12-31' => 'New Year Eve Countdown Dinner',
                    ],
                ],
            ];

            $runningYtdKg = 0.0;
            $runningYtdCover = 0;

            foreach ($months as $periodMonth => $cfg) {
                $start = Carbon::createFromFormat('Y-m-d', "{$periodMonth}-01");
                $daysInMonth = $start->daysInMonth;
                $monthNumber = $start->format('m');
                $code = "WST-2025{$monthNumber}-CONTOH";
                $filename = "CONTOH_wastage_2025_{$monthNumber}_{$cfg['slug']}_dummy.xlsx";
                $hashKey = "sample-wastage-{$periodMonth}";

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
                    $coverBase = $isWeekend ? 660 : 515;
                    if ($cfg['efficiency'] >= 1.10) {
                        $coverBase += 45;
                    }
                    if ($eventNote !== null) {
                        $coverBase += 160;
                    }
                    $covers = $coverBase + ($seed % 95);

                    $volBoost = ($isWeekend ? 1.14 : 1.0) * ($eventNote !== null ? 1.18 : 1.0) * $cfg['efficiency'];
                    $jitter = fn (string $k, float $base): float => round(
                        $base * $volBoost * (0.85 + (crc32("{$k}|{$date}") % 31) / 100),
                        1
                    );

                    $bLunch = $jitter('lunch', 1.45);
                    $bDinner = $jitter('dinner', 1.65);
                    $bGravity = $jitter('gravity', 0.85);
                    $pButcher = $jitter('butcher', 1.15);
                    $pMain = $jitter('main', 5.30);
                    $pPastry = $jitter('pastry', 4.90);
                    $pCold = $jitter('cold', 2.25);
                    $plate = $jitter('plate', 2.45);
                    $breakfast = $jitter('breakfast', 4.00);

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
                    'report_code' => $code,
                    'period_month' => $periodMonth,
                    'total_wastage_kg' => $sumKg,
                    'total_cover' => $sumCovers,
                    'kg_per_cover' => $avgRatio,
                    'ytd_kg' => $lastRow['ytd_kg'],
                    'ytd_cover' => $lastRow['ytd_cover'],
                    'original_filename' => $filename,
                    'file_hash_sha256' => hash('sha256', $hashKey),
                    'source_type' => 'excel_import',
                    'imported_by' => $importerId,
                    'imported_at' => $start->copy()->endOfMonth()->setTime(18, 0),
                    'notes' => "Data dummy Food Waste bulan {$cfg['label']} 2025",
                ]);

                $report->records()->createMany($rows);
                $this->command?->info("{$periodMonth}: " . count($rows) . " hari dummy Wastage dibuat ({$sumKg} KG, {$sumCovers} covers).");
            }
        });
    }
}
