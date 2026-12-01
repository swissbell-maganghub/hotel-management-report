<?php

// [WASTAGE-REPORT] Service for handling Excel import & preview for Wastage Reports
namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use App\Models\WastageRecord;
use App\Models\WastageReport;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class WastageExcelService
{
    /**
     * [WASTAGE-REPORT] Baca nilai numerik dari sel Excel (termasuk rumus seperti =SUM(...)) dengan aman.
     */
    private function readNumericCell(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet, string $coordinate): float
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
    public function parseForPreview(UploadedFile $file): array
    {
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
            ? WastageRecord::whereIn('record_code', $incomingCodes)->pluck('record_date', 'record_code')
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
                ?? ($existing?->record_code ?: ($parsedDate ? ('WST-' . str_replace('-', '', $parsedDate) . '-001') : '-'));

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
    public function commitPreview(array $preview, User $user, ?string $notes = null, string $intent = 'submit'): WastageReport
    {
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

        return DB::transaction(function () use ($preview, $validRows, $user, $notes, $intent) {
            $dates = array_column($validRows, 'date');
            $alreadySaved = WastageRecord::whereIn('record_date', $dates)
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
            $ym = str_replace('-', '', $periodMonth);

            // Generate report code: WST-YYYYMM-001 (lockForUpdate mencegah bentrok saat bersamaan)
            $latest = WastageReport::where('report_code', 'like', "WST-{$ym}-%")
                ->lockForUpdate()
                ->orderByDesc('report_code')
                ->value('report_code');
            $seq = 1;
            if ($latest && preg_match('/(\d+)$/', $latest, $m)) {
                $seq = (int) $m[1] + 1;
            }
            $code = sprintf('WST-%s-%03d', $ym, $seq);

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
                'source_type' => 'excel_import',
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

            WastageReport::recalculateYearYtd(substr($periodMonth, 0, 4));
            $report->refresh();

            AuditLog::record(
                $user,
                'wastage_report.import',
                'Wastage Report',
                "Laporan Wastage {$report->report_code} berhasil diimpor ({$report->records()->count()} tanggal baru, {$report->total_wastage_kg} KG, {$report->total_cover} Cover).",
                ['report_code' => $report->report_code, 'sha256' => $preview['file_hash']]
            );

            return $report->load(['importer', 'records']);
        });
    }

    /**
     * Download template Excel resmi Wastage Report
     */
    public function downloadTemplate(): StreamedResponse
    {
        $spreadsheet = new Spreadsheet();
        $ws = $spreadsheet->getActiveSheet();
        $ws->setTitle('Food Waste Daily');

        $ws->setCellValue('A1', 'FOOD WASTE SWISS-BELHOTEL WATERFRONT MAKASSAR');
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
            'E3' => 'Butcher', 'F3' => 'Main Kitchen', 'G3' => 'Pastry', 'H3' => 'Cold Kitchen'
        ];
        foreach ($subHeaders as $cell => $lbl) {
            $ws->setCellValue($cell, $lbl);
        }

        foreach (['A2:A3', 'B2:D2', 'E2:H2', 'I2:I3', 'J2:J3', 'K2:K3', 'L2:L3', 'M2:M3', 'N2:N3', 'O2:O3', 'P2:P3'] as $range) {
            $ws->mergeCells($range);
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

        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
        }, 'Template_Wastage_Report_Daily.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
