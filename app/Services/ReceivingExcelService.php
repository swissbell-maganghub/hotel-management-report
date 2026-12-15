<?php

// [RECEIVING-ANALYSIS] Impor laporan penerimaan dari file Excel.
// Mendukung .xlsx/.xls modern lewat PhpSpreadsheet dan .xls lama (BIFF4) lewat LegacyBiffReader.
// Satu file berisi beberapa dokumen; tiap dokumen punya baris item dan alokasi akun.

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\DepartmentReport;
use App\Models\ReceivingAllocation;
use App\Models\ReceivingBatch;
use App\Models\ReceivingDocument;
use App\Models\ReceivingItem;
use App\Models\ReportHistory;
use App\Models\ReportTemplate;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use RuntimeException;

class ReceivingExcelService
{
    public function __construct(private readonly LegacyBiffReader $legacy) {}

    /**
     * Baca file dan kembalikan ringkasan untuk ditampilkan sebelum disimpan.
     *
     * @return array<string, mixed>
     */
    public function parseForPreview(UploadedFile $file): array
    {
        $path = $file->getRealPath();
        $hash = hash_file('sha256', (string) $path);
        $duplicate = ReceivingBatch::where('file_hash_sha256', $hash)->first();

        try {
            $rows = $this->grid((string) $path);
        } catch (RuntimeException $e) {
            return $this->emptyPreview($file, $hash, $duplicate, [$e->getMessage()]);
        }

        $parsed = $this->parseRows($rows);
        $documents = $parsed['documents'];
        $globalErrors = $parsed['errors'];

        if (empty($documents)) {
            return $this->emptyPreview($file, $hash, $duplicate, $globalErrors ?: [
                'Tidak ada dokumen penerimaan yang dikenali. Pastikan file memakai format laporan Receiving (Number, Date, Document, lalu baris Part Number).',
            ]);
        }

        $period = $this->dominantPeriod($documents);

        // Dokumen yang nomornya sudah tersimpan di periode yang sama tidak dihitung baru.
        foreach ($documents as &$doc) {
            if ($doc['errors']) {
                $doc['status'] = 'error';
            } elseif (ReceivingDocument::where('doc_serial', $doc['doc_serial'])
                ->where('doc_number', $doc['doc_number'])
                ->exists()) {
                $doc['status'] = 'existing';
            } else {
                $doc['status'] = 'valid';
            }
        }
        unset($doc);

        $valid = array_values(array_filter($documents, fn (array $d) => $d['status'] === 'valid'));
        $existing = array_values(array_filter($documents, fn (array $d) => $d['status'] === 'existing'));
        $invalid = array_values(array_filter($documents, fn (array $d) => $d['status'] === 'error'));

        $target = null;
        $blocked = null;
        if ($period) {
            $batch = ReceivingBatch::where('period_month', $period)->first();
            if ($batch) {
                if (in_array($batch->status, [ReceivingBatch::STATUS_DRAFT, ReceivingBatch::STATUS_RETURNED], true)) {
                    $target = [
                        'id' => $batch->id,
                        'batch_code' => $batch->batch_code,
                        'status' => $batch->status,
                    ];
                } else {
                    $statusLabel = [
                        ReceivingBatch::STATUS_SUBMITTED => 'menunggu HOD Finance',
                        ReceivingBatch::STATUS_IN_REVIEW => 'sedang diperiksa HOD Finance',
                        ReceivingBatch::STATUS_REVIEWED => 'menunggu persetujuan GM',
                        ReceivingBatch::STATUS_APPROVED => 'sudah disetujui GM',
                    ][$batch->status] ?? $batch->status;
                    $blocked = "Periode {$period} sudah memiliki batch {$batch->batch_code} yang {$statusLabel}. "
                        .'Minta HOD/GM mengembalikan batch tersebut sebelum mengimpor dokumen baru.';
                }
            }
        }

        $items = array_merge(...array_map(fn (array $d) => $d['items'], $valid ?: []));
        $suppliers = array_unique(array_map(fn (array $d) => $d['supplier_code'] ?: $d['supplier_name'], $valid));

        return [
            'file_hash' => $hash,
            'original_filename' => $file->getClientOriginalName(),
            'period_month' => $period,
            'documents' => $documents,
            'valid_count' => count($valid),
            'existing_count' => count($existing),
            'error_count' => count($invalid),
            'document_count' => count($valid),
            'item_count' => count($items),
            'supplier_count' => count($suppliers),
            'total_amount' => round(array_sum(array_map(fn (array $d) => (float) $d['subtotal'], $valid)), 2),
            'is_duplicate_file' => (bool) $duplicate,
            'duplicate_batch' => $duplicate?->batch_code,
            'target_batch' => $target,
            'blocked_reason' => $blocked,
            'errors' => $globalErrors,
        ];
    }

