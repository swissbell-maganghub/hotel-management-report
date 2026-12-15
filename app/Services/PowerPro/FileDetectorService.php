<?php

namespace App\Services\PowerPro;

use App\Enums\PowerProReportType;
use App\Exceptions\PowerProImportException;
use App\Services\LegacyBiffReader;
use Illuminate\Support\Carbon;
use RuntimeException;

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
     *     rows: array<int, array<int, string|float>>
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

        if (str_starts_with($header, self::ZIP_MAGIC)) {
            throw new PowerProImportException(
                'File berformat Excel modern (.xlsx/ZIP). Unggah file .XLS mentah langsung dari ekspor Power Pro Solution (BIFF4).',
                'unsupported_xlsx_format'
            );
        }

        if (str_starts_with($header, self::OLE2_MAGIC)) {
            throw new PowerProImportException(
                'File berformat Excel OLE2 (.xls 97-2003), bukan ekspor BIFF4 mentah Power Pro Solution.',
                'unsupported_ole2_format'
            );
        }

        if (str_starts_with($header, self::BIFF3_MAGIC) || str_starts_with($header, self::BIFF2_MAGIC)) {
            throw new PowerProImportException(
                'Format Excel lama BIFF2/BIFF3 belum didukung. Pastikan file berasal dari ekspor Power Pro Solution (BIFF4).',
                'unsupported_biff_version'
            );
        }

        if (! str_starts_with($header, self::BIFF4_MAGIC)) {
            throw new PowerProImportException(
                'Isi file tidak cocok dengan format Excel 4.0 (BIFF4) Power Pro. File mungkin korup atau salah ekstensi.',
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

        $fileHash = hash_file('sha256', $absolutePath);
        if ($fileHash === false) {
            throw new PowerProImportException('Gagal menghitung hash SHA-256 file.', 'hash_error');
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
                if (is_string($value) && stripos($value, 'End of Report') !== false) {
                    return;
                }
            }
        }

        throw new PowerProImportException(
            'File laporan Power Pro tampak terpotong (penanda "End of Report" tidak ditemukan). Silakan ekspor ulang file dari Power Pro.',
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
                if (! is_string($val) || ! preg_match('/Period\s*:\s*(\d{1,2}-[A-Za-z]{3})(-\d{4})?\s+to\s+(\d{1,2}-[A-Za-z]{3})-(\d{4})/i', $val, $m)) {
                    continue;
                }

                $endYear = $m[4];
                $startYear = $m[2] !== '' ? ltrim($m[2], '-') : $endYear;
                $start = $this->parseDateValue(str_pad($m[1], 6, '0', STR_PAD_LEFT)."-{$startYear}");
                $end = $this->parseDateValue(str_pad($m[3], 6, '0', STR_PAD_LEFT)."-{$endYear}");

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

    private function parseDateValue(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }

        $formats = ['d-M-Y', 'd-m-Y', 'd/m/Y', 'Y-m-d'];

        foreach ($formats as $format) {
            try {
                $date = Carbon::createFromFormat('!'.$format, $trimmed);
                if ($date !== false && strcasecmp($date->format($format), $trimmed) === 0) {
                    return $date->toDateString();
                }
            } catch (\Throwable) {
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
