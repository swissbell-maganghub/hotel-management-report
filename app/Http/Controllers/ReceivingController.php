<?php

// [RECEIVING-ANALYSIS] Alur persetujuan batch penerimaan Finance:
// staf Finance mengajukan -> HOD Finance memeriksa -> GM menyetujui atau mengembalikan.
namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\DepartmentReport;
use App\Models\ReceivingBatch;
use App\Models\ReportHistory;
use App\Models\User;
use App\Services\ReceivingExcelService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ReceivingController extends Controller
{
    /** Draft/Dikembalikan -> Menunggu HOD Finance. */
    public function submit(Request $request, ReceivingBatch $batch): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! $user->canModifyReceiving()) {
            return $this->deny($this->t('Anda tidak berhak mengajukan batch penerimaan ini.', 'You cannot submit this receiving batch.'));
        }

        if (! in_array($batch->status, [ReceivingBatch::STATUS_DRAFT, ReceivingBatch::STATUS_RETURNED], true)) {
            return $this->conflict($this->t('Batch ini sudah diajukan atau sudah final.', 'This batch has already been submitted or is final.'));
        }

        $report = $batch->report;
        if (! $report) {
            return response()->json(['message' => $this->t('Laporan batch tidak ditemukan.', 'The batch report could not be found.')], 404);
        }

        DB::transaction(function () use ($report, $user): void {
            $from = $report->status;

            $report->update([
                'status' => DepartmentReport::STATUS_SUBMITTED,
                'submitted_at' => now(),
                // Batch yang dikembalikan harus diperiksa ulang dari awal.
                'reviewed_by' => null,
                'reviewed_at' => null,
                'review_note' => null,
                'approved_by' => null,
                'approved_at' => null,
            ]);

            $this->record($report, $user, $from, DepartmentReport::STATUS_SUBMITTED, 'submitted',
                $this->t('Diajukan untuk pemeriksaan HOD Finance.', 'Submitted for HOD Finance review.'));
        });

        return $this->respond($batch, $this->t('Batch penerimaan diajukan ke HOD Finance.', 'Receiving batch submitted to HOD Finance.'));
    }

    /** Menunggu HOD -> Disetujui HOD (diteruskan ke GM) atau Dikembalikan. */
    public function review(Request $request, ReceivingBatch $batch): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! $user->canReviewReceiving()) {
            return $this->deny($this->t('Anda tidak berhak memeriksa batch penerimaan ini.', 'You cannot review this receiving batch.'));
        }

        // in_review: HOD sudah menandai "sedang diperiksa" dari tab Laporan Departemen.
        if (! in_array($batch->status, [ReceivingBatch::STATUS_SUBMITTED, ReceivingBatch::STATUS_IN_REVIEW], true)) {
            return $this->conflict($this->t('Hanya batch yang menunggu HOD Finance yang bisa diperiksa.', 'Only batches waiting for HOD Finance can be reviewed.'));
        }

        $validated = $request->validate([
            'decision' => ['required', 'in:reviewed,returned'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $returned = $validated['decision'] === DepartmentReport::STATUS_RETURNED;
        $note = trim((string) ($validated['note'] ?? ''));

        if ($returned && $note === '') {
            return response()->json([
                'message' => $this->t('Catatan wajib diisi saat mengembalikan batch.', 'A note is required when returning a batch.'),
                'errors' => ['note' => [$this->t('Catatan wajib diisi.', 'A note is required.')]],
            ], 422);
        }

        $report = $batch->report;
        if (! $report) {
            return response()->json(['message' => $this->t('Laporan batch tidak ditemukan.', 'The batch report could not be found.')], 404);
        }

        $to = $returned ? DepartmentReport::STATUS_RETURNED : DepartmentReport::STATUS_REVIEWED;

        DB::transaction(function () use ($report, $user, $to, $note, $returned): void {
            $from = $report->status;

            $report->update([
                'status' => $to,
                'reviewed_by' => $user->id,
                'reviewed_at' => now(),
                'review_note' => $note !== '' ? $note : null,
            ]);

            $this->record($report, $user, $from, $to, $to,
                $note !== '' ? $note : ($returned
                    ? $this->t('Dikembalikan untuk perbaikan.', 'Returned for revision.')
                    : $this->t('Diperiksa HOD Finance dan diteruskan ke GM.', 'Reviewed by HOD Finance and forwarded to the GM.')));
        });

        return $this->respond($batch, $returned
            ? $this->t('Batch dikembalikan ke staf Finance untuk diperbaiki.', 'Batch returned to Finance staff for revision.')
            : $this->t('Batch disetujui HOD Finance dan diteruskan ke GM.', 'Batch approved by HOD Finance and sent to the GM.'));
    }

    /** Disetujui HOD -> Final (GM) atau Dikembalikan ke staf. */
    public function approve(Request $request, ReceivingBatch $batch): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! $user->canApproveReceiving()) {
            return $this->deny($this->t('Hanya GM yang dapat menyetujui batch penerimaan.', 'Only the GM can approve a receiving batch.'));
        }

        if ($batch->status !== ReceivingBatch::STATUS_REVIEWED) {
            return $this->conflict($this->t('Hanya batch yang sudah disetujui HOD Finance yang bisa disetujui GM.', 'Only batches approved by HOD Finance can be approved by the GM.'));
        }

        $validated = $request->validate([
            'decision' => ['required', 'in:approved,returned'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $returned = $validated['decision'] === DepartmentReport::STATUS_RETURNED;
        $note = trim((string) ($validated['note'] ?? ''));

        if ($returned && $note === '') {
            return response()->json([
                'message' => $this->t('Catatan wajib diisi saat mengembalikan batch.', 'A note is required when returning a batch.'),
                'errors' => ['note' => [$this->t('Catatan wajib diisi.', 'A note is required.')]],
            ], 422);
        }

        $report = $batch->report;
        if (! $report) {
            return response()->json(['message' => $this->t('Laporan batch tidak ditemukan.', 'The batch report could not be found.')], 404);
        }

        DB::transaction(function () use ($report, $user, $returned, $note): void {
            $from = $report->status;

            $report->update($returned
                ? [
                    'status' => DepartmentReport::STATUS_RETURNED,
                    'review_note' => $note,
                ]
                : [
                    'status' => DepartmentReport::STATUS_APPROVED,
                    'approved_by' => $user->id,
                    'approved_at' => now(),
                    'review_note' => $note !== '' ? $note : null,
                ]);

            $this->record($report, $user, $from,
                $returned ? DepartmentReport::STATUS_RETURNED : DepartmentReport::STATUS_APPROVED,
                $returned ? 'returned_by_gm' : 'approved',
                $note !== '' ? $note : ($returned
                    ? $this->t('Ditolak GM dan dikembalikan ke staf.', 'Rejected by the GM and returned to staff.')
                    : $this->t('Disetujui GM — batch final.', 'Approved by the GM — batch is final.')));
        });

        return $this->respond($batch, $returned
            ? $this->t('Batch ditolak GM dan dikembalikan ke staf Finance.', 'Batch rejected by the GM and returned to Finance staff.')
            : $this->t('Batch disetujui GM dan sekarang final.', 'Batch approved by the GM and is now final.'));
    }

    // ------------------------------------------------------------------
    // Impor Excel (Stage 3): pratinjau lalu simpan sebagai draft/diajukan.
    // ------------------------------------------------------------------

    /** Baca file Excel dan kembalikan ringkasan dokumen sebelum disimpan. */
    public function previewImport(Request $request, ReceivingExcelService $service): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! $user->canModifyReceiving()) {
            return $this->deny($this->t('Anda tidak berhak mengimpor penerimaan.', 'You cannot import receiving data.'));
        }

        $request->validate([
            'excel_file' => ['required', 'file', 'max:5120', 'extensions:xlsx,xls,csv'],
        ], [
            'excel_file.extensions' => $this->t('File harus berformat .xlsx, .xls, atau .csv.', 'The file must be .xlsx, .xls, or .csv.'),
        ]);

        $preview = $service->parseForPreview($request->file('excel_file'));

        if (! empty($preview['blocked_reason'])) {
            return response()->json(['message' => $preview['blocked_reason'], 'preview' => $preview], 422);
        }

        if (empty($preview['period_month']) || ($preview['valid_count'] ?? 0) === 0) {
            return response()->json([
                'message' => $preview['errors'][0]
                    ?? $this->t('Tidak ada dokumen baru yang valid untuk disimpan.', 'There are no new valid documents to save.'),
                'preview' => $preview,
            ], 422);
        }

        $token = str_replace('.', '', uniqid('rcv_preview_', true));
        session(["receiving_preview_{$token}" => $preview]);

        return response()->json([
            'preview_token' => $token,
            'preview' => $preview,
        ]);
    }

    /** Simpan hasil pratinjau sebagai draft atau langsung ajukan ke HOD Finance. */
    public function commitImport(Request $request, ReceivingExcelService $service): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! $user->canModifyReceiving()) {
            return $this->deny($this->t('Anda tidak berhak mengimpor penerimaan.', 'You cannot import receiving data.'));
        }

        $data = $request->validate([
            'preview_token' => ['required', 'string'],
            'notes' => ['nullable', 'string', 'max:500'],
            'intent' => ['nullable', Rule::in(['draft', 'submit'])],
        ]);

        $sessionKey = "receiving_preview_{$data['preview_token']}";
        $preview = session($sessionKey);

        if (! $preview) {
            return response()->json([
                'message' => $this->t('Sesi pratinjau kedaluwarsa. Silakan unggah ulang file Excel.', 'The preview session expired. Please upload the Excel file again.'),
            ], 422);
        }

        try {
            $intent = $data['intent'] ?? 'draft';
            $batch = $service->commitPreview($preview, $user, $intent, $data['notes'] ?? null);
            session()->forget($sessionKey);

            return response()->json([
                'message' => $intent === 'submit'
                    ? $this->t('Penerimaan diimpor dan diajukan ke HOD Finance.', 'Receiving imported and submitted to HOD Finance.')
                    : $this->t('Penerimaan diimpor dan disimpan sebagai draft.', 'Receiving imported and saved as a draft.'),
                'batch' => $batch->fresh(['reviewer:id,name', 'approver:id,name'])->toSummaryArray(),
            ]);
        } catch (\RuntimeException $e) {
            return response()->json([
                'message' => $this->t('Gagal menyimpan penerimaan: ', 'Could not save receiving data: ').$e->getMessage(),
            ], 422);
        }
    }

    private function respond(ReceivingBatch $batch, string $message): JsonResponse
    {
        return response()->json([
            'message' => $message,
            'batch' => $batch->fresh(['reviewer:id,name', 'approver:id,name'])->toSummaryArray(),
            // Bentuk sama dengan respons /reports/*, supaya detail laporan bersama bisa diperbarui langsung.
            'report' => $batch->report?->fresh(['department', 'template', 'creator', 'reviewer', 'approver', 'histories.user']),
        ]);
    }

    private function record(DepartmentReport $report, User $user, ?string $from, string $to, string $action, string $note): void
    {
        ReportHistory::create([
            'department_report_id' => $report->id,
            'user_id' => $user->id,
            'from_status' => $from,
            'to_status' => $to,
            'action' => $action,
            'note' => $note,
            'created_at' => now(),
        ]);

        AuditLog::record($user, 'receiving.'.$action, 'Reports',
            "Batch penerimaan {$report->report_code} ({$from} -> {$to}).");
    }

    private function deny(string $message): JsonResponse
    {
        return response()->json(['message' => $message], 403);
    }

    private function conflict(string $message): JsonResponse
    {
        return response()->json(['message' => $message], 422);
    }

    private function t(string $id, string $en): string
    {
        return session('locale', 'id') === 'en' ? $en : $id;
    }
}
