<?php

// [WASTAGE-REPORT] Service for handling Excel import & preview for Wastage Reports

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\DepartmentReport;
use App\Models\ReportHistory;
use App\Models\ReportTemplate;
use App\Models\User;
use App\Models\WastageRecord;
use App\Models\WastageReport;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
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

class WastageExcelService
{
    /**
     * [WASTAGE-REPORT] Baca nilai numerik dari sel Excel (termasuk rumus seperti =SUM(...)) dengan aman.
     */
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

        $normalized = str_replace([',', ' '], ['.', ''], trim((string) $raw));

        return is_numeric($normalized) ? (float) $normalized : 0.0;
    }

    /**
     * Membaca dan mem-parsing file Excel Wastage harian untuk preview
     * [WASTAGE-REPORT] Mengadopsi pola POMEC: incremental daily upload (skip existing, warn changed, missing dates)
     */
    public function parseForPreview(UploadedFile $file, ?int $replaceReportId = null): array
    {
        // Revisi laporan yang dikembalikan: baris batch lama tidak dihitung "sudah tersimpan" karena akan diganti.
        $notReplaced = fn ($q) => $q->when($replaceReportId, fn ($q, $id) => $q->where('wastage_report_id', '!=', $id));
        $realPath = $file->getRealPath();
        $fileHash = hash_file('sha256', $realPath);
        $duplicateReport = WastageReport::where('file_hash_sha256', $fileHash)->first();

        $spreadsheet = IOFactory::load($realPath);
        $sheet = $spreadsheet->getActiveSheet();
        $highestRow = $sheet->getHighestRow();

        if ($highestRow < 4) {
            return [
                'file_hash' => $fileHash,
                'original_filename' => $file->getClientOriginalName(),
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
                'duplicate_row_count' => 0,
                'missing_dates' => [],
                'last_saved_date' => null,
                'total_wastage_kg' => 0,
                'total_cover' => 0,
                'kg_per_cover' => 0,
                'errors' => ['File Excel tidak memiliki baris data (data harus mulai dari baris ke-4).'],
            ];
        }

        $wasteKeys = array_keys(WastageRecord::WASTE_FIELDS);
        $rawRows = [];

        // Data mulai dari baris 4
        for ($r = 4; $r <= $highestRow; $r++) {
            $rawDate = $sheet->getCell("A{$r}")->getValue();
            if ($rawDate === null || trim((string) $rawDate) === '') {
                continue;
            }

            $parsedDate = null;
            try {
                if (is_numeric($rawDate)) {
                    $parsedDate = Carbon::instance(Date::excelToDateTimeObject((float) $rawDate))->format('Y-m-d');
                } else {
                    $parsedDate = Carbon::parse($rawDate)->format('Y-m-d');
                }
            } catch (\Throwable) {
                $parsedDate = null;
            }

            $bLunch = round($this->readNumericCell($sheet, "B{$r}"), 2);
            $bDinner = round($this->readNumericCell($sheet, "C{$r}"), 2);
            $bGravity = round($this->readNumericCell($sheet, "D{$r}"), 2);
            $pButcher = round($this->readNumericCell($sheet, "E{$r}"), 2);
            $pMain = round($this->readNumericCell($sheet, "F{$r}"), 2);
            $pPastry = round($this->readNumericCell($sheet, "G{$r}"), 2);
            $pCold = round($this->readNumericCell($sheet, "H{$r}"), 2);
            $plateWaste = round($this->readNumericCell($sheet, "I{$r}"), 2);
            $bBreakfast = round($this->readNumericCell($sheet, "J{$r}"), 2);
            $covers = (int) round($this->readNumericCell($sheet, "L{$r}"));

            $calculatedTotal = round(
                $bLunch + $bDinner + $bGravity + $pButcher + $pMain + $pPastry + $pCold + $plateWaste + $bBreakfast,
                2
            );
            $ytdKg = round($this->readNumericCell($sheet, "M{$r}"), 2);
            $ytdCover = (int) round($this->readNumericCell($sheet, "N{$r}"));
            $kgPerCover = $covers > 0 ? round($calculatedTotal / $covers, 4) : 0.0;
            $rawRecordCode = trim((string) ($sheet->getCell("P{$r}")->getValue() ?? ''));

            $rawRows[] = [
                'row_number' => $r,
                'raw_date' => (string) $rawDate,
                'parsed_date' => $parsedDate,
                'record_code' => $rawRecordCode !== '' ? $rawRecordCode : null,
                'buffet_lunch' => $bLunch,
                'buffet_dinner' => $bDinner,
                'buffet_gravity' => $bGravity,
                'prep_butcher' => $pButcher,
                'prep_main_kitchen' => $pMain,
                'prep_pastry' => $pPastry,
                'prep_cold_kitchen' => $pCold,
                'plate_waste' => $plateWaste,
                'breakfast_cafe' => $bBreakfast,
                'total_kg' => $calculatedTotal,
                'covers' => $covers,
                'ytd_kg' => $ytdKg,
                'ytd_cover' => $ytdCover,
                'kg_per_cover' => $kgPerCover,
            ];
        }

        $parsedDates = collect($rawRows)
            ->pluck('parsed_date')
            ->filter()
            ->unique()
            ->values()
            ->all();

        $periodMonth = collect($parsedDates)
            ->map(fn (string $d) => substr($d, 0, 7))
            ->countBy()
            ->sortDesc()
            ->keys()
            ->first();

        if (! $periodMonth) {
            return [
                'file_hash' => $fileHash,
                'original_filename' => $file->getClientOriginalName(),
                'period_month' => null,
                'is_duplicate_file' => (bool) $duplicateReport,
                'is_duplicate' => (bool) $duplicateReport,
                'duplicate_batch' => $duplicateReport?->report_code,
                'duplicate_code' => $duplicateReport?->report_code,
                'rows' => [],
                'valid_count' => 0,
                'existing_count' => 0,
                'changed_count' => 0,
                'error_count' => max(1, count($rawRows)),
                'duplicate_row_count' => 0,
                'missing_dates' => [],
                'last_saved_date' => null,
                'total_wastage_kg' => 0,
                'total_cover' => 0,
                'kg_per_cover' => 0,
                'errors' => ['Tidak ada tanggal valid di kolom A (mulai baris ke-4) pada file Excel.'],
            ];
        }

        $monthStart = "{$periodMonth}-01";
        $monthEnd = date('Y-m-t', strtotime($monthStart));
        $savedByDate = WastageRecord::with('report:id,report_code')
            ->where($notReplaced)
            ->where(function ($q) use ($monthStart, $monthEnd, $parsedDates) {
                $q->whereBetween('record_date', [$monthStart, $monthEnd]);
                if (! empty($parsedDates)) {
                    $q->orWhereIn('record_date', $parsedDates);
                }
            })
            ->orderBy('id')
            ->get()
            ->keyBy(fn (WastageRecord $rec) => $rec->record_date->format('Y-m-d'));

        $incomingCodes = collect($rawRows)->pluck('record_code')->filter()->unique()->values()->all();
        $savedByCode = ! empty($incomingCodes)
            ? WastageRecord::where($notReplaced)->whereIn('record_code', $incomingCodes)->pluck('record_date', 'record_code')
            : collect();

        $today = now()->toDateString();
        $rows = [];
        $errors = [];
        $seenDates = [];
        $seenRecordCodes = [];
        $counts = ['valid' => 0, 'existing' => 0, 'changed' => 0, 'error' => 0];
        $totalWastageKg = 0.0;
        $totalCover = 0;

        foreach ($rawRows as $item) {
            $parsedDate = $item['parsed_date'];
            $rowErrors = [];
            $existing = $parsedDate ? $savedByDate->get($parsedDate) : null;

            if (! $parsedDate) {
                $rowErrors[] = "Baris {$item['row_number']}: Format tanggal tidak valid ({$item['raw_date']})";
                $status = 'error';
            } elseif ($existing) {
                $same = abs((float) $existing->total_kg - $item['total_kg']) < 0.01
                    && (int) $existing->covers === $item['covers'];
                if ($same) {
                    foreach ($wasteKeys as $k) {
                        if (abs((float) $existing->{$k} - $item[$k]) >= 0.01) {
                            $same = false;
                            break;
                        }
                    }
                }

                $status = $same ? 'existing' : 'changed';
                if (! $same) {
                    $oldKg = number_format((float) $existing->total_kg, 2, ',', '.');
                    $oldCode = $existing->report?->report_code ?? '-';
                    $rowErrors[] = "Berbeda dengan yang tersimpan ({$oldKg} KG / {$existing->covers} cover di batch {$oldCode}); tidak ditimpa. Untuk koreksi tanggal ini, gunakan form Tambah Data Harian.";
                }
            } else {
                $minVal = min(
                    $item['buffet_lunch'],
                    $item['buffet_dinner'],
                    $item['buffet_gravity'],
                    $item['prep_butcher'],
                    $item['prep_main_kitchen'],
                    $item['prep_pastry'],
                    $item['prep_cold_kitchen'],
                    $item['plate_waste'],
                    $item['breakfast_cafe'],
                    $item['covers']
                );
                if ($minVal < 0) {
                    $rowErrors[] = 'Nilai waste atau cover tidak boleh negatif';
                }
                if ($parsedDate > $today) {
                    $rowErrors[] = 'Tanggal belum terjadi (cek tanggal di Excel)';
                }
                if (isset($seenDates[$parsedDate])) {
                    $rowErrors[] = 'Tanggal ganda di dalam file';
                }
                if ($item['record_code'] !== null) {
                    if (! preg_match('/^[A-Za-z0-9._-]{1,50}$/', $item['record_code'])) {
                        $rowErrors[] = 'Format ID Laporan di kolom P tidak valid';
                    } elseif (isset($seenRecordCodes[$item['record_code']])) {
                        $rowErrors[] = 'ID Laporan ganda di dalam file';
                    } elseif ($savedByCode->has($item['record_code'])) {
                        $usedDate = Carbon::parse($savedByCode->get($item['record_code']))->format('Y-m-d');
                        if ($usedDate !== $parsedDate) {
                            $rowErrors[] = "ID Laporan {$item['record_code']} sudah dipakai pada tanggal lain";
                        }
                    }
                }
                $status = $rowErrors ? 'error' : 'valid';
            }

            if ($parsedDate) {
                $seenDates[$parsedDate] = true;
            }
            if ($item['record_code'] !== null) {
                $seenRecordCodes[$item['record_code']] = true;
            }
            $counts[$status]++;

            if ($status === 'valid') {
                $totalWastageKg += $item['total_kg'];
                $totalCover += $item['covers'];
            } elseif ($rowErrors) {
                $errors = array_merge($errors, $rowErrors);
            }

            $displayRecordCode = $item['record_code']
                ?? ($existing?->record_code ?: ($parsedDate ? ('WST-'.str_replace('-', '', $parsedDate).'-001') : '-'));

            $rows[] = [
                'row_number' => $item['row_number'],
                'date' => $parsedDate ?? $item['raw_date'],
                'record_code' => $item['record_code'],
                'display_record_code' => $displayRecordCode,
                'buffet_lunch' => $item['buffet_lunch'],
                'buffet_dinner' => $item['buffet_dinner'],
                'buffet_gravity' => $item['buffet_gravity'],
                'prep_butcher' => $item['prep_butcher'],
                'prep_main_kitchen' => $item['prep_main_kitchen'],
                'prep_pastry' => $item['prep_pastry'],
                'prep_cold_kitchen' => $item['prep_cold_kitchen'],
                'plate_waste' => $item['plate_waste'],
                'breakfast_cafe' => $item['breakfast_cafe'],
                'total_kg' => $item['total_kg'],
                'covers' => $item['covers'],
                'ytd_kg' => $item['ytd_kg'],
                'ytd_cover' => $item['ytd_cover'],
                'kg_per_cover' => $item['kg_per_cover'],
                'status' => $status,
                'is_valid' => $status === 'valid',
                'errors' => $rowErrors,
            ];
        }

        $monthFileDates = collect($rows)
            ->filter(fn (array $r) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $r['date']) && str_starts_with((string) $r['date'], "{$periodMonth}-"))
            ->pluck('date')
            ->all();
        $monthSavedDates = $savedByDate
            ->keys()
            ->filter(fn (string $d) => str_starts_with($d, "{$periodMonth}-"))
            ->values();

        $covered = array_flip([...$monthFileDates, ...$monthSavedDates->all()]);
        $missingDates = [];
        if (! empty($covered)) {
            $lastCovered = max(array_keys($covered));
            for ($d = $monthStart; $d < $lastCovered; $d = date('Y-m-d', strtotime("{$d} +1 day"))) {
                if (! isset($covered[$d])) {
                    $missingDates[] = $d;
                }
            }
        }

        $overallKgPerCover = $totalCover > 0 ? round($totalWastageKg / $totalCover, 4) : 0.0;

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
            'duplicate_row_count' => $counts['existing'] + $counts['changed'],
            'missing_dates' => $missingDates,
            'last_saved_date' => $monthSavedDates->isEmpty() ? null : $monthSavedDates->max(),
            'total_wastage_kg' => round($totalWastageKg, 2),
            'total_cover' => $totalCover,
            'kg_per_cover' => $overallKgPerCover,
            'errors' => $errors,
        ];
    }

    /**
     * Menyimpan hasil preview Excel ke database (hanya tanggal baru yang berstatus valid)
     */
    public function commitPreview(array $preview, User $user, ?string $notes = null, string $intent = 'submit', ?DepartmentReport $replace = null): WastageReport
    {
        $oldReport = $replace?->wastageReport;
        if (! empty($preview['is_duplicate_file'])) {
            throw new \RuntimeException('File dengan hash SHA-256 ini sudah pernah diimpor sebelumnya.');
        }

        $validRows = array_values(array_filter(
            $preview['rows'] ?? [],
            fn (array $r) => ($r['status'] ?? (! empty($r['is_valid']) ? 'valid' : 'error')) === 'valid'
        ));

        if (empty($validRows)) {
            throw new \RuntimeException('Tidak ada tanggal baru yang valid untuk disimpan.');
        }

        $report = DB::transaction(function () use ($preview, $validRows, $user, $notes, $intent, $replace, $oldReport) {
            $dates = array_column($validRows, 'date');
            $alreadySaved = WastageRecord::whereIn('record_date', $dates)
                ->when($oldReport, fn ($q) => $q->where('wastage_report_id', '!=', $oldReport->id))
                ->lockForUpdate()
                ->pluck('record_date')
                ->map(fn ($d) => Carbon::parse($d)->format('Y-m-d'))
                ->all();

            $rowsToInsert = array_values(array_filter(
                $validRows,
                fn (array $r) => ! in_array($r['date'], $alreadySaved, true)
            ));

            if (empty($rowsToInsert)) {
                throw new \RuntimeException('Seluruh tanggal pada file ini sudah tersimpan di database.');
            }

            $periodMonth = $preview['period_month'];
            $code = WastageReport::generateCode($periodMonth);

            $totalWastageKg = round((float) collect($rowsToInsert)->sum('total_kg'), 2);
            $totalCover = (int) collect($rowsToInsert)->sum('covers');
            $kgPerCover = $totalCover > 0 ? round($totalWastageKg / $totalCover, 4) : 0.0;

            $lastRecord = end($rowsToInsert);
            $ytdKg = $lastRecord ? ((float) ($lastRecord['ytd_kg'] ?: $totalWastageKg)) : $totalWastageKg;
            $ytdCover = $lastRecord ? ((int) ($lastRecord['ytd_cover'] ?: $totalCover)) : $totalCover;
            $isDraft = $intent === 'draft';

            $report = WastageReport::create([
                'report_code' => $code,
                'period_month' => $periodMonth,
                'total_wastage_kg' => $totalWastageKg,
                'total_cover' => $totalCover,
                'kg_per_cover' => $kgPerCover,
                'ytd_kg' => $ytdKg,
                'ytd_cover' => $ytdCover,
                'original_filename' => $preview['original_filename'] ?? 'uploaded_wastage.xlsx',
                'file_hash_sha256' => $preview['file_hash'],
                'source_type' => $preview['source_type'] ?? 'excel_import',
                'status' => $isDraft ? WastageReport::STATUS_DRAFT : WastageReport::STATUS_SUBMITTED,
                'imported_by' => $user->id,
                'imported_at' => now(),
                'submitted_at' => $isDraft ? null : now(),
                'notes' => $notes,
            ]);

            foreach ($rowsToInsert as $r) {
                WastageRecord::create([
                    'wastage_report_id' => $report->id,
                    'record_code' => ! empty($r['record_code'])
                        ? $r['record_code']
                        : WastageRecord::generateCode($r['date']),
                    'record_date' => $r['date'],
                    'buffet_lunch' => $r['buffet_lunch'],
                    'buffet_dinner' => $r['buffet_dinner'],
                    'buffet_gravity' => $r['buffet_gravity'],
                    'prep_butcher' => $r['prep_butcher'],
                    'prep_main_kitchen' => $r['prep_main_kitchen'],
                    'prep_pastry' => $r['prep_pastry'],
                    'prep_cold_kitchen' => $r['prep_cold_kitchen'],
                    'plate_waste' => $r['plate_waste'],
                    'breakfast_cafe' => $r['breakfast_cafe'],
                    'total_kg' => $r['total_kg'],
                    'covers' => $r['covers'],
                    'ytd_kg' => $r['ytd_kg'],
                    'ytd_cover' => $r['ytd_cover'],
                    'kg_per_cover' => $r['kg_per_cover'],
                ]);
            }

            if ($oldReport) {
                // Laporan departemen pindah ke batch baru dulu, lalu batch lama dibuang.
                $replace->update(['wastage_report_id' => $report->id]);
                $oldReport->records()->delete();
                $oldReport->delete();
            }

            WastageReport::recalculateYearYtd(substr($periodMonth, 0, 4));
            $report->refresh();

            AuditLog::record(
                $user,
                'wastage_report.import',
                'Wastage Report',
                "Laporan Wastage {$report->report_code} berhasil diimpor ({$report->records()->count()} tanggal baru, {$report->total_wastage_kg} KG, {$report->total_cover} Cover).",
                ['report_code' => $report->report_code, 'sha256' => $preview['file_hash']]
            );

            $this->attachReport($report, $user, $intent, $replace, $report->source_type === 'manual' ? 'input manual' : "file {$report->original_filename}");

            return $report->load(['importer:id,name', 'reviewer:id,name', 'records']);
        });

        return $report;
    }

    /**
     * Download template Excel resmi Wastage Report
     */
    public function downloadTemplate(): StreamedResponse
    {
        return $this->streamWorkbook($this->workbook(), 'Template_Wastage_Report_Daily.xlsx');
    }

    /**
     * Lembar Food Waste dengan tata letak template. Tanpa $records berisi satu baris contoh;
     * dengan $records berisi data harian dan baris TOTAL (untuk ekspor Excel).
     *
     * @param  Collection<int, WastageRecord>|null  $records
     */
    private function workbook(?Collection $records = null, string $title = 'FOOD WASTE SWISS-BELHOTEL WATERFRONT MAKASSAR'): Spreadsheet
    {
        $spreadsheet = new Spreadsheet;
        $ws = $spreadsheet->getActiveSheet();
        $ws->setTitle('Food Waste Daily');

        $ws->setCellValue('A1', $title);
        $ws->mergeCells('A1:P1');

        $ws->setCellValue('A2', 'Date');
        $ws->setCellValue('B2', 'Buffet Lunch, Dinner, Gravity');
        $ws->setCellValue('E2', 'Preparation');
        $ws->setCellValue('I2', 'Plate Waste');
        $ws->setCellValue('J2', 'Breakfast Swiss Café');
        $ws->setCellValue('K2', 'TOTAL KG/Day');
        $ws->setCellValue('L2', 'COVER');
        $ws->setCellValue('M2', 'KG YTD');
        $ws->setCellValue('N2', 'COVER YTD');
        $ws->setCellValue('O2', 'KG/COVER');
        $ws->setCellValue('P2', 'ID Laporan');

        $subHeaders = [
            'B3' => 'Lunch', 'C3' => 'Dinner', 'D3' => 'Gravity',
            'E3' => 'Butcher', 'F3' => 'Main Kitchen', 'G3' => 'Pastry', 'H3' => 'Cold Kitchen',
        ];
        foreach ($subHeaders as $cell => $lbl) {
            $ws->setCellValue($cell, $lbl);
        }

        foreach (['A2:A3', 'B2:D2', 'E2:H2', 'I2:I3', 'J2:J3', 'K2:K3', 'L2:L3', 'M2:M3', 'N2:N3', 'O2:O3', 'P2:P3'] as $range) {
            $ws->mergeCells($range);
        }

        if ($records !== null) {
            return $this->fillWorkbookRows($spreadsheet, $records);
        }

        // Contoh baris 4
        $ws->setCellValue('A4', '2026-10-01');
        $ws->setCellValue('B4', 1);
        $ws->setCellValue('C4', 0);
        $ws->setCellValue('D4', 1);
        $ws->setCellValue('E4', 0);
        $ws->setCellValue('F4', 6);
        $ws->setCellValue('G4', 10);
        $ws->setCellValue('H4', 2);
        $ws->setCellValue('I4', 1);
        $ws->setCellValue('J4', 3);
        $ws->setCellValue('K4', '=SUM(B4:J4)');
        $ws->setCellValue('L4', 668);
        $ws->setCellValue('M4', 24);
        $ws->setCellValue('N4', 668);
        $ws->setCellValue('O4', '=IF(L4=0,0,K4/L4)');
        $ws->setCellValue('P4', 'WST-20261001-001');

        // Styling
        $ws->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $ws->getStyle('A1:P3')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
        $ws->getStyle('A2:P3')->getFont()->setBold(true);
        $ws->getStyle('A2:P3')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('DDEBF7');
        $ws->getStyle('A2:P4')->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);

        foreach (range('A', 'O') as $c) {
            $ws->getColumnDimension($c)->setWidth(14);
        }
        $ws->getColumnDimension('P')->setWidth(20);

        return $spreadsheet;
    }

    /** @param  Collection<int, WastageRecord>  $records */
    private function fillWorkbookRows(Spreadsheet $spreadsheet, Collection $records): Spreadsheet
    {
        $ws = $spreadsheet->getActiveSheet();
        $fieldCols = ['B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J'];
        $fields = array_keys(WastageRecord::WASTE_FIELDS);
        $row = 4;
        foreach ($records as $rec) {
            $ws->setCellValue("A{$row}", $rec->record_date->format('Y-m-d'));
            foreach ($fields as $i => $field) {
                $ws->setCellValue($fieldCols[$i].$row, (float) $rec->{$field});
            }
            $ws->setCellValue("K{$row}", (float) $rec->total_kg);
            $ws->setCellValue("L{$row}", (int) $rec->covers);
            $ws->setCellValue("M{$row}", (float) $rec->ytd_kg);
            $ws->setCellValue("N{$row}", (int) $rec->ytd_cover);
            $ws->setCellValue("O{$row}", (float) $rec->kg_per_cover);
            $ws->setCellValue("P{$row}", $rec->record_code);
            $row++;
        }
        $last = $row - 1;
        if ($records->isEmpty()) {
            $ws->mergeCells("A{$row}:P{$row}");
            $ws->setCellValue("A{$row}", 'Belum ada data wastage untuk periode ini.');
            $ws->getStyle("A{$row}")->getFont()->setItalic(true)->getColor()->setRGB('64748B');
            $ws->getStyle("A{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $ws->getStyle("A2:P{$row}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);

            return $spreadsheet;
        }
        $ws->setCellValue("A{$row}", 'TOTAL');
        foreach ([...$fieldCols, 'K', 'L'] as $col) {
            $ws->setCellValue("{$col}{$row}", "=SUM({$col}4:{$col}{$last})");
        }
        $ws->setCellValue("O{$row}", "=IF(L{$row}=0,0,K{$row}/L{$row})");
        $ws->getStyle("A{$row}:P{$row}")->getFont()->setBold(true);
        $ws->getStyle("A2:P{$row}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $ws->getStyle("O4:O{$row}")->getNumberFormat()->setFormatCode('0.0000');

        return $spreadsheet;
    }

    private function streamWorkbook(Spreadsheet $spreadsheet, string $filename): StreamedResponse
    {
        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * Ekspor Excel data harian (bulan YYYY-MM atau tahun YYYY) dengan tata letak template.
     * $finalOnly: GM / read-only hanya mendapat data laporan final, sama seperti di halaman.
     */
    public function exportExcel(string $period, bool $finalOnly = false): StreamedResponse
    {
        $isYear = strlen($period) === 4;
        [$start, $end] = $isYear
            ? ["{$period}-01-01", "{$period}-12-31"]
            : ["{$period}-01", Carbon::parse("{$period}-01")->endOfMonth()->toDateString()];
        $records = WastageRecord::whereBetween('record_date', [$start, $end])
            ->when($finalOnly, fn ($q) => $q->whereHas('report', fn ($r) => $r->where('status', WastageReport::STATUS_APPROVED)))
            ->orderBy('record_date')->orderBy('id')->get();
        $label = $isYear ? $period : Carbon::parse("{$period}-01")->locale('id')->translatedFormat('F Y');

        return $this->streamWorkbook(
            $this->workbook($records, 'FOOD WASTE SWISS-BELHOTEL WATERFRONT MAKASSAR — '.mb_strtoupper($label)),
            "food_waste_{$period}.xlsx"
        );
    }

    // ---------------------------------------------------------------------
    // Alur laporan: tiap batch Wastage dibawa oleh satu Laporan Departemen F&B
    // (Staf -> HOD -> GM), sama seperti batch POMEC.
    // ---------------------------------------------------------------------

    /** Template laporan F&B untuk Wastage (tidak muncul di form laporan manual). */
    public function reportTemplate(): ReportTemplate
    {
        return ReportTemplate::updateOrCreate(['code' => 'FNB-WASTAGE'], [
            'department_id' => Department::where('code', 'FNB')->value('id'),
            'name' => 'Wastage Report (Food Waste)',
            'name_en' => 'Wastage Report (Food Waste)',
            'description' => 'Sisa makanan harian F&B per kategori dari file Excel atau input manual.',
            'description_en' => 'Daily F&B food waste per category from the Excel file or manual entry.',
            'columns_schema' => [
                ['key' => 'record_date', 'label' => 'Tanggal', 'label_en' => 'Date', 'type' => 'date'],
                ['key' => 'buffet', 'label' => 'Buffet (KG)', 'label_en' => 'Buffet (KG)', 'type' => 'number', 'sum' => true],
                ['key' => 'preparation', 'label' => 'Preparation (KG)', 'label_en' => 'Preparation (KG)', 'type' => 'number', 'sum' => true],
                ['key' => 'plate_waste', 'label' => 'Plate Waste (KG)', 'label_en' => 'Plate Waste (KG)', 'type' => 'number', 'sum' => true],
                ['key' => 'breakfast_cafe', 'label' => 'Breakfast (KG)', 'label_en' => 'Breakfast (KG)', 'type' => 'number', 'sum' => true],
                ['key' => 'total_kg', 'label' => 'Total (KG)', 'label_en' => 'Total (KG)', 'type' => 'number', 'sum' => true],
                ['key' => 'covers', 'label' => 'Cover', 'label_en' => 'Covers', 'type' => 'number', 'sum' => true],
                ['key' => 'kg_per_cover', 'label' => 'KG/Cover', 'label_en' => 'KG/Cover', 'type' => 'number'],
            ],
            'default_rows' => [],
            'is_active' => false,
        ]);
    }

    /** Laporan untuk batch Wastage yang belum punya (data lama / seeder); status mengikuti batch. */
    public function syncReports(): int
    {
        $batches = WastageReport::doesntHave('departmentReport')->orderBy('id')->get();
        foreach ($batches as $wastage) {
            DB::transaction(function () use ($wastage): void {
                $status = $wastage->status ?: DepartmentReport::STATUS_SUBMITTED;
                $creator = $wastage->imported_by ?? User::where('role', User::ROLE_IT_ADMIN)->value('id');
                $report = $this->newReport($wastage, $status, $creator);
                $report->fill([
                    'submitted_at' => $wastage->submitted_at ?? ($status === DepartmentReport::STATUS_DRAFT ? null : $wastage->imported_at),
                    'reviewed_by' => $wastage->reviewed_by,
                    'reviewed_at' => $wastage->reviewed_at,
                    'review_note' => $wastage->review_note,
                    'approved_by' => $wastage->approved_by,
                    'approved_at' => $wastage->approved_at,
                ])->save();
                ReportHistory::create([
                    'department_report_id' => $report->id,
                    'user_id' => $creator,
                    'from_status' => null,
                    'to_status' => $status,
                    'action' => $status === DepartmentReport::STATUS_DRAFT ? 'created' : 'submitted',
                    'note' => 'Laporan dibuat dari Wastage Report yang sudah ada.',
                    'created_at' => $wastage->imported_at ?? now(),
                ]);
            });
        }

        return $batches->count();
    }

    /** Laporan baru untuk batch, atau laporan yang dikembalikan diisi ulang dan dikirim lagi ke HOD. */
    private function attachReport(WastageReport $wastage, User $user, string $intent, ?DepartmentReport $replace, string $source): DepartmentReport
    {
        if ($replace) {
            $this->fillReport($replace, $wastage);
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
            AuditLog::record($user, 'report.submitted', 'Reports', "Laporan {$replace->report_code} diperbaiki dari Wastage {$wastage->report_code}.");

            return $replace;
        }

        $status = $intent === 'draft' ? DepartmentReport::STATUS_DRAFT : DepartmentReport::STATUS_SUBMITTED;
        $report = $this->newReport($wastage, $status, $user->id);
        $report->save();
        ReportHistory::create([
            'department_report_id' => $report->id,
            'user_id' => $user->id,
            'from_status' => null,
            'to_status' => $status,
            'action' => $status === DepartmentReport::STATUS_SUBMITTED ? 'submitted' : 'created',
            'note' => "Wastage {$wastage->report_code} dari {$source} ".($status === DepartmentReport::STATUS_SUBMITTED ? 'dikirim ke HOD.' : 'disimpan sebagai draft.'),
            'created_at' => now(),
        ]);
        AuditLog::record($user, 'report.'.$status, 'Reports', "Laporan {$report->report_code} (Wastage {$wastage->report_code}) disimpan dengan status {$status}.");

        return $report;
    }

    private function newReport(WastageReport $wastage, string $status, ?int $creatorId): DepartmentReport
    {
        $fnbId = (int) Department::where('code', 'FNB')->value('id');
        $last = $wastage->records()->max('record_date') ?? "{$wastage->period_month}-01";
        $report = new DepartmentReport([
            'report_code' => DepartmentReport::nextCode('FNB', $fnbId, (string) $last),
            'department_id' => $fnbId,
            'wastage_report_id' => $wastage->id,
            'status' => $status,
            'created_by' => $creatorId,
            'submitted_at' => $status === DepartmentReport::STATUS_DRAFT ? null : now(),
        ]);
        $this->fillReport($report, $wastage);

        return $report;
    }

    /** Isi laporan dari baris batch: judul, periode, tabel harian, dan ringkasan total. */
    private function fillReport(DepartmentReport $report, WastageReport $wastage): void
    {
        $records = $wastage->records()->get();
        $first = $records->first()?->record_date ?? Carbon::parse("{$wastage->period_month}-01");
        $last = $records->last()?->record_date ?? $first;
        $label = fn (Carbon $d, string $format) => $d->copy()->locale('id')->translatedFormat($format);
        $range = $first->isSameDay($last) ? $label($last, 'j M Y') : $first->day.'–'.$label($last, 'j M Y');
        $kg = (float) $records->sum('total_kg');
        $covers = (int) $records->sum('covers');
        $sum = fn (WastageRecord $r, array $keys) => round(array_sum(array_map(fn ($k) => (float) $r->{$k}, $keys)), 2);

        $report->fill([
            'report_template_id' => $this->reportTemplate()->id,
            'title' => "Wastage F&B — {$range}",
            'period_type' => $records->count() > 1 ? 'monthly' : 'daily',
            'period_date' => $last->toDateString(),
            'rows_data' => $records->map(fn (WastageRecord $r) => [
                'record_date' => $r->record_date->toDateString(),
                'buffet' => $sum($r, ['buffet_lunch', 'buffet_dinner', 'buffet_gravity']),
                'preparation' => $sum($r, ['prep_butcher', 'prep_main_kitchen', 'prep_pastry', 'prep_cold_kitchen']),
                'plate_waste' => (float) $r->plate_waste,
                'breakfast_cafe' => (float) $r->breakfast_cafe,
                'total_kg' => (float) $r->total_kg,
                'covers' => (int) $r->covers,
                'kg_per_cover' => (float) $r->kg_per_cover,
            ])->values()->all(),
            'summary_notes' => 'Total '.number_format($kg, 2, ',', '.').' KG · '.number_format($covers, 0, ',', '.').' cover · '
                .number_format($covers > 0 ? $kg / $covers * 1000 : 0, 1, ',', '.')." gram/cover · {$records->count()} hari · batch {$wastage->report_code}.",
        ]);
    }

    /**
     * Input manual satu hari tanpa Excel, lewat jalur simpan yang sama dengan unggahan
     * (batch, audit log, dan laporan untuk persetujuan HOD), seperti input manual POMEC.
     *
     * @param  array<string, mixed>  $data
     */
    public function manualEntry(array $data, User $user, string $intent = 'submit', ?DepartmentReport $replace = null): WastageReport
    {
        $date = $data['record_date'];
        $oldId = $replace?->wastage_report_id;
        $existing = WastageRecord::with('report:id,report_code')
            ->when($oldId, fn ($q) => $q->where('wastage_report_id', '!=', $oldId))
            ->whereDate('record_date', $date)->first();
        if ($existing) {
            throw new \RuntimeException("Tanggal {$date} sudah tersimpan di batch {$existing->report?->report_code}. Untuk koreksi, minta HOD mengembalikan laporannya lalu gunakan Perbaiki Data.");
        }
        $code = trim((string) ($data['record_code'] ?? ''));
        if ($code !== '' && WastageRecord::where('record_code', $code)->when($oldId, fn ($q) => $q->where('wastage_report_id', '!=', $oldId))->exists()) {
            throw new \RuntimeException("ID Laporan {$code} sudah digunakan pada tanggal lain.");
        }

        $values = collect(array_keys(WastageRecord::WASTE_FIELDS))->mapWithKeys(fn ($k) => [$k => round((float) ($data[$k] ?? 0), 2)])->all();
        $totalKg = round(array_sum($values), 2);
        $covers = (int) $data['covers'];

        return $this->commitPreview([
            'is_duplicate_file' => false,
            'period_month' => substr($date, 0, 7),
            'original_filename' => 'Input manual',
            'source_type' => 'manual',
            'file_hash' => hash('sha256', "manual|{$date}|{$user->id}|".microtime(true)),
            'rows' => [[
                ...$values,
                'status' => 'valid',
                'date' => $date,
                'record_code' => $code !== '' ? $code : null,
                'total_kg' => $totalKg,
                'covers' => $covers,
                'ytd_kg' => $totalKg,
                'ytd_cover' => $covers,
                'kg_per_cover' => $covers > 0 ? round($totalKg / $covers, 4) : 0,
            ]],
        ], $user, $data['notes'] ?? null, $intent, $replace);
    }

    /** Hapus batch beserta barisnya dan laporannya; YTD tahun itu dihitung ulang. */
    public function deleteReport(WastageReport $wastage, User $user): void
    {
        DB::transaction(function () use ($wastage, $user): void {
            AuditLog::record($user, 'wastage_report.deleted', 'Wastage Report',
                "Wastage {$wastage->report_code} ({$wastage->period_month}) dihapus ({$wastage->records()->count()} hari, {$wastage->total_wastage_kg} KG).",
                ['report_code' => $wastage->report_code, 'sha256' => $wastage->file_hash_sha256]);
            $year = substr((string) $wastage->period_month, 0, 4);
            $wastage->departmentReport?->histories()->delete();
            $wastage->departmentReport?->delete();
            $wastage->records()->delete();
            $wastage->delete();
            WastageReport::recalculateYearYtd($year);
        });
    }
}
