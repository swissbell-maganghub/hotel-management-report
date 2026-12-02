<?php

// [LOST-BREAKAGE] Service impor Excel/CSV 16-kolom Swiss-Belhotel, preview SHA-256 incremental, input manual, dan integrasi DepartmentReport

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\DepartmentReport;
use App\Models\LostBreakageRecord;
use App\Models\LostBreakageReport;
use App\Models\ReportHistory;
use App\Models\ReportTemplate;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LostBreakageExcelService
{
    private function readNumericCell(Worksheet $sheet, string $coordinate): float
    {
        $cell = $sheet->getCell($coordinate);
        $raw = $cell->getValue();

        if (is_string($raw) && str_starts_with(ltrim($raw), '=')) {
            try {
                $calculated = $cell->getCalculatedValue();
            } catch (\Throwable) {
                $calculated = $cell->getOldCalculatedValue();
            }
            $raw = $calculated;
        }

        if ($raw === null || $raw === '' || is_bool($raw)) {
            return 0.0;
        }

        if (is_numeric($raw)) {
            return (float) $raw;
        }

        $normalized = str_replace([',', ' ', 'Rp', 'rp'], ['.', '', '', ''], trim((string) $raw));

        return is_numeric($normalized) ? (float) $normalized : 0.0;
    }

    private function readTextCell(Worksheet $sheet, string $coordinate): string
    {
        $val = $sheet->getCell($coordinate)->getFormattedValue();
        $trimmed = trim((string) $val);

        return preg_replace('/\s+/u', ' ', $trimmed) ?? $trimmed;
    }

    private function parseExcelDate(Worksheet $sheet, string $coordinate): array
    {
        $cell = $sheet->getCell($coordinate);
        $rawDate = $cell->getValue();
        $parsedDate = null;

        if ($rawDate !== null && trim((string) $rawDate) !== '') {
            $numVal = is_numeric($rawDate) ? (float) $rawDate : null;
            if ($numVal !== null && $numVal > 0 && $numVal < 200000) {
                try {
                    $parsedDate = Date::excelToDateTimeObject($numVal)->format('Y-m-d');
                } catch (\Throwable) {
                    $parsedDate = null;
                }
            } else {
                try {
                    $parsedDate = Carbon::parse(trim((string) $rawDate))->format('Y-m-d');
                } catch (\Throwable) {
                    $parsedDate = null;
                }
            }
        }

        return [$rawDate, $parsedDate];
    }

    public static function normalizeCategory(?string $raw): ?string
    {
        $val = strtolower(trim((string) $raw));
        if ($val === '') {
            return null;
        }

        return match (true) {
            str_contains($val, 'glass') || in_array($val, ['gelas', 'kaca', 'tumbler', 'goblet'], true) => 'glassware',
            str_contains($val, 'china') || in_array($val, ['keramik', 'piring', 'plate', 'bowl', 'cup'], true) => 'chinaware',
            str_contains($val, 'kitchen') => 'kitchen_equipment',
            str_contains($val, 'guest room') || str_contains($val, 'room equip') => 'guest_room_equipment',
            str_contains($val, 'silver') || in_array($val, ['cutlery', 'sendok', 'garpu', 'pisau', 'spoon', 'fork'], true) => 'silverware',
            default => 'other',
        };
    }

    private static function normalizeDepartment(string $raw): string
    {
        $clean = trim($raw);
        if ($clean === '') {
            return 'F&B';
        }
        $lower = strtolower($clean);

        return match (true) {
            in_array($lower, ['f&b', 'fnb', 'food & beverage'], true) => 'F&B',
            $lower === 'kitchen' => 'Kitchen',
            $lower === 'banquet' => 'Banquet',
            in_array($lower, ['housekeeping', 'hk'], true) => 'Housekeeping',
            default => $clean,
        };
    }

    private static function normalizeLocation(string $raw): string
    {
        $clean = trim($raw);
        if (strtolower($clean) === 'kitchen') {
            return 'Kitchen';
        }

        return $clean;
    }

    private static function buildIdentityBase(array $row): string
    {
        return implode('|', [
            (string) ($row['parsed_date'] ?? ''),
            strtolower(trim((string) ($row['department_name'] ?? ''))),
            strtolower(trim((string) ($row['location'] ?? ''))),
            strtolower(trim((string) ($row['item_code'] ?? ''))),
            strtolower(trim((string) ($row['item_name'] ?? ''))),
            strtolower(trim((string) ($row['cause'] ?? ''))),
            strtolower(trim((string) ($row['lb_by'] ?? ''))),
            strtolower(trim((string) ($row['reported_by'] ?? ''))),
            strtolower(trim((string) ($row['remarks'] ?? ''))),
        ]);
    }

    /**
     * Mem-parsing file Excel/CSV 16 kolom Lost & Breakage untuk preview incremental (SHA-256 + fingerprint kejadian).
     */
    public function parseForPreview(UploadedFile $file, ?int $replaceReportId = null): array
    {
        $notReplaced = fn ($q) => $q->when($replaceReportId, fn ($q, $id) => $q->where('lost_breakage_report_id', '!=', $id));
        $realPath = $file->getRealPath();
        $fileHash = hash_file('sha256', $realPath);
        $duplicateReport = LostBreakageReport::where('file_hash_sha256', $fileHash)
            ->when($replaceReportId, fn ($q, $id) => $q->where('id', '!=', $id))
            ->first();

        $spreadsheet = IOFactory::load($realPath);
        $sheet = $spreadsheet->getActiveSheet();
        $highestRow = $sheet->getHighestRow();

        // Auto-deteksi baris header (bisa di baris 1 seperti CSV/Excel asli, atau baris 2 setelah judul laporan).
        $headerRow = null;
        for ($r = 1; $r <= min(5, $highestRow); $r++) {
            $colA = strtolower($this->readTextCell($sheet, "A{$r}"));
            $colE = strtolower($this->readTextCell($sheet, "E{$r}"));
            $colF = strtolower($this->readTextCell($sheet, "F{$r}"));
            if (in_array($colA, ['date', 'tanggal'], true) && ($colE !== '' || $colF !== '')) {
                $headerRow = $r;
                break;
            }
        }
        $startRow = $headerRow !== null ? $headerRow + 1 : 2;

        if ($highestRow < $startRow) {
            return $this->emptyPreviewResult($fileHash, $file->getClientOriginalName(), $duplicateReport, [
                'File Excel tidak memiliki baris data setelah header kolom.',
            ]);
        }

        $rawRows = [];
        for ($row = $startRow; $row <= $highestRow; $row++) {
            [$rawDate, $parsedDate] = $this->parseExcelDate($sheet, "A{$row}");
            $dept = self::normalizeDepartment($this->readTextCell($sheet, "B{$row}"));
            $rawDept = $this->readTextCell($sheet, "B{$row}");
            $location = self::normalizeLocation($this->readTextCell($sheet, "C{$row}"));
            $itemCode = $this->readTextCell($sheet, "D{$row}");
            $itemDesc = $this->readTextCell($sheet, "E{$row}");
            $rawCategory = $this->readTextCell($sheet, "F{$row}");
            $cause = $this->readTextCell($sheet, "J{$row}");
            $lbBy = $this->readTextCell($sheet, "K{$row}");
            $reportedBy = $this->readTextCell($sheet, "L{$row}");
            $verifiedBy = $this->readTextCell($sheet, "M{$row}");
            $action = $this->readTextCell($sheet, "N{$row}");
            $remarks = $this->readTextCell($sheet, "O{$row}");
            $monthLabel = $this->readTextCell($sheet, "P{$row}");
            $rawRecordCode = $this->readTextCell($sheet, "Q{$row}");

            // Abaikan baris kosong (misal ratusan baris kosong `,,,,,,,,,,,,,,,` di akhir file CSV/Excel).
            if (
                ($rawDate === null || trim((string) $rawDate) === '')
                && $rawDept === ''
                && $location === ''
                && $itemCode === ''
                && $itemDesc === ''
                && $rawCategory === ''
            ) {
                continue;
            }

            if ($rawDate !== null && preg_match('/^(total|summary|grand total)$/i', trim((string) $rawDate))) {
                continue;
            }

            $qty = (int) round($this->readNumericCell($sheet, "G{$row}"));
            $unitCost = round($this->readNumericCell($sheet, "H{$row}"), 2);
            $sheetBreakageVal = round($this->readNumericCell($sheet, "I{$row}"), 2);
            $breakageValue = $sheetBreakageVal > 0 ? $sheetBreakageVal : round(max(0, $qty) * max(0.0, $unitCost), 2);
            $category = self::normalizeCategory($rawCategory);

            if ($monthLabel === '' && $parsedDate) {
                $monthLabel = Carbon::createFromFormat('Y-m-d', $parsedDate)->format('M-Y');
            }

            $rawRows[] = [
                'row_number' => $row,
                'raw_date' => $rawDate,
                'parsed_date' => $parsedDate,
                'department_name' => $rawDept !== '' ? $dept : '',
                'location' => $location,
                'item_code' => $itemCode !== '' ? $itemCode : null,
                'item_name' => $itemDesc,
                'raw_category' => $rawCategory,
                'category' => $category,
                'qty' => $qty,
                'unit_price' => $unitCost,
                'total_value' => $breakageValue,
                'cause' => $cause !== '' ? $cause : null,
                'lb_by' => $lbBy !== '' ? $lbBy : null,
                'reported_by' => $reportedBy !== '' ? $reportedBy : null,
                'verified_by' => $verifiedBy !== '' ? $verifiedBy : null,
                'action' => $action !== '' ? $action : null,
                'remarks' => $remarks !== '' ? $remarks : null,
                'month_label' => $monthLabel !== '' ? $monthLabel : null,
                'record_code' => $rawRecordCode !== '' ? $rawRecordCode : null,
            ];
        }

        $detectedDates = array_values(array_filter(array_column($rawRows, 'parsed_date')));
        if (empty($detectedDates)) {
            return $this->emptyPreviewResult($fileHash, $file->getClientOriginalName(), $duplicateReport, [
                'Tidak ditemukan tanggal valid di kolom A (Date).',
            ]);
        }

        $periodCounts = array_count_values(array_map(fn (string $d) => substr($d, 0, 7), $detectedDates));
        arsort($periodCounts);
        $periodMonth = (string) array_key_first($periodCounts);

        // Hitung occurrence fingerprint per kejadian sehingga beberapa baris item sama pada hari yang sama tetap tersimpan lengkap.
        $occurrenceCounter = [];
        foreach ($rawRows as $idx => $item) {
            $base = self::buildIdentityBase($item);
            $occ = ($occurrenceCounter[$base] ?? 0) + 1;
            $occurrenceCounter[$base] = $occ;
            $rawRows[$idx]['row_fingerprint'] = $item['parsed_date'] ? hash('sha256', "{$base}#{$occ}") : null;
        }

        $uniqueDates = array_flip($detectedDates);
        $savedByFingerprint = LostBreakageRecord::query()
            ->tap($notReplaced)
            ->whereDate('record_date', '>=', min($detectedDates))
            ->whereDate('record_date', '<=', max($detectedDates))
            ->get()
            ->filter(fn (LostBreakageRecord $r) => $r->record_date && isset($uniqueDates[$r->record_date->format('Y-m-d')]) && ! empty($r->row_fingerprint))
            ->keyBy('row_fingerprint');

        $codesInFile = array_values(array_filter(array_column($rawRows, 'record_code')));
        $savedCodes = $codesInFile === []
            ? collect()
            : LostBreakageRecord::query()
                ->tap($notReplaced)
                ->whereIn('record_code', $codesInFile)
                ->pluck('record_code')
                ->flip();

        $today = Carbon::now('Asia/Makassar')->format('Y-m-d');
        $seenCodes = [];
        $rows = [];
        $errors = [];
        $counts = ['valid' => 0, 'existing' => 0, 'changed' => 0, 'error' => 0];
        $sumQty = 0;
        $sumValue = 0.0;

        foreach ($rawRows as $item) {
            $rowErrors = [];
            $parsedDate = $item['parsed_date'];
            $fingerprint = $item['row_fingerprint'];
            $existing = $fingerprint ? $savedByFingerprint->get($fingerprint) : null;

            if ($existing) {
                $same = (int) $existing->total_qty === $item['qty']
                    && abs((float) $existing->unit_price - $item['unit_price']) < 0.01
                    && abs((float) $existing->total_value - $item['total_value']) < 0.01;
                $status = $same ? 'existing' : 'changed';
                if (! $same) {
                    $rowErrors[] = "Kejadian sudah tersimpan dengan Qty/Nilai berbeda ({$existing->total_qty} pcs); tidak ditimpa";
                }
            } else {
                if (! $parsedDate) {
                    $rowErrors[] = 'Format tanggal tidak valid';
                } elseif ($parsedDate > $today) {
                    $rowErrors[] = 'Tanggal belum terjadi (cek kolom Date di Excel)';
                }
                if ($item['department_name'] === '') {
                    $rowErrors[] = 'Department wajib diisi';
                }
                if ($item['location'] === '') {
                    $rowErrors[] = 'Location wajib diisi';
                }
                if ($item['item_name'] === '') {
                    $rowErrors[] = 'Item Description wajib diisi';
                }
                if (! $item['category']) {
                    $rowErrors[] = 'Category wajib diisi';
                }
                if ($item['qty'] <= 0) {
                    $rowErrors[] = 'Qty harus lebih dari 0';
                }
                if ($item['unit_price'] < 0 || $item['total_value'] < 0) {
                    $rowErrors[] = 'Unit Cost / Breakage Value tidak boleh negatif';
                }
                if ($item['record_code'] !== null) {
                    if (! preg_match('/^[A-Za-z0-9._-]{1,50}$/', $item['record_code'])) {
                        $rowErrors[] = 'Format ID Laporan tidak valid';
                    } elseif (isset($seenCodes[$item['record_code']])) {
                        $rowErrors[] = 'ID Laporan ganda di dalam file';
                    } elseif ($savedCodes->has($item['record_code'])) {
                        $rowErrors[] = "ID Laporan {$item['record_code']} sudah dipakai";
                    }
                }
                $status = $rowErrors ? 'error' : 'valid';
            }

            if ($item['record_code'] !== null) {
                $seenCodes[$item['record_code']] = true;
            }
            $counts[$status]++;

            if ($status === 'valid') {
                $sumQty += $item['qty'];
                $sumValue = round($sumValue + $item['total_value'], 2);
            } elseif ($rowErrors) {
                $errors = array_merge($errors, $rowErrors);
            }

            $displayCode = $item['record_code']
                ?? ($existing?->record_code ?: ($parsedDate ? ('LB-'.str_replace('-', '', $parsedDate).'-001') : '-'));

            $rows[] = [
                'row_number' => $item['row_number'],
                'date' => $parsedDate ?? $item['raw_date'],
                'department_name' => $item['department_name'] !== '' ? $item['department_name'] : 'F&B',
                'location' => $item['location'],
                'item_code' => $item['item_code'],
                'item_name' => $item['item_name'],
                'category' => $item['category'] ?? $item['raw_category'],
                'raw_category' => $item['raw_category'],
                'qty' => $item['qty'],
                'lost_qty' => 0,
                'breakage_qty' => $item['qty'],
                'total_qty' => $item['qty'],
                'unit_price' => $item['unit_price'],
                'total_value' => $item['total_value'],
                'cause' => $item['cause'],
                'lb_by' => $item['lb_by'],
                'reported_by' => $item['reported_by'],
                'verified_by' => $item['verified_by'],
                'action' => $item['action'],
                'remarks' => $item['remarks'],
                'month_label' => $item['month_label'],
                'row_fingerprint' => $item['row_fingerprint'],
                'record_code' => $item['record_code'],
                'display_record_code' => $displayCode,
                'status' => $status,
                'is_valid' => $status === 'valid',
                'errors' => $rowErrors,
            ];
        }

        return [
            'file_hash' => $fileHash,
            'original_filename' => $file->getClientOriginalName(),
            'period_month' => $periodMonth,
            'is_duplicate_file' => (bool) $duplicateReport,
            'is_duplicate' => (bool) $duplicateReport,
            'duplicate_batch' => $duplicateReport?->report_code,
            'duplicate_code' => $duplicateReport?->report_code,
            'rows' => $rows,
            'valid_count' => $counts['valid'],
            'existing_count' => $counts['existing'],
            'changed_count' => $counts['changed'],
            'error_count' => $counts['error'],
            'total_lost_qty' => 0,
            'total_breakage_qty' => $sumQty,
            'total_qty' => $sumQty,
            'total_value' => round($sumValue, 2),
            'errors' => $errors,
        ];
    }

    private function emptyPreviewResult(
        string $fileHash,
        string $filename,
        ?LostBreakageReport $duplicateReport,
        array $errors
    ): array {
        return [
            'file_hash' => $fileHash,
            'original_filename' => $filename,
            'period_month' => null,
            'is_duplicate_file' => (bool) $duplicateReport,
            'is_duplicate' => (bool) $duplicateReport,
            'duplicate_batch' => $duplicateReport?->report_code,
            'duplicate_code' => $duplicateReport?->report_code,
            'rows' => [],
            'valid_count' => 0,
            'existing_count' => 0,
            'changed_count' => 0,
            'error_count' => 1,
            'total_lost_qty' => 0,
            'total_breakage_qty' => 0,
            'total_qty' => 0,
            'total_value' => 0,
            'errors' => $errors,
        ];
    }

    /**
     * Commit preview atau manual entry menjadi satu batch Lost & Breakage + Laporan Departemen F&B.
     */
    public function commitPreview(
        array $preview,
        User $user,
        ?string $notes = null,
        string $intent = 'submit',
        ?DepartmentReport $replace = null
    ): LostBreakageReport {
        if (! empty($preview['is_duplicate_file'])) {
            throw new \RuntimeException('File dengan hash SHA-256 ini sudah pernah diimpor sebelumnya.');
        }

        $validRows = array_values(array_filter(
            $preview['rows'] ?? [],
            fn (array $r) => ($r['status'] ?? (! empty($r['is_valid']) ? 'valid' : 'error')) === 'valid'
        ));

        if (empty($validRows)) {
            throw new \RuntimeException('Tidak ada item baru yang valid untuk disimpan.');
        }

        return DB::transaction(function () use ($preview, $validRows, $user, $notes, $intent, $replace): LostBreakageReport {
            $oldReport = $replace?->lostBreakageReport;

            $periodMonth = $preview['period_month'];
            $code = LostBreakageReport::generateCode($periodMonth);

            $totalLost = (int) collect($validRows)->sum('lost_qty');
            $totalBreakage = (int) collect($validRows)->sum('breakage_qty');
            $totalQty = (int) collect($validRows)->sum('total_qty');
            $totalValue = round((float) collect($validRows)->sum('total_value'), 2);
            $isDraft = $intent === 'draft' && ! $replace;

            $report = LostBreakageReport::create([
                'report_code' => $code,
                'period_month' => $periodMonth,
                'total_lost_qty' => $totalLost,
                'total_breakage_qty' => $totalBreakage,
                'total_qty' => $totalQty,
                'total_value' => $totalValue,
                'original_filename' => $preview['original_filename'] ?? 'uploaded_lost_breakage.xlsx',
                'file_hash_sha256' => $preview['file_hash'],
                'source_type' => $preview['source_type'] ?? 'excel_import',
                'status' => $isDraft ? LostBreakageReport::STATUS_DRAFT : LostBreakageReport::STATUS_SUBMITTED,
                'imported_by' => $user->id,
                'imported_at' => now(),
                'submitted_at' => $isDraft ? null : now(),
                'notes' => $notes,
            ]);

            foreach ($validRows as $r) {
                $qty = (int) ($r['qty'] ?? $r['total_qty'] ?? 0);
                $lostQty = (int) ($r['lost_qty'] ?? 0);
                $breakageQty = (int) ($r['breakage_qty'] ?? $qty);
                $unitPrice = round((float) ($r['unit_price'] ?? 0), 2);
                $totalVal = isset($r['total_value'])
                    ? round((float) $r['total_value'], 2)
                    : round($qty * $unitPrice, 2);
                $location = trim((string) ($r['location'] ?? $r['outlet'] ?? ''));

                LostBreakageRecord::create([
                    'lost_breakage_report_id' => $report->id,
                    'record_code' => ! empty($r['record_code'])
                        ? $r['record_code']
                        : LostBreakageRecord::generateCode($r['date']),
                    'record_date' => $r['date'],
                    'department_name' => $r['department_name'] ?: 'F&B',
                    'location' => $location,
                    'outlet' => $location,
                    'item_code' => $r['item_code'] ?? null,
                    'category' => $r['category'],
                    'item_name' => $r['item_name'],
                    'lost_qty' => $lostQty,
                    'breakage_qty' => $breakageQty,
                    'total_qty' => $qty,
                    'unit_price' => $unitPrice,
                    'total_value' => $totalVal,
                    'cause' => $r['cause'] ?? null,
                    'lb_by' => $r['lb_by'] ?? null,
                    'reported_by' => $r['reported_by'] ?? null,
                    'verified_by' => $r['verified_by'] ?? null,
                    'action' => $r['action'] ?? null,
                    'remarks' => $r['remarks'] ?? ($r['notes'] ?? null),
                    'month_label' => $r['month_label'] ?? Carbon::parse($r['date'])->format('M-Y'),
                    'row_fingerprint' => $r['row_fingerprint'] ?? null,
                    'notes' => $r['remarks'] ?? ($r['notes'] ?? null),
                ]);
            }

            if ($oldReport) {
                $replace->update(['lost_breakage_report_id' => $report->id]);
                $oldReport->records()->delete();
                $oldReport->delete();
            }

            AuditLog::record(
                $user,
                'lost_breakage_report.import',
                'Lost & Breakage',
                "Laporan Lost & Breakage {$report->report_code} disimpan ({$report->records()->count()} kejadian, {$report->total_qty} pcs, Rp ".number_format((float) $report->total_value, 0, ',', '.').').',
                ['report_code' => $report->report_code, 'sha256' => $preview['file_hash']]
            );

            $this->attachReport(
                $report,
                $user,
                $intent,
                $replace,
                $report->source_type === 'manual' ? 'input manual' : "file {$report->original_filename}"
            );

            return $report->load(['importer:id,name', 'reviewer:id,name', 'approver:id,name', 'records', 'departmentReport:id,report_code']);
        });
    }

    /**
     * Input manual satu kejadian Lost & Breakage sesuai 16 kolom template Excel.
     *
     * @param  array<string, mixed>  $data
     */
    public function manualEntry(array $data, User $user, string $intent = 'submit', ?DepartmentReport $replace = null): LostBreakageReport
    {
        $date = $data['record_date'];
        $qty = (int) ($data['qty'] ?? 0);
        if ($qty <= 0) {
            throw new \RuntimeException('Qty harus lebih dari 0.');
        }

        $oldId = $replace?->lost_breakage_report_id;
        $code = trim((string) ($data['record_code'] ?? ''));
        if (
            $code !== ''
            && LostBreakageRecord::where('record_code', $code)
                ->when($oldId, fn ($q) => $q->where('lost_breakage_report_id', '!=', $oldId))
                ->exists()
        ) {
            throw new \RuntimeException("ID Laporan {$code} sudah digunakan pada catatan lain.");
        }

        $dept = self::normalizeDepartment((string) ($data['department_name'] ?? 'F&B'));
        $location = self::normalizeLocation((string) ($data['location'] ?? ''));
        $itemCode = trim((string) ($data['item_code'] ?? ''));
        $itemName = trim((string) $data['item_name']);
        $unitPrice = round((float) ($data['unit_price'] ?? 0), 2);
        $totalValue = round($qty * $unitPrice, 2);
        $cause = trim((string) ($data['cause'] ?? ''));
        $lbBy = trim((string) ($data['lb_by'] ?? ''));
        $reportedBy = trim((string) ($data['reported_by'] ?? ''));
        $verifiedBy = trim((string) ($data['verified_by'] ?? ''));
        $action = trim((string) ($data['action'] ?? ''));
        $remarks = trim((string) ($data['remarks'] ?? ''));

        return $this->commitPreview([
            'is_duplicate_file' => false,
            'period_month' => substr($date, 0, 7),
            'original_filename' => 'Input manual',
            'source_type' => 'manual',
            'file_hash' => hash('sha256', "lb-manual|{$date}|{$dept}|{$location}|{$itemName}|{$user->id}|".microtime(true)),
            'rows' => [[
                'status' => 'valid',
                'date' => $date,
                'department_name' => $dept,
                'location' => $location,
                'item_code' => $itemCode !== '' ? $itemCode : null,
                'item_name' => $itemName,
                'category' => $data['category'],
                'qty' => $qty,
                'lost_qty' => 0,
                'breakage_qty' => $qty,
                'total_qty' => $qty,
                'unit_price' => $unitPrice,
                'total_value' => $totalValue,
                'cause' => $cause !== '' ? $cause : null,
                'lb_by' => $lbBy !== '' ? $lbBy : null,
                'reported_by' => $reportedBy !== '' ? $reportedBy : null,
                'verified_by' => $verifiedBy !== '' ? $verifiedBy : null,
                'action' => $action !== '' ? $action : null,
                'remarks' => $remarks !== '' ? $remarks : null,
                'month_label' => Carbon::createFromFormat('Y-m-d', $date)->format('M-Y'),
                'record_code' => $code !== '' ? $code : null,
            ]],
        ], $user, $remarks !== '' ? $remarks : null, $intent, $replace);
    }

    /** Unduh template Excel resmi 16 kolom Lost & Breakage Swiss-Belhotel. */
    public function downloadTemplate(): StreamedResponse
    {
        $spreadsheet = new Spreadsheet;
        $ws = $spreadsheet->getActiveSheet();
        $ws->setTitle('Lost & Breakage');

        $headers = [
            'A1' => 'Date',
            'B1' => 'Department',
            'C1' => 'Location',
            'D1' => 'Item Code',
            'E1' => 'Item Description',
            'F1' => 'Category',
            'G1' => 'Qty',
            'H1' => 'Unit Cost (IDR)',
            'I1' => 'Breakage Value (IDR)',
            'J1' => 'Cause',
            'K1' => 'L & B By',
            'L1' => 'Reported By',
            'M1' => 'Verified By',
            'N1' => 'Action',
            'O1' => 'Remarks',
            'P1' => 'Month',
        ];
        foreach ($headers as $cell => $label) {
            $ws->setCellValue($cell, $label);
        }

        $examples = [
            ['2026-10-01', 'Banquet', 'Banquet', 'WG-0001', 'Water Goblet', 'Glassware', 1, 7040, '=G2*H2', 'Guest Damage', 'Intan Casual', 'Enal', 'Supervisor', 'Monitor', 'Ditemukan dalam keadaan pecah di Samalona Ballroom', 'Oct-2026'],
            ['2026-10-02', 'F&B', 'Swiss Cafe', 'RG-0001', 'Rock Glass', 'Glassware', 3, 9600, '=G3*H3', 'Staff Handling', 'Wahyu', 'Wahyu', 'Supervisor', 'Staff Briefing', 'Jatuh pada saat clear up', 'Oct-2026'],
        ];
        foreach ($examples as $idx => $vals) {
            $r = $idx + 2;
            foreach ($vals as $colIdx => $val) {
                $col = chr(ord('A') + $colIdx);
                $ws->setCellValue("{$col}{$r}", $val);
            }
        }

        $ws->getStyle('A1:P1')->getFont()->setBold(true);
        $ws->getStyle('A1:P1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
        $ws->getStyle('A1:P1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('DDEBF7');
        $ws->getStyle('A1:P3')->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);

        $widths = [
            'A' => 13, 'B' => 14, 'C' => 18, 'D' => 12, 'E' => 24, 'F' => 22,
            'G' => 8, 'H' => 16, 'I' => 20, 'J' => 24, 'K' => 18, 'L' => 16,
            'M' => 14, 'N' => 15, 'O' => 36, 'P' => 12,
        ];
        foreach ($widths as $col => $w) {
            $ws->getColumnDimension($col)->setWidth($w);
        }

        return response()->streamDownload(function () use ($spreadsheet): void {
            (new Xlsx($spreadsheet))->save('php://output');
        }, 'Template_Lost_Breakage_Report.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /** Hapus batch beserta seluruh catatan dan Laporan Departemen terkait. */
    public function deleteReport(LostBreakageReport $report, User $user): void
    {
        DB::transaction(function () use ($report, $user): void {
            AuditLog::record(
                $user,
                'lost_breakage_report.deleted',
                'Lost & Breakage',
                "Lost & Breakage {$report->report_code} ({$report->period_month}) dihapus ({$report->records()->count()} item, {$report->total_qty} pcs).",
                ['report_code' => $report->report_code, 'sha256' => $report->file_hash_sha256]
            );
            $report->departmentReport?->histories()->delete();
            $report->departmentReport?->delete();
            $report->records()->delete();
            $report->delete();
        });
    }

    /** Template laporan F&B non-manual untuk Lost & Breakage. */
    public function reportTemplate(): ReportTemplate
    {
        return ReportTemplate::updateOrCreate(['code' => 'FNB-LOST-BREAKAGE'], [
            'department_id' => Department::where('code', 'FNB')->value('id'),
            'name' => 'Lost & Breakage Report (F&B)',
            'name_en' => 'Lost & Breakage Report (F&B)',
            'description' => 'Catatan barang hilang & pecah/rusak format 16 kolom Swiss-Belhotel.',
            'description_en' => 'Lost & breakage inventory log aligned with the 16-column Swiss-Belhotel template.',
            'columns_schema' => [
                ['key' => 'record_date', 'label' => 'Date', 'label_en' => 'Date', 'type' => 'date'],
                ['key' => 'department_name', 'label' => 'Department', 'label_en' => 'Department', 'type' => 'text'],
                ['key' => 'location', 'label' => 'Location', 'label_en' => 'Location', 'type' => 'text'],
                ['key' => 'item_code', 'label' => 'Item Code', 'label_en' => 'Item Code', 'type' => 'text'],
                ['key' => 'item_name', 'label' => 'Item Description', 'label_en' => 'Item Description', 'type' => 'text'],
                ['key' => 'category', 'label' => 'Category', 'label_en' => 'Category', 'type' => 'text'],
                ['key' => 'qty', 'label' => 'Qty', 'label_en' => 'Qty', 'type' => 'number', 'sum' => true],
                ['key' => 'unit_price', 'label' => 'Unit Cost (IDR)', 'label_en' => 'Unit Cost (IDR)', 'type' => 'number'],
                ['key' => 'total_value', 'label' => 'Breakage Value (IDR)', 'label_en' => 'Breakage Value (IDR)', 'type' => 'number', 'sum' => true],
                ['key' => 'cause', 'label' => 'Cause', 'label_en' => 'Cause', 'type' => 'text'],
                ['key' => 'lb_by', 'label' => 'L & B By', 'label_en' => 'L & B By', 'type' => 'text'],
                ['key' => 'reported_by', 'label' => 'Reported By', 'label_en' => 'Reported By', 'type' => 'text'],
                ['key' => 'action', 'label' => 'Action', 'label_en' => 'Action', 'type' => 'text'],
                ['key' => 'remarks', 'label' => 'Remarks', 'label_en' => 'Remarks', 'type' => 'text'],
            ],
            'default_rows' => [],
            'is_active' => false,
        ]);
    }

    private function attachReport(
        LostBreakageReport $batch,
        User $user,
        string $intent,
        ?DepartmentReport $replace,
        string $source
    ): DepartmentReport {
        if ($replace) {
            $this->fillReport($replace, $batch);
            $replace->fill(['status' => DepartmentReport::STATUS_SUBMITTED, 'submitted_at' => now()])->save();
            ReportHistory::create([
                'department_report_id' => $replace->id,
                'user_id' => $user->id,
                'from_status' => DepartmentReport::STATUS_RETURNED,
                'to_status' => DepartmentReport::STATUS_SUBMITTED,
                'action' => 'submitted',
                'note' => "Perbaikan dari {$source} disimpan dan dikirim ulang ke HOD.",
                'created_at' => now(),
            ]);
            AuditLog::record($user, 'report.submitted', 'Reports', "Laporan {$replace->report_code} diperbaiki dari Lost & Breakage {$batch->report_code}.");

            return $replace;
        }

        $status = $intent === 'draft' ? DepartmentReport::STATUS_DRAFT : DepartmentReport::STATUS_SUBMITTED;
        $report = $this->newReport($batch, $status, $user->id);
        $report->save();
        ReportHistory::create([
            'department_report_id' => $report->id,
            'user_id' => $user->id,
            'from_status' => null,
            'to_status' => $status,
            'action' => $status === DepartmentReport::STATUS_SUBMITTED ? 'submitted' : 'created',
            'note' => "Lost & Breakage {$batch->report_code} dari {$source} ".($status === DepartmentReport::STATUS_SUBMITTED ? 'dikirim ke HOD.' : 'disimpan sebagai draft.'),
            'created_at' => now(),
        ]);
        AuditLog::record($user, 'report.'.$status, 'Reports', "Laporan {$report->report_code} (Lost & Breakage {$batch->report_code}) disimpan dengan status {$status}.");

        return $report;
    }

    private function newReport(LostBreakageReport $batch, string $status, ?int $creatorId): DepartmentReport
    {
        $fnbId = (int) Department::where('code', 'FNB')->value('id');
        $last = $batch->records()->max('record_date') ?? "{$batch->period_month}-01";
        $report = new DepartmentReport([
            'report_code' => DepartmentReport::nextCode('FNB', $fnbId, (string) $last),
            'department_id' => $fnbId,
            'lost_breakage_report_id' => $batch->id,
            'status' => $status,
            'created_by' => $creatorId,
            'submitted_at' => $status === DepartmentReport::STATUS_DRAFT ? null : now(),
        ]);
        $this->fillReport($report, $batch);

        return $report;
    }

    private function fillReport(DepartmentReport $report, LostBreakageReport $batch): void
    {
        $records = $batch->records()->get();
        $first = $records->first()?->record_date ?? Carbon::parse("{$batch->period_month}-01");
        $last = $records->last()?->record_date ?? $first;
        $label = fn (Carbon $d, string $format) => $d->copy()->locale('id')->translatedFormat($format);
        $range = $first->isSameDay($last) ? $label($last, 'j M Y') : $first->day.'–'.$label($last, 'j M Y');
        $valFormatted = number_format((float) $batch->total_value, 0, ',', '.');

        $report->fill([
            'report_template_id' => $this->reportTemplate()->id,
            'title' => "Lost & Breakage — {$range}",
            'period_type' => $records->count() > 1 ? 'monthly' : 'daily',
            'period_date' => $last->toDateString(),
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
        ]);
    }
}
