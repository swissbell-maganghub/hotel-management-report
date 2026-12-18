<?php

namespace App\Services\PowerPro;

use App\Enums\PowerProReportType;
use App\Exceptions\PowerProImportException;
use App\Services\LegacyBiffReader;
use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use RuntimeException;
use Throwable;

class FileDetectorService
{
    private const BIFF4_MAGIC = "\x09\x04";

    private const BIFF3_MAGIC = "\x09\x02";

    private const BIFF2_MAGIC = "\x09\x00";

    private const PDF_MAGIC = '%PDF-';

    private const OLE2_MAGIC = "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1";

    private const ZIP_MAGIC = "PK\x03\x04";

    public function __construct(
        private readonly LegacyBiffReader $biffReader,
    ) {}

    /**
     * Validasi magic bytes file asli dan deteksi otomatis jenis laporan beserta tanggal (harian)
     * atau periode (bulanan, mis. Receiving Report).
     *
     * @return array{
     *     report_type: PowerProReportType,
     *     report_date: ?string,
     *     period_start: ?string,
     *     period_end: ?string,
     *     file_hash: string,
     *     file_size: int,
     *     detected_format: string,
     *     rows: array<int, array<int, mixed>>,
     *     sheets: array<string, array<int, array<int, mixed>>>
     * }
     */
    public function detect(string $absolutePath, ?string $originalFilename = null): array
    {
        if (! is_file($absolutePath)) {
            throw new PowerProImportException(
                'File tidak ditemukan atau tidak dapat dibaca.',
                'file_unreadable'
            );
        }

        $fileSize = (int) filesize($absolutePath);
        if ($fileSize < 16) {
            throw new PowerProImportException(
                'File kosong atau korup (ukuran terlalu kecil).',
                'file_empty'
            );
        }

        $handle = @fopen($absolutePath, 'rb');
        if ($handle === false) {
            throw new PowerProImportException(
                'Gagal membuka file untuk verifikasi format.',
                'file_unreadable'
            );
        }

        $header = fread($handle, 16);
        fclose($handle);

        if ($header === false || strlen($header) < 8) {
            throw new PowerProImportException(
                'Header file tidak dapat dibaca.',
                'file_corrupt'
            );
        }

        $extension = strtolower((string) pathinfo($originalFilename ?? $absolutePath, PATHINFO_EXTENSION));

        if (str_starts_with($header, self::PDF_MAGIC)) {
            $this->rejectPdfFile($absolutePath, $extension);
        }

        if (str_starts_with($header, self::BIFF3_MAGIC) || str_starts_with($header, self::BIFF2_MAGIC)) {
            throw new PowerProImportException(
                'Format Excel lama BIFF2/BIFF3 belum didukung. Pastikan file berasal dari ekspor Power Pro Solution.',
                'unsupported_biff_version'
            );
        }

        $fileHash = hash_file('sha256', $absolutePath);
        if ($fileHash === false) {
            throw new PowerProImportException('Gagal menghitung hash SHA-256 file.', 'hash_error');
        }

        if (str_starts_with($header, self::ZIP_MAGIC)) {
            return $this->detectSpreadsheetFile($absolutePath, 'Xlsx', 'XLSX', $fileHash, $fileSize);
        }

        if (str_starts_with($header, self::OLE2_MAGIC)) {
            return $this->detectSpreadsheetFile($absolutePath, 'Xls', 'OLE2', $fileHash, $fileSize);
        }

        if (! str_starts_with($header, self::BIFF4_MAGIC)) {
            throw new PowerProImportException(
                'Isi file tidak cocok dengan format Excel (BIFF4, OLE2, atau XLSX) yang didukung. File mungkin korup atau salah ekstensi.',
                'invalid_magic_bytes'
            );
        }

        try {
            $rows = $this->biffReader->read($absolutePath);
        } catch (RuntimeException $e) {
            throw new PowerProImportException(
                'File BIFF4 gagal dibaca atau rusak: '.$e->getMessage(),
                'biff_read_error'
            );
        }

        if ($rows === []) {
            throw new PowerProImportException(
                'File Excel tidak memiliki baris data yang dapat diproses.',
                'empty_sheet'
            );
        }

        $reportType = $this->detectReportTypeFromRows($rows);
        $this->assertCompleteReport($rows);

        $reportDate = null;
        $period = ['start' => null, 'end' => null];
        if ($reportType->isPeriodic()) {
            $period = $this->extractPeriod($rows, $reportType);
        } else {
            $reportDate = $this->extractReportDate($rows, $reportType);
        }

        return [
            'report_type' => $reportType,
            'report_date' => $reportDate,
            'period_start' => $period['start'],
            'period_end' => $period['end'],
            'file_hash' => $fileHash,
            'file_size' => $fileSize,
            'detected_format' => 'BIFF4',
            'rows' => $rows,
            'sheets' => [],
        ];
    }

