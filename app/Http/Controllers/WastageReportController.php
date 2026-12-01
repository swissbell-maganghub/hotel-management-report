<?php

// [WASTAGE-REPORT] Controller for Wastage Reports
namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use App\Models\WastageRecord;
use App\Models\WastageReport;
use App\Services\WastageExcelService;
use Barryvdh\DomPDF\Facade\Pdf; // [WASTAGE-REPORT]
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response; // [WASTAGE-REPORT]
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class WastageReportController extends Controller
{
    /**
     * Preview file Excel sebelum commit
     */
    public function preview(Request $request, WastageExcelService $service): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->canModifyWastage(), 403, 'Akses input ditolak.');

        // [WASTAGE-REPORT] FIX: periode tidak lagi diinput, otomatis dari tanggal di file Excel
        $request->validate([
            'excel_file' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:5120'],
        ]);

        $preview = $service->parseForPreview($request->file('excel_file'));

        if (empty($preview['period_month'])) {
            return response()->json([
                'message' => ($preview['errors'][0] ?? null)
                    ?: 'Periode tidak dapat dideteksi: tidak ada tanggal valid di kolom A (mulai baris ke-4) pada file Excel.',
            ], 422);
        }

        $previewToken = uniqid('wst_preview_', true);
        session(["wastage_preview_{$previewToken}" => $preview]);

        return response()->json([
            'preview_token' => $previewToken,
            'preview' => $preview,
        ]);
    }

    /**
     * Commit preview Excel menjadi laporan resmi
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
        if (!$preview) {
            return response()->json(['message' => 'Sesi preview kedaluwarsa. Silakan upload ulang file Excel.'], 422);
        }

        try {
            $intent = $data['intent'] ?? 'submit';
            $report = $service->commitPreview($preview, $user, $data['notes'] ?? null, $intent);
            session()->forget($sessionKey);

            $count = $report->records->count();
            $firstDate = $report->records->min('record_date');
            $lastDate = $report->records->max('record_date');
            $rangeText = $firstDate
                ? Carbon::parse($firstDate)->locale('id')->translatedFormat('j')
                    . ($firstDate != $lastDate ? '–' . Carbon::parse($lastDate)->locale('id')->translatedFormat('j') : '')
                    . ' ' . Carbon::parse($lastDate ?? $firstDate)->locale('id')->translatedFormat('F Y')
                : $report->period_month;

            $actionLabel = $intent === 'draft'
                ? "disimpan sebagai draft ({$report->report_code})."
                : "dikirim ke HOD ({$report->report_code}).";

            return response()->json([
                'message' => "{$count} data Food Waste ({$rangeText}, " . number_format((float) $report->total_wastage_kg, 2, ',', '.') . " KG) {$actionLabel}",
                'period_month' => $report->period_month,
                'report' => $report->load(['importer', 'reviewer', 'records']),
                'report_summary' => $report->toSummaryArray(),
            ], 201);
        } catch (\Throwable $e) {
            return response()->json(['message' => 'Gagal menyimpan laporan: ' . $e->getMessage()], 422);
        }
    }

    /**
     * Input data manual per baris / record harian
     */
    public function storeDaily(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->canModifyWastage(), 403, 'Akses input ditolak.');

        $validated = $request->validate([
            'period_month' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'record_date' => ['required', 'date_format:Y-m-d'],
            'record_code' => ['nullable', 'string', 'max:50', 'regex:/^[A-Za-z0-9._-]+$/'],
            'buffet_lunch' => ['nullable', 'numeric', 'min:0'],
            'buffet_dinner' => ['nullable', 'numeric', 'min:0'],
            'buffet_gravity' => ['nullable', 'numeric', 'min:0'],
            'prep_butcher' => ['nullable', 'numeric', 'min:0'],
            'prep_main_kitchen' => ['nullable', 'numeric', 'min:0'],
            'prep_pastry' => ['nullable', 'numeric', 'min:0'],
            'prep_cold_kitchen' => ['nullable', 'numeric', 'min:0'],
            'plate_waste' => ['nullable', 'numeric', 'min:0'],
            'breakfast_cafe' => ['nullable', 'numeric', 'min:0'],
            'covers' => ['required', 'integer', 'min:0'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        // [WASTAGE-REPORT] Sinkronkan periode Masehi dengan tanggal record_date, cegah duplikasi tanggal lintas batch & hitung ulang YTD tahunan
        $periodMonth = substr($validated['record_date'], 0, 7);
        $year = substr($validated['record_date'], 0, 4);
        $customRecordCode = trim((string) ($validated['record_code'] ?? ''));

        $bLunch = (float) ($validated['buffet_lunch'] ?? 0);
        $bDinner = (float) ($validated['buffet_dinner'] ?? 0);
        $bGravity = (float) ($validated['buffet_gravity'] ?? 0);
        $pButcher = (float) ($validated['prep_butcher'] ?? 0);
        $pMain = (float) ($validated['prep_main_kitchen'] ?? 0);
        $pPastry = (float) ($validated['prep_pastry'] ?? 0);
        $pCold = (float) ($validated['prep_cold_kitchen'] ?? 0);
        $plate = (float) ($validated['plate_waste'] ?? 0);
        $breakfast = (float) ($validated['breakfast_cafe'] ?? 0);
        $covers = (int) $validated['covers'];

        $totalKg = round($bLunch + $bDinner + $bGravity + $pButcher + $pMain + $pPastry + $pCold + $plate + $breakfast, 2);
        $kgPerCover = $covers > 0 ? round($totalKg / $covers, 4) : 0;

        $report = DB::transaction(function () use (
            $validated,
            $periodMonth,
            $year,
            $customRecordCode,
            $user,
            $bLunch,
            $bDinner,
            $bGravity,
            $pButcher,
            $pMain,
            $pPastry,
            $pCold,
            $plate,
            $breakfast,
            $totalKg,
            $covers,
            $kgPerCover
        ): WastageReport {
            $existingRecord = WastageRecord::with('report')
                ->whereDate('record_date', $validated['record_date'])
                ->lockForUpdate()
                ->orderBy('id')
                ->first();

            if ($customRecordCode !== '') {
                $conflict = WastageRecord::where('record_code', $customRecordCode)
                    ->when($existingRecord, fn ($q) => $q->where('id', '!=', $existingRecord->id))
                    ->exists();
                if ($conflict) {
                    throw ValidationException::withMessages([
                        'record_code' => "ID Laporan {$customRecordCode} sudah digunakan pada tanggal lain.",
                    ]);
                }
            }

            $payload = [
                'buffet_lunch' => $bLunch,
                'buffet_dinner' => $bDinner,
                'buffet_gravity' => $bGravity,
                'prep_butcher' => $pButcher,
                'prep_main_kitchen' => $pMain,
                'prep_pastry' => $pPastry,
                'prep_cold_kitchen' => $pCold,
                'plate_waste' => $plate,
                'breakfast_cafe' => $breakfast,
                'total_kg' => $totalKg,
                'covers' => $covers,
                'kg_per_cover' => $kgPerCover,
                'notes' => $validated['notes'] ?? null,
            ];

            if ($existingRecord) {
                $report = $existingRecord->report;
                $payload['record_code'] = $customRecordCode !== ''
                    ? $customRecordCode
                    : ($existingRecord->record_code ?: WastageRecord::generateCode($validated['record_date']));
                $existingRecord->update($payload);
            } else {
                $report = WastageReport::where('period_month', $periodMonth)
                    ->where('source_type', 'manual')
                    ->lockForUpdate()
                    ->first();

                if (! $report) {
                    $ym = str_replace('-', '', $periodMonth);
                    $latestCode = WastageReport::where('report_code', 'like', "WST-{$ym}-%")
                        ->lockForUpdate()
                        ->orderByDesc('report_code')
                        ->value('report_code');
                    $seq = 1;
                    if ($latestCode && preg_match('/(\d+)$/', $latestCode, $m)) {
                        $seq = (int) $m[1] + 1;
                    }
                    $code = sprintf('WST-%s-%03d', $ym, $seq);

                    $report = WastageReport::create([
                        'report_code' => $code,
                        'period_month' => $periodMonth,
                        'imported_by' => $user->id,
                        'imported_at' => now(),
                        'submitted_at' => now(),
                        'original_filename' => 'Manual Input',
                        'source_type' => 'manual',
                        'status' => WastageReport::STATUS_SUBMITTED,
                    ]);
                }

                WastageRecord::create([
                    ...$payload,
                    'wastage_report_id' => $report->id,
                    'record_code' => $customRecordCode !== ''
                        ? $customRecordCode
                        : WastageRecord::generateCode($validated['record_date']),
                    'record_date' => $validated['record_date'],
                    'ytd_kg' => $totalKg,
                    'ytd_cover' => $covers,
                ]);
            }

            WastageReport::recalculateYearYtd($year);

            return $report->fresh();
        });

        AuditLog::record(
            $user,
            'wastage_record.save',
            'Wastage Report',
            "Catatan data harian {$validated['record_date']} disimpan ke laporan {$report->report_code} ({$totalKg} KG, {$covers} Cover)."
        );

        return redirect()->route('workspace.index', ['tab' => 'wastage', 'period' => $periodMonth, 'report_id' => $report->id])
            ->with('status', 'Data harian berhasil disimpan ke Wastage Report.');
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
            ->orderBy('record_date')
            ->orderBy('id')
            ->get();

        $monthNames = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];
        $monthNumber = (int) $start->format('n');
        $periodLabel = ($monthNames[$monthNumber] ?? $start->format('F')) . ' ' . $start->format('Y');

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

        $monthNames = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];

        $recordDate = $record->record_date;
        $period = $recordDate?->format('Y-m') ?? ($record->report?->period_month ?? date('Y-m'));
        $dateIso = $recordDate?->format('Y-m-d') ?? date('Y-m-d');
        $dateLabel = $recordDate
            ? ($recordDate->format('j') . ' ' . ($monthNames[(int) $recordDate->format('n')] ?? $recordDate->format('F')) . ' ' . $recordDate->format('Y'))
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

    /**
     * [WASTAGE-REPORT] Perbarui status verifikasi HOD pada Wastage Report (Draft -> Submitted -> In Review -> Returned/Reviewed)
     */
    public function updateStatus(Request $request, WastageReport $report): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->canAccessWastage(), 403, 'Akses ditolak.');

        $validated = $request->validate([
            'action' => ['required', Rule::in([
                WastageReport::STATUS_SUBMITTED,
                'submit',
                WastageReport::STATUS_IN_REVIEW,
                WastageReport::STATUS_RETURNED,
                WastageReport::STATUS_REVIEWED,
            ])],
            'review_note' => ['nullable', 'string', 'max:1000'],
        ]);

        $action = $validated['action'] === WastageReport::STATUS_SUBMITTED ? 'submit' : $validated['action'];
        $currentStatus = $report->status ?: WastageReport::STATUS_SUBMITTED;
        $note = trim((string) ($validated['review_note'] ?? ''));

        if ($action === 'submit') {
            abort_unless($user->canModifyWastage(), 403, 'Akses kirim laporan ditolak.');
            if (! in_array($currentStatus, [WastageReport::STATUS_DRAFT, WastageReport::STATUS_RETURNED], true)) {
                return response()->json(['message' => 'Hanya laporan berstatus Draft atau Dikembalikan yang dapat dikirim ke HOD.'], 422);
            }
            $report->status = WastageReport::STATUS_SUBMITTED;
            $report->submitted_at = now();
            $message = "Laporan {$report->report_code} berhasil dikirim ke HOD.";
        } else {
            abort_unless($user->canReviewWastage(), 403, 'Hanya HOD / IT Admin yang dapat memverifikasi laporan Wastage.');
            if ($action === WastageReport::STATUS_IN_REVIEW) {
                if ($currentStatus !== WastageReport::STATUS_SUBMITTED) {
                    return response()->json(['message' => 'Hanya laporan berstatus Menunggu HOD yang bisa ditandai Diperiksa.'], 422);
                }
                $report->status = WastageReport::STATUS_IN_REVIEW;
                $report->reviewed_by = $user->id;
                $report->reviewed_at = now();
                $message = "Laporan {$report->report_code} ditandai sedang diperiksa.";
            } elseif ($action === WastageReport::STATUS_RETURNED) {
                if (! in_array($currentStatus, [WastageReport::STATUS_SUBMITTED, WastageReport::STATUS_IN_REVIEW], true)) {
                    return response()->json(['message' => 'Laporan harus berstatus Menunggu HOD atau Diperiksa untuk dikembalikan.'], 422);
                }
                if ($note === '') {
                    return response()->json(['message' => 'Catatan revisi wajib diisi saat mengembalikan laporan ke staff.'], 422);
                }
                $report->status = WastageReport::STATUS_RETURNED;
                $report->reviewed_by = $user->id;
                $report->reviewed_at = now();
                $report->review_note = $note;
                $message = "Laporan {$report->report_code} dikembalikan untuk revisi.";
            } else {
                if (! in_array($currentStatus, [WastageReport::STATUS_SUBMITTED, WastageReport::STATUS_IN_REVIEW], true)) {
                    return response()->json(['message' => 'Laporan harus berstatus Menunggu HOD atau Diperiksa untuk disetujui.'], 422);
                }
                $report->status = WastageReport::STATUS_REVIEWED;
                $report->reviewed_by = $user->id;
                $report->reviewed_at = now();
                if ($note !== '') {
                    $report->review_note = $note;
                }
                $message = "Laporan {$report->report_code} telah disetujui.";
            }
        }

        $report->save();

        AuditLog::record(
            $user,
            "wastage_report.{$action}",
            'Wastage Report',
            $message . ($note !== '' ? " Catatan: {$note}" : '')
        );

        return response()->json([
            'message' => $message,
            'report' => $report->load(['importer:id,name', 'reviewer:id,name', 'records'])->toSummaryArray(),
        ]);
    }
}
