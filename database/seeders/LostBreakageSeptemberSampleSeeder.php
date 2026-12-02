<?php

// [LOST-BREAKAGE] Data contoh (dummy) pembanding Lost & Breakage bulan September 2026

namespace Database\Seeders;

use App\Models\Department;
use App\Models\DepartmentReport;
use App\Models\LostBreakageRecord;
use App\Models\LostBreakageReport;
use App\Models\ReportHistory;
use App\Models\User;
use App\Services\LostBreakageExcelService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Data CONTOH Lost & Breakage bulan September 2026 sebagai pembanding di halaman Lost & Breakage.
 * Idempotent: menjalankan ulang seeder akan mengganti batch dummy 2026-09 tanpa menyentuh data Oktober 2026.
 * Jalankan: php artisan db:seed --class=LostBreakageSeptemberSampleSeeder
 */
class LostBreakageSeptemberSampleSeeder extends Seeder
{
    private const HASH_KEY = 'sample-lost-breakage-2026-09';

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

        $hodId = User::where('email', 'hod.fnb@swissbel.local')->value('id') ?? $importerId;
        $gmId = User::where('email', 'gm@swissbel.local')->value('id') ?? $hodId;
        $fnbDeptId = (int) Department::where('code', 'FNB')->value('id');

        $templateId = app(LostBreakageExcelService::class)->reportTemplate()->id;
        $fileHash = hash('sha256', self::HASH_KEY);