    /**
     * Simpan hasil preview. Intent "submit" langsung mengajukan ke HOD Finance;
     * "draft" menyimpan sebagai draft yang masih bisa dilengkapi.
     */
    public function commitPreview(array $preview, User $user, string $intent = 'draft', ?string $notes = null): ReceivingBatch
    {
        if (! empty($preview['is_duplicate_file'])) {
            throw new RuntimeException("File ini sudah pernah diimpor pada batch {$preview['duplicate_batch']}.");
        }

        $period = $preview['period_month'] ?? null;
        if (! $period) {
            throw new RuntimeException('Periode penerimaan tidak dapat dideteksi dari file.');
        }

        $valid = array_values(array_filter(
            $preview['documents'] ?? [],
            fn (array $d) => ($d['status'] ?? '') === 'valid'
        ));

        if (empty($valid)) {
            throw new RuntimeException('Tidak ada dokumen baru yang valid untuk disimpan.');
        }

        $submit = $intent === 'submit';

        return DB::transaction(function () use ($preview, $user, $submit, $notes, $period, $valid): ReceivingBatch {
            $batch = ReceivingBatch::where('period_month', $period)->lockForUpdate()->first();

            if ($batch && ! in_array($batch->status, [ReceivingBatch::STATUS_DRAFT, ReceivingBatch::STATUS_RETURNED], true)) {
                throw new RuntimeException("Batch {$batch->batch_code} sudah berstatus {$batch->status} dan tidak bisa diubah.");
            }

            $isNew = ! $batch;
            if ($isNew) {
                $batch = ReceivingBatch::create([
                    'batch_code' => 'RCV-'.str_replace('-', '', $period),
                    'period_month' => $period,
                    'status' => ReceivingBatch::STATUS_DRAFT,
                    'source_type' => ReceivingBatch::SOURCE_IMPORT,
                    'original_filename' => $preview['original_filename'] ?? null,
                    'file_hash_sha256' => $preview['file_hash'] ?? null,
                    'notes' => $notes,
                    'created_by' => $user->id,
                ]);
            }

            $appended = 0;
            foreach ($valid as $doc) {
                $exists = ReceivingDocument::where('doc_serial', $doc['doc_serial'])
                    ->where('doc_number', $doc['doc_number'])
                    ->exists();

                if ($exists) {
                    continue;
                }

                $document = ReceivingDocument::create([
                    'receiving_batch_id' => $batch->id,
                    'doc_serial' => $doc['doc_serial'],
                    'doc_number' => $doc['doc_number'],
                    'doc_date' => $doc['doc_date'],
                    'store_code' => $doc['store_code'] ?: null,
                    'cost_center' => $doc['cost_center'] ?: null,
                    'supplier_code' => $doc['supplier_code'] ?: null,
                    'supplier_name' => $doc['supplier_name'],
                    'subtotal' => $doc['subtotal'],
                    'source_type' => ReceivingBatch::SOURCE_IMPORT,
                ]);

                foreach ($doc['items'] as $index => $item) {
                    ReceivingItem::create([
                        'receiving_document_id' => $document->id,
                        'line_no' => $index + 1,
                        'part_number' => $item['part_number'] ?: null,
                        'item_name' => $item['item_name'],
                        'po_number' => $item['po_number'] ?: null,
                        'qty_f' => $item['qty_f'],
                        'unit_f' => $item['unit_f'] ?: null,
                        'qty_l' => $item['qty_l'],
                        'unit_l' => $item['unit_l'] ?: null,
                        'quantity' => $item['quantity'],
                        'price' => $item['price'],
                        'amount' => $item['amount'],
                        'cost_group' => $item['cost_group'] ?: null,
                    ]);
                }

                foreach ($doc['allocations'] as $allocation) {
                    ReceivingAllocation::create([
                        'receiving_batch_id' => $batch->id,
                        'receiving_document_id' => $document->id,
                        'allocation_type' => $allocation['allocation_type'],
                        'group_code' => $allocation['group_code'] ?: null,
                        'group_name' => $allocation['group_name'] ?: null,
                        'account_code' => $allocation['account_code'],
                        'account_name' => $allocation['account_name'] ?: null,
                        'dept_code' => $allocation['dept_code'] ?: null,
                        'cost_code' => $allocation['cost_code'] ?: null,
                        'debit' => $allocation['debit'],
                    ]);
                }

                $appended++;
            }

            if ($appended === 0) {
                throw new RuntimeException('Semua dokumen pada file ini sudah tersimpan.');
            }

            $this->refreshTotals($batch);

            if ($submit) {
                $batch->update([
                    'status' => ReceivingBatch::STATUS_SUBMITTED,
                    'submitted_at' => now(),
                    'reviewed_by' => null,
                    'reviewed_at' => null,
                    'review_note' => null,
                    'approved_by' => null,
                    'approved_at' => null,
                ]);
            }

            $batch->update([
                'source_type' => ReceivingBatch::SOURCE_IMPORT,
                'original_filename' => $isNew ? ($preview['original_filename'] ?? null) : $batch->original_filename,
                'file_hash_sha256' => $isNew ? ($preview['file_hash'] ?? null) : $batch->file_hash_sha256,
                'notes' => $notes ?: $batch->notes,
            ]);

            $this->syncReport($batch, $user, $appended, $isNew, $notes);

            return $batch->fresh(['report']);
        });
    }

