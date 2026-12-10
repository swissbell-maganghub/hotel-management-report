<?php

namespace App\Http\Controllers;

use App\Enums\PowerProReportType;
use App\Enums\ReportUploadStatus;
use App\Exceptions\PowerProImportException;
use App\Http\Requests\BulkDeletePowerProUploadRequest;
use App\Http\Requests\CommitPowerProUploadRequest;
use App\Http\Requests\PreviewPowerProUploadRequest;
use App\Http\Requests\ReviewPowerProUploadRequest;
use App\Models\AuditLog;
use App\Models\PowerProDailyMetric;
use App\Models\ReportUpload;
use App\Models\ReportUploadBatch;
use App\Models\User;
use App\Services\PowerPro\PowerProImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class PowerProImportController extends Controller
{
    public function __construct(
        private readonly PowerProImportService $importService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('viewAny', ReportUpload::class);

        $uploads = ReportUpload::visibleTo($user)
            ->with(['department:id,code,name,name_en', 'uploader:id,name', 'reviewer:id,name'])
            ->latest('report_date')
            ->latest('id')
            ->limit(150)
            ->get();

        $locale = session('locale', $user->locale ?: 'id');

        return response()->json([
            'uploads' => $uploads->map(fn (ReportUpload $u): array => self::serializeUpload($u, $user, $locale))->values()->all(),
            'waiting_approval_count' => $uploads->filter(
                fn (ReportUpload $u): bool => $u->status === ReportUploadStatus::WaitingApproval && $user->can('review', $u)
            )->count(),
        ]);
    }

    /**
     * Langkah 1 & 2: Validasi magic bytes (single/bulk), deteksi DRR/RS & tanggal,
     * tampilkan preview ringkasan angka kunci + peringatan revisi.
     */
    public function preview(PreviewPowerProUploadRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var list<UploadedFile> $uploadedFiles */
        $uploadedFiles = $request->file('files', []);
        $expectedType = $request->validated('expected_type');

        $token = 'pp_'.Str::random(24);
        $tmpDir = "powerpro/tmp/{$token}";
        $diskName = (string) config('powerpro.storage_disk', 'local');

        $items = [];
        $sessionEntries = [];
        $validCount = 0;

        foreach ($uploadedFiles as $idx => $file) {
            $originalName = $file->getClientOriginalName();
            $realPath = $file->getRealPath() ?: $file->getPathname();

            try {
                $preview = $this->importService->previewFile($realPath, $originalName, $user);

                if (is_string($expectedType) && $expectedType !== '' && $preview['report_type'] !== $expectedType) {
                    $targetMenu = $preview['report_type'] === PowerProReportType::Drr->value
                        ? 'Finance → Daily Revenue Report'
                        : 'Front Office → Room Statistic Report';

                    throw new PowerProImportException(
                        sprintf(
                            'File ini terdeteksi sebagai %s, bukan %s. Silakan unggah melalui menu %s.',
                            $preview['report_label'],
                            $expectedType,
                            $targetMenu
                        ),
                        'unexpected_report_type',
                        ['expected_type' => $expectedType, 'detected_type' => $preview['report_type']]
                    );
                }

                $tmpPath = "{$tmpDir}/{$idx}_".Str::uuid()->toString().'.xls';
                $rawContent = file_get_contents($realPath);
                if ($rawContent === false) {
                    throw new PowerProImportException('Gagal membaca file sementara.', 'temp_read_error');
                }

                Storage::disk($diskName)->put($tmpPath, $rawContent);
                $validCount++;

                $sessionEntries[$idx] = [
                    'tmp_path' => $tmpPath,
                    'original_filename' => $originalName,
                ];

                $items[] = [
                    'index' => $idx,
                    'ok' => true,
                    'error' => null,
                    'error_code' => null,
                    ...$preview,
                ];
            } catch (PowerProImportException $e) {
                $items[] = [
                    'index' => $idx,
                    'ok' => false,
                    'original_filename' => $originalName,
                    'error' => $e->getMessage(),
                    'error_code' => $e->errorCode,
                    'details' => $e->details,
                ];
            }
        }

        if ($validCount === 0) {
            Storage::disk($diskName)->deleteDirectory($tmpDir);

            return response()->json([
                'message' => $items[0]['error'] ?? $this->t(
                    'Tidak ada file valid yang dapat diproses.',
                    'No valid files could be processed.'
                ),
                'items' => $items,
                'valid_count' => 0,
                'error_count' => count($items),
            ], 422);
        }

        session(["powerpro_preview_{$token}" => [
            'user_id' => $user->id,
            'tmp_dir' => $tmpDir,
            'entries' => $sessionEntries,
        ]]);

        return response()->json([
            'preview_token' => $token,
            'items' => $items,
            'valid_count' => $validCount,
            'error_count' => count($items) - $validCount,
        ]);
    }

    /**
     * Langkah 3: Simpan hasil preview sebagai Draft atau langsung Submit ke Menunggu Approval.
     */
    public function commit(CommitPowerProUploadRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();
        $token = $validated['preview_token'];
        $sessionKey = "powerpro_preview_{$token}";
        $sessionData = session($sessionKey);

        if (! is_array($sessionData) || ($sessionData['user_id'] ?? null) !== $user->id) {
            return response()->json([
                'message' => $this->t(
                    'Sesi pratinjau kedaluwarsa. Silakan unggah ulang file Power Pro.',
                    'The preview session expired. Please upload the Power Pro files again.'
                ),
            ], 422);
        }

        $diskName = (string) config('powerpro.storage_disk', 'local');
        $entries = $sessionData['entries'] ?? [];
        $selectedIndices = $validated['selected_indices'] ?? null;

        if (is_array($selectedIndices) && $selectedIndices !== []) {
            $entries = array_intersect_key($entries, array_flip($selectedIndices));
        }

        $paths = [];
        foreach ($entries as $entry) {
            $abs = Storage::disk($diskName)->path($entry['tmp_path']);
            if (is_file($abs)) {
                $paths[] = [
                    'path' => $abs,
                    'original_filename' => $entry['original_filename'],
                ];
            }
        }

        if ($paths === []) {
            session()->forget($sessionKey);
            Storage::disk($diskName)->deleteDirectory((string) ($sessionData['tmp_dir'] ?? ''));

            return response()->json([
                'message' => $this->t(
                    'File pratinjau tidak lagi tersedia. Silakan unggah ulang.',
                    'Preview files are no longer available. Please upload again.'
                ),
            ], 422);
        }

        try {
            $submitImmediately = $validated['intent'] === 'submit';
            $batch = $this->importService->storeBatchFromPaths($paths, $user, $submitImmediately);
        } catch (PowerProImportException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'error_code' => $e->errorCode,
            ], 422);
        } finally {
            session()->forget($sessionKey);
            if (! empty($sessionData['tmp_dir'])) {
                Storage::disk($diskName)->deleteDirectory((string) $sessionData['tmp_dir']);
            }
        }

        $locale = session('locale', $user->locale ?: 'id');
        $uploads = $batch->uploads->load(['department:id,code,name,name_en', 'uploader:id,name', 'reviewer:id,name']);

        return response()->json([
            'message' => $submitImmediately
                ? $this->t(
                    sprintf('%d laporan berhasil diimpor dan diajukan untuk approval HOD.', $uploads->count()),
                    sprintf('%d report(s) imported and submitted for HOD approval.', $uploads->count())
                )
                : $this->t(
                    sprintf('%d laporan berhasil disimpan sebagai Draft.', $uploads->count()),
                    sprintf('%d report(s) saved as Draft.', $uploads->count())
                ),
            'batch_id' => $batch->id,
            'uploads' => $uploads->map(fn (ReportUpload $u): array => self::serializeUpload($u, $user, $locale))->values()->all(),
        ], 201);
    }

    /** Detail metrik per upload untuk pemeriksaan Staff/HOD sebelum approval. */
    public function show(Request $request, ReportUpload $upload): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('view', $upload);

        $upload->load(['department:id,code,name,name_en', 'uploader:id,name', 'reviewer:id,name', 'dailyMetrics']);
        $locale = session('locale', $user->locale ?: 'id');

        return response()->json([
            'upload' => self::serializeUpload($upload, $user, $locale),
            'metrics' => $upload->dailyMetrics->map(fn (PowerProDailyMetric $m): array => [
                'id' => $m->id,
                'section' => $m->section,
                'metric_key' => $m->metric_key,
                'metric_label' => $m->metric_label,
                'row_type' => $m->row_type->value,
                'sort_order' => (int) $m->sort_order,
                'today_val' => $m->today_val !== null ? (float) $m->today_val : null,
                'mtd_val' => $m->mtd_val !== null ? (float) $m->mtd_val : null,
                'mtd_budget' => $m->mtd_budget !== null ? (float) $m->mtd_budget : null,
                'mtd_var_pct' => $m->mtd_var_pct !== null ? (float) $m->mtd_var_pct : null,
                'ytd_val' => $m->ytd_val !== null ? (float) $m->ytd_val : null,
                'ytd_budget' => $m->ytd_budget !== null ? (float) $m->ytd_budget : null,
                'ytd_var_pct' => $m->ytd_var_pct !== null ? (float) $m->ytd_var_pct : null,
            ])->values()->all(),
        ]);
    }

    public function submit(Request $request, ReportUpload $upload): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('submit', $upload);

        $upload->submitForApproval();

        AuditLog::record(
            $user,
            'powerpro.submitted',
            'PowerPro',
            sprintf('Ajukan %s tanggal %s (v%d) ke Menunggu Approval.', $upload->report_type->value, $upload->report_date?->toDateString(), $upload->version),
            ['report_upload_id' => $upload->id]
        );

        $locale = session('locale', $user->locale ?: 'id');

        return response()->json([
            'message' => $this->t('Laporan diajukan ke Menunggu Approval HOD.', 'Report submitted for HOD approval.'),
            'upload' => self::serializeUpload($upload->fresh(['department:id,code,name,name_en', 'uploader:id,name', 'reviewer:id,name']), $user, $locale),
        ]);
    }

    /** Langkah 4a: HOD / Super Admin menyetujui laporan (otomatis supersede versi approved lama). */
    public function approve(ReviewPowerProUploadRequest $request, ReportUpload $upload): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $note = $request->validated('note');

        $upload->approveBy($user, is_string($note) ? $note : null);

        AuditLog::record(
            $user,
            'powerpro.approved',
            'PowerPro',
            sprintf('Setujui %s tanggal %s (v%d).', $upload->report_type->value, $upload->report_date?->toDateString(), $upload->version),
            ['report_upload_id' => $upload->id]
        );

        $locale = session('locale', $user->locale ?: 'id');

        // Kembalikan juga daftar upload di tanggal & jenis sama karena versi lama mungkin berubah jadi superseded.
        $affectedUploads = ReportUpload::query()
            ->where('report_type', $upload->report_type->value)
            ->whereDate('report_date', $upload->report_date?->toDateString())
            ->with(['department:id,code,name,name_en', 'uploader:id,name', 'reviewer:id,name'])
            ->get();

        return response()->json([
            'message' => $this->t(
                'Laporan disetujui dan siap dibaca oleh Executive Dashboard. Versi lama pada tanggal yang sama (jika ada) otomatis berstatus Digantikan.',
                'Report approved and ready for Executive Dashboard. Any previous approved version for the same date was automatically superseded.'
            ),
            'upload' => self::serializeUpload($upload->fresh(['department:id,code,name,name_en', 'uploader:id,name', 'reviewer:id,name']), $user, $locale),
            'affected_uploads' => $affectedUploads->map(fn (ReportUpload $u): array => self::serializeUpload($u, $user, $locale))->values()->all(),
        ]);
    }

    /** Langkah 4b: HOD / Super Admin meminta revisi beserta catatan wajib. */
    public function requestRevision(ReviewPowerProUploadRequest $request, ReportUpload $upload): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $note = (string) $request->validated('note');

        $upload->requestRevisionBy($user, $note);

        AuditLog::record(
            $user,
            'powerpro.revision_requested',
            'PowerPro',
            sprintf('Minta revisi %s tanggal %s (v%d): %s', $upload->report_type->value, $upload->report_date?->toDateString(), $upload->version, $note),
            ['report_upload_id' => $upload->id]
        );

        $locale = session('locale', $user->locale ?: 'id');

        return response()->json([
            'message' => $this->t('Laporan dikembalikan ke staff untuk revisi.', 'Report returned to staff for revision.'),
            'upload' => self::serializeUpload($upload->fresh(['department:id,code,name,name_en', 'uploader:id,name', 'reviewer:id,name']), $user, $locale),
        ]);
    }

    public function destroy(Request $request, ReportUpload $upload): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('delete', $upload);

        $this->deleteUpload($upload, $user);

        return response()->json([
            'message' => $this->t('Laporan berhasil dihapus.', 'Report deleted successfully.'),
            'deleted_ids' => [$upload->id],
        ]);
    }

    /** Hapus beberapa laporan sekaligus; laporan tanpa hak hapus dilewati dan dilaporkan. */
    public function bulkDestroy(BulkDeletePowerProUploadRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var list<int> $ids */
        $ids = $request->validated('ids');

        $uploads = ReportUpload::visibleTo($user)->whereKey($ids)->get();

        $deletedIds = [];
        $skippedCount = count($ids) - $uploads->count();

        foreach ($uploads as $upload) {
            if (! $user->can('delete', $upload)) {
                $skippedCount++;

                continue;
            }

            $this->deleteUpload($upload, $user);
            $deletedIds[] = $upload->id;
        }

        if ($deletedIds === []) {
            return response()->json([
                'message' => $this->t(
                    'Tidak ada laporan yang dapat Anda hapus dari pilihan tersebut.',
                    'None of the selected reports can be deleted by you.'
                ),
                'deleted_ids' => [],
                'skipped_count' => $skippedCount,
            ], 403);
        }

        $message = $this->t(
            sprintf('%d laporan berhasil dihapus.', count($deletedIds)),
            sprintf('%d report(s) deleted.', count($deletedIds))
        );

        if ($skippedCount > 0) {
            $message .= ' '.$this->t(
                sprintf('%d laporan dilewati karena tidak memiliki hak hapus.', $skippedCount),
                sprintf('%d report(s) skipped due to missing delete permission.', $skippedCount)
            );
        }

        return response()->json([
            'message' => $message,
            'deleted_ids' => $deletedIds,
            'skipped_count' => $skippedCount,
        ]);
    }

    /** Hapus record laporan, metrik (cascade), file XLS tersimpan, dan batch kosong. */
    private function deleteUpload(ReportUpload $upload, User $user): void
    {
        $diskName = (string) config('powerpro.storage_disk', 'local');
        $storedPath = $upload->stored_path;
        $batchId = $upload->batch_id;
        $label = sprintf('%s %s (v%d, %s)', $upload->report_type->value, $upload->report_date?->toDateString(), $upload->version, $upload->status->value);

        $upload->delete();

        if ($storedPath !== '') {
            Storage::disk($diskName)->delete($storedPath);
        }

        if ($batchId !== null && ! ReportUpload::query()->where('batch_id', $batchId)->exists()) {
            ReportUploadBatch::query()->whereKey($batchId)->delete();
        }

        AuditLog::record(
            $user,
            'powerpro.deleted',
            'PowerPro',
            "Hapus laporan Power Pro {$label}."
        );
    }

    /**
     * Serialisasi ringkas untuk payload browser (hanya nama pengunggah/reviewer, tanpa email/IP).
     *
     * @return array<string, mixed>
     */
    public static function serializeUpload(ReportUpload $upload, User $viewer, string $locale = 'id'): array
    {
        return [
            'id' => $upload->id,
            'batch_id' => $upload->batch_id,
            'report_type' => $upload->report_type->value,
            'report_label' => $upload->report_type->label($locale),
            'report_date' => $upload->report_date?->toDateString(),
            'department_id' => $upload->department_id,
            'department_code' => $upload->department?->code,
            'department_name' => $upload->department?->localizedName($locale),
            'original_filename' => $upload->original_filename,
            'version' => (int) $upload->version,
            'status' => $upload->status->value,
            'status_label' => $upload->status->label($locale),
            'parse_status' => $upload->parse_status->value,
            'parsed_summary' => $upload->parsed_summary ?? [],
            'uploader_name' => $upload->uploader?->name,
            'reviewer_name' => $upload->reviewer?->name,
            'reviewed_at' => $upload->reviewed_at?->timezone('Asia/Makassar')->format('d M Y, H:i').($upload->reviewed_at ? ' WITA' : ''),
            'review_note' => $upload->review_note,
            'created_at' => $upload->created_at?->timezone('Asia/Makassar')->format('d M Y, H:i').($upload->created_at ? ' WITA' : ''),
            'can_submit' => $viewer->can('submit', $upload),
            'can_review' => $viewer->can('review', $upload),
            'can_delete' => $viewer->can('delete', $upload),
        ];
    }

    /**
     * Daftar tipe laporan yang boleh diunggah/direview untuk payload inisialisasi UI.
     *
     * @return array<string, mixed>
     */
    public static function buildCapabilities(User $user, string $locale = 'id'): array
    {
        $mapType = fn (PowerProReportType $t): array => [
            'value' => $t->value,
            'label' => $t->label($locale),
            'department_code' => $t->departmentCode(),
        ];

        return [
            'allowed_types' => array_map($mapType, $user->allowedPowerProReportTypes()),
            'uploadable_types' => array_map($mapType, $user->uploadablePowerProReportTypes()),
            'reviewable_types' => array_map($mapType, $user->reviewablePowerProReportTypes()),
            'can_upload' => count($user->uploadablePowerProReportTypes()) > 0,
            'can_review' => count($user->reviewablePowerProReportTypes()) > 0,
            'is_full_access' => $user->hasFullAccess(),
        ];
    }

    private function t(string $id, string $en): string
    {
        return session('locale', 'id') === 'en' ? $en : $id;
    }
}