    private function rejectPdfFile(string $absolutePath, string $extension): never
    {
        $tailChunk = $this->readTail($absolutePath, 131072);
        $hasEofMarker = str_contains($tailChunk, '%%EOF');

        $pageReached = null;
        $pageTotal = null;
        if (preg_match_all('/Page\s+(\d+)\s+of\s+(\d+)/i', $tailChunk, $matches, PREG_SET_ORDER)) {
            $last = end($matches);
            $pageReached = (int) $last[1];
            $pageTotal = (int) $last[2];
        }

        $isTruncated = ! $hasEofMarker || ($pageReached !== null && $pageTotal !== null && $pageReached < $pageTotal);

        $truncationDetail = '';
        if ($pageReached !== null && $pageTotal !== null && $pageReached < $pageTotal) {
            $truncationDetail = " dan terpotong (hanya sampai Page {$pageReached} of {$pageTotal})";
        } elseif (! $hasEofMarker) {
            $truncationDetail = ' yang terpotong/korup (tanpa penutup %%EOF)';
        }

        $details = array_filter([
            'detected_format' => 'PDF',
            'truncated' => $isTruncated,
            'page_reached' => $pageReached,
            'page_total' => $pageTotal,
        ], fn (mixed $v): bool => $v !== null);

        if ($extension === 'xls' || $extension === 'xlsx') {
            throw new PowerProImportException(
                'File berekstensi .'.strtoupper($extension).' tetapi isi aslinya adalah dokumen PDF (%PDF-)'.$truncationDetail.'. Silakan ekspor ulang file Excel mentah (.XLS) dari Power Pro Solution.',
                'magic_bytes_mismatch_pdf_as_xls',
                $details
            );
        }

        throw new PowerProImportException(
            'File berformat PDF'.$truncationDetail.' belum didukung. PMS Report memproses file Excel (.XLS) mentah dari Power Pro Solution.',
            'unsupported_pdf_stage',
            $details
        );
    }

    /**
     * @param  array<int, array<int, string|float>>  $rows
     */
    private function detectReportTypeFromRows(array $rows): PowerProReportType
    {
        $headerText = '';
        $checked = 0;

        foreach ($rows as $cols) {
            foreach ($cols as $value) {
                if (is_string($value) && $value !== '') {
                    $headerText .= ' '.$value;
                }
            }
            $checked++;
            if ($checked >= 8) {
                break;
            }
        }

        if (stripos($headerText, 'Daily Revenue Report') !== false) {
            return PowerProReportType::Drr;
        }

        if (stripos($headerText, 'Room Statistic Report') !== false) {
            return PowerProReportType::Rs;
        }

        if (stripos($headerText, 'Receiving Report') !== false) {
            return PowerProReportType::Receiving;
        }

        if (stripos($headerText, 'Forecast Report') !== false) {
            return PowerProReportType::Forecast;
        }

        $known = implode(', ', array_map(
            fn (PowerProReportType $type): string => $type->label(),
            PowerProReportType::cases()
        ));

        throw new PowerProImportException(
            "Jenis laporan Power Pro tidak dikenali. Laporan yang didukung: {$known}.",
            'unknown_report_type'
        );
    }

    /**
     * Pastikan file Power Pro tidak terpotong di tengah halaman sebelum penanda akhir laporan.
     *
     * @param  array<int, array<int, string|float>>  $rows
     */
    private function assertCompleteReport(array $rows): void
    {
        $tailRows = array_slice($rows, -8, null, true);

        foreach ($tailRows as $cols) {
            foreach ($cols as $value) {
                if (is_string($value) && (stripos($value, 'End of Report') !== false || stripos($value, 'End Report') !== false)) {
                    return;
                }
            }
        }

        throw new PowerProImportException(
            'File laporan Power Pro tampak terpotong (penanda "End of Report" / "End Report" tidak ditemukan). Silakan ekspor ulang file dari Power Pro.',
            'truncated_report'
        );
    }