        DB::transaction(function () use ($importerId, $hodId, $gmId, $fnbDeptId, $templateId, $fileHash): void {
            // Hapus batch contoh September 2026 sebelumnya agar seeder bersifat idempotent.
            LostBreakageReport::where('file_hash_sha256', $fileHash)
                ->with('departmentReport')
                ->get()
                ->each(function (LostBreakageReport $existing): void {
                    $existing->departmentReport?->histories()->delete();
                    $existing->departmentReport?->delete();
                    $existing->records()->delete();
                    $existing->delete();
                });

            $submittedAt = Carbon::create(2026, 9, 30, 16, 0, 0, 'Asia/Makassar');
            $reviewedAt = Carbon::create(2026, 9, 30, 16, 45, 0, 'Asia/Makassar');
            $approvedAt = Carbon::create(2026, 9, 30, 17, 30, 0, 'Asia/Makassar');

            $batch = LostBreakageReport::create([
                'report_code' => 'LB-202609-CONTOH',
                'period_month' => '2026-09',
                'total_lost_qty' => 0,
                'total_breakage_qty' => 0,
                'total_qty' => 0,
                'total_value' => 0,
                'original_filename' => 'CONTOH_lost_breakage_september_2026_dummy.xlsx',
                'file_hash_sha256' => $fileHash,
                'source_type' => 'excel',
                'status' => DepartmentReport::STATUS_APPROVED,
                'imported_by' => $importerId,
                'imported_at' => $submittedAt,
                'submitted_at' => $submittedAt,
                'reviewed_by' => $hodId,
                'reviewed_at' => $reviewedAt,
                'review_note' => 'Data dummy pembanding bulan September 2026 diverifikasi untuk dashboard.',
                'approved_by' => $gmId,
                'approved_at' => $approvedAt,
                'notes' => 'Data dummy pembanding Lost & Breakage bulan September 2026',
            ]);

            $samples = [
                ['2026-09-01', 'Banquet', 'Samalona Ballroom', 'WG-0001', 'Water Goblet', 'glassware', 2, 7040, 'Guest Damage', 'Tamu Wedding', 'Enal', 'Supervisor', 'Monitor', 'Pecah saat resepsi makan malam di Ballroom'],
                ['2026-09-02', 'F&B', 'Swiss Cafe', 'RG-0001', 'Rock Glass', 'glassware', 2, 9600, 'Staff Handling', 'Wahyu Trainee', 'Sukirman', 'Supervisor', 'Staff Briefing', 'Terjatuh dari tray saat clear up sarapan'],
                ['2026-09-03', 'Kitchen', 'Kitchen', 'CSB-0001', 'Caserol Bowl', 'kitchen_equipment', 1, 52000, 'Cleaning/Washing Process', 'Fahrul Staff', 'Fahrul', 'Supervisor', 'Staff Briefing', 'Tergelincir dari rak area dishwashing'],
                ['2026-09-04', 'Housekeeping', 'Room 508', 'TC-0001', 'Tea Cup', 'guest_room_equipment', 1, 18080, 'Guest Damage', 'Guest Room 508', 'Ragil', 'Supervisor', 'Monitor', 'Pegangan cangkir patah saat tamu check-out'],
                ['2026-09-05', 'Kitchen', 'Kitchen', 'SD-0001', 'Sauce Dish', 'chinaware', 2, 20800, 'Cleaning/Washing Process', 'Irwan Steward', 'Irwan', 'Supervisor', 'Monitor', 'Retak akibat benturan di mesin cuci piring'],
                ['2026-09-06', 'Banquet', 'Banquet', 'DP-0001', 'Dinner Plate 10"', 'chinaware', 2, 24500, 'Staff Handling', 'Intan Casual', 'Enal', 'Supervisor', 'Staff Briefing', 'Pecah saat penumpukan piring wedding banquet'],
                ['2026-09-06', 'Banquet', 'Samalona Ballroom', 'SV-0001', 'Dinner Fork', 'silverware', 3, 14500, 'Unknown', 'Tidak diketahui', 'Enal', 'Supervisor', 'Monitor', 'Hilang saat inventaris pasca event Ballroom'],
                ['2026-09-08', 'F&B', 'Gravity Sky Lounge', 'WG-0002', 'Wine Glass', 'glassware', 2, 16500, 'Guest Damage', 'Tamu Lounge', 'Maria', 'Supervisor', 'Monitor', 'Tersenggol oleh tamu saat live music'],
                ['2026-09-10', 'F&B', 'Swiss Cafe', 'SP-0001', 'Soup Plate', 'chinaware', 1, 22400, 'Staff Handling', 'Hesti Trainee', 'Sukirman', 'Supervisor', 'Staff Briefing', 'Chipping pada bibir piring saat plating buffet'],
                ['2026-09-12', 'Housekeeping', 'Room 712', 'WG-0001', 'Water Goblet', 'glassware', 2, 7040, 'Guest Damage', 'Guest Room 712', 'Ragil', 'Supervisor', 'Monitor', 'Ditemukan pecah di meja minibar kamar'],
                ['2026-09-14', 'Kitchen', 'Steward Area', 'KE-0002', 'Stainless Ladle 8oz', 'kitchen_equipment', 1, 45000, 'Equipment Failure', 'Fahrul Staff', 'Irwan', 'Supervisor', 'Replace / Order', 'Gagang las terlepas saat dipakai di hot kitchen'],
                ['2026-09-15', 'F&B', 'Swiss Cafe', 'RG-0001', 'Rock Glass', 'glassware', 1, 9600, 'Cleaning/Washing Process', 'Fadlan Trainee', 'Rahmat FBS', 'Supervisor', 'Staff Briefing', 'Retak saat proses polishing gelas bar'],
                ['2026-09-17', 'Banquet', 'Banquet', 'SV-0002', 'Table Spoon', 'silverware', 4, 13800, 'Unknown', 'Tidak diketahui', 'Enal', 'Supervisor', 'Monitor', 'Selisih stok bulanan silverwares area coffee break'],
                ['2026-09-18', 'Banquet', 'Samalona Ballroom', 'OT-0001', 'Acrylic Menu Stand A4', 'other', 1, 38500, 'Guest Damage', 'Panitia Gala Dinner', 'Enal', 'Supervisor', 'Replace / Order', 'Retak akibat terjatuh saat pembongkaran meja VIP'],
                ['2026-09-19', 'Housekeeping', 'Room 819', 'TC-0001', 'Tea Cup', 'guest_room_equipment', 2, 18080, 'Guest Damage', 'Guest Room 819', 'Ragil', 'Supervisor', 'Monitor', 'Pecah oleh tamu di area kamar'],
                ['2026-09-21', 'Kitchen', 'Kitchen', 'DP-0001', 'Dinner Plate 10"', 'chinaware', 2, 24500, 'Staff Handling', 'Irwan Steward', 'Irwan', 'Supervisor', 'Monitor', 'Jatuh saat pemindahan trolley banquet'],
                ['2026-09-23', 'F&B', 'Gravity Sky Lounge', 'WG-0002', 'Wine Glass', 'glassware', 1, 16500, 'Staff Handling', 'Fatur', 'Maria', 'Supervisor', 'Staff Briefing', 'Pecah ketika penataan rak gantung bar'],
                ['2026-09-24', 'Kitchen', 'Kitchen', 'SD-0001', 'Sauce Dish', 'chinaware', 2, 20800, 'Cleaning/Washing Process', 'Fahrul Staff', 'Fahrul', 'Supervisor', 'Monitor', 'Chipping ditemukan saat sortir dishwashing'],
                ['2026-09-25', 'Banquet', 'Samalona Ballroom', 'WG-0001', 'Water Goblet', 'glassware', 3, 7040, 'Staff Handling', 'Intan Casual', 'Enal', 'Supervisor', 'Staff Briefing', 'Tersenggol saat setup corporate conference'],
                ['2026-09-25', 'F&B', 'Swiss Cafe', 'OT-0002', 'Table Number Holder', 'other', 2, 15000, 'Unknown', 'Tidak diketahui', 'Rahmat FBS', 'Supervisor', 'Replace / Order', 'Hilang saat rotasi area outdoor buffet'],
                ['2026-09-27', 'Housekeeping', 'Room 508', 'TC-0001', 'Tea Cup', 'guest_room_equipment', 1, 18080, 'Guest Damage', 'Guest Room 508', 'Ragil', 'Supervisor', 'Monitor', 'Goresan dan retak dalam saat pembersihan'],
                ['2026-09-28', 'F&B', 'Swiss Cafe', 'RG-0001', 'Rock Glass', 'glassware', 2, 9600, 'Guest Damage', 'Tamu Lunch', 'Sukirman', 'Supervisor', 'Monitor', 'Pecah terjatuh di meja no 14 saat makan siang'],
                ['2026-09-29', 'Kitchen', 'Kitchen', 'CSB-0001', 'Caserol Bowl', 'kitchen_equipment', 1, 52000, 'Cleaning/Washing Process', 'Irwan Steward', 'Irwan', 'Supervisor', 'Staff Briefing', 'Terbentur kran area pot wash saat dicuci'],
                ['2026-09-29', 'F&B', 'Gravity Sky Lounge', 'SV-0003', 'Cocktail Spoon', 'silverware', 2, 19500, 'Unknown', 'Tidak diketahui', 'Maria', 'Supervisor', 'Monitor', 'Hilang saat inventaris akhir bulan September'],
            ];

            foreach ($samples as $idx => [$date, $deptName, $location, $itemCode, $itemName, $cat, $qty, $unitCost, $cause, $lbBy, $reportedBy, $verifiedBy, $action, $remarks]) {
                $isLost = strtolower($cause) === 'unknown';
                $totalValue = round($qty * $unitCost, 2);

                LostBreakageRecord::create([
                    'lost_breakage_report_id' => $batch->id,
                    'record_date' => $date,
                    'department_name' => $deptName,
                    'location' => $location,
                    'item_code' => $itemCode,
                    'category' => $cat,
                    'outlet' => $location,
                    'item_name' => $itemName,
                    'lost_qty' => $isLost ? $qty : 0,
                    'breakage_qty' => $isLost ? 0 : $qty,
                    'total_qty' => $qty,
                    'unit_price' => $unitCost,
                    'total_value' => $totalValue,
                    'cause' => $cause,
                    'lb_by' => $lbBy,
                    'reported_by' => $reportedBy,
                    'verified_by' => $verifiedBy,
                    'action' => $action,
                    'remarks' => $remarks,
                    'month_label' => 'Sep-2026',
                    'row_fingerprint' => hash('sha256', self::HASH_KEY."|{$idx}"),
                    'notes' => $remarks,
                ]);
            }

            $batch->recalculateTotals();
            $batch->refresh();

            $records = $batch->records()->get();
            $valFormatted = number_format((float) $batch->total_value, 0, ',', '.');

            $deptReport = DepartmentReport::create([
                'report_code' => DepartmentReport::nextCode('FNB', $fnbDeptId, '2026-09-29'),
                'department_id' => $fnbDeptId,
                'report_template_id' => $templateId,
                'lost_breakage_report_id' => $batch->id,
                'title' => 'Lost & Breakage — 1–29 Sep 2026',
                'period_type' => 'monthly',
                'period_date' => '2026-09-29',
                'status' => DepartmentReport::STATUS_APPROVED,
                'rows_data' => $records->map(fn (LostBreakageRecord $r) => [
                    'record_date' => $r->record_date->toDateString(),
                    'department_name' => $r->department_name,
                    'location' => $r->location ?: $r->outlet,
                    'item_code' => $r->item_code ?? '-',
                    'item_name' => $r->item_name,
                    'category' => LostBreakageRecord::CATEGORIES[$r->category]['label'] ?? $r->category,
                    'qty' => (int) $r->total_qty,
                    'unit_price' => (float) $r->unit_price,
                    'total_value' => (float) $r->total_value,
                    'cause' => $r->cause ?? '-',
                    'lb_by' => $r->lb_by ?? '-',
                    'reported_by' => $r->reported_by ?? '-',
                    'action' => $r->action ?? '-',
                    'remarks' => $r->remarks ?? '-',
                ])->values()->all(),
                'summary_notes' => "Total {$records->count()} kejadian · {$batch->total_qty} pcs · Rp {$valFormatted} · batch {$batch->report_code}.",
                'created_by' => $importerId,
                'submitted_at' => $submittedAt,
                'reviewed_by' => $hodId,
                'reviewed_at' => $reviewedAt,
                'review_note' => 'Data dummy pembanding bulan September 2026 diverifikasi untuk dashboard.',
                'approved_by' => $gmId,
                'approved_at' => $approvedAt,
            ]);

            ReportHistory::create([
                'department_report_id' => $deptReport->id,
                'user_id' => $gmId,
                'from_status' => DepartmentReport::STATUS_REVIEWED,
                'to_status' => DepartmentReport::STATUS_APPROVED,
                'action' => 'approved',
                'note' => 'Laporan contoh Lost & Breakage September 2026 disetujui untuk pembanding.',
                'created_at' => $approvedAt,
            ]);
        });

        $this->command?->info('LostBreakageSeptemberSampleSeeder selesai: data dummy Lost & Breakage September 2026 berhasil dibuat.');
    }
}
