<?php

namespace App\Services\PowerPro;

use App\Enums\PowerProReportType;
use App\Enums\ReportParseStatus;
use App\Enums\ReportUploadStatus;
use App\Enums\UploadBatchStatus;
use App\Exceptions\PowerProImportException;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\PowerProDailyMetric;
use App\Models\PowerProReceivingLine;
use App\Models\ReportMetric;
use App\Models\ReportTypeSetting;
use App\Models\ReportUpload;
use App\Models\ReportUploadBatch;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class PowerProImportService
{
    public function __construct(
        private readonly DrrRsParserService $parser,
    ) {}

    /**
     * Validasi, parse, cek hak akses RBAC, dan cek riwayat tanggal untuk pratinjau UI.
     *
     * @return array<string, mixed>
     */
    public function previewFile(string $absolutePath, string $originalFilename, User $user): array
    {
        $parsed = $this->parser->parse($absolutePath, $originalFilename);
        $reportType = $parsed['report_type'];

        if (! $user->canUploadPowerPro($reportType)) {
            throw new PowerProImportException(
                'Anda tidak memiliki hak unggah untuk laporan '.$reportType->label().'.',
                'unauthorized_report_type',
                ['report_type' => $reportType->value]
            );
        }

        $department = $this->resolveDepartment($reportType);
        $slot = [$reportType, $parsed['report_date'], $parsed['period_start'], $parsed['period_end']];

        $existingInSlot = ReportUpload::sameSlot(...$slot)
            ->orderByDesc('version')
            ->get(['id', 'version', 'status', 'original_filename', 'file_hash']);

        $sameHashExists = ReportUpload::query()
            ->where('file_hash', $parsed['file_hash'])
            ->where('status', '!=', ReportUploadStatus::Superseded->value)
            ->exists();

        $locale = session('locale', $user->locale ?: 'id');

        return [
            'original_filename' => $originalFilename,
            'report_type' => $reportType->value,
            'report_label' => $reportType->label($locale),
            'department_id' => $department->id,
            'department_code' => $department->code,
            'department_name' => $department->localizedName($locale),
            'report_date' => $parsed['report_date'],
            'period_start' => $parsed['period_start'],
            'period_end' => $parsed['period_end'],
            'file_hash' => $parsed['file_hash'],
            'file_size' => $parsed['file_size'],
            'detected_format' => $parsed['detected_format'],
            'publishes_immediately' => $this->initialStatus($user, $reportType) === ReportUploadStatus::Approved,
            'next_version' => ReportUpload::nextVersionFor(...$slot),
            'is_revision' => $existingInSlot->isNotEmpty(),
            'has_approved_version' => $existingInSlot->contains(
                fn (ReportUpload $item): bool => $item->status === ReportUploadStatus::Approved
            ),
            'duplicate_hash_warning' => $sameHashExists,
            'summary' => $parsed['summary'],
            'highlights' => $reportType->highlights($parsed['summary'], $locale),
            'metrics_count' => count($parsed['metrics']) + count($parsed['lines']),
            'metrics' => array_map(self::previewMetricRow(...), $parsed['metrics']),
            'lines' => array_map(self::previewLineRow(...), $parsed['lines']),
        ];
    }

    /**
     * IT Admin dan laporan tanpa approval langsung terbit; selain itu menunggu approval HOD.
     */
    public function initialStatus(User $user, PowerProReportType $type): ReportUploadStatus
    {
        if ($user->isItAdmin() || ! ReportTypeSetting::for($type)->requires_approval) {
            return ReportUploadStatus::Approved;
        }

        return ReportUploadStatus::WaitingApproval;
    }

    /**
     * Baris item Receiving ringkas untuk pratinjau.
     *
     * @param  array<string, mixed>  $line
     * @return array<string, mixed>
     */
    public static function previewLineRow(array $line): array
    {
        return [
            // Nomor dokumen Power Pro bisa dipakai ulang; yang unik adalah kolom "Number" (serial).
            'document_serial' => $line['document_serial'],
            'document_number' => $line['document_number'],
            'document_date' => $line['document_date'] instanceof \DateTimeInterface
                ? $line['document_date']->format('Y-m-d')
                : $line['document_date'],
            'supplier_name' => $line['supplier_name'],
            'store_code' => $line['store_code'],
            'cost_center' => $line['cost_center'],
            'part_number' => $line['part_number'],
            'item_name' => $line['item_name'],
            'quantity' => (float) $line['quantity'],
            'unit' => $line['unit_l'] ?? $line['unit_f'],
            'price' => (float) $line['price'],
            'amount' => (float) $line['amount'],
            'has_issue' => (bool) $line['has_issue'],
            'sort_order' => (int) $line['sort_order'],
        ];
    }

    /**
     * Baris metrik ringkas untuk pratinjau data lengkap sebelum disimpan.
     *
     * @param  array<string, mixed>  $metric
     * @return array{section: string, metric_key: string, metric_label: string, row_type: string, sort_order: int, today_val: ?float, mtd_val: ?float, mtd_budget: ?float, mtd_var_pct: ?float, ytd_val: ?float, ytd_budget: ?float, ytd_var_pct: ?float}
     */
    private static function previewMetricRow(array $metric): array
    {
        return [
            'section' => (string) $metric['section'],
            'metric_key' => (string) $metric['metric_key'],
            'metric_label' => (string) $metric['metric_label'],
            'row_type' => (string) $metric['row_type'],
            'sort_order' => (int) $metric['sort_order'],
            'today_val' => $metric['today_val'],
            'mtd_val' => $metric['mtd_val'],
            'mtd_budget' => $metric['mtd_budget'],
            'mtd_var_pct' => $metric['mtd_var_pct'],
            'ytd_val' => $metric['ytd_val'],
            'ytd_budget' => $metric['ytd_budget'],
            'ytd_var_pct' => $metric['ytd_var_pct'],
        ];
    }

    /**
     * Simpan satu atau beberapa file laporan ke private storage dan Data Hub dalam 1 batch.
     * Status awal tiap upload mengikuti Import Access (lihat initialStatus()).
     *
     * @param  list<array{path: string, original_filename: string}>  $files
     */
    public function storeBatchFromPaths(array $files, User $user): ReportUploadBatch
    {
        if ($files === []) {
            throw new PowerProImportException('Tidak ada file yang dipilih untuk diunggah.', 'no_files');
        }

        $prepared = [];
        $departmentIds = [];

        foreach ($files as $entry) {
            $parsed = $this->parser->parse($entry['path'], $entry['original_filename']);
            $reportType = $parsed['report_type'];

            if (! $user->canUploadPowerPro($reportType)) {
                throw new PowerProImportException(
                    'Anda tidak memiliki hak unggah untuk laporan '.$reportType->label().' ('.$entry['original_filename'].').',
                    'unauthorized_report_type',
                    ['report_type' => $reportType->value, 'filename' => $entry['original_filename']]
                );
            }

            $department = $this->resolveDepartment($reportType);
            $departmentIds[$department->id] = true;

            $prepared[] = [
                'source_path' => $entry['path'],
                'original_filename' => $entry['original_filename'],
                'department' => $department,
                'parsed' => $parsed,
            ];
        }

        $diskName = (string) config('powerpro.storage_disk', 'local');
        $basePath = trim((string) config('powerpro.storage_path', 'powerpro/uploads'), '/');
        $storedPaths = [];

        try {
            return DB::transaction(function () use ($prepared, $departmentIds, $user, $diskName, $basePath, &$storedPaths): ReportUploadBatch {
                $batchDepartmentId = count($departmentIds) === 1 ? (int) array_key_first($departmentIds) : null;

                $batch = ReportUploadBatch::create([
                    'uploaded_by' => $user->id,
                    'department_id' => $batchDepartmentId,
                    'total_files' => count($prepared),
                    'status' => UploadBatchStatus::Completed,
                ]);

                $now = now();

                foreach ($prepared as $item) {
                    $parsed = $item['parsed'];
                    /** @var PowerProReportType $reportType */
                    $reportType = $parsed['report_type'];
                    /** @var Department $department */
                    $department = $item['department'];

                    $slot = [$reportType, $parsed['report_date'], $parsed['period_start'], $parsed['period_end']];
                    $slotDate = (string) ($parsed['report_date'] ?? $parsed['period_start']);
                    $dateSubdir = str_replace('-', '/', substr($slotDate, 0, 7));
                    $safeName = Str::uuid()->toString().'.xls';
                    $storedPath = "{$basePath}/{$reportType->value}/{$dateSubdir}/{$safeName}";

                    $rawContent = file_get_contents($item['source_path']);
                    if ($rawContent === false) {
                        throw new PowerProImportException('Gagal membaca konten file untuk penyimpanan.', 'storage_read_error');
                    }

                    Storage::disk($diskName)->put($storedPath, $rawContent);
                    $storedPaths[] = $storedPath;

                    $version = ReportUpload::nextVersionFor(...$slot);
                    $initialStatus = $this->initialStatus($user, $reportType);

                    $upload = ReportUpload::create([
                        'batch_id' => $batch->id,
                        'department_id' => $department->id,
                        'report_type' => $reportType,
                        'report_date' => $parsed['report_date'],
                        'period_start' => $parsed['period_start'],
                        'period_end' => $parsed['period_end'],
                        'original_filename' => $item['original_filename'],
                        'stored_path' => $storedPath,
                        'file_hash' => $parsed['file_hash'],
                        'version' => $version,
                        'status' => ReportUploadStatus::WaitingApproval,
                        'parse_status' => ReportParseStatus::Completed,
                        'parsed_summary' => $parsed['summary'],
                        'uploaded_by' => $user->id,
                    ]);

                    $stamp = ['report_upload_id' => $upload->id, 'created_at' => $now, 'updated_at' => $now];
                    $rowCount = 0;

                    foreach (array_chunk($parsed['metrics'], 100) as $chunk) {
                        PowerProDailyMetric::insert(array_map(fn (array $m): array => $m + $stamp, $chunk));
                        $rowCount += count($chunk);
                    }

                    foreach (array_chunk($parsed['lines'], 100) as $chunk) {
                        PowerProReceivingLine::insert(array_map(fn (array $l): array => $l + $stamp, $chunk));
                        $rowCount += count($chunk);
                    }

                    ReportMetric::register($reportType, $parsed['metrics']);

                    if ($initialStatus === ReportUploadStatus::Approved) {
                        $upload->approveBy($user);
                    }

                    AuditLog::record(
                        $user,
                        'powerpro.uploaded',
                        'PowerPro',
                        sprintf(
                            'Unggah %s %s (v%d, %s) — %d baris data.',
                            $reportType->label(),
                            $upload->slotLabel(),
                            $version,
                            $upload->status->value,
                            $rowCount
                        ),
                        ['report_upload_id' => $upload->id, 'batch_id' => $batch->id]
                    );
                }

                return $batch->load(['uploads.department', 'uploads.uploader']);
            });
        } catch (\Throwable $e) {
            foreach ($storedPaths as $path) {
                Storage::disk($diskName)->delete($path);
            }

            throw $e;
        }
    }

    private function resolveDepartment(PowerProReportType $reportType): Department
    {
        $code = $reportType->departmentCode();
        $department = Department::query()->where('code', $code)->first();

        if (! $department) {
            throw new PowerProImportException(
                "Departemen target ({$code}) untuk {$reportType->label()} belum tersedia di database.",
                'missing_department'
            );
        }

        return $department;
    }
}