    /**
     * @param  array<int, array<int, string|float>>  $rows
     */
    private function extractReportDate(array $rows, PowerProReportType $reportType): string
    {
        if ($reportType === PowerProReportType::Drr) {
            // DRR standar: baris 1 kolom 5 berisi format "01-Nov-2026".
            $primary = $rows[1][5] ?? null;
            $parsed = $this->parseDateValue($primary);
            if ($parsed !== null) {
                return $parsed;
            }

            foreach (array_slice($rows, 0, 6, true) as $cols) {
                foreach ($cols as $val) {
                    $candidate = $this->parseDateValue($val);
                    if ($candidate !== null) {
                        return $candidate;
                    }
                }
            }
        }

        if ($reportType === PowerProReportType::Rs) {
            // RS standar: baris 2 kolom 5 "Statistic Date :", kolom 6 "01-11-2026".
            foreach (array_slice($rows, 0, 8, true) as $cols) {
                foreach ($cols as $colIdx => $val) {
                    if (is_string($val) && stripos($val, 'Statistic Date') !== false) {
                        $nextCol = $cols[$colIdx + 1] ?? null;
                        $parsed = $this->parseDateValue($nextCol);
                        if ($parsed !== null) {
                            return $parsed;
                        }
                    }
                }
            }
        }

        throw new PowerProImportException(
            'Tanggal laporan tidak ditemukan di header file '.$reportType->label().'.',
            'missing_report_date'
        );
    }

    /**
     * Periode laporan bulanan dari header, mis. "Period : 01-Nov to 30-Nov-2026".
     * Tahun tanggal awal mengikuti tahun tanggal akhir bila tidak dicantumkan.
     *
     * @param  array<int, array<int, string|float>>  $rows
     * @return array{start: string, end: string}
     */
    private function extractPeriod(array $rows, PowerProReportType $reportType): array
    {
        foreach (array_slice($rows, 0, 8, true) as $cols) {
            foreach ($cols as $val) {
                if (! is_string($val)) {
                    continue;
                }

                // Receiving: "Period : 01-Nov  to  30-Nov-2026"
                if (preg_match('/Period\s*:\s*(\d{1,2}-[A-Za-z]{3})(-\d{4})?\s+to\s+(\d{1,2}-[A-Za-z]{3})-(\d{4})/i', $val, $m)) {
                    $endYear = $m[4];
                    $startYear = $m[2] !== '' ? ltrim($m[2], '-') : $endYear;
                    $start = $this->parseDateValue(str_pad($m[1], 6, '0', STR_PAD_LEFT)."-{$startYear}");
                    $end = $this->parseDateValue(str_pad($m[3], 6, '0', STR_PAD_LEFT)."-{$endYear}");

                    if ($start !== null && $end !== null && $start <= $end) {
                        return ['start' => $start, 'end' => $end];
                    }
                }
            }

            // Forecast: kolom terpisah "Periode :", "01-Nov-26", "to", "30-Nov-26"
            $joined = implode(' ', array_map(fn (mixed $v): string => trim((string) $v), $cols));
            if (preg_match('/Periode?\s*:\s*(\d{1,2}-[A-Za-z]{3}-\d{2,4})\s+to\s+(\d{1,2}-[A-Za-z]{3}-\d{2,4})/i', $joined, $m)) {
                $start = $this->parseDateValue($m[1]);
                $end = $this->parseDateValue($m[2]);

                if ($start !== null && $end !== null && $start <= $end) {
                    return ['start' => $start, 'end' => $end];
                }
            }
        }

        throw new PowerProImportException(
            'Periode laporan tidak ditemukan di header file '.$reportType->label().'.',
            'missing_report_period'
        );
    }

