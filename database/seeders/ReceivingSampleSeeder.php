<?php

// [RECEIVING-ANALYSIS] Data contoh penerimaan barang Finance.
// Oktober memuat dua dokumen asli dari docs/Contoh Report Receiving.XLS (source_type = sample);
// sisanya data demo yang deterministik (tanpa faker) supaya grafik tren dan tabel bisa dinilai.
namespace Database\Seeders;

use App\Models\Department;
use App\Models\DepartmentReport;
use App\Models\ReceivingAllocation;
use App\Models\ReceivingBatch;
use App\Models\ReceivingDocument;
use App\Models\ReceivingItem;
use App\Models\ReportHistory;
use App\Models\ReportTemplate;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class ReceivingSampleSeeder extends Seeder
{
    // Kode grup = prefiks part number, seperti file asli (F6010044 -> F601 Beef, B1030023 -> B103).
    private const GROUPS = [
        'Beef' => 'F601',
        'Dairy & Eggs' => 'F602',
        'Seafood & Poultry' => 'F603',
        'Dry Goods' => 'F604',
        'Fruit' => 'F605',
        'Vegetables' => 'F606',
        'Packaging' => 'G701',
        'Mineral Water' => 'B103',
    ];

    public function run(): void
    {
        $fin = Department::where('code', 'FIN')->first();

        if (! $fin) {
            return;
        }

        // Pembuat & pemeriksa selalu orang Finance (tanpa fallback ke departemen lain).
        $staffId = $this->financeUser('staff.fin@swissbel.local', 'Maya Anggraini', User::ROLE_STAFF, $fin)->id;
        $hodId = $this->financeUser('hod.fin@swissbel.local', 'Hendra Wijaya', User::ROLE_HOD, $fin)->id;
        $gmId = User::where('role', User::ROLE_GM)->value('id');
        $template = $this->reportTemplate((int) $fin->id);

        foreach ($this->datasets() as $data) {
            $existing = ReceivingBatch::where('period_month', $data['period'])->first();

            if ($existing) {
                // Batch hasil impor milik pengguna tidak pernah disentuh; batch demo/contoh dibuat ulang
                // supaya data lama (mis. pembuat dari departemen lain) ikut terkoreksi.
                if (! in_array($existing->source_type, [ReceivingBatch::SOURCE_DEMO, ReceivingBatch::SOURCE_SAMPLE], true)) {
                    continue;
                }

                DB::transaction(function () use ($existing): void {
                    $existing->report?->delete();
                    $existing->delete();
                });
            }

            $this->createBatch($fin, $template, $data, $staffId, $hodId, $gmId);
        }
    }

    private function financeUser(string $email, string $name, string $role, Department $fin): User
    {
        return User::firstOrCreate(['email' => $email], [
            'name' => $name,
            'password' => Hash::make('password'),
            'role' => $role,
            'department_id' => $fin->id,
            'is_active' => true,
            'locale' => 'id',
        ]);
    }

    /** Template laporan Finance untuk Receiving (tidak muncul di form laporan manual). */
    private function reportTemplate(int $finId): ReportTemplate
    {
        return ReportTemplate::updateOrCreate(['code' => 'FIN-RCV'], [
            'department_id' => $finId,
            'name' => 'Receiving Analysis (Finance)',
            'name_en' => 'Receiving Analysis (Finance)',
            'description' => 'Penerimaan barang dari supplier beserta alokasi biaya Direct Used dan Inventory.',
            'description_en' => 'Supplier goods receiving with Direct Used and Inventory cost allocation.',
            'columns_schema' => [
                ['key' => 'doc_date', 'label' => 'Tanggal', 'label_en' => 'Date', 'type' => 'date'],
                ['key' => 'doc_number', 'label' => 'Dokumen', 'label_en' => 'Document', 'type' => 'text'],
                ['key' => 'supplier', 'label' => 'Supplier', 'label_en' => 'Supplier', 'type' => 'text'],
                ['key' => 'subtotal', 'label' => 'Subtotal (Rp)', 'label_en' => 'Subtotal (Rp)', 'type' => 'currency', 'sum' => true],
            ],
            'default_rows' => [],
            'is_active' => false,
        ]);
    }

    private function createBatch(Department $fin, ReportTemplate $template, array $data, ?int $staffId, ?int $hodId, ?int $gmId): void
    {
        DB::transaction(function () use ($fin, $template, $data, $staffId, $hodId, $gmId): void {
            $timeline = $data['timeline'];
            $batch = ReceivingBatch::create([
                'batch_code' => 'RCV-'.str_replace('-', '', $data['period']),
                'period_month' => $data['period'],
                'status' => $data['status'],
                'source_type' => $data['source_type'],
                'notes' => $data['notes'] ?? null,
                'created_by' => $staffId,
                'submitted_at' => $timeline['submitted_at'] ?? null,
                'reviewed_by' => ! empty($timeline['reviewed_at']) ? $hodId : null,
                'reviewed_at' => $timeline['reviewed_at'] ?? null,
                'approved_by' => ! empty($timeline['approved_at']) ? $gmId : null,
                'approved_at' => $timeline['approved_at'] ?? null,
            ]);

            $total = 0.0;
            $itemCount = 0;
            $suppliers = [];

            foreach ($data['documents'] as $doc) {
                $document = ReceivingDocument::create([
                    'receiving_batch_id' => $batch->id,
                    'doc_serial' => $doc['serial'],
                    'doc_number' => $doc['number'],
                    'doc_date' => $doc['date'],
                    'store_code' => $doc['store'] ?? null,
                    'cost_center' => $doc['cost_center'] ?? null,
                    'supplier_code' => $doc['supplier_code'],
                    'supplier_name' => $doc['supplier_name'],
                    'subtotal' => 0,
                    'source_type' => $doc['source'],
                ]);

                $subtotal = 0.0;
                $lineNo = 1;

                // Baris item: [part number, nama item, PO, qty F, unit, qty L, harga]; grup dari nama grup alokasi.
                $group = self::GROUPS[$doc['allocation']['group_name']];

                foreach ($doc['items'] as [$part, $name, $po, $qtyF, $unit, $qtyL, $price]) {
                    $quantity = ReceivingItem::totalQuantity((float) $qtyF, (float) $qtyL);
                    $amount = ReceivingItem::amountFor((float) $qtyF, (float) $qtyL, (float) $price);

                    ReceivingItem::create([
                        'receiving_document_id' => $document->id,
                        'line_no' => $lineNo,
                        'part_number' => $part,
                        'item_name' => $name,
                        'po_number' => $po,
                        'qty_f' => $qtyF,
                        'unit_f' => $unit,
                        'qty_l' => $qtyL,
                        'unit_l' => $unit,
                        'quantity' => $quantity,
                        'price' => $price,
                        'amount' => $amount,
                        'cost_group' => $group,
                    ]);

                    $subtotal += $amount;
                    $lineNo++;
                }

                $document->update(['subtotal' => $subtotal]);

                ReceivingAllocation::create([
                    'receiving_batch_id' => $batch->id,
                    'receiving_document_id' => $document->id,
                    'allocation_type' => $doc['allocation']['type'],
                    'group_code' => $group,
                    'group_name' => $doc['allocation']['group_name'],
                    'account_code' => $doc['allocation']['account'],
                    'account_name' => $doc['allocation']['account_name'],
                    'dept_code' => '000',
                    'cost_code' => '000',
                    'debit' => $subtotal,
                ]);

                $total += $subtotal;
                $itemCount += count($doc['items']);
                $suppliers[$doc['supplier_code']] = true;
            }

            $batch->update([
                'total_amount' => $total,
                'document_count' => count($data['documents']),
                'item_count' => $itemCount,
                'supplier_count' => count($suppliers),
            ]);

            $report = $this->createReport($fin, $template, $batch, $staffId, $hodId, $gmId);
            $batch->update(['department_report_id' => $report->id]);
        });
    }

    private function createReport(Department $fin, ReportTemplate $template, ReceivingBatch $batch, ?int $staffId, ?int $hodId, ?int $gmId): DepartmentReport
    {
        $documents = $batch->documents()->get();
        $lastDate = $documents->max(fn (ReceivingDocument $doc) => $doc->doc_date?->format('Y-m-d'));
        $label = Carbon::parse("{$batch->period_month}-01")->locale('id')->translatedFormat('F Y');

        $report = DepartmentReport::create([
            'report_code' => DepartmentReport::nextCode('FIN', (int) $fin->id, (string) $lastDate),
            'department_id' => $fin->id,
            'report_template_id' => $template->id,
            'receiving_batch_id' => $batch->id,
            'title' => "Receiving Finance — {$label}",
            'period_type' => 'monthly',
            'period_date' => $lastDate,
            'status' => $batch->status,
            'rows_data' => $documents->map(fn (ReceivingDocument $doc): array => [
                'doc_date' => $doc->doc_date?->format('Y-m-d'),
                'doc_number' => $doc->doc_number,
                'supplier' => $doc->supplier_name,
                'subtotal' => (float) $doc->subtotal,
            ])->all(),
            'summary_notes' => sprintf(
                '%d dokumen · %d item · %d supplier · Rp %s',
                $batch->document_count,
                $batch->item_count,
                $batch->supplier_count,
                number_format((float) $batch->total_amount, 0, ',', '.')
            ),
            'created_by' => $staffId,
            'submitted_at' => $batch->submitted_at,
            'reviewed_by' => $batch->reviewed_by,
            'reviewed_at' => $batch->reviewed_at,
            'approved_by' => $batch->approved_by,
            'approved_at' => $batch->approved_at,
        ]);

        $this->history($report, $staffId, null, DepartmentReport::STATUS_SUBMITTED, 'submitted', $batch->submitted_at, 'Dikirim untuk pemeriksaan HOD Finance.');

        if ($batch->status === ReceivingBatch::STATUS_DRAFT) {
            // Draft belum punya riwayat pengajuan; catat pembuatannya saja.
            $this->history($report, $staffId, null, DepartmentReport::STATUS_DRAFT, 'created', $batch->created_at ?? now(), 'Draft penerimaan dibuat.');
        }

        if ($batch->reviewed_at) {
            $this->history($report, $hodId, DepartmentReport::STATUS_SUBMITTED, DepartmentReport::STATUS_REVIEWED, 'reviewed', $batch->reviewed_at, 'Diperiksa HOD Finance dan diteruskan ke GM.');
        }

        if ($batch->approved_at) {
            $this->history($report, $gmId, DepartmentReport::STATUS_REVIEWED, DepartmentReport::STATUS_APPROVED, 'approved', $batch->approved_at, 'Disetujui GM.');
        }

        return $report;
    }

    private function history(DepartmentReport $report, ?int $userId, ?string $from, string $to, string $action, mixed $at, string $note): void
    {
        if (! $userId || ! $at) {
            return;
        }

        ReportHistory::create([
            'department_report_id' => $report->id,
            'user_id' => $userId,
            'from_status' => $from,
            'to_status' => $to,
            'action' => $action,
            'note' => $note,
            'created_at' => $at,
        ]);
    }

    /**
     * Empat bulan agar tren terisi dan seluruh alur bisa dicoba:
     * September final, Oktober menunggu GM, November menunggu HOD Finance, Desember masih draft.
     */
    private function datasets(): array
    {
        return [
            [
                'period' => '2026-09',
                'status' => ReceivingBatch::STATUS_APPROVED,
                'source_type' => ReceivingBatch::SOURCE_DEMO,
                'timeline' => [
                    'submitted_at' => '2026-10-01 09:15:00',
                    'reviewed_at' => '2026-10-01 15:40:00',
                    'approved_at' => '2026-10-02 10:05:00',
                ],
                'documents' => [
                    [
                        'serial' => '62021', 'number' => 'SC/0926/031', 'date' => '2026-09-02',
                        'store' => null, 'cost_center' => '2010', 'supplier_code' => 'V0222', 'supplier_name' => 'DAHLAN SUPLYER', 'source' => 'demo',
                        'allocation' => ['type' => 'direct_used', 'group_name' => 'Beef', 'account' => '401-5-502', 'account_name' => 'SC - Cost of Food Sales'],
                        'items' => [
                            ['04010333', 'Beef Pipi', '48366', 6, 'Kg', 0, 103000],
                            ['F6010044', 'Beef Lida sapi lokal', '48366', 4, 'Kg', 0, 135000],
                        ],
                    ],
                    [
                        'serial' => '62022', 'number' => 'SC/0926/032', 'date' => '2026-09-05',
                        'store' => null, 'cost_center' => '2010', 'supplier_code' => 'V0145', 'supplier_name' => 'CV SUMBER SAYUR', 'source' => 'demo',
                        'allocation' => ['type' => 'direct_used', 'group_name' => 'Vegetables', 'account' => '401-5-502', 'account_name' => 'SC - Cost of Food Sales'],
                        'items' => [
                            ['F6060001', 'Sayur Campur', '48401', 45, 'Kg', 0, 12500],
                            ['F6060002', 'Kentang', '48401', 25, 'Kg', 0, 18000],
                        ],
                    ],
                    [
                        'serial' => '62023', 'number' => 'SC/0926/033', 'date' => '2026-09-08',
                        'store' => null, 'cost_center' => '2010', 'supplier_code' => 'V0201', 'supplier_name' => 'PT ANEKA DAIRY', 'source' => 'demo',
                        'allocation' => ['type' => 'direct_used', 'group_name' => 'Dairy & Eggs', 'account' => '401-5-502', 'account_name' => 'SC - Cost of Food Sales'],
                        'items' => [
                            ['F6020001', 'Susu UHT 1 Liter', '48412', 40, 'Liter', 0, 21000],
                            ['F6020002', 'Telur Ayam', '48412', 18, 'Kg', 0, 32000],
                        ],
                    ],
                    [
                        'serial' => '62024', 'number' => 'SC/0926/034', 'date' => '2026-09-11',
                        'store' => null, 'cost_center' => '2010', 'supplier_code' => 'V0250', 'supplier_name' => 'PT CAHAYA SEAFOOD', 'source' => 'demo',
                        'allocation' => ['type' => 'direct_used', 'group_name' => 'Seafood & Poultry', 'account' => '401-5-502', 'account_name' => 'SC - Cost of Food Sales'],
                        'items' => [
                            ['F6030001', 'Fillet Ayam', '48420', 35, 'Kg', 0, 42000],
                            ['F6030002', 'Ikan Kembung', '48420', 20, 'Kg', 0, 36000],
                        ],
                    ],
                    [
                        'serial' => '62025', 'number' => 'BS/0926/035', 'date' => '2026-09-14',
                        'store' => 'BS', 'cost_center' => '0003', 'supplier_code' => 'V0106', 'supplier_name' => 'SENTRALSARI PRIMASENTOSA.PT', 'source' => 'demo',
                        'allocation' => ['type' => 'inventory', 'group_name' => 'Mineral Water', 'account' => '101-1-302', 'account_name' => 'Beverage Inventory'],
                        'items' => [
                            ['B1030023', 'Air Galon Cleo 19 Liter', '48194', 28, 'Pail', 0, 18000],
                        ],
                    ],
                    [
                        'serial' => '62026', 'number' => 'SC/0926/036', 'date' => '2026-09-17',
                        'store' => null, 'cost_center' => '2010', 'supplier_code' => 'V0178', 'supplier_name' => 'PT SUMBER BERAS', 'source' => 'demo',
                        'allocation' => ['type' => 'direct_used', 'group_name' => 'Dry Goods', 'account' => '401-5-502', 'account_name' => 'SC - Cost of Food Sales'],
                        'items' => [
                            ['F6040001', 'Beras Premium 25 Kg', '48433', 8, 'Karung', 0, 325000],
                            ['F6040002', 'Tepung Terigu 25 Kg', '48433', 8, 'Karung', 0, 145000],
                        ],
                    ],
                    [
                        'serial' => '62027', 'number' => 'SC/0926/037', 'date' => '2026-09-20',
                        'store' => null, 'cost_center' => '2010', 'supplier_code' => 'V0233', 'supplier_name' => 'CV BUMI BUMBU', 'source' => 'demo',
                        'allocation' => ['type' => 'direct_used', 'group_name' => 'Dry Goods', 'account' => '401-5-502', 'account_name' => 'SC - Cost of Food Sales'],
                        'items' => [
                            ['F6040003', 'Minyak Goreng 18 Liter', '48440', 5, 'Jerigen', 0, 285000],
                            ['F6040004', 'Gula Pasir 50 Kg', '48440', 4, 'Karung', 0, 310000],
                        ],
                    ],
                    [
                        'serial' => '62028', 'number' => 'SC/0926/038', 'date' => '2026-09-23',
                        'store' => null, 'cost_center' => '2010', 'supplier_code' => 'V0264', 'supplier_name' => 'PT SEGAR BUAH', 'source' => 'demo',
                        'allocation' => ['type' => 'direct_used', 'group_name' => 'Fruit', 'account' => '401-5-502', 'account_name' => 'SC - Cost of Food Sales'],
                        'items' => [
                            ['F6050001', 'Buah Melon', '48451', 18, 'Kg', 0, 28000],
                            ['F6050002', 'Buah Semangka', '48451', 12, 'Kg', 0, 22000],
                        ],
                    ],
                    [
                        'serial' => '62029', 'number' => 'BS/0926/039', 'date' => '2026-09-26',
                        'store' => 'BS', 'cost_center' => '0003', 'supplier_code' => 'V0106', 'supplier_name' => 'SENTRALSARI PRIMASENTOSA.PT', 'source' => 'demo',
                        'allocation' => ['type' => 'inventory', 'group_name' => 'Mineral Water', 'account' => '101-1-302', 'account_name' => 'Beverage Inventory'],
                        'items' => [
                            ['B1030024', 'Air Mineral Botol 600 ml', '48194', 36, 'Dus', 0, 4200],
                        ],
                    ],
                    [
                        'serial' => '62030', 'number' => 'SC/0926/040', 'date' => '2026-09-29',
                        'store' => null, 'cost_center' => '2010', 'supplier_code' => 'V0288', 'supplier_name' => 'CV SUMBER TELUR', 'source' => 'demo',
                        'allocation' => ['type' => 'direct_used', 'group_name' => 'Dairy & Eggs', 'account' => '401-5-502', 'account_name' => 'SC - Cost of Food Sales'],
                        'items' => [
                            ['F6020002', 'Telur Ayam', '48466', 15, 'Kg', 0, 32000],
                        ],
                    ],
                ],
            ],
            [
                'period' => '2026-10',
                'status' => ReceivingBatch::STATUS_REVIEWED,
                'source_type' => ReceivingBatch::SOURCE_SAMPLE,
                'timeline' => [
                    'submitted_at' => '2026-11-02 09:10:00',
                    'reviewed_at' => '2026-11-03 11:25:00',
                    'approved_at' => null,
                ],
                'notes' => 'Memuat dua dokumen contoh dari file Receiving Report 22-10-2026.',
                'documents' => [
                    [
                        'serial' => '62036', 'number' => 'SC/1026/046', 'date' => '2026-10-03',
                        'store' => null, 'cost_center' => '2010', 'supplier_code' => 'V0145', 'supplier_name' => 'CV SUMBER SAYUR', 'source' => 'demo',
                        'allocation' => ['type' => 'direct_used', 'group_name' => 'Vegetables', 'account' => '401-5-502', 'account_name' => 'SC - Cost of Food Sales'],
                        'items' => [
                            ['F6060001', 'Sayur Campur', '48401', 40, 'Kg', 0, 12500],
                            ['F6060002', 'Kentang', '48401', 30, 'Kg', 0, 18000],
                            ['F6060003', 'Bawang Merah', '48401', 15, 'Kg', 0, 22000],
                        ],
                    ],
                    [
                        'serial' => '62037', 'number' => 'SC/1026/047', 'date' => '2026-10-06',
                        'store' => null, 'cost_center' => '2010', 'supplier_code' => 'V0201', 'supplier_name' => 'PT ANEKA DAIRY', 'source' => 'demo',
                        'allocation' => ['type' => 'direct_used', 'group_name' => 'Dairy & Eggs', 'account' => '401-5-502', 'account_name' => 'SC - Cost of Food Sales'],
                        'items' => [
                            ['F6020001', 'Susu UHT 1 Liter', '48412', 48, 'Liter', 0, 21000],
                            ['F6020002', 'Telur Ayam', '48412', 20, 'Kg', 0, 32000],
                        ],
                    ],
                    [
                        'serial' => '62038', 'number' => 'SC/1026/048', 'date' => '2026-10-09',
                        'store' => null, 'cost_center' => '2010', 'supplier_code' => 'V0250', 'supplier_name' => 'PT CAHAYA SEAFOOD', 'source' => 'demo',
                        'allocation' => ['type' => 'direct_used', 'group_name' => 'Seafood & Poultry', 'account' => '401-5-502', 'account_name' => 'SC - Cost of Food Sales'],
                        'items' => [
                            ['F6030001', 'Fillet Ayam', '48420', 40, 'Kg', 0, 42000],
                            ['F6030002', 'Ikan Kembung', '48420', 25, 'Kg', 0, 36000],
                        ],
                    ],
                    [
                        'serial' => '62039', 'number' => 'BS/1026/049', 'date' => '2026-10-12',
                        'store' => 'BS', 'cost_center' => '0003', 'supplier_code' => 'V0106', 'supplier_name' => 'SENTRALSARI PRIMASENTOSA.PT', 'source' => 'demo',
                        'allocation' => ['type' => 'inventory', 'group_name' => 'Mineral Water', 'account' => '101-1-302', 'account_name' => 'Beverage Inventory'],
                        'items' => [
                            ['B1030023', 'Air Galon Cleo 19 Liter', '48194', 30, 'Pail', 0, 18000],
                            ['B1030025', 'Teh Kotak 250 ml', '48194', 24, 'Dus', 0, 5500],
                        ],
                    ],
                    [
                        'serial' => '62040', 'number' => 'SC/1026/050', 'date' => '2026-10-15',
                        'store' => null, 'cost_center' => '2010', 'supplier_code' => 'V0178', 'supplier_name' => 'PT SUMBER BERAS', 'source' => 'demo',
                        'allocation' => ['type' => 'direct_used', 'group_name' => 'Dry Goods', 'account' => '401-5-502', 'account_name' => 'SC - Cost of Food Sales'],
                        'items' => [
                            ['F6040001', 'Beras Premium 25 Kg', '48433', 10, 'Karung', 0, 325000],
                            ['F6040002', 'Tepung Terigu 25 Kg', '48433', 10, 'Karung', 0, 145000],
                            ['F6040004', 'Gula Pasir 50 Kg', '48433', 5, 'Karung', 0, 310000],
                        ],
                    ],
                    [
                        'serial' => '62041', 'number' => 'SC/1026/051', 'date' => '2026-10-18',
                        'store' => null, 'cost_center' => '2010', 'supplier_code' => 'V0233', 'supplier_name' => 'CV BUMI BUMBU', 'source' => 'demo',
                        'allocation' => ['type' => 'direct_used', 'group_name' => 'Dry Goods', 'account' => '401-5-502', 'account_name' => 'SC - Cost of Food Sales'],
                        'items' => [
                            ['F6040003', 'Minyak Goreng 18 Liter', '48440', 6, 'Jerigen', 0, 285000],
                            ['F6040005', 'Bumbu Dapur Mix', '48440', 20, 'Kg', 0, 45000],
                        ],
                    ],
                    // ---- Dua dokumen asli dari docs/Contoh Report Receiving.XLS ----
                    [
                        'serial' => '62043', 'number' => 'SC/1026/052', 'date' => '2026-10-22',
                        'store' => null, 'cost_center' => '2010', 'supplier_code' => 'V0222', 'supplier_name' => 'DAHLAN SUPLYER', 'source' => 'sample',
                        'allocation' => ['type' => 'direct_used', 'group_name' => 'Beef', 'account' => '401-5-502', 'account_name' => 'SC - Cost of Food Sales'],
                        'items' => [
                            ['04010333', 'Beef Pipi', '48366', 4, 'Kg', 0, 103000],
                            ['F6010044', 'Beef Lida sapi lokal', '48366', 3, 'Kg', 0.5, 135000],
                            ['F6010021', 'Beef-Jantung', '48366', 3, 'Kg', 0, 87000],
                        ],
                    ],
                    [
                        'serial' => '62044', 'number' => 'BS/1026/053', 'date' => '2026-10-22',
                        'store' => 'BS', 'cost_center' => '0003', 'supplier_code' => 'V0106', 'supplier_name' => 'SENTRALSARI PRIMASENTOSA.PT', 'source' => 'sample',
                        'allocation' => ['type' => 'inventory', 'group_name' => 'Mineral Water', 'account' => '101-1-302', 'account_name' => 'Beverage Inventory'],
                        'items' => [
                            ['B1030023', 'Air Galon Cleo 19 Liter', '48194', 25, 'Pail', 0, 18000],
                        ],
                    ],
                    [
                        'serial' => '62045', 'number' => 'SC/1026/054', 'date' => '2026-10-25',
                        'store' => null, 'cost_center' => '2010', 'supplier_code' => 'V0264', 'supplier_name' => 'PT SEGAR BUAH', 'source' => 'demo',
                        'allocation' => ['type' => 'direct_used', 'group_name' => 'Fruit', 'account' => '401-5-502', 'account_name' => 'SC - Cost of Food Sales'],
                        'items' => [
                            ['F6050001', 'Buah Melon', '48451', 20, 'Kg', 0, 28000],
                            ['F6050002', 'Buah Semangka', '48451', 15, 'Kg', 0, 22000],
                        ],
                    ],
                    [
                        'serial' => '62046', 'number' => 'BS/1026/055', 'date' => '2026-10-28',
                        'store' => 'BS', 'cost_center' => '0003', 'supplier_code' => 'V0106', 'supplier_name' => 'SENTRALSARI PRIMASENTOSA.PT', 'source' => 'demo',
                        'allocation' => ['type' => 'inventory', 'group_name' => 'Mineral Water', 'account' => '101-1-302', 'account_name' => 'Beverage Inventory'],
                        'items' => [
                            ['B1030024', 'Air Mineral Botol 600 ml', '48194', 40, 'Dus', 0, 4200],
                            ['B1030023', 'Air Galon Cleo 19 Liter', '48194', 12, 'Pail', 0, 18000],
                        ],
                    ],
                ],
            ],
            [
                'period' => '2026-11',
                'status' => ReceivingBatch::STATUS_SUBMITTED,
                'source_type' => ReceivingBatch::SOURCE_DEMO,
                'timeline' => [
                    'submitted_at' => '2026-12-01 09:30:00',
                    'reviewed_at' => null,
                    'approved_at' => null,
                ],
                'documents' => [
                    [
                        'serial' => '62047', 'number' => 'SC/1126/056', 'date' => '2026-11-03',
                        'store' => null, 'cost_center' => '2010', 'supplier_code' => 'V0222', 'supplier_name' => 'DAHLAN SUPLYER', 'source' => 'demo',
                        'allocation' => ['type' => 'direct_used', 'group_name' => 'Beef', 'account' => '401-5-502', 'account_name' => 'SC - Cost of Food Sales'],
                        'items' => [
                            ['04010333', 'Beef Pipi', '48366', 5, 'Kg', 0, 103000],
                            ['F6010021', 'Beef-Jantung', '48366', 4, 'Kg', 0, 87000],
                        ],
                    ],
                    [
                        'serial' => '62048', 'number' => 'SC/1126/057', 'date' => '2026-11-06',
                        'store' => null, 'cost_center' => '2010', 'supplier_code' => 'V0145', 'supplier_name' => 'CV SUMBER SAYUR', 'source' => 'demo',
                        'allocation' => ['type' => 'direct_used', 'group_name' => 'Vegetables', 'account' => '401-5-502', 'account_name' => 'SC - Cost of Food Sales'],
                        'items' => [
                            ['F6060001', 'Sayur Campur', '48401', 50, 'Kg', 0, 12500],
                            ['F6060002', 'Kentang', '48401', 28, 'Kg', 0, 18000],
                        ],
                    ],
                    [
                        'serial' => '62049', 'number' => 'SC/1126/058', 'date' => '2026-11-09',
                        'store' => null, 'cost_center' => '2010', 'supplier_code' => 'V0201', 'supplier_name' => 'PT ANEKA DAIRY', 'source' => 'demo',
                        'allocation' => ['type' => 'direct_used', 'group_name' => 'Dairy & Eggs', 'account' => '401-5-502', 'account_name' => 'SC - Cost of Food Sales'],
                        'items' => [
                            ['F6020001', 'Susu UHT 1 Liter', '48412', 44, 'Liter', 0, 21000],
                            ['F6020002', 'Telur Ayam', '48412', 22, 'Kg', 0, 32000],
                        ],
                    ],
                    [
                        'serial' => '62050', 'number' => 'SC/1126/059', 'date' => '2026-11-12',
                        'store' => null, 'cost_center' => '2010', 'supplier_code' => 'V0250', 'supplier_name' => 'PT CAHAYA SEAFOOD', 'source' => 'demo',
                        'allocation' => ['type' => 'direct_used', 'group_name' => 'Seafood & Poultry', 'account' => '401-5-502', 'account_name' => 'SC - Cost of Food Sales'],
                        'items' => [
                            ['F6030001', 'Fillet Ayam', '48420', 38, 'Kg', 0, 42000],
                            ['F6030002', 'Ikan Kembung', '48420', 22, 'Kg', 0, 36000],
                        ],
                    ],
                    [
                        'serial' => '62051', 'number' => 'BS/1126/060', 'date' => '2026-11-15',
                        'store' => 'BS', 'cost_center' => '0003', 'supplier_code' => 'V0106', 'supplier_name' => 'SENTRALSARI PRIMASENTOSA.PT', 'source' => 'demo',
                        'allocation' => ['type' => 'inventory', 'group_name' => 'Mineral Water', 'account' => '101-1-302', 'account_name' => 'Beverage Inventory'],
                        'items' => [
                            ['B1030023', 'Air Galon Cleo 19 Liter', '48194', 32, 'Pail', 0, 18000],
                        ],
                    ],
                    [
                        'serial' => '62052', 'number' => 'SC/1126/061', 'date' => '2026-11-18',
                        'store' => null, 'cost_center' => '2010', 'supplier_code' => 'V0178', 'supplier_name' => 'PT SUMBER BERAS', 'source' => 'demo',
                        'allocation' => ['type' => 'direct_used', 'group_name' => 'Dry Goods', 'account' => '401-5-502', 'account_name' => 'SC - Cost of Food Sales'],
                        'items' => [
                            ['F6040001', 'Beras Premium 25 Kg', '48433', 9, 'Karung', 0, 325000],
                            ['F6040004', 'Gula Pasir 50 Kg', '48433', 5, 'Karung', 0, 310000],
                        ],
                    ],
                    [
                        'serial' => '62053', 'number' => 'SC/1126/062', 'date' => '2026-11-21',
                        'store' => null, 'cost_center' => '2010', 'supplier_code' => 'V0233', 'supplier_name' => 'CV BUMI BUMBU', 'source' => 'demo',
                        'allocation' => ['type' => 'direct_used', 'group_name' => 'Dry Goods', 'account' => '401-5-502', 'account_name' => 'SC - Cost of Food Sales'],
                        'items' => [
                            ['F6040003', 'Minyak Goreng 18 Liter', '48440', 6, 'Jerigen', 0, 285000],
                            ['F6040005', 'Bumbu Dapur Mix', '48440', 18, 'Kg', 0, 45000],
                        ],
                    ],
                    [
                        'serial' => '62054', 'number' => 'SC/1126/063', 'date' => '2026-11-24',
                        'store' => null, 'cost_center' => '2010', 'supplier_code' => 'V0264', 'supplier_name' => 'PT SEGAR BUAH', 'source' => 'demo',
                        'allocation' => ['type' => 'direct_used', 'group_name' => 'Fruit', 'account' => '401-5-502', 'account_name' => 'SC - Cost of Food Sales'],
                        'items' => [
                            ['F6050001', 'Buah Melon', '48451', 22, 'Kg', 0, 28000],
                            ['F6050002', 'Buah Semangka', '48451', 14, 'Kg', 0, 22000],
                        ],
                    ],
                    [
                        'serial' => '62055', 'number' => 'BS/1126/064', 'date' => '2026-11-27',
                        'store' => 'BS', 'cost_center' => '0003', 'supplier_code' => 'V0106', 'supplier_name' => 'SENTRALSARI PRIMASENTOSA.PT', 'source' => 'demo',
                        'allocation' => ['type' => 'inventory', 'group_name' => 'Mineral Water', 'account' => '101-1-302', 'account_name' => 'Beverage Inventory'],
                        'items' => [
                            ['B1030024', 'Air Mineral Botol 600 ml', '48194', 48, 'Dus', 0, 4200],
                        ],
                    ],
                    [
                        'serial' => '62056', 'number' => 'SC/1126/065', 'date' => '2026-11-30',
                        'store' => null, 'cost_center' => '2010', 'supplier_code' => 'V0291', 'supplier_name' => 'TOKO KEMASAN MAKMUR', 'source' => 'demo',
                        'allocation' => ['type' => 'direct_used', 'group_name' => 'Packaging', 'account' => '401-5-502', 'account_name' => 'SC - Cost of Food Sales'],
                        'items' => [
                            ['G7010001', 'Plastik Wrap', '48477', 24, 'Roll', 0, 35000],
                            ['G7010002', 'Aluminium Foil', '48477', 12, 'Roll', 0, 95000],
                        ],
                    ],
                ],
            ],
            // Awal Desember masih draft supaya tombol "Ajukan ke HOD" bisa dicoba.
            [
                'period' => '2026-12',
                'status' => ReceivingBatch::STATUS_DRAFT,
                'source_type' => ReceivingBatch::SOURCE_DEMO,
                'timeline' => [
                    'submitted_at' => null,
                    'reviewed_at' => null,
                    'approved_at' => null,
                ],
                'notes' => 'Penerimaan awal Desember, belum diajukan ke HOD Finance.',
                'documents' => [
                    [
                        'serial' => '62057', 'number' => 'SC/1226/066', 'date' => '2026-12-01',
                        'store' => null, 'cost_center' => '2010', 'supplier_code' => 'V0222', 'supplier_name' => 'DAHLAN SUPLYER', 'source' => 'demo',
                        'allocation' => ['type' => 'direct_used', 'group_name' => 'Beef', 'account' => '401-5-502', 'account_name' => 'SC - Cost of Food Sales'],
                        'items' => [
                            ['04010333', 'Beef Pipi', '48366', 4, 'Kg', 0, 103000],
                            ['F6010044', 'Beef Lida sapi lokal', '48366', 2, 'Kg', 0, 135000],
                        ],
                    ],
                    [
                        'serial' => '62058', 'number' => 'SC/1226/067', 'date' => '2026-12-01',
                        'store' => null, 'cost_center' => '2010', 'supplier_code' => 'V0145', 'supplier_name' => 'CV SUMBER SAYUR', 'source' => 'demo',
                        'allocation' => ['type' => 'direct_used', 'group_name' => 'Vegetables', 'account' => '401-5-502', 'account_name' => 'SC - Cost of Food Sales'],
                        'items' => [
                            ['F6060001', 'Sayur Campur', '48401', 30, 'Kg', 0, 12500],
                            ['F6060004', 'Wortel', '48401', 20, 'Kg', 0, 16000],
                        ],
                    ],
                    [
                        'serial' => '62059', 'number' => 'BS/1226/068', 'date' => '2026-12-02',
                        'store' => 'BS', 'cost_center' => '0003', 'supplier_code' => 'V0106', 'supplier_name' => 'SENTRALSARI PRIMASENTOSA.PT', 'source' => 'demo',
                        'allocation' => ['type' => 'inventory', 'group_name' => 'Mineral Water', 'account' => '101-1-302', 'account_name' => 'Beverage Inventory'],
                        'items' => [
                            ['B1030023', 'Air Galon Cleo 19 Liter', '48194', 20, 'Pail', 0, 18000],
                            ['B1030024', 'Air Mineral Botol 600 ml', '48194', 24, 'Dus', 0, 4200],
                        ],
                    ],
                    [
                        'serial' => '62060', 'number' => 'SC/1226/069', 'date' => '2026-12-02',
                        'store' => null, 'cost_center' => '2010', 'supplier_code' => 'V0201', 'supplier_name' => 'PT ANEKA DAIRY', 'source' => 'demo',
                        'allocation' => ['type' => 'direct_used', 'group_name' => 'Dairy & Eggs', 'account' => '401-5-502', 'account_name' => 'SC - Cost of Food Sales'],
                        'items' => [
                            ['F6020001', 'Susu UHT 1 Liter', '48412', 36, 'Liter', 0, 21000],
                            ['F6020002', 'Telur Ayam', '48412', 15, 'Kg', 0, 32000],
                        ],
                    ],
                ],
            ],
        ];
    }
}
