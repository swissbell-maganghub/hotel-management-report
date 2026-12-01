<?php

// [WASTAGE-REPORT] NEW FILE: Seeder data dummy Food Waste tahun 2026 sampai tanggal berjalan saat ini
namespace Database\Seeders;

use App\Models\User;
use App\Models\WastageRecord;
use App\Models\WastageReport;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Data CONTOH Food Waste (Wastage Report) tahun 2026 mulai 1 Januari 2026 s.d. tanggal hari ini.
 * Mengikuti pola incremental: melewati tanggal yang sudah terisi dan menjaga akumulasi YTD tetap kronologis.
 * Jalankan: php artisan db:seed --class=Wastage2026SampleSeeder
 */
class Wastage2026SampleSeeder extends Seeder
{
    private const REPLACEABLE = [
        'sample-wastage-2026-01',
        'sample-wastage-2026-02',
        'sample-wastage-2026-03',
        'sample-wastage-2026-04',
        'sample-wastage-2026-05',
        'sample-wastage-2026-06',
        'sample-wastage-2026-07',
        'sample-wastage-2026-08',
        'sample-wastage-2026-09',
        'sample-wastage-2026-10',
        'sample-wastage-2026-11',
        'sample-wastage-2026-12',
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new \RuntimeException('Data contoh tidak boleh dibuat di server produksi.');
        }

        $nowMakassar = Carbon::now('Asia/Makassar');
        $today = $nowMakassar->copy()->startOfDay();
        $targetYear = 2026;

        if ($today->year < $targetYear) {
            $this->command?->warn("Tanggal saat ini ({$today->format('Y-m-d')}) masih sebelum tahun {$targetYear}. Seeder dilewati.");

            return;
        }

        $cutoffDate = $today->year > $targetYear
            ? Carbon::createFromFormat('Y-m-d', "{$targetYear}-12-31")->startOfDay()
            : $today;

        $importerId = User::whereIn('email', ['staff.fnb@swissbel.local', 'hod.fnb@swissbel.local', 'it.admin@swissbel.local'])
            ->orderByRaw("CASE email WHEN 'staff.fnb@swissbel.local' THEN 1 WHEN 'hod.fnb@swissbel.local' THEN 2 ELSE 3 END")
            ->value('id')
            ?? User::query()->value('id');

        if (! $importerId) {
            $this->command?->warn('Tidak ada user di database. Jalankan CoreSystemSeeder terlebih dahulu.');

            return;
        }