    /**
     * Deteksi file Excel modern (.xlsx/ZIP) dan Excel 97-2003 (OLE2 .xls) berdasarkan magic bytes.
     *
     * @return array{
     *     report_type: PowerProReportType,
     *     report_date: ?string,
     *     period_start: ?string,
     *     period_end: ?string,
     *     file_hash: string,
     *     file_size: int,
     *     detected_format: string,
     *     rows: array<int, array<int, mixed>>,
     *     sheets: array<string, array<int, array<int, mixed>>>
     * }
     */
    private function detectSpreadsheetFile(
        string $absolutePath,
        string $readerType,
        string $detectedFormat,
        string $fileHash,
        int $fileSize
    ): array {
        $errorCode = strtolower($detectedFormat).'_read_error';

        try {
            $reader = IOFactory::createReader($readerType);
            $reader->setReadDataOnly(true);
            $spreadsheet = $reader->load($absolutePath);
        } catch (Throwable $e) {
            throw new PowerProImportException(
                "File {$detectedFormat} gagal dibaca atau rusak: ".$e->getMessage(),
                $errorCode
            );
        }

        $sheets = $this->extractSpreadsheetSheets($spreadsheet);
        $spreadsheet->disconnectWorksheets();

        $sheetNames = array_keys($sheets);

        // 1. F&B Sales Report (OLE2): memiliki sheet Today, MTD, YTD, dan Info.
        if (isset($sheets['Today'], $sheets['MTD'], $sheets['YTD'], $sheets['Info'])) {
            $reportDate = $this->extractFnbSalesDate($sheets['Info']);

            return [
                'report_type' => PowerProReportType::FnbSales,
                'report_date' => $reportDate,
                'period_start' => null,
                'period_end' => null,
                'file_hash' => $fileHash,
                'file_size' => $fileSize,
                'detected_format' => $detectedFormat,
                'rows' => $sheets['Today'],
                'sheets' => $sheets,
            ];
        }

        // 2. Market Segment Report (XLSX, meski berekstensi .xls): sheet Segment dengan header Code/Name/MTD Room Nights.
        $segmentRows = $sheets['Segment'] ?? ($sheetNames !== [] ? $sheets[$sheetNames[0]] : []);
        if ($this->looksLikeMarketSegment($segmentRows)) {
            $period = $this->extractMonthPeriodFromRows($segmentRows, PowerProReportType::MarketSegment);

            return [
                'report_type' => PowerProReportType::MarketSegment,
                'report_date' => null,
                'period_start' => $period['start'],
                'period_end' => $period['end'],
                'file_hash' => $fileHash,
                'file_size' => $fileSize,
                'detected_format' => $detectedFormat,
                'rows' => $segmentRows,
                'sheets' => $sheets,
            ];
        }

        // 3. P&L Combine / Consolidated Income Statement (OLE2): header CONSOLIDATED INCOME STATEMENT / INCOME AND EXPENDITURE ACCOUNT.
        $firstRows = $sheetNames !== [] ? $sheets[$sheetNames[0]] : [];
        if ($this->looksLikePnlCombine($firstRows)) {
            $period = $this->extractMonthPeriodFromRows($firstRows, PowerProReportType::PnlCombine);

            return [
                'report_type' => PowerProReportType::PnlCombine,
                'report_date' => null,
                'period_start' => $period['start'],
                'period_end' => $period['end'],
                'file_hash' => $fileHash,
                'file_size' => $fileSize,
                'detected_format' => $detectedFormat,
                'rows' => $firstRows,
                'sheets' => $sheets,
            ];
        }

        $known = implode(', ', array_map(
            fn (PowerProReportType $type): string => $type->label(),
            PowerProReportType::cases()
        ));

        throw new PowerProImportException(
            "Jenis laporan Excel ({$detectedFormat}) tidak dikenali. Laporan yang didukung: {$known}.",
            'unknown_report_type'
        );
    }

    /**
     * @return array<string, array<int, array<int, mixed>>>
     */
    private function extractSpreadsheetSheets(Spreadsheet $spreadsheet): array
    {
        $result = [];

        foreach ($spreadsheet->getSheetNames() as $name) {
            $sheet = $spreadsheet->getSheetByName($name);
            if ($sheet === null) {
                continue;
            }

            $raw = $sheet->toArray(null, true, false, false);
            $indexed = [];

            foreach ($raw as $rIdx => $row) {
                $cleanRow = [];
                foreach ($row as $cIdx => $val) {
                    if ($val !== null && $val !== '') {
                        $cleanRow[(int) $cIdx] = $val;
                    }
                }
                if ($cleanRow !== []) {
                    $indexed[(int) $rIdx] = $cleanRow;
                }
            }

            $result[$name] = $indexed;
        }

        return $result;
    }

