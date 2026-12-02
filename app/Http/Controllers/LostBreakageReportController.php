<?php

// [LOST-BREAKAGE] Controller impor Excel/CSV 16 kolom, input manual, template, dan hapus batch Lost & Breakage

namespace App\Http\Controllers;

use App\Models\DepartmentReport;
use App\Models\LostBreakageRecord;
use App\Models\LostBreakageReport;
use App\Models\User;
use App\Services\LostBreakageExcelService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LostBreakageReportController extends Controller
{
    public function preview(Request $request, LostBreakageExcelService $service): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->canModifyLostBreakage(), 403, 'Akses input ditolak.');

        $data = $request->validate([
            'excel_file' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:5120'],
            'replace_report_id' => ['nullable', 'integer'],
        ]);
        $replace = $this->replaceTarget($data['replace_report_id'] ?? null, $user);

        $preview = $service->parseForPreview($request->file('excel_file'), $replace?->lost_breakage_report_id);

        if (empty($preview['period_month'])) {
            return response()->json([
                'message' => ($preview['errors'][0] ?? null)
                    ?: 'Periode tidak dapat dideteksi: tidak ada tanggal valid di kolom A (Date).',
            ], 422);
        }

        $previewToken = uniqid('lb_preview_', true);
        session(["lost_breakage_preview_{$previewToken}" => [...$preview, 'replace_report_id' => $replace?->id]]);

        return response()->json([
            'preview_token' => $previewToken,
            'preview' => $preview,
        ]);
    }

    public function commit(Request $request, LostBreakageExcelService $service): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->canModifyLostBreakage(), 403, 'Akses input ditolak.');

        $data = $request->validate([
            'preview_token' => ['required', 'string'],
            'notes' => ['nullable', 'string', 'max:500'],
            'intent' => ['nullable', Rule::in(['draft', 'submit'])],
        ]);

        $sessionKey = "lost_breakage_preview_{$data['preview_token']}";
        $preview = session($sessionKey);
        if (! $preview) {
            return response()->json(['message' => 'Sesi preview kedaluwarsa. Silakan upload ulang file Excel.'], 422);
        }

        try {
            $intent = $data['intent'] ?? 'submit';
            $replace = $this->replaceTarget($preview['replace_report_id'] ?? null, $user);
            $oldId = $replace?->lost_breakage_report_id;
            $report = $service->commitPreview($preview, $user, $data['notes'] ?? null, $intent, $replace);
            session()->forget($sessionKey);

            return $this->committed($report, $intent === 'draft' && ! $replace, $oldId);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => 'Gagal menyimpan laporan: '.$e->getMessage()], 422);
        }
    }

    public function storeDaily(Request $request, LostBreakageExcelService $service): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->canModifyLostBreakage(), 403, 'Akses input ditolak.');

        $data = $request->validate([
            'record_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'record_code' => ['nullable', 'string', 'max:50', 'regex:/^[A-Za-z0-9._-]+$/'],
            'department_name' => ['required', 'string', 'max:60'],
            'location' => ['required', 'string', 'max:100'],
            'item_code' => ['nullable', 'string', 'max:40'],
            'item_name' => ['required', 'string', 'max:120'],
            'category' => ['required', Rule::in(array_keys(LostBreakageRecord::CATEGORIES))],
            'qty' => ['required', 'integer', 'min:1'],
            'unit_price' => ['nullable', 'numeric', 'min:0'],
            'cause' => ['nullable', 'string', 'max:255'],
            'lb_by' => ['nullable', 'string', 'max:100'],
            'reported_by' => ['nullable', 'string', 'max:100'],
            'verified_by' => ['nullable', 'string', 'max:100'],
            'action' => ['nullable', 'string', 'max:100'],
            'remarks' => ['nullable', 'string', 'max:1000'],
            'intent' => ['nullable', Rule::in(['draft', 'submit'])],
            'replace_report_id' => ['nullable', 'integer'],
        ], [
            'record_date.before_or_equal' => 'Tanggal tidak boleh melewati hari ini.',
        ]);

        try {
            $intent = $data['intent'] ?? 'submit';
            $replace = $this->replaceTarget($data['replace_report_id'] ?? null, $user);
            $oldId = $replace?->lost_breakage_report_id;

            return $this->committed(
                $service->manualEntry($data, $user, $intent, $replace),
                $intent === 'draft' && ! $replace,
                $oldId
            );
        } catch (\RuntimeException $e) {
            throw ValidationException::withMessages(['record_date' => $e->getMessage()]);
        }
    }

    public function template(Request $request, LostBreakageExcelService $service): StreamedResponse
    {
        abort_unless($request->user()->canAccessLostBreakage(), 403, 'Akses unduh template ditolak.');

        return $service->downloadTemplate();
    }

    public function destroy(Request $request, LostBreakageReport $report, LostBreakageExcelService $service): JsonResponse
    {
        abort_unless($request->user()->canDeleteLostBreakage(), 403);

        $code = $report->report_code;
        $service->deleteReport($report, $request->user());

        return response()->json([
            'message' => "Lost & Breakage {$code} dihapus.",
            'lost_breakage_report_id' => $report->id,
        ]);
    }

    private function committed(LostBreakageReport $batch, bool $draft, ?int $replacedId = null): JsonResponse
    {
        $report = $batch->departmentReport()
            ->with(['department', 'template', 'creator:id,name', 'reviewer:id,name', 'approver:id,name', 'histories.user:id,name'])
            ->first();
        $itemsCount = $batch->records()->count();
        $val = number_format((float) $batch->total_value, 0, ',', '.');

        return response()->json([
            'message' => "{$itemsCount} kejadian Lost & Breakage ({$batch->total_qty} pcs · Rp {$val}) "
                .($draft ? 'disimpan sebagai draft.' : "dikirim ke HOD ({$report?->report_code})."),
            'period_month' => $batch->period_month,
            'lost_breakage' => $batch->load(['importer:id,name', 'records', 'departmentReport:id,report_code'])->toSummaryArray(),
            'records' => $batch->records,
            'report' => $report,
            'replaced_lost_breakage_id' => $replacedId,
        ], 201);
    }

    private function replaceTarget(?int $reportId, User $user): ?DepartmentReport
    {
        if (! $reportId) {
            return null;
        }
        $report = DepartmentReport::with('lostBreakageReport')->findOrFail($reportId);
        abort_unless($report->lostBreakageReport && $user->canInputDepartment($report->department_id), 403);
        if ($report->status !== DepartmentReport::STATUS_RETURNED) {
            abort(response()->json(['message' => 'Hanya laporan yang dikembalikan yang bisa diperbaiki.'], 422));
        }

        return $report;
    }
}
