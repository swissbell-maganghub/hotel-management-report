<?php

namespace App\Http\Controllers;

use App\Enums\PowerProReportType; // [POWERPRO-IMPORT]
use App\Enums\ReportUploadStatus; // [POWERPRO-IMPORT]
use App\Models\AuditLog;
use App\Models\ChatbotKnowledge;
use App\Models\ChatbotTurn;
use App\Models\Department;
use App\Models\DepartmentReport;
use App\Models\LostBreakageRecord; // [LOST-BREAKAGE]
use App\Models\LostBreakageReport; // [LOST-BREAKAGE]
use App\Models\PomecImport;
use App\Models\PomecRecord;
use App\Models\ReceivingAllocation; // [RECEIVING-ANALYSIS]
use App\Models\ReceivingBatch; // [RECEIVING-ANALYSIS]
use App\Models\ReceivingDocument; // [RECEIVING-ANALYSIS]
use App\Models\ReceivingItem; // [RECEIVING-ANALYSIS]
use App\Models\ReportHistory;
use App\Models\ReportTemplate;
use App\Models\ReportUpload; // [POWERPRO-IMPORT]
use App\Models\TopologyComponent;
use App\Models\User;
use App\Models\WastageRecord; // [WASTAGE-REPORT]
use App\Models\WastageReport; // [WASTAGE-REPORT]
use App\Services\ChatbotService;
use App\Services\DatabaseBackupService;
use App\Services\SystemDiagnosticsService;
use App\Services\WastageChartService; // [WASTAGE-REPORT]
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class WorkspaceController extends Controller
{
    public function index(Request $request, DatabaseBackupService $backupService, SystemDiagnosticsService $diagnosticsService): View
    {
        /** @var User $user */
        $user = $request->user()->load(['department', 'extraPermissions.department']);
        $locale = session('locale', $user->locale ?: 'id');

        $departments = Department::where('is_active', true)->orderBy('id')->get();
        $accessibleDeptIds = $user->accessibleDepartmentIds();
        $inputtableDeptIds = $user->inputtableDepartmentIds();

        $templates = ReportTemplate::with('department')
            ->where('is_active', true)
            ->when(! $user->canAccessAllDepartments(), fn ($q) => $q->whereIn('department_id', $inputtableDeptIds ?: [-1]))
            ->orderBy('department_id')
            ->get();

        $reportsQuery = DepartmentReport::with(['department', 'template', 'creator', 'reviewer', 'approver', 'histories.user'])
            ->latest('period_date')
            ->latest('id');

        if (! $user->canAccessAllDepartments()) {
            $reportsQuery->whereIn('department_id', $accessibleDeptIds ?: [-1]);
        }

        $reports = $reportsQuery->get();

        // Counts for KPI & tab badges
        $pendingReviewCount = $reports->whereIn('status', [
            DepartmentReport::STATUS_SUBMITTED,
            DepartmentReport::STATUS_IN_REVIEW,
        ])->count();
        $returnedCount = $reports->where('status', DepartmentReport::STATUS_RETURNED)->count();
        // Final = disetujui GM; "reviewed" kini berarti disetujui HOD dan menunggu GM.
        $reviewedCount = $reports->where('status', DepartmentReport::STATUS_APPROVED)->count();
        $awaitingGmCount = $reports->where('status', DepartmentReport::STATUS_REVIEWED)->count();

        // POMEC Data (scoped)
        $canPomec = $user->canAccessPomec();
        // Alur POMEC: staf menginput, HOD menyetujui. GM melihat data yang sama dengan IT Admin (semua status),
        // hanya tanpa kontrol input/hapus.
        $pomecReadOnly = $canPomec && ! $user->canModifyPomec();
        $pomecInputOnly = $user->canModifyPomec() && ! $user->canDeletePomec();
        $pomecImports = $canPomec
            // Hanya nama pengunggah: data akun lain (email, IP login) tidak boleh ikut ke halaman.
            ? PomecImport::with('uploader:id,name')
                ->latest('committed_at')->get()
            : collect();
        // Bulan harus utuh karena total per bulan dihitung di browser.
        // ponytail: 13 bulan terakhir (~3.000 baris); ringkas di server kalau datanya membengkak.
        $pomecQuery = fn () => PomecRecord::query();
        $latestPomecDate = $canPomec ? $pomecQuery()->max('reading_date') : null;
        $pomecRecords = $latestPomecDate
            ? $pomecQuery()->where('reading_date', '>=', Carbon::parse($latestPomecDate)->subMonthsNoOverflow(12)->startOfMonth()->toDateString())
                ->latest('reading_date')
                // Hanya kolom yang dipakai grafik dan tabel; semuanya dikirim ke browser.
                ->get(['id', 'pomec_import_id', 'utility_type', 'reading_date', 'meter_name', 'lwbp_value', 'wbp_value', 'water_m3', 'total_usage', 'cost', 'lwbp_cost', 'wbp_cost', 'notes', ...PomecRecord::GAS_STOCK])
            : collect();

        // [WASTAGE-REPORT] START: Ambil data Wastage Reports & filter periode bulan Masehi asli
        $canWastage = $user->canAccessWastage();
        $canModifyWastage = $user->canModifyWastage();
        $canReviewWastage = $user->canReviewWastage();
        // Sama seperti POMEC: GM (read-only) melihat semua status tanpa kontrol input; staf input tanpa hak hapus melihat halaman input saja.
        $wastageReadOnly = $canWastage && ! $canModifyWastage;
        $wastageInputOnly = $canModifyWastage && ! $user->canDeleteWastage();
        $wastageReports = $canWastage
            ? WastageReport::with(['importer:id,name', 'reviewer:id,name', 'approver:id,name', 'departmentReport:id,wastage_report_id', 'records'])
                ->latest('period_month')->latest('id')->get()
            : collect();
        $wastageReportSummaries = $wastageReports->map(fn (WastageReport $rep): array => $rep->toSummaryArray())->values()->all();
        // Baris harian untuk grafik dan tabel di browser (seperti pomecRecords); kecil, ~1 baris per hari.
        $wastageRecordsPayload = $wastageReports->flatMap(fn (WastageReport $rep) => $rep->records->map(fn (WastageRecord $rec) => [
            'id' => $rec->id,
            'wastage_report_id' => $rep->id,
            'record_code' => $rec->record_code,
            'reading_date' => $rec->record_date?->format('Y-m-d'),
            ...collect(WastageRecord::WASTE_FIELDS)->keys()->mapWithKeys(fn ($k) => [$k => (float) $rec->{$k}])->all(),
            'total_kg' => (float) $rec->total_kg,
            'covers' => (int) $rec->covers,
            'kg_per_cover' => (float) $rec->kg_per_cover,
            'ytd_kg' => (float) $rec->ytd_kg,
            'ytd_cover' => (int) $rec->ytd_cover,
            'notes' => $rec->notes,
        ]))->sortBy('reading_date')->values()->all();

        $allWastageDailyRecords = $wastageReports
            ->flatMap(function (WastageReport $rep) {
                return $rep->records->map(function (WastageRecord $rec) use ($rep) {
                    $rec->setRelation('report', $rep);

                    return $rec;
                });
            })
            ->sortBy(fn (WastageRecord $rec) => [$rec->record_date?->format('Y-m-d') ?? '', $rec->id])
            ->values();

        // Hitung daftar periode bulan Masehi (YYYY-MM) dari tanggal record asli + fallback period_month
        $periodCounts = [];
        foreach ($allWastageDailyRecords as $rec) {
            if ($rec->record_date) {
                $pKey = $rec->record_date->format('Y-m');
                $periodCounts[$pKey] = ($periodCounts[$pKey] ?? 0) + 1;
            }
        }
        foreach ($wastageReports as $rep) {
            if (! array_key_exists($rep->period_month, $periodCounts) && preg_match('/^\d{4}-\d{2}$/', (string) $rep->period_month)) {
                $periodCounts[$rep->period_month] = 0;
            }
        }
        krsort($periodCounts);
        $wastagePeriodsWithData = collect($periodCounts);

        // Tentukan pencarian tanggal spesifik, periode bulan Masehi terpilih & laporan aktif
        $requestedSearchDate = trim((string) $request->query('search_date', ''));
        $wastageSearchDate = null;
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/', $requestedSearchDate)) {
            $parsedSearchDate = Carbon::createFromFormat('Y-m-d', $requestedSearchDate);
            if ($parsedSearchDate && $parsedSearchDate->format('Y-m-d') === $requestedSearchDate) {
                $wastageSearchDate = $requestedSearchDate;
            }
        }

        $requestedPeriod = trim((string) $request->query('period', ''));
        $hasValidPeriod = (bool) preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $requestedPeriod);
        $requestedChartMonth = trim((string) $request->query('chart_month', ''));
        $wastageChartMonth = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $requestedChartMonth)
            ? $requestedChartMonth
            : null;
        $requestedRange = trim((string) $request->query('range', 'month'));
        $wastageRange = in_array($requestedRange, ['month', 'last7', 'last30', 'all'], true)
            ? $requestedRange
            : 'month';
        $requestedView = trim((string) $request->query('view', 'day'));
        $wastageView = in_array($requestedView, ['day', 'month', 'year'], true)
            ? $requestedView
            : 'day';
        if ($wastageSearchDate !== null) {
            $wastageRange = 'month';
            $wastageView = 'day';
        }
        $selectedWastageId = $request->query('report_id');

        $findReportForPeriod = function (string $period) use ($wastageReports): ?WastageReport {
            return $wastageReports->first(function (WastageReport $r) use ($period): bool {
                return $r->records->contains(fn (WastageRecord $rec) => $rec->record_date?->format('Y-m') === $period)
                    || $r->period_month === $period;
            });
        };

        if ($wastageSearchDate !== null) {
            $wastageSelectedPeriod = substr($wastageSearchDate, 0, 7);
            $matchedSearchRecord = $allWastageDailyRecords
                ->first(fn (WastageRecord $rec) => $rec->record_date?->format('Y-m-d') === $wastageSearchDate);
            $activeWastageReport = $matchedSearchRecord?->report;
        } elseif ($hasValidPeriod) {
            $wastageSelectedPeriod = $requestedPeriod;
            $candidate = $selectedWastageId ? $wastageReports->firstWhere('id', (int) $selectedWastageId) : null;
            $candidateMatchesPeriod = $candidate && (
                $candidate->records->contains(fn (WastageRecord $rec) => $rec->record_date?->format('Y-m') === $wastageSelectedPeriod)
                || $candidate->period_month === $wastageSelectedPeriod
            );
            $activeWastageReport = $candidateMatchesPeriod ? $candidate : $findReportForPeriod($wastageSelectedPeriod);
        } elseif ($wastageChartMonth !== null) {
            $wastageSelectedPeriod = $wastageChartMonth;
            $activeWastageReport = $findReportForPeriod($wastageSelectedPeriod);
        } elseif ($selectedWastageId && ($foundReport = $wastageReports->firstWhere('id', (int) $selectedWastageId))) {
            $activeWastageReport = $foundReport;
            $wastageSelectedPeriod = $foundReport->records->first()?->record_date?->format('Y-m')
                ?? $foundReport->period_month
                ?? date('Y-m');
        } else {
            $wastageSelectedPeriod = $wastagePeriodsWithData->keys()->first() ?? date('Y-m');
            $activeWastageReport = $findReportForPeriod($wastageSelectedPeriod) ?? $wastageReports->first();
        }

        $wastageSelectedYear = substr($wastageSelectedPeriod, 0, 4);

        // Saring baris tabel agar selalu konsisten dengan filter tanggal/rentang/bulan di grafik
        if ($wastageSearchDate !== null) {
            $wastageDailyRecords = $allWastageDailyRecords
                ->filter(fn (WastageRecord $rec) => $rec->record_date?->format('Y-m-d') === $wastageSearchDate)
                ->values();
        } elseif ($wastageRange === 'all') {
            $wastageDailyRecords = $allWastageDailyRecords
                ->filter(fn (WastageRecord $rec) => $rec->record_date?->format('Y') === $wastageSelectedYear)
                ->values();
        } else {
            $monthRecords = $allWastageDailyRecords
                ->filter(fn (WastageRecord $rec) => $rec->record_date?->format('Y-m') === $wastageSelectedPeriod)
                ->values();
            if ($wastageRange === 'last7' || $wastageRange === 'last30') {
                $limitDays = $wastageRange === 'last7' ? 7 : 30;
                $allowedDates = $monthRecords
                    ->map(fn (WastageRecord $rec) => $rec->record_date?->format('Y-m-d'))
                    ->filter()
                    ->unique()
                    ->values()
                    ->slice(-$limitDays)
                    ->flip();
                $wastageDailyRecords = $monthRecords
                    ->filter(fn (WastageRecord $rec) => $allowedDates->has($rec->record_date?->format('Y-m-d')))
                    ->values();
            } else {
                $wastageDailyRecords = $monthRecords;
            }
        }

        $wastageAvailableYears = $wastagePeriodsWithData->keys()
            ->map(fn (string $p) => (int) substr($p, 0, 4))
            ->push((int) $wastageSelectedYear)
            ->push((int) date('Y'))
            ->unique()
            ->sortDesc()
            ->values();

        // Data KPI Keseluruhan Wastage atau sesuai filter
        $totalAllWastageKg = (float) $wastageReports->sum('total_wastage_kg');
        $totalAllWastageCover = (int) $wastageReports->sum('total_cover');
        $overallKgPerCover = $totalAllWastageCover > 0 ? round($totalAllWastageKg / $totalAllWastageCover, 4) : 0;

        // Data Grafik Wastage (harian dengan penanda weekend/event, bulanan + MoM, dan tahunan + YTD)
        $wastageCharts = $canWastage
            ? app(WastageChartService::class)->buildPayload(
                $wastageReports,
                $wastageSelectedPeriod,
                $wastageSearchDate,
                $wastageRange,
                $wastageChartMonth,
                $wastageView
            )
            : null;
        // [WASTAGE-REPORT] END

        // [LOST-BREAKAGE] START: Data batch & catatan Lost & Breakage F&B (GM/Read-only hanya lihat yang Final)
        $canLostBreakage = $user->canAccessLostBreakage();
        $canModifyLostBreakage = $user->canModifyLostBreakage();
        $canReviewLostBreakage = $user->canReviewLostBreakage();
        $lostBreakageReadOnly = $canLostBreakage && ! $canModifyLostBreakage;
        $lostBreakageInputOnly = $canModifyLostBreakage && ! $user->canDeleteLostBreakage();
        $canDeleteLostBreakage = $user->canDeleteLostBreakage();

        $lostBreakageReports = $canLostBreakage
            ? LostBreakageReport::with(['importer:id,name', 'reviewer:id,name', 'approver:id,name', 'departmentReport:id,lost_breakage_report_id,report_code', 'records'])
                ->when($lostBreakageReadOnly, fn ($q) => $q->where('status', DepartmentReport::STATUS_APPROVED))
                ->latest('period_month')
                ->latest('id')
                ->get()
            : collect();

        $lostBreakageReportSummaries = $lostBreakageReports
            ->map(fn (LostBreakageReport $rep): array => $rep->toSummaryArray())
            ->values()
            ->all();

        $lostBreakageRecordsPayload = $lostBreakageReports
            ->flatMap(fn (LostBreakageReport $rep) => $rep->records->map(fn (LostBreakageRecord $rec): array => [
                'id' => $rec->id,
                'lost_breakage_report_id' => $rec->lost_breakage_report_id,
                'record_code' => $rec->record_code,
                'record_date' => $rec->record_date?->format('Y-m-d'),
                'department_name' => $rec->department_name ?: 'F&B',
                'location' => $rec->location ?: $rec->outlet,
                'item_code' => $rec->item_code,
                'category' => $rec->category,
                'outlet' => $rec->outlet ?: $rec->location,
                'item_name' => $rec->item_name,
                'lost_qty' => (int) $rec->lost_qty,
                'breakage_qty' => (int) $rec->breakage_qty,
                'total_qty' => (int) $rec->total_qty,
                'qty' => (int) $rec->total_qty,
                'unit_price' => (float) $rec->unit_price,
                'total_value' => (float) $rec->total_value,
                'cause' => $rec->cause,
                'lb_by' => $rec->lb_by,
                'reported_by' => $rec->reported_by,
                'verified_by' => $rec->verified_by,
                'action' => $rec->action,
                'remarks' => $rec->remarks ?: $rec->notes,
                'month_label' => $rec->month_label,
                'notes' => $rec->notes,
                'status' => $rep->status ?: DepartmentReport::STATUS_SUBMITTED,
                'report_code' => $rep->report_code,
            ]))
            ->sortByDesc(fn (array $row) => [$row['record_date'] ?? '', $row['id']])
            ->values()
            ->all();
        // [LOST-BREAKAGE] END

        // Topology (IT Admin full control & GM Read-Only)
        $topologyComponents = $user->canViewTopology()
            ? TopologyComponent::orderBy('sort_order')->get()
            : collect();

        $departmentMatrix = $user->canAccessAllDepartments()
            ? $this->buildDepartmentMatrix($departments, $reports)
            : collect();

        $hotelPulse = $user->canAccessAllDepartments()
            ? $this->buildHotelPulse($reports)
            : [];

        $topologySummary = $user->canViewTopology()
            ? $this->buildTopologySummary($topologyComponents)
            : [];

        // Admin User, Template & Audit Data (IT Admin only)
        $managedUsers = collect();
        if ($user->canManageUsers()) {
            $sessionCounts = [];
            try {
                $sessionCounts = DB::table('sessions')
                    ->selectRaw('user_id, COUNT(*) as total')
                    ->whereNotNull('user_id')
                    ->groupBy('user_id')
                    ->pluck('total', 'user_id')
                    ->all();
            } catch (\Throwable) {
                $sessionCounts = [];
            }

            $managedUsers = User::with(['department', 'extraPermissions.department'])->orderBy('id')->get()->each(function (User $u) use ($sessionCounts): void {
                $u->setAttribute('active_sessions_count', (int) ($sessionCounts[$u->id] ?? 0));
            });
        }
        $allTemplates = $user->canManageUsers()
            ? ReportTemplate::with('department')->orderBy('department_id')->get()
            : collect();
        $auditLogs = $user->canViewAuditTrail()
            ? AuditLog::with('user')->latest('created_at')->limit(250)->get()
            : collect();
        $reportHistories = $reports->isNotEmpty()
            ? ReportHistory::with(['report.department', 'user'])
                ->whereIn('department_report_id', $reports->pluck('id'))
                ->latest('created_at')
                ->latest('id')
                ->limit(50)
                ->get()
            : collect();
        $databaseStats = $user->canManageUsers()
            ? $backupService->inspectDatabase()
            : null;
        $backupFiles = $user->canManageUsers()
            ? $backupService->listBackups()
            : [];
        $systemDiagnostics = $user->canEditTopology()
            ? $diagnosticsService->collect($locale === 'en')
            : null;

        // [RECEIVING-ANALYSIS] START: Finance saja (plus GM read-only & IT Admin).
        // Hanya 13 bulan terakhir yang dikirim ke browser; tren jangka panjang diagregasi di service.
        $canReceiving = $user->canAccessReceiving();
        $canModifyReceiving = $user->canModifyReceiving();
        $canReviewReceiving = $user->canReviewReceiving();
        $canApproveReceiving = $user->canApproveReceiving();
        $receivingReadOnly = $canReceiving && ! $canModifyReceiving;
        $receivingInputOnly = $canModifyReceiving && ! $canReviewReceiving;
        $latestReceivingDate = $canReceiving ? ReceivingDocument::max('doc_date') : null;
        $receivingCutoff = $latestReceivingDate
            ? Carbon::parse($latestReceivingDate)->subMonthsNoOverflow(12)->startOfMonth()->toDateString()
            : null;
        $receivingBatches = $canReceiving
            ? ReceivingBatch::with(['reviewer:id,name', 'approver:id,name'])
                ->when($receivingCutoff, fn ($q) => $q->where('period_month', '>=', substr($receivingCutoff, 0, 7)))
                ->latest('period_month')->latest('id')->get()
            : collect();
        $receivingBatchSummaries = $receivingBatches
            ->map(fn (ReceivingBatch $batch): array => $batch->toSummaryArray())
            ->values()->all();
        $receivingDocumentsPayload = $canReceiving
            ? ReceivingDocument::with(['items', 'allocations'])
                ->whereIn('receiving_batch_id', $receivingBatches->pluck('id'))
                ->when($receivingCutoff, fn ($q) => $q->where('doc_date', '>=', $receivingCutoff))
                ->orderBy('doc_date')->orderBy('doc_serial')
                ->get()
                ->map(fn (ReceivingDocument $doc): array => [
                    ...$doc->toArrayPayload(),
                    'receiving_batch_id' => $doc->receiving_batch_id,
                    'items' => $doc->items->map(fn (ReceivingItem $item): array => $item->toArrayPayload())->all(),
                    'allocations' => $doc->allocations->map(fn (ReceivingAllocation $allocation): array => $allocation->toArrayPayload())->all(),
                ])->all()
            : [];
        // [RECEIVING-ANALYSIS] END

        // [POWERPRO-IMPORT] START: Sub-modul departemen Daily Revenue Report (FIN) & Room Statistic Report (FO).
        $allowedPowerProTypes = $user->allowedPowerProReportTypes();
        $canDrr = in_array(PowerProReportType::Drr, $allowedPowerProTypes, true);
        $canRs = in_array(PowerProReportType::Rs, $allowedPowerProTypes, true);
        $canPowerPro = $canDrr || $canRs;
        $powerProCapabilities = $canPowerPro
            ? PowerProImportController::buildCapabilities($user, $locale)
            : null;
        $powerProUploadModels = $canPowerPro
            ? ReportUpload::visibleTo($user)
                ->with(['department:id,code,name,name_en', 'uploader:id,name', 'reviewer:id,name'])
                ->latest('report_date')
                ->latest('id')
                ->limit(150)
                ->get()
            : collect();
        $powerProUploads = $powerProUploadModels
            ->map(fn (ReportUpload $u): array => PowerProImportController::serializeUpload($u, $user, $locale))
            ->values()
            ->all();
        $drrWaitingCount = $powerProUploadModels
            ->filter(fn (ReportUpload $u): bool => $u->report_type === PowerProReportType::Drr
                && $u->status === ReportUploadStatus::WaitingApproval
                && $user->can('review', $u))
            ->count();
        $rsWaitingCount = $powerProUploadModels
            ->filter(fn (ReportUpload $u): bool => $u->report_type === PowerProReportType::Rs
                && $u->status === ReportUploadStatus::WaitingApproval
                && $user->can('review', $u))
            ->count();
        // [POWERPRO-IMPORT] END

        // Available tabs based on RBAC
        // GM dan IT Admin mendapat menu yang sama; Audit Trail khusus IT Admin.
        // 'home' = Main Navigation: halaman awal berisi shortcut ke departemen & fitur.
        $allowedTabs = ['home', 'dashboard'];
        if ($user->canViewExecutiveDashboard()) {
            $allowedTabs[] = 'executive';
            // Modul eksekutif baru: Regional Report, WhatsApp Revenue, dan Online Revenue Sync.
            // Halamannya masih kerangka (placeholder), jadi hanya GM & IT Admin yang melihat menunya.
            $allowedTabs[] = 'regional';
            $allowedTabs[] = 'whatsapp';
            $allowedTabs[] = 'online';
        }
        $allowedTabs[] = 'reports';
        if ($canPomec) {
            $allowedTabs[] = 'pomec';
        }
        if ($user->canViewTopology()) {
            $allowedTabs[] = 'topology';
        }
        if ($user->canManageUsers()) {
            $allowedTabs[] = 'admin';
        }
        if ($user->canViewAuditTrail()) {
            $allowedTabs[] = 'audit';
        }
        if ($user->canManageUsers()) {
            $allowedTabs[] = 'chatbot';
        }

        // [WASTAGE-REPORT] Menu Wastage Report dibawah Chatbot AI
        if ($canWastage) {
            $allowedTabs[] = 'wastage';
        }

        // [RECEIVING-ANALYSIS] Modul Finance: hanya muncul untuk Finance, GM, dan IT Admin.
        if ($canReceiving) {
            $allowedTabs[] = 'receiving';
        }

        // [LOST-BREAKAGE] Submenu Lost & Breakage di bawah F&B
        if ($canLostBreakage) {
            $allowedTabs[] = 'lost_breakage';
        }

        // [POWERPRO-IMPORT] Sub-menu di bawah Finance (DRR) dan Front Office (RS).
        if ($canDrr) {
            $allowedTabs[] = 'drr';
        }
        if ($canRs) {
            $allowedTabs[] = 'rs';
        }

        $activeTab = $request->query('tab', 'home');
        if (! in_array($activeTab, $allowedTabs, true)) {
            $activeTab = 'dashboard';
        }

        $operationalDepartments = $departments->reject(fn ($d) => $d->code === 'ANG')->values();
        $accessibleDepts = ($user->canAccessAllDepartments()
            ? $operationalDepartments
            : $operationalDepartments->whereIn('id', $accessibleDeptIds)
        )->values();
        $requestedDept = strtoupper(trim((string) $request->query('dept', '')));
        // Staf/HOD Engineering & F&B tidak punya menu Laporan: halaman laporannya adalah modulnya.
        // GM/IT Admin tetap ke overview departemen; modul dibuka lewat sub-menu.
        $moduleTabs = array_filter(['ENG' => $canPomec ? 'pomec' : null, 'FNB' => $canWastage ? 'wastage' : null]);
        $onlyDept = $accessibleDepts->count() === 1 ? $accessibleDepts->first()->code : null;
        if ($activeTab === 'reports' && isset($moduleTabs[$onlyDept])) {
            $activeTab = $moduleTabs[$onlyDept];
        }
        $activeReportDept = ($activeTab === 'reports' && $accessibleDepts->contains(fn ($d) => $d->code === $requestedDept))
            ? $requestedDept
            : '';

        return view('workspace.index', [
            'user' => $user,
            'locale' => $locale,
            'activeTab' => $activeTab,
            'activeReportDept' => $activeReportDept,
            'allowedTabs' => $allowedTabs,
            'departments' => $departments,
            'accessibleDepts' => $accessibleDepts,
            'templates' => $templates,
            'allTemplates' => $allTemplates,
            'reports' => $reports,
            'pendingReviewCount' => $pendingReviewCount,
            'returnedCount' => $returnedCount,
            'reviewedCount' => $reviewedCount,
            'canPomec' => $canPomec,
            'awaitingGmCount' => $awaitingGmCount,
            'pomecReadOnly' => $pomecReadOnly,
            'pomecInputOnly' => $pomecInputOnly,
            'pomecImports' => $pomecImports,
            'pomecRecords' => $pomecRecords,
            'topologyComponents' => $topologyComponents,
            'departmentMatrix' => $departmentMatrix,
            'hotelPulse' => $hotelPulse,
            'topologySummary' => $topologySummary,
            'reportHistories' => $reportHistories,
            'databaseStats' => $databaseStats,
            'backupFiles' => $backupFiles,
            'systemDiagnostics' => $systemDiagnostics,
            'managedUsers' => $managedUsers,
            'auditLogs' => $auditLogs,
            // [WASTAGE-REPORT] START
            'canWastage' => $canWastage,
            'canModifyWastage' => $canModifyWastage,
            'canReviewWastage' => $canReviewWastage,
            'wastageReadOnly' => $wastageReadOnly,
            'wastageRecordsPayload' => $wastageRecordsPayload,
            'wastageInputOnly' => $wastageInputOnly,
            'canDeleteWastage' => $user->canDeleteWastage(),
            'wastageReports' => $wastageReports,
            'wastageReportSummaries' => $wastageReportSummaries,
            'activeWastageReport' => $activeWastageReport,
            'wastageDailyRecords' => $wastageDailyRecords,
            'wastageSelectedPeriod' => $wastageSelectedPeriod,
            'wastageSearchDate' => $wastageSearchDate,
            'wastageRange' => $wastageRange,
            'wastageView' => $wastageView,
            'wastagePeriodsWithData' => $wastagePeriodsWithData,
            'wastageAvailableYears' => $wastageAvailableYears,
            'totalAllWastageKg' => $totalAllWastageKg,
            'totalAllWastageCover' => $totalAllWastageCover,
            'overallKgPerCover' => $overallKgPerCover,
            'wastageCharts' => $wastageCharts,
            // [WASTAGE-REPORT] END
            // [RECEIVING-ANALYSIS] START
            'canReceiving' => $canReceiving,
            'canModifyReceiving' => $canModifyReceiving,
            'canReviewReceiving' => $canReviewReceiving,
            'canApproveReceiving' => $canApproveReceiving,
            'receivingReadOnly' => $receivingReadOnly,
            'receivingInputOnly' => $receivingInputOnly,
            'receivingBatchSummaries' => $receivingBatchSummaries,
            'receivingDocumentsPayload' => $receivingDocumentsPayload,
            // [RECEIVING-ANALYSIS] END
            // [LOST-BREAKAGE] START
            'canLostBreakage' => $canLostBreakage,
            'canModifyLostBreakage' => $canModifyLostBreakage,
            'canReviewLostBreakage' => $canReviewLostBreakage,
            'canDeleteLostBreakage' => $canDeleteLostBreakage,
            'lostBreakageReadOnly' => $lostBreakageReadOnly,
            'lostBreakageInputOnly' => $lostBreakageInputOnly,
            'lostBreakageReports' => $lostBreakageReportSummaries,
            'lostBreakageRecords' => $lostBreakageRecordsPayload,
            // [LOST-BREAKAGE] END
            // [POWERPRO-IMPORT] START
            'canPowerPro' => $canPowerPro,
            'canDrr' => $canDrr,
            'canRs' => $canRs,
            'powerProUploads' => $powerProUploads,
            'powerProCapabilities' => $powerProCapabilities,
            'drrWaitingCount' => $drrWaitingCount,
            'rsWaitingCount' => $rsWaitingCount,
            // [POWERPRO-IMPORT] END
            // Chatbot knowledge base + usage insights (IT Admin): the loop that makes the assistant better over time.
            'chatbotAdmin' => $user->canManageUsers() ? [
                'knowledge' => ChatbotKnowledge::orderBy('type')->orderByDesc('priority')->orderBy('title')->get(),
                'insights' => ChatbotTurn::insights(30),
                'disabled' => ChatbotService::disabledInfo(),
            ] : null,
        ]);
    }

    /**
     * Build cross-department compliance and latest status matrix for executive visibility.
     */
    private function buildDepartmentMatrix($departments, $reports)
    {
        $byDept = $reports->groupBy('department_id');
        $currentMonth = now()->timezone('Asia/Makassar')->format('Y-m');

        return $departments->map(function (Department $dept) use ($byDept, $currentMonth) {
            $deptReports = $byDept->get($dept->id, collect());
            /** @var DepartmentReport|null $latest */
            $latest = $deptReports->first();
            $latestTs = $latest?->reviewed_at ?? $latest?->submitted_at ?? $latest?->updated_at;

            return [
                'department' => $dept,
                'latest' => $latest,
                // Sudah mengirim laporan untuk bulan berjalan; draft dan yang dikembalikan belum dihitung.
                'reported_this_month' => $deptReports->contains(fn (DepartmentReport $r) => $r->period_date?->format('Y-m') === $currentMonth
                    && ! in_array($r->status, [DepartmentReport::STATUS_DRAFT, DepartmentReport::STATUS_RETURNED], true)),
                'latest_wita' => $latestTs
                    ? $latestTs->copy()->timezone('Asia/Makassar')->format('d M Y, H:i:s').' WITA'
                    : null,
                'total_count' => $deptReports->count(),
                'reviewed_count' => $deptReports->where('status', DepartmentReport::STATUS_APPROVED)->count(),
                'awaiting_gm_count' => $deptReports->where('status', DepartmentReport::STATUS_REVIEWED)->count(),
                'pending_count' => $deptReports->where('status', DepartmentReport::STATUS_SUBMITTED)->count(),
                'returned_count' => $deptReports->where('status', DepartmentReport::STATUS_RETURNED)->count(),
            ];
        })->values();
    }

    /**
     * Extract key operational pulse indicators from latest FO, F&B, HK, and ENG reports.
     */
    private function buildHotelPulse($reports): array
    {
        $latestByTpl = function (string $code) use ($reports): ?DepartmentReport {
            return $reports->first(fn (DepartmentReport $r) => $r->template?->code === $code);
        };

        $formatTs = fn (?DepartmentReport $r): ?string => ($ts = ($r?->reviewed_at ?? $r?->submitted_at ?? $r?->updated_at))
            ? $ts->copy()->timezone('Asia/Makassar')->format('d M Y, H:i').' WITA'
            : null;

        $foReport = $latestByTpl('FO-OCCUPANCY');
        $foRows = collect($foReport?->rows_data ?? []);
        $foAvail = (int) $foRows->sum(fn ($r) => (int) ($r['available'] ?? 0));
        $foOcc = (int) $foRows->sum(fn ($r) => (int) ($r['occupied'] ?? 0));

        $fnbReport = $latestByTpl('FNB-OUTLET');
        $fnbRows = collect($fnbReport?->rows_data ?? []);
        $foodRev = (float) $fnbRows->sum(fn ($r) => (float) ($r['food_rev'] ?? 0));
        $bevRev = (float) $fnbRows->sum(fn ($r) => (float) ($r['bev_rev'] ?? 0));

        $hkReport = $latestByTpl('HK-STATUS');
        $hkRows = collect($hkReport?->rows_data ?? []);
        $hkVc = (int) $hkRows->sum(fn ($r) => (int) ($r['vc'] ?? 0));
        $hkVd = (int) $hkRows->sum(fn ($r) => (int) ($r['vd'] ?? 0));
        $hkOc = (int) $hkRows->sum(fn ($r) => (int) ($r['oc'] ?? 0));
        $hkOoo = (int) $hkRows->sum(fn ($r) => (int) ($r['ooo'] ?? 0));
        $hkTotal = $hkVc + $hkVd + $hkOc + $hkOoo;

        $engReport = $latestByTpl('ENG-MAINT');
        $engRows = collect($engReport?->rows_data ?? []);

        $finReport = $latestByTpl('FIN-RECON');
        $finRows = collect($finReport?->rows_data ?? []);

        $slsReport = $latestByTpl('SLS-PIPELINE');
        $slsRows = collect($slsReport?->rows_data ?? []);

        $hrReport = $latestByTpl('HR-ATTEND');
        $hrRows = collect($hrReport?->rows_data ?? []);
        $hrScheduled = (int) $hrRows->sum(fn ($r) => (int) ($r['scheduled'] ?? 0));
        $hrPresent = (int) $hrRows->sum(fn ($r) => (int) ($r['present'] ?? 0));

        return [
            'fo' => [
                'report_id' => $foReport?->id,
                'status' => $foReport?->status,
                'period_date' => $foReport?->period_date?->format('d M Y'),
                'updated_wita' => $formatTs($foReport),
                'available' => $foAvail,
                'occupied' => $foOcc,
                'occupancy_pct' => $foAvail > 0 ? round(($foOcc / $foAvail) * 100, 1) : 0.0,
                'arrivals' => (int) $foRows->sum(fn ($r) => (int) ($r['arrivals'] ?? 0)),
                'departures' => (int) $foRows->sum(fn ($r) => (int) ($r['departures'] ?? 0)),
            ],
            'fnb' => [
                'report_id' => $fnbReport?->id,
                'status' => $fnbReport?->status,
                'period_date' => $fnbReport?->period_date?->format('d M Y'),
                'updated_wita' => $formatTs($fnbReport),
                'covers' => (int) $fnbRows->sum(fn ($r) => (int) ($r['covers'] ?? 0)),
                'food_rev' => $foodRev,
                'bev_rev' => $bevRev,
                'total_rev' => $foodRev + $bevRev,
            ],
            'hk' => [
                'report_id' => $hkReport?->id,
                'status' => $hkReport?->status,
                'period_date' => $hkReport?->period_date?->format('d M Y'),
                'updated_wita' => $formatTs($hkReport),
                'vc' => $hkVc,
                'vd' => $hkVd,
                'oc' => $hkOc,
                'ooo' => $hkOoo,
                'total_rooms' => $hkTotal,
                'ready_pct' => $hkTotal > 0 ? round((($hkVc + $hkOc) / $hkTotal) * 100, 1) : 0.0,
            ],
            'eng' => [
                'report_id' => $engReport?->id,
                'status' => $engReport?->status,
                'period_date' => $engReport?->period_date?->format('d M Y'),
                'updated_wita' => $formatTs($engReport),
                'total_items' => $engRows->count(),
                'issues_count' => $engRows->filter(fn ($r) => ($r['condition'] ?? 'Normal') !== 'Normal')->count(),
                'downtime_min' => (int) $engRows->sum(fn ($r) => (int) ($r['downtime_min'] ?? 0)),
            ],
            'fin' => [
                'report_id' => $finReport?->id,
                'status' => $finReport?->status,
                'gross_amount' => (float) $finRows->sum(fn ($r) => (float) ($r['gross_amount'] ?? 0)),
                'variance' => (float) $finRows->sum(fn ($r) => (float) ($r['variance'] ?? 0)),
                'updated_wita' => $formatTs($finReport),
            ],
            'sls' => [
                'report_id' => $slsReport?->id,
                'status' => $slsReport?->status,
                'est_revenue' => (float) $slsRows->sum(fn ($r) => (float) ($r['est_revenue'] ?? 0)),
                'room_nights' => (int) $slsRows->sum(fn ($r) => (int) ($r['room_nights'] ?? 0)),
                'updated_wita' => $formatTs($slsReport),
            ],
            'hr' => [
                'report_id' => $hrReport?->id,
                'status' => $hrReport?->status,
                'scheduled' => $hrScheduled,
                'present' => $hrPresent,
                'attendance_pct' => $hrScheduled > 0 ? round(($hrPresent / $hrScheduled) * 100, 1) : 0.0,
                'updated_wita' => $formatTs($hrReport),
            ],
        ];
    }

    /**
     * Summarize infrastructure topology health and latest WITA check timestamp.
     */
    private function buildTopologySummary($topologyComponents): array
    {
        $latestChecked = $topologyComponents->max('last_checked_at');

        return [
            'total' => $topologyComponents->count(),
            'healthy' => $topologyComponents->where('status', 'healthy')->count(),
            'warning' => $topologyComponents->where('status', 'warning')->count(),
            'degraded' => $topologyComponents->where('status', 'degraded')->count(),
            'last_checked_wita' => $latestChecked
                ? $latestChecked->copy()->timezone('Asia/Makassar')->format('d M Y, H:i:s').' WITA'
                : null,
        ];
    }
}
