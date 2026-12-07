<?php

// [LOST-BREAKAGE] Controller impor Excel/CSV 16 kolom, input manual, template, dan hapus batch Lost & Breakage

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\DepartmentReport;
use App\Models\LostBreakageRecord;
use App\Models\LostBreakageReport;
use App\Models\User;
use App\Services\LostBreakageExcelService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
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
            'excel_file' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'extensions:xlsx,xls,csv', 'max:5120'],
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

        $isMulti = is_array($request->input('items'));
        $commonRules = [
            'record_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'department_name' => ['required', 'string', 'max:60'],
            'location' => ['required', 'string', 'max:100'],
            'reported_by' => ['nullable', 'string', 'max:100'],
            'verified_by' => ['nullable', 'string', 'max:100'],
            'action' => ['nullable', 'string', 'max:100'],
            'intent' => ['nullable', Rule::in(['draft', 'submit'])],
            'replace_report_id' => ['nullable', 'integer'],
        ];

        if ($isMulti) {
            $data = $request->validate([
                ...$commonRules,
                'items' => ['required', 'array', 'min:1', 'max:50'],
                'items.*.record_code' => ['nullable', 'string', 'max:50', 'regex:/^[A-Za-z0-9._-]+$/'],
                'items.*.item_code' => ['nullable', 'string', 'max:40'],
                'items.*.item_name' => ['required', 'string', 'max:120'],
                'items.*.category' => ['required', Rule::in(array_keys(LostBreakageRecord::CATEGORIES))],
                'items.*.incident_type' => ['nullable', Rule::in(array_keys(LostBreakageRecord::INCIDENT_TYPES))],
                'items.*.qty' => ['required', 'integer', 'min:1'],
                'items.*.unit_price' => ['nullable', 'numeric', 'min:0'],
                'items.*.cause' => ['nullable', 'string', 'max:255'],
                'items.*.lb_by' => ['nullable', 'string', 'max:100'],
                'items.*.remarks' => ['nullable', 'string', 'max:1000'],
            ], [
                'record_date.before_or_equal' => 'Tanggal tidak boleh melewati hari ini.',
            ]);
        } else {
            $data = $request->validate([
                ...$commonRules,
                'record_code' => ['nullable', 'string', 'max:50', 'regex:/^[A-Za-z0-9._-]+$/'],
                'item_code' => ['nullable', 'string', 'max:40'],
                'item_name' => ['required', 'string', 'max:120'],
                'category' => ['required', Rule::in(array_keys(LostBreakageRecord::CATEGORIES))],
                'incident_type' => ['nullable', Rule::in(array_keys(LostBreakageRecord::INCIDENT_TYPES))],
                'qty' => ['required', 'integer', 'min:1'],
                'unit_price' => ['nullable', 'numeric', 'min:0'],
                'cause' => ['nullable', 'string', 'max:255'],
                'lb_by' => ['nullable', 'string', 'max:100'],
                'remarks' => ['nullable', 'string', 'max:1000'],
            ], [
                'record_date.before_or_equal' => 'Tanggal tidak boleh melewati hari ini.',
            ]);
        }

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

    /** Ekspor Excel (.xlsx) Lost & Breakage per bulan atau per tahun mengikuti filter aktif & RBAC GM final-only. */
    public function exportExcel(Request $request, LostBreakageExcelService $service): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->canAccessLostBreakage(), 403, 'Akses ekspor ditolak.');

        $period = trim((string) $request->query('period', ''));
        if ($period !== '' && ! preg_match('/^\d{4}(-(0[1-9]|1[0-2]))?$/', $period)) {
            abort(422, 'Format periode tidak valid (gunakan YYYY-MM atau YYYY).');
        }

        $category = trim((string) $request->query('category', ''));
        if (in_array($category, ['all', 'compare'], true)) {
            $category = '';
        }
        $department = trim((string) $request->query('department', ''));
        $statusScope = trim((string) $request->query('status_scope', 'all'));
        $incidentType = trim((string) $request->query('incident_type', 'all'));

        AuditLog::record(
            $user,
            'lost_breakage_report.export_excel',
            'Lost & Breakage',
            'Ekspor Excel Lost & Breakage ('.($period !== '' ? $period : 'all').').'
        );

        return $service->exportExcel($period, $category, $department, $statusScope, $incidentType, $this->finalOnly($user));
    }

    /** Ekspor / preview PDF Rincian Data Lost & Breakage (mengikuti filter aktif & RBAC GM final-only). */
    public function exportPdf(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->canAccessLostBreakage(), 403, 'Akses ekspor ditolak.');

        $period = trim((string) $request->query('period', ''));
        if ($period !== '' && ! preg_match('/^\d{4}(-(0[1-9]|1[0-2]))?$/', $period)) {
            abort(422, 'Format periode tidak valid (gunakan YYYY-MM atau YYYY).');
        }

        $category = trim((string) $request->query('category', ''));
        if (in_array($category, ['all', 'compare'], true)) {
            $category = '';
        }
        $department = trim((string) $request->query('department', ''));
        $statusScope = trim((string) $request->query('status_scope', 'all'));
        $incidentType = trim((string) $request->query('incident_type', 'all'));

        $query = LostBreakageRecord::with(['report.importer', 'report.reviewer', 'report.approver']);

        if ($this->finalOnly($user)) {
            $query->whereHas('report', fn ($r) => $r->where('status', DepartmentReport::STATUS_APPROVED));
        } elseif ($statusScope === 'active') {
            $query->whereHas('report', fn ($r) => $r->whereIn('status', [
                DepartmentReport::STATUS_SUBMITTED,
                DepartmentReport::STATUS_IN_REVIEW,
                DepartmentReport::STATUS_REVIEWED,
                DepartmentReport::STATUS_APPROVED,
            ]));
        } elseif ($statusScope === 'hod_approved') {
            $query->whereHas('report', fn ($r) => $r->whereIn('status', [
                DepartmentReport::STATUS_REVIEWED,
                DepartmentReport::STATUS_APPROVED,
            ]));
        } elseif ($statusScope === 'approved') {
            $query->whereHas('report', fn ($r) => $r->where('status', DepartmentReport::STATUS_APPROVED));
        }

        if (strlen($period) === 4) {
            $query->whereDate('record_date', '>=', "{$period}-01-01")
                ->whereDate('record_date', '<=', "{$period}-12-31");
        } elseif ($period !== '') {
            $start = Carbon::createFromFormat('Y-m-d', "{$period}-01")->startOfMonth();
            $query->whereDate('record_date', '>=', $start->format('Y-m-d'))
                ->whereDate('record_date', '<=', $start->copy()->endOfMonth()->format('Y-m-d'));
        }

        if ($category !== '' && isset(LostBreakageRecord::CATEGORIES[$category])) {
            $query->where('category', $category);
        }

        if ($department !== '') {
            $query->where('department_name', $department);
        }

        if ($incidentType === 'lost') {
            $query->where('lost_qty', '>', 0);
        } elseif ($incidentType === 'breakage') {
            $query->where('breakage_qty', '>', 0);
        }

        $records = $query->orderBy('record_date')->orderBy('id')->get();

        $monthNames = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];
        if (strlen($period) === 4) {
            $periodLabel = "Tahun {$period}";
        } elseif ($period !== '') {
            $start = Carbon::createFromFormat('Y-m-d', "{$period}-01");
            $periodLabel = ($monthNames[(int) $start->format('n')] ?? $start->format('F')).' '.$start->format('Y');
        } else {
            $periodLabel = 'Semua Periode';
        }

        $filterParts = [];
        if ($category !== '' && isset(LostBreakageRecord::CATEGORIES[$category])) {
            $filterParts[] = 'Kategori: '.LostBreakageRecord::CATEGORIES[$category]['label'];
        }
        if ($department !== '') {
            $filterParts[] = 'Departemen: '.$department;
        }
        if (isset(LostBreakageRecord::INCIDENT_TYPES[$incidentType])) {
            $filterParts[] = 'Jenis: '.LostBreakageRecord::INCIDENT_TYPES[$incidentType]['label'];
        }
        if (! $this->finalOnly($user)) {
            $statusLabels = [
                'active' => 'Aktif (non-Draft/Ditolak)',
                'hod_approved' => 'ACC HOD & Final',
                'approved' => 'Final (ACC GM)',
            ];
            if (isset($statusLabels[$statusScope])) {
                $filterParts[] = 'Status: '.$statusLabels[$statusScope];
            }
        }
        $filterLabel = implode(' · ', $filterParts);

        $totalLostQty = (int) $records->sum('lost_qty');
        $totalBreakageQty = (int) $records->sum('breakage_qty');
        $totalQty = (int) $records->sum('total_qty');
        $totalValue = round((float) $records->sum('total_value'), 2);
        $signatures = $this->buildPdfSignatures($records, $user);

        $isPreview = $request->query('mode') === 'preview';
        if (! $isPreview) {
            AuditLog::record(
                $user,
                'lost_breakage_report.export_pdf',
                'Lost & Breakage',
                'Ekspor PDF rincian Lost & Breakage ('.($period !== '' ? $period : 'all').", {$records->count()} kejadian)."
            );
        }

        $pdf = Pdf::loadView('exports.lost-breakage-pdf', [
            'isSingleRecord' => false,
            'period' => $period,
            'periodLabel' => $periodLabel,
            'filterLabel' => $filterLabel,
            'records' => $records,
            'totalLostQty' => $totalLostQty,
            'totalBreakageQty' => $totalBreakageQty,
            'totalQty' => $totalQty,
            'totalValue' => $totalValue,
            'signatures' => $signatures,
            'generatedBy' => $user,
        ])->setPaper('a4', 'landscape');

        $suffix = $period !== '' ? $period : 'semua-periode';
        $filename = "lost_breakage_report_{$suffix}.pdf";

        return $isPreview ? $pdf->stream($filename) : $pdf->download($filename);
    }

    /** Ekspor / preview PDF untuk satu baris kejadian Lost & Breakage. */
    public function exportRecordPdf(Request $request, LostBreakageRecord $record): Response
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->canAccessLostBreakage(), 403, 'Akses ekspor ditolak.');

        $record->loadMissing(['report.importer', 'report.reviewer', 'report.approver']);
        abort_if($this->finalOnly($user) && $record->report?->status !== DepartmentReport::STATUS_APPROVED, 403, 'Data ini belum final.');

        $monthNames = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];
        $recordDate = $record->record_date;
        $period = $recordDate?->format('Y-m') ?? ($record->report?->period_month ?? date('Y-m'));
        $dateIso = $recordDate?->format('Y-m-d') ?? date('Y-m-d');
        $dateLabel = $recordDate
            ? ($recordDate->format('j').' '.($monthNames[(int) $recordDate->format('n')] ?? $recordDate->format('F')).' '.$recordDate->format('Y'))
            : $period;
        $recordCode = $record->record_code ?: ($record->report?->report_code ?? "LB-{$record->id}");
        $singleCollection = collect([$record]);

        $isPreview = $request->query('mode') === 'preview';
        if (! $isPreview) {
            AuditLog::record(
                $user,
                'lost_breakage_record.export_pdf',
                'Lost & Breakage',
                "Ekspor PDF harian Lost & Breakage {$recordCode} tanggal {$dateIso}."
            );
        }

        $pdf = Pdf::loadView('exports.lost-breakage-pdf', [
            'isSingleRecord' => true,
            'recordCode' => $recordCode,
            'dateLabel' => $dateLabel,
            'period' => $period,
            'periodLabel' => $dateLabel,
            'filterLabel' => '',
            'records' => $singleCollection,
            'totalLostQty' => (int) $record->lost_qty,
            'totalBreakageQty' => (int) $record->breakage_qty,
            'totalQty' => (int) $record->total_qty,
            'totalValue' => round((float) $record->total_value, 2),
            'signatures' => $this->buildPdfSignatures($singleCollection, $user),
            'generatedBy' => $user,
        ])->setPaper('a4', 'landscape');

        $safeCode = preg_replace('/[^A-Za-z0-9_-]+/', '-', $recordCode) ?: "record-{$record->id}";
        $filename = "lost_breakage_{$safeCode}_{$dateIso}.pdf";

        return $isPreview ? $pdf->stream($filename) : $pdf->download($filename);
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

    private function finalOnly(User $user): bool
    {
        return ! $user->canModifyLostBreakage();
    }

    /** Bangun metadata tanda tangan dinamis (Prepared / Verified HOD / Approved GM) dari batch laporan pada PDF. */
    private function buildPdfSignatures(\Illuminate\Support\Collection $records, User $fallbackUser): array
    {
        $batches = $records->map(fn ($r) => $r->report)->filter()->unique('id')->values();
        $fmtDate = fn ($dt): ?string => $dt ? Carbon::parse($dt)->timezone('Asia/Makassar')->format('d M Y') : null;

        $preparers = $batches->map(fn ($b) => $b->importer?->name)->filter()->unique()->values();
        $preparedAt = $batches->map(fn ($b) => $b->submitted_at ?? $b->imported_at ?? $b->created_at)->filter()->max();

        $reviewers = $batches->map(fn ($b) => $b->reviewer?->name)->filter()->unique()->values();
        $reviewedAt = $batches->map(fn ($b) => $b->reviewed_at)->filter()->max();

        $approvers = $batches->map(fn ($b) => $b->approver?->name)->filter()->unique()->values();
        $approvedAt = $batches->map(fn ($b) => $b->approved_at)->filter()->max();

        return [
            'prepared' => [
                'name' => $preparers->isNotEmpty() ? $preparers->implode(', ') : $fallbackUser->name,
                'date' => $fmtDate($preparedAt),
            ],
            'verified' => [
                'name' => $reviewers->isNotEmpty() ? $reviewers->implode(', ') : null,
                'date' => $fmtDate($reviewedAt),
            ],
            'approved' => [
                'name' => $approvers->isNotEmpty() ? $approvers->implode(', ') : null,
                'date' => $fmtDate($approvedAt),
            ],
        ];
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
            'lost_breakage' => $batch->load(['importer:id,name', 'records', 'departmentReport:id,lost_breakage_report_id,report_code'])->toSummaryArray(),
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
