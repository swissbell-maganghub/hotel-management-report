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
use App\Models\ReportUpload;
use App\Models\ReportUploadBatch;
use App\Models\User;
use Illuminate\Http\UploadedFile;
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

        $existingOnDate = ReportUpload::query()
            ->where('report_type', $reportType->value)
            ->whereDate('report_date', $parsed['report_date'])
            ->orderByDesc('version')
            ->get(['id', 'version', 'status', 'original_filename', 'file_hash']);

        $sameHashExists = ReportUpload::query()
            ->where('file_hash', $parsed['file_hash'])
            ->where('status', '!=', ReportUploadStatus::Superseded->value)
            ->exists();

        return [
            'original_filename' => $originalFilename,
            'report_type' => $reportType->value,
            'report_label' => $reportType->label(),
            'department_id' => $department->id,
            'department_code' => $department->code,
            'department_name' => $department->name,
            'report_date' => $parsed['report_date'],
            'file_hash' => $parsed['file_hash'],
            'file_size' => $parsed['file_size'],
            'detected_format' => $parsed['detected_format'],
            'next_version' => ReportUpload::nextVersionFor($reportType, $parsed['report_date']),
            'is_revision' => $existingOnDate->isNotEmpty(),
            'has_approved_version' => $existingOnDate->contains(
                fn (ReportUpload $item): bool => $item->status === ReportUploadStatus::Approved
            ),
            'duplicate_hash_warning' => $sameHashExists,
            'summary' => $parsed['summary'],
            'metrics_count' => count($parsed['metrics']),
            'metrics' => array_map(self::previewMetricRow(...), $parsed['metrics']),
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
     * Simpan satu atau beberapa file DRR/RS ke private storage dan database dalam 1 batch.
     *
     * @param  list<array{path: string, original_filename: string}>  $files
     */
    public function storeBatchFromPaths(array $files, User $user, bool $submitImmediately = false): ReportUploadBatch
    {
        if ($files === []) {
            throw new PowerProImportException('Tidak ada file yang dipilih untuk diimpor.', 'no_files');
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
            return DB::transaction(function () use ($prepared, $departmentIds, $user, $submitImmediately, $diskName, $basePath, &$storedPaths): ReportUploadBatch {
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

                    $dateSubdir = str_replace('-', '/', substr((string) $parsed['report_date'], 0, 7));
                    $safeName = Str::uuid()->toString().'.xls';
                    $storedPath = "{$basePath}/{$reportType->value}/{$dateSubdir}/{$safeName}";

                    $rawContent = file_get_contents($item['source_path']);
                    if ($rawContent === false) {
                        throw new PowerProImportException('Gagal membaca konten file untuk penyimpanan.', 'storage_read_error');
                    }

                    Storage::disk($diskName)->put($storedPath, $rawContent);
                    $storedPaths[] = $storedPath;

                    $version = ReportUpload::nextVersionFor($reportType, $parsed['report_date']);

                    $upload = ReportUpload::create([
                        'batch_id' => $batch->id,
                        'department_id' => $department->id,
                        'report_type' => $reportType,
                        'report_date' => $parsed['report_date'],
                        'period_start' => null,
                        'period_end' => null,
                        'original_filename' => $item['original_filename'],
                        'stored_path' => $storedPath,
                        'file_hash' => $parsed['file_hash'],
                        'version' => $version,
                        'status' => $submitImmediately ? ReportUploadStatus::WaitingApproval : ReportUploadStatus::Draft,
                        'parse_status' => ReportParseStatus::Completed,
                        'parsed_summary' => $parsed['summary'],
                        'uploaded_by' => $user->id,
                    ]);

                    $metricRows = array_map(
                        fn (array $metric): array => array_merge($metric, [
                            'report_upload_id' => $upload->id,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]),
                        $parsed['metrics']
                    );

                    foreach (array_chunk($metricRows, 100) as $chunk) {
                        PowerProDailyMetric::insert($chunk);
                    }

                    AuditLog::record(
                        $user,
                        'powerpro.uploaded',
                        'PowerPro',
                        sprintf(
                            'Unggah %s tanggal %s (v%d, %s) — %d baris metrik.',
                            $reportType->value,
                            $parsed['report_date'],
                            $version,
                            $upload->status->value,
                            count($metricRows)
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

    /**
     * Helper nyaman untuk controller Fase 3 yang menerima UploadedFile[].
     *
     * @param  list<UploadedFile>  $uploadedFiles
     */
    public function storeBatchFromUploadedFiles(array $uploadedFiles, User $user, bool $submitImmediately = false): ReportUploadBatch
    {
        $entries = array_map(
            fn (UploadedFile $file): array => [
                'path' => $file->getRealPath() ?: $file->getPathname(),
                'original_filename' => $file->getClientOriginalName(),
            ],
            $uploadedFiles
        );

        return $this->storeBatchFromPaths($entries, $user, $submitImmediately);
    }

    private function resolveDepartment(PowerProReportType $reportType): Department
    {
        $code = $reportType->departmentCode();
        $department = Department::query()->where('code', $code)->first();

        if (! $department) {
            throw new PowerProImportException(
                "Departemen target ({$code}) untuk {$reportType->value} belum tersedia di database.",
                'missing_department'
            );
        }

        return $department;
    }
}