    /** Template laporan Finance untuk Receiving (sama dengan seeder, tidak muncul di form manual). */
    public function reportTemplate(): ReportTemplate
    {
        return ReportTemplate::updateOrCreate(['code' => 'FIN-RCV'], [
            'department_id' => Department::where('code', 'FIN')->value('id'),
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

    // ------------------------------------------------------------------
    // Pembacaan grid
    // ------------------------------------------------------------------

    /** @return array<int, array<int, mixed>> */
    private function grid(string $path): array
    {
        $head = @file_get_contents($path, false, null, 0, 2);

        if (is_string($head) && strlen($head) === 2) {
            $recordId = unpack('v', $head)[1];
            if (in_array($recordId, [0x0409, 0x0209, 0x0009], true)) {
                return $this->legacy->read($path);
            }
        }

        try {
            $book = IOFactory::load($path);
        } catch (\Throwable $e) {
            throw new RuntimeException('File Excel tidak bisa dibaca: '.$e->getMessage());
        }

        $sheet = $book->getActiveSheet();
        $highestRow = $sheet->getHighestRow();
        $highestCol = $sheet->getHighestColumn();

        if ($highestRow < 2) {
            throw new RuntimeException('File Excel tidak memiliki baris data.');
        }

        return $sheet->rangeToArray("A1:{$highestCol}{$highestRow}", null, true, false, false);
    }

    /**
     * Ubah grid laporan Receiving menjadi dokumen + item. Dipakai juga oleh Data Hub (DrrRsParserService).
     *
     * @param  array<int, array<int, mixed>>  $rows
     * @return array{documents: array<int, array<string, mixed>>, errors: array<int, string>}
     */
    public function parseRows(array $rows): array
    {
        $rows = $this->withoutPageBreaks($rows);
        $groups = $this->parseAllocationGroups($rows);
        $documents = [];
        $current = null;
        $inItems = false;

        $closeDocument = function () use (&$current, &$documents, $groups): void {
            if (! $current) {
                return;
            }

            $subtotal = 0.0;
            foreach ($current['items'] as $item) {
                $subtotal += $item['amount'];
            }
            $current['subtotal'] = round($subtotal, 2);

            if ($current['file_subtotal'] !== null && abs($current['file_subtotal'] - $subtotal) > 0.5) {
                $current['errors'][] = 'Subtotal file Rp '.number_format($current['file_subtotal'], 0, ',', '.')
                    .' berbeda dengan jumlah item Rp '.number_format($subtotal, 0, ',', '.').'.';
            }

            $current['allocations'] = $this->allocationsFor($current['items'], $groups);

            // File hanya mencantumkan grup di ringkasan alokasi. Kalau satu dokumen
            // hanya punya satu grup, pakai grup itu untuk item yang belum berlabel.
            if (count($current['allocations']) === 1) {
                $code = $current['allocations'][0]['group_code'] ?: null;
                foreach ($current['items'] as &$item) {
                    if (empty($item['cost_group'])) {
                        $item['cost_group'] = $code;
                    }
                }
                unset($item);
            }

            $documents[] = $current;
            $current = null;
        };

        foreach ($rows as $cols) {
            $c0 = $this->clean($cols[0] ?? '');
            $c1 = $this->clean($cols[1] ?? '');
            $c2 = $this->clean($cols[2] ?? '');

            // Header dokumen: Number (numerik), Date, Document.
            if (is_numeric($c0) && $c2 !== '' && $this->parseDate($c1) !== null) {
                $closeDocument();
                $inItems = false;

                $current = [
                    'doc_serial' => $c0,
                    'doc_number' => $c2,
                    'doc_date' => $this->parseDate($c1),
                    'store_code' => $this->clean($cols[3] ?? ''),
                    'cost_center' => $this->clean($cols[4] ?? ''),
                    'supplier_code' => $this->clean($cols[6] ?? ''),
                    'supplier_name' => $this->clean($cols[7] ?? ''),
                    'items' => [],
                    'allocations' => [],
                    'subtotal' => 0.0,
                    'file_subtotal' => null,
                    'errors' => [],
                    'status' => 'valid',
                ];

                if ($current['supplier_name'] === '') {
                    $current['errors'][] = 'Nama supplier kosong.';
                }

                continue;
            }

            if (! $current) {
                continue;
            }

            if ($c0 === 'Part Number') {
                $inItems = true;

                continue;
            }

            if ($inItems) {
                $c8 = $this->clean($cols[8] ?? '');

                if (str_contains(strtolower($c8), 'subtotal')) {
                    $current['file_subtotal'] = $this->toNumber($cols[9] ?? null);
                    $inItems = false;

                    continue;
                }

                if ($c0 === '' && $c1 === '') {
                    $inItems = false;

                    continue;
                }

                $item = $this->parseItem($cols, $groups, count($current['items']) + 1);
                if ($item['errors']) {
                    $current['errors'] = array_merge($current['errors'], $item['errors']);
                }
                unset($item['errors']);
                $current['items'][] = $item;
            }
        }

        $closeDocument();

        $errors = [];
        foreach ($documents as $doc) {
            if (empty($doc['items'])) {
                $errors[] = "Dokumen {$doc['doc_number']} tidak memiliki baris item.";
            }
        }

        return ['documents' => $documents, 'errors' => $errors];
    }

    /**
     * Buang footer & header halaman Power Pro. Baris-baris itu bukan data, dan kalau dibiarkan
     * memutus daftar item yang bersambung ke halaman berikutnya (sisa item hilang dari total).
     * Setiap baris dikenali sendiri-sendiri, jadi baris data tidak pernah ikut terbuang.
     *
     * @param  array<int, array<int, mixed>>  $rows
     * @return list<array<int, mixed>>
     */
    private function withoutPageBreaks(array $rows): array
    {
        return array_values(array_filter($rows, function (array $cols): bool {
            $first = $this->clean($cols[0] ?? '');

            return ! (str_starts_with($first, 'Continue to next page')
                || str_starts_with($first, 'Location :')
                || str_starts_with($first, 'Supplier :')
                || $this->clean($cols[4] ?? '') === 'Receiving Report'
                || $this->clean($cols[7] ?? '') === 'Document Status :'
                || preg_match('/^Page \d+ of \d+$/', $this->clean($cols[10] ?? '')) === 1);
        }));
    }

    /**
     * @param  array<int, mixed>  $cols
     * @param  array<string, array<string, mixed>>  $groups
     * @return array<string, mixed>
     */
    private function parseItem(array $cols, array $groups, int $line): array
    {
        $part = $this->clean($cols[0] ?? '');
        $name = $this->clean($cols[1] ?? '');
        $qtyF = $this->toNumber($cols[5] ?? null);
        $qtyL = $this->toNumber($cols[7] ?? null);
        $price = $this->toNumber($cols[9] ?? null);
        $fileAmount = $this->toNumber($cols[10] ?? null);
        $quantity = ReceivingItem::totalQuantity($qtyF, $qtyL);
        $amount = ReceivingItem::amountFor($qtyF, $qtyL, $price);
        $errors = [];

        if ($part === '') {
            $errors[] = "Baris {$line}: part number kosong.";
        }
        if ($name === '') {
            $errors[] = "Baris {$line}: nama item kosong.";
        }
        if ($qtyF < 0 || $qtyL < 0) {
            $errors[] = "Baris {$line}: qty tidak boleh negatif.";
        }
        if ($price < 0) {
            $errors[] = "Baris {$line}: harga tidak boleh negatif.";
        }
        if ($fileAmount > 0 && abs($fileAmount - $amount) > 0.5) {
            $errors[] = "Baris {$line}: amount file Rp ".number_format($fileAmount, 0, ',', '.')
                .' tidak sama dengan qty × harga Rp '.number_format($amount, 0, ',', '.').'.';
        }

        return [
            'part_number' => $part,
            'item_name' => $name,
            'po_number' => $this->clean($cols[4] ?? ''),
            'qty_f' => $qtyF,
            'unit_f' => $this->clean($cols[6] ?? ''),
            'qty_l' => $qtyL,
            'unit_l' => $this->clean($cols[8] ?? ''),
            'quantity' => $quantity,
            'price' => $price,
            'amount' => $amount,
            'file_amount' => $fileAmount,
            'cost_group' => $this->groupForPart($part, $groups),
            'errors' => $errors,
        ];
    }

    /**
     * Bagian alokasi di bawah laporan: "Direct Used" dan "Inventory",
     * masing-masing berisi Group, Description, Account, Dept, Cost, Name, Debit.
     *
     * @param  array<int, array<int, mixed>>  $rows
     * @return array<string, array<string, mixed>>
     */
    private function parseAllocationGroups(array $rows): array
    {
        $groups = [];
        $type = null;
        $inTable = false;

        foreach ($rows as $cols) {
            $section = strtolower($this->clean($cols[3] ?? ''));

            if ($section === 'direct used' || $section === 'inventory') {
                $type = $section === 'inventory'
                    ? ReceivingAllocation::TYPE_INVENTORY
                    : ReceivingAllocation::TYPE_DIRECT_USED;
                $inTable = false;

                continue;
            }

            if ($type !== null && strtolower($this->clean($cols[0] ?? '')) === 'group') {
                $inTable = true;

                continue;
            }

            if (! $inTable) {
                continue;
            }

            $code = $this->clean($cols[0] ?? '');
            if ($code === '' || strtolower($code) === 'total') {
                $inTable = false;
                $type = null;

                continue;
            }

            $groups[$code] = [
                'allocation_type' => $type,
                'group_code' => $code,
                'group_name' => $this->clean($cols[1] ?? ''),
                'account_code' => $this->clean($cols[3] ?? '') ?: '000-0-000',
                'account_name' => $this->clean($cols[6] ?? ''),
                'dept_code' => $this->clean($cols[4] ?? '') ?: '000',
                'cost_code' => $this->clean($cols[5] ?? '') ?: '000',
            ];
        }

        return $groups;
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @param  array<string, array<string, mixed>>  $groups
     * @return array<int, array<string, mixed>>
     */
    private function allocationsFor(array $items, array $groups): array
    {
        $fallback = $groups ? reset($groups) : [
            'allocation_type' => ReceivingAllocation::TYPE_DIRECT_USED,
            'group_code' => null,
            'group_name' => null,
            'account_code' => '000-0-000',
            'account_name' => 'Belum dialokasikan',
            'dept_code' => '000',
            'cost_code' => '000',
        ];

        $totals = [];
        foreach ($items as $item) {
            $code = $item['cost_group'] ?: ($fallback['group_code'] ?? '__none__');
            $totals[$code] = ($totals[$code] ?? 0) + (float) $item['amount'];
        }

        $result = [];
        foreach ($totals as $code => $debit) {
            $base = $groups[$code] ?? $fallback;
            $result[] = [...$base, 'debit' => round($debit, 2)];
        }

        return $result;
    }

    private function groupForPart(string $part, array $groups): ?string
    {
        $part = strtoupper($part);

        foreach (array_keys($groups) as $code) {
            $code = strtoupper((string) $code);
            if ($code !== '' && str_starts_with($part, $code)) {
                return $code;
            }
        }

        return null;
    }

    // ------------------------------------------------------------------
    // Simpan & laporan
    // ------------------------------------------------------------------

    private function refreshTotals(ReceivingBatch $batch): void
    {
        $documents = $batch->documents()->get();
        $itemCount = 0;
        foreach ($documents as $document) {
            $itemCount += $document->items()->count();
        }

        $batch->update([
            'total_amount' => round((float) $documents->sum('subtotal'), 2),
            'document_count' => $documents->count(),
            'item_count' => $itemCount,
            'supplier_count' => $documents
                ->map(fn (ReceivingDocument $d) => $d->supplier_code ?: $d->supplier_name)
                ->unique()
                ->count(),
        ]);
    }

    private function syncReport(ReceivingBatch $batch, User $user, int $appended, bool $isNewBatch, ?string $notes): DepartmentReport
    {
        $fin = Department::where('code', 'FIN')->firstOrFail();
        $documents = $batch->documents()->get();
        $lastDate = $documents->max(fn (ReceivingDocument $doc) => $doc->doc_date?->format('Y-m-d'));
        $label = Carbon::parse("{$batch->period_month}-01")->locale('id')->translatedFormat('F Y');

        $attributes = [
            'title' => "Receiving Finance — {$label}",
            'period_type' => 'monthly',
            'period_date' => $lastDate,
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
            'status' => $batch->status,
            'submitted_at' => $batch->submitted_at,
            'reviewed_by' => $batch->reviewed_by,
            'reviewed_at' => $batch->reviewed_at,
            'review_note' => $batch->review_note,
            'approved_by' => $batch->approved_by,
            'approved_at' => $batch->approved_at,
        ];

        $report = $batch->report;

        if ($report) {
            $report->update($attributes);
        } else {
            $report = DepartmentReport::create([
                ...$attributes,
                'report_code' => DepartmentReport::nextCode('FIN', (int) $fin->id, (string) $lastDate),
                'department_id' => $fin->id,
                'report_template_id' => $this->reportTemplate()->id,
                'receiving_batch_id' => $batch->id,
                'created_by' => $user->id,
            ]);

            $batch->update(['department_report_id' => $report->id]);
        }

        $status = $batch->status;
        $action = $isNewBatch
            ? ($status === ReceivingBatch::STATUS_DRAFT ? 'created' : 'submitted')
            : 'imported';

        ReportHistory::create([
            'department_report_id' => $report->id,
            'user_id' => $user->id,
            'from_status' => $isNewBatch ? null : $report->getOriginal('status'),
            'to_status' => $status,
            'action' => $action,
            'note' => trim(($notes ? $notes.' ' : '')
                ."{$appended} dokumen dari {$batch->original_filename} disimpan sebagai {$status}."),
            'created_at' => now(),
        ]);

        AuditLog::record(
            $user,
            'receiving.import',
            'Reports',
            "Impor penerimaan {$batch->batch_code}: {$appended} dokumen, total Rp ".number_format((float) $batch->total_amount, 0, ',', '.').'.'
        );

        return $report;
    }

    // ------------------------------------------------------------------
    // Utilitas
    // ------------------------------------------------------------------

    private function dominantPeriod(array $documents): ?string
    {
        $counts = [];
        foreach ($documents as $doc) {
            $period = substr((string) $doc['doc_date'], 0, 7);
            $counts[$period] = ($counts[$period] ?? 0) + 1;
        }

        if (! $counts) {
            return null;
        }

        arsort($counts);

        return (string) array_key_first($counts);
    }

    private function parseDate(mixed $value): ?string
    {
        if ($value instanceof \DateTimeInterface) {
            return Carbon::instance($value)->format('Y-m-d');
        }

        if (is_numeric($value)) {
            $serial = (float) $value;
            if ($serial > 20000 && $serial < 80000) {
                try {
                    return Carbon::instance(Date::excelToDateTimeObject($serial))->format('Y-m-d');
                } catch (\Throwable) {
                    return null;
                }
            }

            return null;
        }

        $text = trim((string) $value);
        if ($text === '') {
            return null;
        }

        foreach (['d-m-Y', 'd/m/Y', 'Y-m-d', 'd-M-Y', 'd M Y'] as $format) {
            try {
                $date = Carbon::createFromFormat('!'.$format, $text);
                if ($date !== false) {
                    return $date->format('Y-m-d');
                }
            } catch (\Throwable) {
                // Coba format berikutnya.
            }
        }

        try {
            return Carbon::parse($text)->format('Y-m-d');
        } catch (\Throwable) {
            return null;
        }
    }

    private function toNumber(mixed $value): float
    {
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        $text = trim((string) $value);
        if ($text === '') {
            return 0.0;
        }

        $text = str_replace(['Rp', ' '], '', $text);

        // Format Indonesia: 1.234.567,89
        if (preg_match('/^-?\d{1,3}(\.\d{3})+(,\d+)?$/', $text)) {
            $text = str_replace('.', '', $text);
            $text = str_replace(',', '.', $text);
        } else {
            $text = str_replace(',', '.', $text);
        }

        return is_numeric($text) ? (float) $text : 0.0;
    }

    private function clean(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_float($value) && floor($value) === $value) {
            return (string) (int) $value;
        }

        return trim((string) $value);
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyPreview(UploadedFile $file, string $hash, ?ReceivingBatch $duplicate, array $errors): array
    {
        return [
            'file_hash' => $hash,
            'original_filename' => $file->getClientOriginalName(),
            'period_month' => null,
            'documents' => [],
            'valid_count' => 0,
            'existing_count' => 0,
            'error_count' => 0,
            'document_count' => 0,
            'item_count' => 0,
            'supplier_count' => 0,
            'total_amount' => 0,
            'is_duplicate_file' => (bool) $duplicate,
            'duplicate_batch' => $duplicate?->batch_code,
            'target_batch' => null,
            'blocked_reason' => null,
            'errors' => $errors,
        ];
    }
}
