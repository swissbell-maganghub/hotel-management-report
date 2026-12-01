<?php

// [WASTAGE-REPORT] Controller for Wastage Reports

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\DepartmentReport;
use App\Models\User;
use App\Models\WastageRecord;
use App\Models\WastageReport;
use App\Services\WastageExcelService;
use Barryvdh\DomPDF\Facade\Pdf; // [WASTAGE-REPORT]
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response; // [WASTAGE-REPORT]
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class WastageReportController extends Controller
{
    /**
     * Preview file Excel sebelum commit. Dengan replace_report_id: revisi laporan yang dikembalikan
     * (baris batch lama tidak dihitung "sudah tersimpan" karena akan diganti).
     */
    public function preview(Request $request, WastageExcelService $service): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->canModifyWastage(), 403, 'Akses input ditolak.');

        // [WASTAGE-REPORT] FIX: periode tidak lagi diinput, otomatis dari tanggal di file Excel
        $data = $request->validate([
            'excel_file' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:5120'],
            'replace_report_id' => ['nullable', 'integer'],
        ]);
        $replace = $this->replaceTarget($data['replace_report_id'] ?? null, $user);

        $preview = $service->parseForPreview($request->file('excel_file'), $replace?->wastage_report_id);

        if (empty($preview['period_month'])) {
            return response()->json([
                'message' => ($preview['errors'][0] ?? null)
                    ?: 'Periode tidak dapat dideteksi: tidak ada tanggal valid di kolom A (mulai baris ke-4) pada file Excel.',
            ], 422);
        }

        $previewToken = uniqid('wst_preview_', true);
        session(["wastage_preview_{$previewToken}" => [...$preview, 'replace_report_id' => $replace?->id]]);

        return response()->json([
            'preview_token' => $previewToken,
            'preview' => $preview,
        ]);
    }

    /**
     * Commit preview Excel menjadi laporan resmi (draft atau dikirim ke HOD).
     */
    public function commit(Request $request, WastageExcelService $service): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->canModifyWastage(), 403, 'Akses input ditolak.');

        $data = $request->validate([
            'preview_token' => ['required', 'string'],
            'notes' => ['nullable', 'string', 'max:500'],
            'intent' => ['nullable', Rule::in(['draft', 'submit'])],
        ]);

        $sessionKey = "wastage_preview_{$data['preview_token']}";
        $preview = session($sessionKey);
        if (! $preview) {
            return response()->json(['message' => 'Sesi preview kedaluwarsa. Silakan upload ulang file Excel.'], 422);
        }

        try {
            $intent = $data['intent'] ?? 'submit';
            $replace = $this->replaceTarget($preview['replace_report_id'] ?? null, $user);
            $oldId = $replace?->wastage_report_id;
            $report = $service->commitPreview($preview, $user, $data['notes'] ?? null, $intent, $replace);
            session()->forget($sessionKey);

            return $this->committed($report, $intent === 'draft' && ! $replace, $oldId);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => 'Gagal menyimpan laporan: '.$e->getMessage()], 422);
        }
    }

    /**
     * Input manual satu hari tanpa Excel (seperti Tambah Data di POMEC): draft atau kirim ke HOD,
     * dan Perbaiki Data untuk laporan yang dikembalikan (replace_report_id).
     */
    public function storeDaily(Request $request, WastageExcelService $service): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->canModifyWastage(), 403, 'Akses input ditolak.');

        $data = $request->validate([
            'record_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'record_code' => ['nullable', 'string', 'max:50', 'regex:/^[A-Za-z0-9._-]+$/'],
            ...collect(array_keys(WastageRecord::WASTE_FIELDS))->mapWithKeys(fn ($k) => [$k => ['nullable', 'numeric', 'min:0']])->all(),
            'covers' => ['required', 'integer', 'min:0'],
            'notes' => ['nullable', 'string', 'max:255'],
            'intent' => ['nullable', Rule::in(['draft', 'submit'])],
            'replace_report_id' => ['nullable', 'integer'],
        ], [
            'record_date.before_or_equal' => 'Tanggal tidak boleh melewati hari ini.',
        ]);

        try {
            $intent = $data['intent'] ?? 'submit';
            $replace = $this->replaceTarget($data['replace_report_id'] ?? null, $user);
            $oldId = $replace?->wastage_report_id;

            return $this->committed($service->manualEntry($data, $user, $intent, $replace), $intent === 'draft' && ! $replace, $oldId);
        } catch (\RuntimeException $e) {
            throw ValidationException::withMessages(['record_date' => $e->getMessage()]);
        }
    }

    /** Hapus batch (HOD F&B dan IT Admin), beserta laporannya. */
    public function destroy(Request $request, WastageReport $report, WastageExcelService $service): JsonResponse
    {
        abort_unless($request->user()->canDeleteWastage(), 403);

        $code = $report->report_code;
        $service->deleteReport($report, $request->user());

        return response()->json(['message' => "Wastage {$code} dihapus.", 'wastage_report_id' => $report->id]);
    }

    /** Ekspor Excel bulan (period=YYYY-MM) atau tahun (period=YYYY); GM hanya data final. */
    public function exportExcel(Request $request, WastageExcelService $service): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->canAccessWastage(), 403, 'Akses ekspor ditolak.');
        $period = (string) $request->query('period', date('Y-m'));
        abort_unless((bool) preg_match('/^\d{4}(-(0[1-9]|1[0-2]))?$/', $period), 422, 'Format periode tidak valid (YYYY-MM atau YYYY).');

        AuditLog::record($user, 'wastage_report.export_excel', 'Wastage Report', "Ekspor Excel Food Waste periode {$period}.");

        return $service->exportExcel($period, $this->finalOnly($user));
    }

    private function committed(WastageReport $wastage, bool $draft, ?int $replacedId = null): JsonResponse
    {
        // Hanya nama pengguna: email dan data akun lain tidak ikut ke browser.
        $report = $wastage->departmentReport()->with(['department', 'template', 'creator:id,name', 'reviewer:id,name', 'approver:id,name', 'histories.user:id,name'])->first();
        $days = $wastage->records()->count();

        return response()->json([
            'message' => "{$days} hari data Food Waste (".number_format((float) $wastage->total_wastage_kg, 2, ',', '.').' KG) '
                .($draft ? 'disimpan sebagai draft.' : "dikirim ke HOD ({$report?->report_code})."),
            'period_month' => $wastage->period_month,
            'wastage' => $wastage->load(['importer:id,name', 'records'])->toSummaryArray(),
            'records' => $wastage->records,
            'report' => $report,
            'replaced_wastage_id' => $replacedId,
        ], 201);
    }

    /** Laporan Wastage yang dikembalikan HOD/GM dan boleh diperbaiki pengguna ini. */
    private function replaceTarget(?int $reportId, User $user): ?DepartmentReport
    {
        if (! $reportId) {
            return null;
        }
        $report = DepartmentReport::with('wastageReport')->findOrFail($reportId);
        abort_unless($report->wastageReport && $user->canInputDepartment($report->department_id), 403);
        if ($report->status !== DepartmentReport::STATUS_RETURNED) {
            abort(response()->json(['message' => 'Hanya laporan yang dikembalikan yang bisa diperbaiki.'], 422));
        }

        return $report;
    }

    /** GM dan pengguna read-only hanya mendapat data laporan final, sama seperti di halaman. */
    private function finalOnly(User $user): bool
    {
        return ! $user->canModifyWastage();
    }

    /**
     * Download template Excel
     */
    public function template(Request $request, WastageExcelService $service): StreamedResponse
    {
        abort_unless($request->user()->canAccessWastage(), 403, 'Akses unduh template ditolak.');

        return $service->downloadTemplate();
    }

    /**
     * [WASTAGE-REPORT] Ekspor PDF Bulanan seluruh baris harian pada bulan Masehi terpilih
     */
    public function exportMonthlyPdf(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->canAccessWastage(), 403, 'Akses ekspor ditolak.');

        $period = trim((string) $request->query('period', date('Y-m')));
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period)) {
            abort(422, 'Format periode bulan tidak valid (gunakan YYYY-MM).');
        }

        $start = Carbon::createFromFormat('Y-m-d', "{$period}-01")->startOfMonth();
        $startDate = $start->format('Y-m-d');
        $endDate = $start->copy()->endOfMonth()->format('Y-m-d');

        $records = WastageRecord::with('report.importer')
            ->whereBetween('record_date', [$startDate, $endDate])
            ->when($this->finalOnly($user), fn ($q) => $q->whereHas('report', fn ($r) => $r->where('status', WastageReport::STATUS_APPROVED)))
            ->orderBy('record_date')
            ->orderBy('id')
            ->get();

        $monthNames = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];
        $monthNumber = (int) $start->format('n');
        $periodLabel = ($monthNames[$monthNumber] ?? $start->format('F')).' '.$start->format('Y');

        $totalKg = round((float) $records->sum('total_kg'), 2);
        $totalCover = (int) $records->sum('covers');
        $kgPerCover = $totalCover > 0 ? round($totalKg / $totalCover, 4) : 0.0;

        $isPreview = $request->query('mode') === 'preview';
        if (! $isPreview) {
            AuditLog::record(
                $user,
                'wastage_report.export_pdf',
                'Wastage Report',
                "Ekspor PDF bulanan Food Waste periode {$period} ({$records->count()} hari)."
            );
        }

        $pdf = Pdf::loadView('exports.wastage-monthly-pdf', [
            'period' => $period,
            'periodLabel' => $periodLabel,
            'records' => $records,
            'totalKg' => $totalKg,
            'totalCover' => $totalCover,
            'kgPerCover' => $kgPerCover,
            'generatedBy' => $user,
        ])->setPaper('a4', 'landscape');

        $filename = "food_waste_report_{$period}.pdf";

        return $isPreview ? $pdf->stream($filename) : $pdf->download($filename);
    }

    /**
     * [WASTAGE-REPORT] Ekspor / Preview PDF khusus satu baris/nomor (WastageRecord)
     */
    public function exportRecordPdf(Request $request, WastageRecord $record): Response
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->canAccessWastage(), 403, 'Akses ekspor ditolak.');

        $record->loadMissing('report.importer');
        abort_if($this->finalOnly($user) && $record->report?->status !== WastageReport::STATUS_APPROVED, 403, 'Data ini belum final.');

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
        $recordCode = $record->record_code ?: ($record->report?->report_code ?? "REC-{$record->id}");

        $records = collect([$record]);
        $totalKg = round((float) $record->total_kg, 2);
        $totalCover = (int) $record->covers;
        $kgPerCover = $totalCover > 0 ? round($totalKg / $totalCover, 4) : 0.0;

        $isPreview = $request->query('mode') === 'preview';
        if (! $isPreview) {
            AuditLog::record(
                $user,
                'wastage_record.export_pdf',
                'Wastage Report',
                "Ekspor PDF harian Food Waste {$recordCode} tanggal {$dateIso}."
            );
        }

        $pdf = Pdf::loadView('exports.wastage-monthly-pdf', [
            'isSingleRecord' => true,
            'recordCode' => $recordCode,
            'dateLabel' => $dateLabel,
            'period' => $period,
            'periodLabel' => $dateLabel,
            'records' => $records,
            'totalKg' => $totalKg,
            'totalCover' => $totalCover,
            'kgPerCover' => $kgPerCover,
            'generatedBy' => $user,
        ])->setPaper('a4', 'landscape');

        $safeCode = preg_replace('/[^A-Za-z0-9_-]+/', '-', $recordCode) ?: "record-{$record->id}";
        $filename = "food_waste_{$safeCode}_{$dateIso}.pdf";

        return $isPreview ? $pdf->stream($filename) : $pdf->download($filename);
    }
}