    /**
     * @param  array<int, array<int, mixed>>  $rows
     */
    private function looksLikeMarketSegment(array $rows): bool
    {
        $hasCodeHeader = false;
        $hasMtdNights = false;

        foreach (array_slice($rows, 0, 10, true) as $cols) {
            $joined = strtoupper(implode(' ', array_map(fn (mixed $v): string => (string) $v, $cols)));
            if (str_contains($joined, 'CODE') && str_contains($joined, 'NAME')) {
                $hasCodeHeader = true;
            }
            if (str_contains($joined, 'MTD ROOM NIGHTS') || str_contains($joined, 'GRP_CODE')) {
                $hasMtdNights = true;
            }
        }

        return $hasCodeHeader && $hasMtdNights;
    }

    /**
     * @param  array<int, array<int, mixed>>  $rows
     */
    private function looksLikePnlCombine(array $rows): bool
    {
        foreach (array_slice($rows, 0, 8, true) as $cols) {
            foreach ($cols as $val) {
                if (is_string($val) && (
                    stripos($val, 'CONSOLIDATED INCOME STATEMENT') !== false
                    || stripos($val, 'INCOME AND EXPENDITURE ACCOUNT') !== false
                )) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param  array<int, array<int, mixed>>  $infoRows
     */
    private function extractFnbSalesDate(array $infoRows): string
    {
        foreach ($infoRows as $cols) {
            foreach ($cols as $val) {
                if (is_string($val) && preg_match('/Date\s*:\s*(\d{1,2}-[A-Za-z]{3}-\d{4})/i', $val, $m)) {
                    $parsed = $this->parseDateValue($m[1]);
                    if ($parsed !== null) {
                        return $parsed;
                    }
                }
            }
        }

        foreach ($infoRows as $cols) {
            if (isset($cols[0]) && is_string($cols[0]) && stripos($cols[0], 'System Date') !== false && isset($cols[1]) && is_numeric($cols[1])) {
                try {
                    return Carbon::instance(ExcelDate::excelToDateTimeObject((float) $cols[1]))->toDateString();
                } catch (Throwable) {
                    // lanjut
                }
            }
        }

        throw new PowerProImportException(
            'Tanggal laporan tidak ditemukan di sheet Info pada file F&B Sales Report.',
            'missing_report_date'
        );
    }

    /**
     * Ekstrak periode bulanan dari header seperti "Period : November-2026" atau "November 2026".
     *
     * @param  array<int, array<int, mixed>>  $rows
     * @return array{start: string, end: string}
     */
    private function extractMonthPeriodFromRows(array $rows, PowerProReportType $reportType): array
    {
        foreach (array_slice($rows, 0, 8, true) as $cols) {
            foreach ($cols as $val) {
                if (! is_string($val)) {
                    continue;
                }

                if (preg_match('/\b(January|February|March|April|May|June|July|August|September|October|November|December|Jan|Feb|Mar|Apr|Jun|Jul|Aug|Sep|Oct|Nov|Dec)[-\s]+(\d{4})\b/i', $val, $m)) {
                    try {
                        $date = Carbon::parse("1 {$m[1]} {$m[2]}");

                        return [
                            'start' => $date->copy()->startOfMonth()->toDateString(),
                            'end' => $date->copy()->endOfMonth()->toDateString(),
                        ];
                    } catch (Throwable) {
                        continue;
                    }
                }
            }
        }

        throw new PowerProImportException(
            'Periode bulan laporan tidak ditemukan di header file '.$reportType->label().'.',
            'missing_report_period'
        );
    }

    private function parseDateValue(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }

        $formats = ['d-M-Y', 'd-M-y', 'd-m-Y', 'd/m/Y', 'Y-m-d'];

        foreach ($formats as $format) {
            try {
                $date = Carbon::createFromFormat('!'.$format, $trimmed);
                if ($date !== false && strcasecmp($date->format($format), $trimmed) === 0) {
                    return $date->toDateString();
                }
            } catch (Throwable) {
                continue;
            }
        }

        return null;
    }

    private function readTail(string $absolutePath, int $bytes): string
    {
        $size = (int) filesize($absolutePath);
        $offset = max(0, $size - $bytes);
        $handle = @fopen($absolutePath, 'rb');

        if ($handle === false) {
            return '';
        }

        fseek($handle, $offset);
        $chunk = fread($handle, $bytes);
        fclose($handle);

        return $chunk !== false ? $chunk : '';
    }
}