        DB::transaction(function () use ($importerId, $cutoffDate, $nowMakassar): void {
            // Hapus batch contoh 2026 lama (termasuk Sep & Okt sebelumnya) agar idempotent & bebas bentrok kode
            WastageReport::whereIn('file_hash_sha256', array_map(fn (string $k) => hash('sha256', $k), self::REPLACEABLE))
                ->get()
                ->each(function (WastageReport $report): void {
                    $report->records()->delete();
                    $report->delete();
                });

            $existingByDate = WastageRecord::whereBetween('record_date', ['2026-01-01', '2026-12-31'])
                ->get()
                ->groupBy(fn (WastageRecord $rec) => $rec->record_date?->format('Y-m-d'));

            // Faktor efisiensi 0.84 - 1.04 (~10% lebih hemat dibanding 2025) agar tren YoY terlihat realistis
            $months = [
                '2026-01' => [
                    'slug' => 'januari',
                    'label' => 'Januari',
                    'efficiency' => 1.00,
                    'events' => [
                        '2026-01-01' => 'New Year Day Brunch',
                        '2026-01-17' => 'Corporate Annual Kickoff',
                        '2026-01-30' => 'Waterfront Executive Dinner',
                    ],
                ],
                '2026-02' => [
                    'slug' => 'februari',
                    'label' => 'Februari',
                    'efficiency' => 0.86,
                    'events' => [
                        '2026-02-14' => 'Valentine Gravity Lounge Dinner',
                        '2026-02-17' => 'Lunar New Year Prosperity Buffet',
                    ],
                ],
                '2026-03' => [
                    'slug' => 'maret',
                    'label' => 'Maret',
                    'efficiency' => 0.99,
                    'events' => [
                        '2026-03-07' => 'Ramadan Iftar Ballroom Feast',
                        '2026-03-20' => 'Eid Al-Fitr Festive Banquet',
                    ],
                ],
                '2026-04' => [
                    'slug' => 'april',
                    'label' => 'April',
                    'efficiency' => 0.95,
                    'events' => [
                        '2026-04-04' => 'Halal Bi Halal Corporate Gathering',
                        '2026-04-18' => 'Wedding Reception Ballroom',
                    ],
                ],
                '2026-05' => [
                    'slug' => 'mei',
                    'label' => 'Mei',
                    'efficiency' => 0.88,
                    'events' => [
                        '2026-05-09' => 'Regional Government Workshop',
                        '2026-05-27' => 'Eid Al-Adha Family Luncheon',
                    ],
                ],
                '2026-06' => [
                    'slug' => 'juni',
                    'label' => 'Juni',
                    'efficiency' => 1.02,
                    'events' => [
                        '2026-06-13' => 'School Holiday Family Staycation',
                        '2026-06-27' => 'Grand Wedding Banquet',
                    ],
                ],
                '2026-07' => [
                    'slug' => 'juli',
                    'label' => 'Juli',
                    'efficiency' => 1.04,
                    'events' => [
                        '2026-07-04' => 'Peak Holiday Buffet Weekend',
                        '2026-07-18' => 'Sulawesi Trade & Tourism Summit',
                    ],
                ],
                '2026-08' => [
                    'slug' => 'agustus',
                    'label' => 'Agustus',
                    'efficiency' => 0.96,
                    'events' => [
                        '2026-08-17' => 'Independence Day Gala Dinner',
                        '2026-08-29' => 'Healthcare Association Banquet',
                    ],
                ],
                '2026-09' => [
                    'slug' => 'september',
                    'label' => 'September',
                    'efficiency' => 0.92,
                    'events' => [
                        '2026-09-06' => 'Wedding Banquet Ballroom',
                        '2026-09-18' => 'Government Gala Dinner',
                        '2026-09-25' => 'Corporate Conference',
                    ],
                ],
                '2026-10' => [
                    'slug' => 'oktober',
                    'label' => 'Oktober',
                    'efficiency' => 0.85,
                    'events' => [
                        '2026-10-10' => 'Wedding Reception Ballroom',
                        '2026-10-21' => 'Regional Summit Banquet',
                        '2026-10-28' => 'Annual Corporate Dinner',
                    ],
                ],
                '2026-11' => [
                    'slug' => 'november',
                    'label' => 'November',
                    'efficiency' => 0.94,
                    'events' => [
                        '2026-11-07' => 'Makassar Culinary Night',
                        '2026-11-21' => 'Year-End Budgeting Conference',
                    ],
                ],
                '2026-12' => [
                    'slug' => 'desember',
                    'label' => 'Desember',
                    'efficiency' => 1.03,
                    'events' => [
                        '2026-12-12' => 'Corporate Year-End Dinner',
                        '2026-12-25' => 'Christmas Festive Buffet',
                        '2026-12-31' => 'New Year Eve Countdown Gala',
                    ],
                ],
            ];

            $runningYtdKg = 0.0;
            $runningYtdCover = 0;

            foreach ($months as $periodMonth => $cfg) {
                $start = Carbon::createFromFormat('Y-m-d', "{$periodMonth}-01")->startOfDay();
                if ($start->gt($cutoffDate)) {
                    break;
                }

                $daysInMonth = $start->daysInMonth;
                $monthNumber = $start->format('m');
                $code = "WST-2026{$monthNumber}-CONTOH";
                $filename = "CONTOH_wastage_2026_{$monthNumber}_{$cfg['slug']}_dummy.xlsx";
                $hashKey = "sample-wastage-{$periodMonth}";

                $rows = [];
                $lastGeneratedDate = null;

                for ($day = 1; $day <= $daysInMonth; $day++) {
                    $date = sprintf('%s-%02d', $periodMonth, $day);
                    $carbonDate = Carbon::createFromFormat('Y-m-d', $date)->startOfDay();
                    if ($carbonDate->gt($cutoffDate)) {
                        break;
                    }

                    if ($existingByDate->has($date)) {
                        foreach ($existingByDate->get($date) as $existingRec) {
                            $runningYtdKg = round($runningYtdKg + (float) $existingRec->total_kg, 2);
                            $runningYtdCover += (int) $existingRec->covers;
                        }

                        continue;
                    }

                    $isWeekend = $carbonDate->isWeekend();
                    $eventNote = $cfg['events'][$date] ?? null;

                    $seed = crc32("wastage|{$date}");
                    $coverBase = $isWeekend ? 680 : 535;
                    if ($cfg['efficiency'] >= 1.00) {
                        $coverBase += 40;
                    }
                    if ($eventNote !== null) {
                        $coverBase += 155;
                    }
                    $covers = $coverBase + ($seed % 95);

                    $volBoost = ($isWeekend ? 1.14 : 1.0) * ($eventNote !== null ? 1.18 : 1.0) * $cfg['efficiency'];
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
                    $lastGeneratedDate = $carbonDate;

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
                    $this->command?->warn("{$periodMonth}: seluruh tanggal s/d {$cutoffDate->format('Y-m-d')} sudah terisi, dilewati.");

                    continue;
                }

                $sumKg = round((float) collect($rows)->sum('total_kg'), 2);
                $sumCovers = (int) collect($rows)->sum('covers');
                $avgRatio = $sumCovers > 0 ? round($sumKg / $sumCovers, 4) : 0.0;
                $lastRow = end($rows);

                $importedAt = $lastGeneratedDate->copy()->setTime(18, 0);
                if ($importedAt->gt($nowMakassar)) {
                    $importedAt = $nowMakassar->copy();
                }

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
                    'imported_at' => $importedAt,
                    'notes' => "Data dummy Food Waste bulan {$cfg['label']} 2026",
                ]);

                $report->records()->createMany($rows);
                $this->command?->info("{$periodMonth}: " . count($rows) . " hari dummy Wastage dibuat ({$sumKg} KG, {$sumCovers} covers).");
            }
        });
    }
}
