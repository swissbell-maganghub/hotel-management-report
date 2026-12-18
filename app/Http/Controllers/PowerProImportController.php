<?php

namespace App\Http\Controllers;

use App\Enums\PowerProReportType;
use App\Enums\ReportImporter;
use App\Enums\ReportUploadStatus;
use App\Exceptions\PowerProImportException;
use App\Http\Requests\BulkDeletePowerProUploadRequest;
use App\Http\Requests\CommitPowerProUploadRequest;
use App\Http\Requests\PreviewPowerProUploadRequest;
use App\Http\Requests\ReviewPowerProUploadRequest;
use App\Http\Requests\UpdateImportAccessRequest;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\ReportPeriodLock;
use App\Models\ReportTypeSetting;
use App\Models\ReportUpload;
use App\Models\ReportUploadBatch;
use App\Models\User;
use App\Services\PowerPro\PowerProImportService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class PowerProImportController extends Controller
{
    public function __construct(
        private readonly PowerProImportService $importService,
    ) {}

    /**
     * Riwayat unggah, dipaginasi & difilter di server (jumlah laporan dan unggahan terus bertambah).
     */
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('viewAny', ReportUpload::class);

        $filters = $request->validate([
            'type' => ['nullable', Rule::enum(PowerProReportType::class)],
            'status' => ['nullable', Rule::enum(ReportUploadStatus::class)],
            'q' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);

        $page = ReportUpload::visibleTo($user)
            ->with(['department:id,code,name,name_en', 'uploader:id,name', 'reviewer:id,name'])
            ->when($filters['type'] ?? null, fn (Builder $query, string $type) => $query->where('report_type', $type))
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->when($filters['q'] ?? null, fn (Builder $query, string $term) => $query->where(function (Builder $search) use ($term): void {
                $search->where('original_filename', 'like', "%{$term}%")
                    ->orWhere('report_date', 'like', "%{$term}%")
                    ->orWhere('period_start', 'like', "%{$term}%");
            }))
            ->latest('id')
            ->paginate((int) ($filters['per_page'] ?? 25));

        $locale = session('locale', $user->locale ?: 'id');

        return response()->json([
            'uploads' => $page->getCollection()->map(fn (ReportUpload $u): array => self::serializeUpload($u, $user, $locale))->values()->all(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'from' => $page->firstItem(),
                'to' => $page->lastItem(),
                'total' => $page->total(),
            ],
        ]);
    }

    /**
     * Langkah 1 & 2: validasi magic bytes (single/bulk), deteksi otomatis jenis laporan & tanggal/periode,
     * tampilkan preview angka kunci + peringatan revisi.
     */
    public function preview(PreviewPowerProUploadRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var list<UploadedFile> $uploadedFiles */
        $uploadedFiles = $request->file('files', []);
        $expectedType = $request->enum('expected_type', PowerProReportType::class);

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

                if ($expectedType !== null && $preview['report_type'] !== $expectedType->value) {
                    throw new PowerProImportException(
                        $this->t(
                            "File ini berisi {$preview['report_label']}, bukan {$expectedType->label()}. Pilih {$preview['report_label']} di daftar laporan.",
                            "This file is a {$preview['report_label']}, not a {$expectedType->label()}. Choose {$preview['report_label']} in the report list."
                        ),
                        'unexpected_report_type'
                    );
                }

                $tmpExt = ($preview['detected_format'] ?? '') === 'XLSX' ? 'xlsx' : 'xls';
                $tmpPath = "{$tmpDir}/{$idx}_".Str::uuid()->toString().".{$tmpExt}";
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
     * Langkah 3: simpan hasil preview ke Data Hub. Status tiap laporan mengikuti Import Access:
     * langsung terbit, atau menunggu approval HOD.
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
            $batch = $this->importService->storeBatchFromPaths($paths, $user);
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

        $publishedCount = $uploads->filter(fn (ReportUpload $u): bool => $u->status === ReportUploadStatus::Approved)->count();
        $waitingCount = $uploads->count() - $publishedCount;

        $message = $this->t(
            sprintf('%d laporan terbit di PMS Report.', $publishedCount),
            sprintf('%d report(s) published to PMS Report.', $publishedCount)
        );
        if ($waitingCount > 0) {
            $message = $this->t(
                sprintf('%d laporan terbit, %d menunggu persetujuan HOD.', $publishedCount, $waitingCount),
                sprintf('%d report(s) published, %d waiting for HOD approval.', $publishedCount, $waitingCount)
            );
        }

        return response()->json([
            'message' => $message,
            'batch_id' => $batch->id,
            'uploads' => $uploads->map(fn (ReportUpload $u): array => self::serializeUpload($u, $user, $locale))->values()->all(),
        ], 201);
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
            sprintf('Ajukan %s %s (v%d) ke Menunggu Persetujuan.', $upload->report_type->label(), $upload->slotLabel(), $upload->version),
            ['report_upload_id' => $upload->id]
        );

        $locale = session('locale', $user->locale ?: 'id');

        return response()->json([
            'message' => $this->t('Laporan diajukan untuk persetujuan HOD.', 'Report submitted for HOD approval.'),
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
            sprintf('Setujui %s %s (v%d).', $upload->report_type->label(), $upload->slotLabel(), $upload->version),
            ['report_upload_id' => $upload->id]
        );

        $locale = session('locale', $user->locale ?: 'id');

        // Kembalikan juga daftar upload di tanggal & jenis sama karena versi lama mungkin berubah jadi superseded.
        $affectedUploads = ReportUpload::sameSlot(
            $upload->report_type,
            $upload->report_date?->toDateString(),
            $upload->period_start?->toDateString(),
            $upload->period_end?->toDateString()
        )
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
            sprintf('Minta revisi %s %s (v%d): %s', $upload->report_type->label(), $upload->slotLabel(), $upload->version, $note),
            ['report_upload_id' => $upload->id]
        );

        $locale = session('locale', $user->locale ?: 'id');

        return response()->json([
            'message' => $this->t('Laporan dikembalikan ke staff untuk revisi.', 'Report returned to staff for revision.'),
            'upload' => self::serializeUpload($upload->fresh(['department:id,code,name,name_en', 'uploader:id,name', 'reviewer:id,name']), $user, $locale),
        ]);
    }

    /** Kunci periode bulan (Tutup Buku): hanya IT Admin atau GM. */
    public function lockPeriod(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->isItAdmin() || $user->isGm(), 403);

        $validated = $request->validate([
            'period_month' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $lock = ReportPeriodLock::updateOrCreate(
            ['period_month' => $validated['period_month']],
            [
                'locked_by' => $user->id,
                'locked_at' => now(),
                'note' => $validated['note'] ?? null,
            ],
        );

        AuditLog::record(
            $user,
            'data_hub.period.locked',
            'PowerPro',
            sprintf('Periode %s dikunci (Tutup Buku).', $lock->period_month),
            ['period_month' => $lock->period_month, 'note' => $lock->note],
        );

        return response()->json([
            'message' => $this->t("Periode {$lock->period_month} berhasil dikunci.", "Period {$lock->period_month} has been locked."),
            'period_month' => $lock->period_month,
            'locked' => true,
        ]);
    }

    /** Buka kunci periode bulan: hanya IT Admin atau GM. */
    public function unlockPeriod(Request $request, string $month): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->isItAdmin() || $user->isGm(), 403);
        abort_unless(preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) === 1, 422);

        ReportPeriodLock::query()->where('period_month', $month)->delete();

        AuditLog::record(
            $user,
            'data_hub.period.unlocked',
            'PowerPro',
            sprintf('Kunci periode %s dibuka kembali.', $month),
            ['period_month' => $month],
        );

        return response()->json([
            'message' => $this->t("Kunci periode {$month} telah dibuka.", "Period {$month} has been unlocked."),
            'period_month' => $month,
            'locked' => false,
        ]);
    }

    public function destroy(Request $request, ReportUpload $upload): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Gate::forUser($user)->authorize('delete', $upload);

        $slotMonth = ReportPeriodLock::monthFrom($upload->report_date?->toDateString() ?? $upload->period_start?->toDateString());
        if ($slotMonth !== null && ReportPeriodLock::isLocked($slotMonth)) {
            return response()->json([
                'message' => $this->t(
                    "Periode {$slotMonth} sudah dikunci (Tutup Buku). Buka kunci periode terlebih dahulu sebelum menghapus laporan.",
                    "Period {$slotMonth} is locked (closed). Unlock the period before deleting reports."
                ),
            ], 422);
        }

        $reason = trim((string) $request->input('reason', ''));
        $this->deleteUpload($upload, $user, $reason !== '' ? $reason : null);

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
            $slotMonth = ReportPeriodLock::monthFrom($upload->report_date?->toDateString() ?? $upload->period_start?->toDateString());
            if (! $user->can('delete', $upload) || ($slotMonth !== null && ReportPeriodLock::isLocked($slotMonth))) {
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
    private function deleteUpload(ReportUpload $upload, User $user, ?string $reason = null): void
    {
        $diskName = (string) config('powerpro.storage_disk', 'local');
        $storedPath = $upload->stored_path;
        $batchId = $upload->batch_id;
        $label = sprintf('%s %s (v%d, %s)', $upload->report_type->label(), $upload->slotLabel(), $upload->version, $upload->status->value);

        $upload->delete();

        if ($storedPath !== '') {
            Storage::disk($diskName)->delete($storedPath);
        }

        if ($batchId !== null && ! ReportUpload::query()->where('batch_id', $batchId)->exists()) {
            ReportUploadBatch::query()->whereKey($batchId)->delete();
        }

        $description = "Hapus laporan {$label}.";
        if ($reason !== null) {
            $description .= " Alasan: {$reason}";
        }

        AuditLog::record(
            $user,
            'powerpro.deleted',
            'PowerPro',
            $description,
            array_filter(['report_upload_id' => $upload->id, 'reason' => $reason], fn (mixed $v): bool => $v !== null)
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
            'period_start' => $upload->period_start?->toDateString(),
            'period_end' => $upload->period_end?->toDateString(),
            'department_id' => $upload->department_id,
            'department_code' => $upload->department?->code,
            'department_name' => $upload->department?->localizedName($locale),
            'original_filename' => $upload->original_filename,
            'version' => (int) $upload->version,
            'status' => $upload->status->value,
            'status_label' => $upload->status->label($locale),
            'parse_status' => $upload->parse_status->value,
            'parsed_summary' => $upload->parsed_summary ?? [],
            'highlights' => $upload->report_type->highlights($upload->parsed_summary ?? [], $locale),
            'uploader_name' => $upload->uploader?->name,
            'reviewer_name' => $upload->reviewer?->name,
            'reviewed_at' => $upload->reviewed_at?->timezone('Asia/Makassar')->locale($locale)->translatedFormat('d M Y, H:i').($upload->reviewed_at ? ' WITA' : ''),
            'review_note' => $upload->review_note,
            'created_at' => $upload->created_at?->timezone('Asia/Makassar')->locale($locale)->translatedFormat('d M Y, H:i').($upload->created_at ? ' WITA' : ''),
            'can_submit' => $viewer->can('submit', $upload),
            'can_review' => $viewer->can('review', $upload),
            'can_delete' => $viewer->can('delete', $upload),
        ];
    }

    /** Import Access: IT Admin mengatur siapa yang mengimpor satu jenis laporan dan apakah perlu approval HOD. */
    public function updateImportAccess(UpdateImportAccessRequest $request, PowerProReportType $reportType): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $importer = ReportImporter::from($request->validated('importer'));
        $requiresApproval = $request->boolean('requires_approval');

        ReportTypeSetting::updateOrCreate(
            ['report_type' => $reportType->value],
            ['importer' => $importer, 'requires_approval' => $requiresApproval, 'updated_by' => $user->id]
        );

        $locale = session('locale', $user->locale ?: 'id');
        $importerLabel = self::importerLabel($importer, $reportType, $locale);
        $approvalLabel = $requiresApproval ? 'perlu persetujuan HOD' : 'langsung terbit';

        AuditLog::record(
            $user,
            'data_hub.import_access.updated',
            'PowerPro',
            "Hak Unggah {$reportType->label()}: {$importerLabel}, {$approvalLabel}.",
            ['report_type' => $reportType->value, 'importer' => $importer->value, 'requires_approval' => $requiresApproval]
        );

        return response()->json([
            'message' => $this->t(
                "Hak Unggah {$reportType->label()} disimpan.",
                "Upload Access for {$reportType->label()} saved."
            ),
            'setting' => self::serializeImportAccess(ReportTypeSetting::for($reportType), $locale),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function serializeImportAccess(ReportTypeSetting $setting, string $locale = 'id'): array
    {
        $type = $setting->report_type;
        $department = Department::query()->where('code', $type->departmentCode())->first();

        return [
            'report_type' => $type->value,
            'report_label' => $type->label($locale),
            'department_name' => $department?->localizedName($locale) ?? $type->departmentCode(),
            'importer' => $setting->importer->value,
            'importer_label' => self::importerLabel($setting->importer, $type, $locale),
            'requires_approval' => (bool) $setting->requires_approval,
        ];
    }

    private static function importerLabel(ReportImporter $importer, PowerProReportType $type, string $locale): string
    {
        if ($importer === ReportImporter::ItAdminOnly) {
            return $locale === 'en' ? 'IT Admin only' : 'IT Admin saja';
        }

        $department = Department::query()->where('code', $type->departmentCode())->first();
        $name = $department?->localizedName($locale) ?? $type->departmentCode();

        return $locale === 'en' ? "{$name} staff" : "Staf {$name}";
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
            'can_manage_access' => $user->canManageImportAccess(),
        ];
    }

    private function t(string $id, string $en): string
    {
        return session('locale', 'id') === 'en' ? $en : $id;
    }
}
