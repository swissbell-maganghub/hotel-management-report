<?php

namespace App\Http\Controllers;

use App\Enums\PowerProReportType;
use App\Models\AuditLog;
use App\Models\ChatbotKnowledge;
use App\Models\ChatbotTurn;
use App\Models\Department;
use App\Models\DepartmentReport;
use App\Models\LostBreakageRecord; // [LOST-BREAKAGE]
use App\Models\LostBreakageReport; // [LOST-BREAKAGE]
use App\Models\PomecImport;
use App\Models\PomecRecord;
use App\Models\PowerProReceivingLine; // [DATA-HUB]
use App\Models\ReceivingAllocation; // [RECEIVING-ANALYSIS]
use App\Models\ReceivingBatch; // [RECEIVING-ANALYSIS]
use App\Models\ReceivingDocument; // [RECEIVING-ANALYSIS]
use App\Models\ReceivingItem; // [RECEIVING-ANALYSIS]
use App\Models\ReportHistory;
use App\Models\ReportPeriodLock;
use App\Models\ReportTemplate;
use App\Models\ReportTypeSetting; // [DATA-HUB]
use App\Models\ReportUpload; // [DATA-HUB]
use App\Models\TopologyComponent;
use App\Models\User;
use App\Models\WastageRecord; // [WASTAGE-REPORT]
use App\Models\WastageReport; // [WASTAGE-REPORT]
use App\Services\ChatbotService;
use App\Services\DatabaseBackupService;
use App\Services\ReportData\MetricCatalog; // [DATA-HUB]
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

        // Modul yang boleh dibuka pengguna ini.
        $canPomec = $user->canAccessPomec();
        $canWastage = $user->canAccessWastage();
        $canLostBreakage = $user->canAccessLostBreakage();
        $canReceiving = $user->canAccessReceiving();
        $canDataHub = $user->canAccessDataHub();

        // Available tabs based on RBAC
        // GM dan IT Admin mendapat menu yang sama; Audit Trail khusus IT Admin.
        // 'home' = Main Navigation: halaman awal berisi shortcut ke departemen & fitur.
        // [DATA-HUB] PMS Report paling atas: IT Admin, plus yang diberi hak unggah/persetujuan.
        $allowedTabs = $canDataHub ? ['home', 'data_hub', 'dashboard'] : ['home', 'dashboard'];
        if ($user->canViewExecutiveDashboard()) {
            $allowedTabs[] = 'executive';
            if (config('hotel.executive_placeholders')) {
                $allowedTabs[] = 'regional';
                $allowedTabs[] = 'whatsapp';
                $allowedTabs[] = 'online';
            }
        }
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

        // [RECEIVING-ANALYSIS] Modul Receiving lama disembunyikan default karena sudah terpusat di PMS Report.
        if ($canReceiving && config('hotel.legacy_receiving_tab')) {
            $allowedTabs[] = 'receiving';
        }

        // [LOST-BREAKAGE] Submenu Lost & Breakage di bawah F&B
        if ($canLostBreakage) {
            $allowedTabs[] = 'lost_breakage';
        }

        $viewedUpload = $request->route('upload');
        // /pms-report/{upload} tampil di dalam halaman PMS Report (lihat PmsReportController::show).
        $activeTab = $viewedUpload instanceof ReportUpload ? 'data_hub' : $request->query('tab', 'home');
        if (! in_array($activeTab, $allowedTabs, true)) {
            $activeTab = 'dashboard';
        }
        // Tiap halaman hanya mengambil data yang ditampilkannya; pindah menu memuat halaman baru.
        $needs = fn (string ...$tabs): bool => in_array($activeTab, $tabs, true);

        $departments = Department::where('is_active', true)->orderBy('id')->get();
        $accessibleDeptIds = $user->accessibleDepartmentIds();
        $inputtableDeptIds = $user->inputtableDepartmentIds();

        $templates = ReportTemplate::with('department')
            ->where('is_active', true)
            ->when(! $user->canAccessAllDepartments(), fn ($q) => $q->whereIn('department_id', $inputtableDeptIds ?: [-1]))
            ->orderBy('department_id')
            ->get();

        $reportsQuery = DepartmentReport::with(DepartmentReport::PAGE_RELATIONS)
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
        // Alur POMEC: staf menginput, HOD menyetujui. GM melihat data yang sama dengan IT Admin (semua status),
        // hanya tanpa kontrol input/hapus.
        $pomecReadOnly = $canPomec && ! $user->canModifyPomec();
        $pomecInputOnly = $user->canModifyPomec() && ! $user->canDeletePomec();
        $needsPomec = $canPomec && $needs('pomec', 'dashboard', 'executive');
        $pomecImports = $needsPomec
            // Hanya nama pengunggah: data akun lain (email, IP login) tidak boleh ikut ke halaman.
            ? PomecImport::with('uploader:id,name')
                ->latest('committed_at')->get()
            : collect();
        // Bulan harus utuh karena total per bulan dihitung di browser.
        // ponytail: 13 bulan terakhir (~3.000 baris); ringkas di server kalau datanya membengkak.
        $pomecQuery = fn () => PomecRecord::query();
        $latestPomecDate = $needsPomec ? $pomecQuery()->max('reading_date') : null;
        $pomecRecords = $latestPomecDate
            ? $pomecQuery()->where('reading_date', '>=', Carbon::parse($latestPomecDate)->subMonthsNoOverflow(12)->startOfMonth()->toDateString())
                ->latest('reading_date')
                // Hanya kolom yang dipakai grafik dan tabel; semuanya dikirim ke browser.
                ->get(['id', 'pomec_import_id', 'utility_type', 'reading_date', 'meter_name', 'lwbp_value', 'wbp_value', 'water_m3', 'total_usage', 'cost', 'lwbp_cost', 'wbp_cost', 'notes', ...PomecRecord::GAS_STOCK])
            : collect();

        // [WASTAGE-REPORT] START: Ambil data Wastage Reports & filter periode bulan Masehi asli
        $canModifyWastage = $user->canModifyWastage();
        $canReviewWastage = $user->canReviewWastage();
        // Sama seperti POMEC: GM (read-only) melihat semua status tanpa kontrol input; staf input tanpa hak hapus melihat halaman input saja.
        $wastageReadOnly = $canWastage && ! $canModifyWastage;
        $wastageInputOnly = $canModifyWastage && ! $user->canDeleteWastage();
        $wastageReports = $canWastage && $needs('wastage', 'dashboard', 'executive')
            ? WastageReport::with(['importer:id,name', 'reviewer:id,name', 'approver:id,name', 'departmentReport:id,wastage_report_id', 'records'])
                ->latest('period_month')->latest('id')->get()
            : collect();
        $wastageReportSummaries = $wastageReports->map(fn (WastageReport $rep): array => $rep->toSummaryArray())->values()->all();
        // Baris harian untuk grafik dan tabel di browser (seperti pomecRecords); kecil, ~1 baris per hari.
        // Nilai mentah database: cast per baris (tanggal, desimal) memakan ratusan milidetik.
        $wastageRecordsPayload = $wastageReports->flatMap(fn (WastageReport $rep) => $rep->records->map(function (WastageRecord $rec) use ($rep): array {
            $row = $rec->getAttributes();

            return [
                'id' => $row['id'],
                'wastage_report_id' => $rep->id,
                'record_code' => $row['record_code'],
                'reading_date' => isset($row['record_date']) ? substr((string) $row['record_date'], 0, 10) : null,
                ...collect(WastageRecord::WASTE_FIELDS)->keys()->mapWithKeys(fn ($k) => [$k => (float) ($row[$k] ?? 0)])->all(),
                'total_kg' => (float) ($row['total_kg'] ?? 0),
                'covers' => (int) ($row['covers'] ?? 0),
                'kg_per_cover' => (float) ($row['kg_per_cover'] ?? 0),
                'ytd_kg' => (float) ($row['ytd_kg'] ?? 0),
                'ytd_cover' => (int) ($row['ytd_cover'] ?? 0),
                'notes' => $row['notes'] ?? null,
            ];
        }))->sortBy('reading_date')->values()->all();

        // Tanggal atau bulan yang diminta; grafik mengikuti pilihan ini.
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

        if ($wastageSearchDate !== null) {
            $wastageSelectedPeriod = substr($wastageSearchDate, 0, 7);
        } elseif ($hasValidPeriod) {
            $wastageSelectedPeriod = $requestedPeriod;
        } elseif ($wastageChartMonth !== null) {
            $wastageSelectedPeriod = $wastageChartMonth;
        } elseif ($selectedWastageId && ($foundReport = $wastageReports->firstWhere('id', (int) $selectedWastageId))) {
            $firstDate = (string) $foundReport->records->first()?->getRawOriginal('record_date');
            $wastageSelectedPeriod = $firstDate !== '' ? substr($firstDate, 0, 7) : ($foundReport->period_month ?? date('Y-m'));
        } else {
            // Bulan terbaru yang punya data.
            $wastageSelectedPeriod = collect($wastageRecordsPayload)
                ->map(fn (array $row): string => substr((string) $row['reading_date'], 0, 7))
                ->concat($wastageReports->pluck('period_month'))
                ->filter(fn ($period): bool => (bool) preg_match('/^\d{4}-\d{2}$/', (string) $period))
                ->max() ?? date('Y-m');
        }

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
        $canModifyLostBreakage = $user->canModifyLostBreakage();
        $canReviewLostBreakage = $user->canReviewLostBreakage();
        $lostBreakageReadOnly = $canLostBreakage && ! $canModifyLostBreakage;
        $lostBreakageInputOnly = $canModifyLostBreakage && ! $user->canDeleteLostBreakage();
        $canDeleteLostBreakage = $user->canDeleteLostBreakage();

        $lostBreakageReports = $canLostBreakage && $needs('lost_breakage')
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
        $topologyComponents = $user->canViewTopology() && $needs('topology', 'dashboard')
            ? TopologyComponent::orderBy('sort_order')->get()
            : collect();

        $departmentMatrix = collect();

        $hotelPulse = $user->canAccessAllDepartments() && $needs('executive')
            ? $this->buildHotelPulse($reports)
            : [];

        $topologySummary = $user->canViewTopology()
            ? $this->buildTopologySummary($topologyComponents)
            : [];

        // Admin User, Template & Audit Data (IT Admin only)
        $managedUsers = collect();
        if ($user->canManageUsers() && $needs('admin', 'dashboard', 'chatbot')) {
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
        $allTemplates = $user->canManageUsers() && $needs('admin', 'dashboard')
            ? ReportTemplate::with('department')->orderBy('department_id')->get()
            : collect();
        $auditLogs = $user->canViewAuditTrail() && $needs('audit', 'dashboard')
            ? AuditLog::with('user')->latest('created_at')->limit(250)->get()
            : collect();
        $reportHistories = $needs('audit') && $reports->isNotEmpty()
            // Riwayat hanya butuh identitas laporannya, bukan seluruh isinya (rows_data).
            ? ReportHistory::with(['report:id,report_code,title,department_id,period_type,period_date,status', 'report.department', 'user:id,name,role'])
                ->whereIn('department_report_id', $reports->pluck('id'))
                ->latest('created_at')
                ->latest('id')
                ->limit(50)
                ->get()
            : collect();
        $databaseStats = $user->canManageUsers() && $needs('admin', 'dashboard')
            ? $backupService->inspectDatabase()
            : null;
        $backupFiles = $user->canManageUsers() && $needs('admin', 'dashboard')
            ? $backupService->listBackups()
            : [];
        $systemDiagnostics = $user->canEditTopology() && $needs('topology', 'chatbot')
            ? $diagnosticsService->collect($locale === 'en')
            : null;

        // [RECEIVING-ANALYSIS] START: Finance saja (plus GM read-only & IT Admin).
        // Hanya 13 bulan terakhir yang dikirim ke browser; tren jangka panjang diagregasi di service.
        $canModifyReceiving = $user->canModifyReceiving();
        $canReviewReceiving = $user->canReviewReceiving();
        $canApproveReceiving = $user->canApproveReceiving();
        $receivingReadOnly = $canReceiving && ! $canModifyReceiving;
        $receivingInputOnly = $canModifyReceiving && ! $canReviewReceiving;
        $needsReceiving = $canReceiving && $needs('receiving', 'executive');
        $latestReceivingDate = $needsReceiving ? ReceivingDocument::max('doc_date') : null;
        $receivingCutoff = $latestReceivingDate
            ? Carbon::parse($latestReceivingDate)->subMonthsNoOverflow(12)->startOfMonth()->toDateString()
            : null;
        $receivingBatches = $needsReceiving
            ? ReceivingBatch::with(['reviewer:id,name', 'approver:id,name'])
                ->when($receivingCutoff, fn ($q) => $q->where('period_month', '>=', substr($receivingCutoff, 0, 7)))
                ->latest('period_month')->latest('id')->get()
            : collect();
        $receivingBatchSummaries = $receivingBatches
            ->map(fn (ReceivingBatch $batch): array => $batch->toSummaryArray())
            ->values()->all();
        $receivingDocumentsPayload = $needsReceiving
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

        // [DATA-HUB] START: import terpusat laporan Power Pro + lapisan baca untuk Executive Dashboard.
        $powerProCapabilities = $canDataHub
            ? PowerProImportController::buildCapabilities($user, $locale)
            : null;
        $dataHubWaiting = $canDataHub
            ? ReportUpload::visibleTo($user)->waitingApproval()->get()->filter(fn (ReportUpload $u): bool => $user->can('review', $u))
            : collect();
        $dataHubWaitingCount = $dataHubWaiting->count();
        $dataHubWaitingByType = $dataHubWaiting->countBy(fn (ReportUpload $u): string => $u->report_type->value)->all();
        // PMS Report: tanpa jenis laporan = dashboard semua laporan; dengan jenis = halaman khusus laporan itu.
        $pmsType = $viewedUpload instanceof ReportUpload
            ? $viewedUpload->report_type
            : PowerProReportType::tryFrom((string) $request->query('report', ''));
        $metricCatalog = app(MetricCatalog::class);
        $requestedMonth = (string) $request->query('month', '');
        // Bulan yang dipilih di PMS Report juga menentukan angka yang ditampilkan; tanpa pilihan berarti data terbaru.
        $pickedMonth = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $requestedMonth) ? $requestedMonth : '';
        $requestedDate = (string) $request->query('date', '');
        $requestedUploadDate = null;
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/', $requestedDate)) {
            $parsedUploadDate = Carbon::createFromFormat('Y-m-d', $requestedDate);
            if ($parsedUploadDate && $parsedUploadDate->format('Y-m-d') === $requestedDate) {
                $requestedUploadDate = $requestedDate;
            }
        }
        if ($requestedMonth === '' && $viewedUpload instanceof ReportUpload) {
            // Kalender mengikuti bulan laporan yang sedang dibuka.
            $requestedMonth = ($viewedUpload->report_date ?? $viewedUpload->period_end)->format('Y-m');
        } elseif ($requestedMonth === '' && $requestedUploadDate !== null) {
            $requestedMonth = substr($requestedUploadDate, 0, 7);
        }
        $dataCompleteness = $canDataHub && $needs('data_hub')
            ? $metricCatalog->completeness($user, preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $requestedMonth) ? $requestedMonth : null, $locale)
            : null;
        $periodLock = $dataCompleteness ? ReportPeriodLock::findFor($dataCompleteness['month'] ?? null) : null;
        $dataLibrary = $dataCompleteness ? $metricCatalog->library($user, $dataCompleteness, $locale) : [];
        $importAccess = $user->canManageImportAccess() && $needs('data_hub')
            ? array_values(array_map(
                fn (ReportTypeSetting $setting): array => PowerProImportController::serializeImportAccess($setting, $locale),
                ReportTypeSetting::allByType()
            ))
            : [];
        $requestedExecDate = trim((string) $request->query('exec_date', ''));
        $execDate = preg_match('/^\d{4}-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/', $requestedExecDate) === 1
            ? $requestedExecDate
            : null;
        $gmSnapshot = $user->canViewExecutiveDashboard() && $needs('executive')
            ? $this->buildGmSnapshot($user, $execDate, $locale)
            : null;
        $executiveFigures = $user->canViewExecutiveDashboard() && $needs('executive')
            ? $metricCatalog->executiveFigures(ReportTypeSetting::executiveMetricIds(), $locale, $execDate)
            : [];
        if ($user->canAccessAllDepartments() && $needs('executive')) {
            $departmentMatrix = $this->buildDepartmentMatrix(
                $departments,
                $reports,
                $user,
                $gmSnapshot,
                $pomecImports,
                $pomecRecords,
                $wastageReports,
                $hotelPulse,
                $locale,
            );
        }
        // [DATA-HUB] END

        // Angka terbaru tiap laporan dan isi tab Data hanya dihitung saat halaman PMS Report yang dibuka.
        $pmsLatest = [];
        $pmsReport = null;
        if ($canDataHub && $needs('data_hub')) {
            foreach (PowerProReportType::cases() as $type) {
                $pmsLatest[$type->value] = PmsReportController::latestPublished($user, $type, $pickedMonth);
            }
            // Halaman /pms-report/{upload} membawa datanya sendiri (PmsReportController::show).
            if ($pmsType && ! $viewedUpload instanceof ReportUpload && $pmsLatest[$pmsType->value]) {
                $pmsReport = app(PmsReportController::class)->data($request, $pmsLatest[$pmsType->value]);
            }
        }

        $operationalDepartments = $departments->reject(fn ($d) => $d->code === 'ANG')->values();
        $accessibleDepts = ($user->canAccessAllDepartments()
        ? $operationalDepartments
        : $operationalDepartments->whereIn('id', $accessibleDeptIds)
        )->values();

        // Daftar laporan untuk browser. System Overview dan Executive membawa semuanya; halaman lain cukup yang belum
        // selesai (lonceng notifikasi), ditambah semua laporan modulnya sendiri di halaman modul.
        $moduleReportKey = ['pomec' => 'pomec_import_id', 'wastage' => 'wastage_report_id', 'receiving' => 'receiving_batch_id', 'lost_breakage' => 'lost_breakage_report_id'][$activeTab] ?? null;
        $pageReports = $needs('dashboard', 'executive')
            ? $reports
            : $reports->filter(fn (DepartmentReport $report): bool => ! in_array($report->status, [DepartmentReport::STATUS_DRAFT, DepartmentReport::STATUS_APPROVED], true)
                || ($moduleReportKey && $report->{$moduleReportKey}))->values();

        return view('workspace.index', [
            'user' => $user,
            'locale' => $locale,
            'activeTab' => $activeTab,
            'allowedTabs' => $allowedTabs,
            'departments' => $departments,
            'accessibleDepts' => $accessibleDepts,
            'templates' => $templates,
            'allTemplates' => $allTemplates,
            'reports' => $reports,
            'pageReports' => $pageReports,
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
            'wastageSelectedPeriod' => $wastageSelectedPeriod,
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
            // [DATA-HUB] START
            'canDataHub' => $canDataHub,
            'powerProCapabilities' => $powerProCapabilities,
            'dataHubWaitingCount' => $dataHubWaitingCount,
            'dataLibrary' => $dataLibrary,
            'dataHubWaitingByType' => $dataHubWaitingByType,
            'pmsType' => $pmsType,
            'pickedMonth' => $pickedMonth,
            'pmsLatest' => $pmsLatest,
            'pmsReport' => $pmsReport,
            'dataCompleteness' => $dataCompleteness,
            'periodLock' => $periodLock,
            'importAccess' => $importAccess,
            'executiveFigures' => $executiveFigures,
            'gmSnapshot' => $gmSnapshot,
            // [DATA-HUB] END
            // Chatbot knowledge base + usage insights (IT Admin): the loop that makes the assistant better over time.
            'chatbotAdmin' => $user->canManageUsers() && $needs('chatbot') ? [
                'knowledge' => ChatbotKnowledge::orderBy('type')->orderByDesc('priority')->orderBy('title')->get(),
                'insights' => ChatbotTurn::insights(30),
                'disabled' => ChatbotService::disabledInfo(),
            ] : null,
        ]);
    }

    /**
     * Ringkasan cepat untuk GM di bagian paling atas Executive View:
     * angka terbaru (atau pada tanggal pilihan) dari Room Statistic (Occupancy, ADR, RevPAR)
     * dan Daily Revenue Report (Total, Room, F&B), lengkap dengan navigasi hari/bulan sebelumnya.
     *
     * @return array<string, mixed>
     */
    private function buildGmSnapshot(User $user, ?string $pickedDate = null, string $locale = 'id'): array
    {
        $availableDates = ReportUpload::visibleTo($user)
            ->approved()
            ->whereIn('report_type', [PowerProReportType::Rs->value, PowerProReportType::Drr->value])
            ->whereNotNull('report_date')
            ->toBase()
            ->distinct()
            ->orderBy('report_date')
            ->pluck('report_date')
            ->map(fn ($d): string => substr((string) $d, 0, 10))
            ->unique()
            ->values();

        $latestDate = $availableDates->last();
        $selectedDate = ($pickedDate !== null && $availableDates->contains($pickedDate))
            ? $pickedDate
            : $latestDate;

        $idx = $selectedDate !== null ? $availableDates->search($selectedDate) : false;
        $prevDate = ($idx !== false && $idx > 0) ? $availableDates->get($idx - 1) : null;
        $nextDate = ($idx !== false && $idx < $availableDates->count() - 1) ? $availableDates->get($idx + 1) : null;

        // 1-klik "Bulan Lalu": tanggal terakhir yang tersedia pada bulan sebelum bulan terpilih.
        $selectedYm = $selectedDate !== null ? substr($selectedDate, 0, 7) : null;
        $prevMonthDate = $selectedYm !== null
            ? $availableDates->filter(fn (string $d): bool => substr($d, 0, 7) < $selectedYm)->last()
            : null;

        $findOnOrBefore = static function (PowerProReportType $type, ?string $cutoff = null) use ($user, $selectedDate): ?ReportUpload {
            $query = ReportUpload::visibleTo($user)->approved()->ofType($type);
            $col = $type->isPeriodic() ? 'period_start' : 'report_date';
            $limitDate = $cutoff ?? $selectedDate;
            if ($limitDate !== null) {
                $query->whereDate($col, '<=', $limitDate);
            }

            return $query->orderByDesc($col)->orderByDesc('id')->first();
        };

        $latestByType = [];
        foreach (PowerProReportType::cases() as $rType) {
            $latestByType[$rType->value] = $findOnOrBefore($rType)
                ?? PmsReportController::latestPublished($user, $rType);
        }

        $latestRs = $latestByType[PowerProReportType::Rs->value] ?? null;
        $latestDrr = $latestByType[PowerProReportType::Drr->value] ?? null;

        // Data hari sebelumnya untuk perbandingan 0-klik langsung di kartu KPI (vs kemarin).
        $prevRs = ($latestRs && $latestRs->report_date)
            ? $findOnOrBefore(PowerProReportType::Rs, $latestRs->report_date->copy()->subDay()->toDateString())
            : null;
        $prevDrr = ($latestDrr && $latestDrr->report_date)
            ? $findOnOrBefore(PowerProReportType::Drr, $latestDrr->report_date->copy()->subDay()->toDateString())
            : null;

        $rsMetrics = $latestRs
            ? $latestRs->dailyMetrics()->whereIn('metric_key', ['occupancy_pct', 'room_sold', 'adr', 'revpar', 'total_room_revenue'])->get()->keyBy('metric_key')
            : collect();
        $prevRsMetrics = $prevRs
            ? $prevRs->dailyMetrics()->whereIn('metric_key', ['occupancy_pct', 'room_sold', 'adr', 'revpar'])->get()->keyBy('metric_key')
            : collect();
        $drrMetrics = $latestDrr
            ? $latestDrr->dailyMetrics()->whereIn('metric_key', ['total_revenue', 'total_room_revenue', 'total_fb_revenue', 'total_food_revenue', 'total_beverage_revenue'])->get()->keyBy('metric_key')
            : collect();
        $prevDrrMetrics = $prevDrr
            ? $prevDrr->dailyMetrics()->whereIn('metric_key', ['total_revenue'])->get()->keyBy('metric_key')
            : collect();

        $pick = static function ($collection, string $key, $prevCollection = null, bool $pctPoints = false): array {
            $m = $collection->get($key);
            $today = $m && $m->today_val !== null ? (float) $m->today_val : null;
            $pm = $prevCollection?->get($key);
            $prevToday = $pm && $pm->today_val !== null ? (float) $pm->today_val : null;

            $delta = null;
            if ($today !== null && $prevToday !== null) {
                if ($pctPoints) {
                    $delta = round($today - $prevToday, 1);
                } elseif (abs($prevToday) > 0.0001) {
                    $delta = round((($today - $prevToday) / abs($prevToday)) * 100, 1);
                }
            }

            return [
                'today' => $today,
                'prev_today' => $prevToday,
                'delta' => $delta,
                'mtd' => $m && $m->mtd_val !== null ? (float) $m->mtd_val : null,
                'budget' => $m && $m->mtd_budget !== null && (float) $m->mtd_budget > 0 ? (float) $m->mtd_budget : null,
                'var_pct' => $m && $m->mtd_var_pct !== null ? (float) $m->mtd_var_pct : null,
            ];
        };

        $quickReports = [];
        foreach (PowerProReportType::cases() as $rType) {
            /** @var ReportUpload|null $up */
            $up = $latestByType[$rType->value] ?? null;
            $dt = $up ? ($up->report_date ?? $up->period_start) : null;
            $quickReports[] = [
                'type' => $rType->value,
                'label' => $rType->label($locale),
                'icon' => $rType->icon(),
                'has_data' => $up !== null,
                'upload_id' => $up?->id,
                'date_label' => $dt
                    ? $dt->locale($locale)->translatedFormat($rType->isPeriodic() ? 'M Y' : 'd M')
                    : null,
                'url' => $up ? route('pms-report.show', array_filter([
                    'upload' => $up,
                    'from' => 'executive',
                    'exec_date' => $pickedDate,
                ])) : null,
            ];
        }

        // Tren Penerimaan Barang 30 hari dari PMS Receiving terbit (menggantikan modul legacy yang nonaktif).
        $pmsReceivingTrend = PowerProReceivingLine::approved()
            ->when($selectedDate !== null, fn ($q) => $q->whereDate('document_date', '<=', $selectedDate))
            ->selectRaw('document_date, SUM(amount) as total_amount')
            ->groupBy('document_date')
            ->orderByDesc('document_date')
            ->limit(30)
            ->get()
            ->sortBy('document_date')
            ->mapWithKeys(fn ($row): array => [substr((string) $row->document_date, 0, 10) => round((float) $row->getAttribute('total_amount'), 2)])
            ->all();

        $latestReceivingUpload = $latestByType[PowerProReportType::Receiving->value] ?? null;

        return [
            'selected_date' => $selectedDate,
            'latest_date' => $latestDate,
            'prev_date' => $prevDate,
            'next_date' => $nextDate,
            'prev_month_date' => $prevMonthDate,
            'available_dates' => $availableDates->reverse()->values()->all(),
            'rs_date' => $latestRs?->report_date?->toDateString(),
            'rs_prev_date' => $prevRs?->report_date?->toDateString(),
            'rs_upload_id' => $latestRs?->id,
            'drr_date' => $latestDrr?->report_date?->toDateString(),
            'drr_prev_date' => $prevDrr?->report_date?->toDateString(),
            'drr_upload_id' => $latestDrr?->id,
            'latest_by_type' => $latestByType,
            'quick_reports' => $quickReports,
            'pms_receiving_trend' => $pmsReceivingTrend,
            'pms_receiving_upload_id' => $latestReceivingUpload?->id,
            'occupancy' => $pick($rsMetrics, 'occupancy_pct', $prevRsMetrics, true),
            'room_sold' => $pick($rsMetrics, 'room_sold', $prevRsMetrics, true),
            'adr' => $pick($rsMetrics, 'adr', $prevRsMetrics),
            'revpar' => $pick($rsMetrics, 'revpar', $prevRsMetrics),
            'total_revenue' => $pick($drrMetrics, 'total_revenue', $prevDrrMetrics),
            'room_revenue' => $pick($drrMetrics, 'total_room_revenue'),
            'fb_revenue' => $pick($drrMetrics, 'total_fb_revenue'),
        ];
    }

    /**
     * Build cross-department compliance and latest status matrix for executive visibility.
     * Menyatukan sumber laporan sebenarnya tiap departemen (PMS Report, POMEC, Wastage, dan laporan departemen).
     */
    private function buildDepartmentMatrix(
        $departments,
        $reports,
        ?User $user = null,
        ?array $gmSnapshot = null,
        $pomecImports = null,
        $pomecRecords = null,
        $wastageReports = null,
        array $hotelPulse = [],
        string $locale = 'id',
    ) {
        $byDept = $reports->groupBy('department_id');
        $currentMonth = now()->timezone('Asia/Makassar')->format('Y-m');
        $isEn = $locale === 'en';
        $latestByType = $gmSnapshot['latest_by_type'] ?? [];
        $fmtRp = static fn (float $v): string => abs($v) >= 1000000
            ? 'Rp '.number_format($v / 1000000, 1, ',', '.').($isEn ? 'M' : ' Jt')
            : 'Rp '.number_format($v, 0, ',', '.');

        return $departments->map(function (Department $dept) use (
            $byDept,
            $currentMonth,
            $isEn,
            $latestByType,
            $gmSnapshot,
            $pomecImports,
            $pomecRecords,
            $wastageReports,
            $hotelPulse,
            $fmtRp,
        ) {
            $deptReports = $byDept->get($dept->id, collect());
            /** @var DepartmentReport|null $latest */
            $latest = $deptReports->first();
            $latestTs = $latest?->reviewed_at ?? $latest?->submitted_at ?? $latest?->updated_at;

            $manualReportedThisMonth = $deptReports->contains(fn (DepartmentReport $r) => $r->period_date?->format('Y-m') === $currentMonth
                && ! in_array($r->status, [DepartmentReport::STATUS_DRAFT, DepartmentReport::STATUS_RETURNED], true));

            $sourceLabel = $isEn ? 'Department Report' : 'Laporan Departemen';
            $keyMetric = '–';
            $keySub = null;
            $actionUrl = null;
            $actionReportId = $latest?->id;
            $actionTab = null;
            $reportedThisMonth = $manualReportedThisMonth;
            $latestDateStr = $latest?->period_date?->format('Y-m-d');

            if ($dept->code === 'FO') {
                /** @var ReportUpload|null $rs */
                $rs = $latestByType[PowerProReportType::Rs->value] ?? null;
                $sourceLabel = 'PMS · Room Statistic';
                if ($rs) {
                    $rsDate = $rs->report_date?->toDateString();
                    $reportedThisMonth = $reportedThisMonth || ($rsDate !== null && str_starts_with($rsDate, $currentMonth));
                    $occ = $gmSnapshot['occupancy']['today'] ?? null;
                    $sold = $gmSnapshot['room_sold']['today'] ?? null;
                    $keyMetric = $occ !== null ? number_format($occ, 1, ',', '.').'%' : '–';
                    $keySub = $sold !== null ? number_format($sold, 0, ',', '.').' '.($isEn ? 'rooms sold' : 'kamar terjual') : null;
                    $actionUrl = route('pms-report.show', ['upload' => $rs, 'from' => 'executive']);
                    $latestDateStr = $rsDate;
                }
            } elseif ($dept->code === 'FNB') {
                /** @var ReportUpload|null $fnb */
                $fnb = $latestByType[PowerProReportType::FnbSales->value] ?? null;
                $latestWastage = $wastageReports?->first();
                $sourceLabel = 'PMS · F&B Sales & Wastage';
                $fnbDate = $fnb?->report_date?->toDateString();
                $wstMonth = $latestWastage?->period_month;
                $reportedThisMonth = $reportedThisMonth
                    || ($fnbDate !== null && str_starts_with($fnbDate, $currentMonth))
                    || ($wstMonth === $currentMonth);
                if (($gmSnapshot['fb_revenue']['today'] ?? null) !== null) {
                    $keyMetric = $fmtRp((float) $gmSnapshot['fb_revenue']['today']);
                    $keySub = $isEn ? 'F&B revenue (DRR)' : 'Pendapatan F&B (DRR)';
                } elseif ($fnb) {
                    $gross = (float) ($fnb->parsed_summary['gross_sales_today'] ?? 0);
                    $keyMetric = $gross > 0 ? $fmtRp($gross) : '–';
                    $keySub = 'F&B Sales';
                } elseif ($latestWastage) {
                    $keyMetric = number_format((float) $latestWastage->total_kg, 1, ',', '.').' kg';
                    $keySub = 'Wastage F&B';
                }
                if ($fnb) {
                    $actionUrl = route('pms-report.show', ['upload' => $fnb, 'from' => 'executive']);
                    $latestDateStr = $fnbDate;
                } else {
                    $actionTab = 'wastage';
                }
            } elseif ($dept->code === 'ENG') {
                $sourceLabel = 'POMEC Control';
                $latestPomec = $pomecImports?->first();
                $latestRecDate = $pomecRecords?->max('reading_date');
                $latestRecIso = $latestRecDate ? substr((string) $latestRecDate, 0, 10) : null;
                $reportedThisMonth = $reportedThisMonth
                    || ($latestRecIso !== null && str_starts_with($latestRecIso, $currentMonth))
                    || ($latestPomec && $latestPomec->period_month === $currentMonth);
                if ($latestRecIso !== null && $pomecRecords) {
                    $recMonth = substr($latestRecIso, 0, 7);
                    $monthCost = (float) $pomecRecords
                        ->filter(fn ($r) => str_starts_with((string) $r->reading_date, $recMonth) && $r->cost !== null)
                        ->sum('cost');
                    $keyMetric = $monthCost > 0 ? $fmtRp($monthCost) : ($pomecRecords->count().' '.($isEn ? 'readings' : 'catatan'));
                    $keySub = $isEn ? 'Utility cost (MTD)' : 'Biaya utilitas bulan ini';
                    $latestDateStr = $latestRecIso;
                }
                $actionTab = 'pomec';
            } elseif ($dept->code === 'FIN') {
                /** @var ReportUpload|null $drr */
                $drr = $latestByType[PowerProReportType::Drr->value] ?? null;
                $sourceLabel = 'PMS · DRR & Receiving';
                if ($drr) {
                    $drrDate = $drr->report_date?->toDateString();
                    $reportedThisMonth = $reportedThisMonth || ($drrDate !== null && str_starts_with($drrDate, $currentMonth));
                    $rev = $gmSnapshot['total_revenue']['today'] ?? null;
                    $keyMetric = $rev !== null ? $fmtRp((float) $rev) : '–';
                    $keySub = $isEn ? 'Total revenue (DRR)' : 'Total pendapatan (DRR)';
                    $actionUrl = route('pms-report.show', ['upload' => $drr, 'from' => 'executive']);
                    $latestDateStr = $drrDate;
                } elseif (! empty($hotelPulse['fin']['report_id'])) {
                    $keyMetric = $fmtRp((float) ($hotelPulse['fin']['gross_amount'] ?? 0));
                    $keySub = $isEn ? 'Cash received' : 'Kas masuk';
                }
            } elseif ($dept->code === 'HK') {
                if (! empty($hotelPulse['hk']['report_id'])) {
                    $keyMetric = number_format((float) ($hotelPulse['hk']['ready_pct'] ?? 0), 1, ',', '.').'%';
                    $keySub = $isEn ? 'Rooms ready' : 'Kamar siap';
                }
            } elseif ($dept->code === 'HR') {
                if (! empty($hotelPulse['hr']['report_id'])) {
                    $keyMetric = number_format((float) ($hotelPulse['hr']['attendance_pct'] ?? 0), 1, ',', '.').'%';
                    $keySub = ($hotelPulse['hr']['present'] ?? 0).'/'.($hotelPulse['hr']['scheduled'] ?? 0).' '.($isEn ? 'present' : 'hadir');
                }
            } elseif ($dept->code === 'SLS') {
                /** @var ReportUpload|null $ms */
                $ms = $latestByType[PowerProReportType::MarketSegment->value] ?? null;
                if ($ms) {
                    $sourceLabel = 'PMS · Market Segment';
                    $msDate = $ms->period_start?->toDateString();
                    $reportedThisMonth = $reportedThisMonth || ($msDate !== null && str_starts_with($msDate, $currentMonth));
                    $mtdRev = (float) ($ms->parsed_summary['mtd_room_revenue'] ?? 0);
                    $keyMetric = $mtdRev > 0 ? $fmtRp($mtdRev) : '–';
                    $keySub = 'MTD Room Revenue';
                    $actionUrl = route('pms-report.show', ['upload' => $ms, 'from' => 'executive']);
                    $latestDateStr = $msDate;
                } elseif (! empty($hotelPulse['sls']['report_id'])) {
                    $keyMetric = $fmtRp((float) ($hotelPulse['sls']['est_revenue'] ?? 0));
                    $keySub = ($hotelPulse['sls']['room_nights'] ?? 0).' room nights';
                }
            }

            return [
                'department' => $dept,
                'latest' => $latest,
                'source_label' => $sourceLabel,
                'key_metric' => $keyMetric,
                'key_sub' => $keySub,
                'action_url' => $actionUrl,
                'action_report_id' => $actionReportId,
                'action_tab' => $actionTab,
                'latest_date' => $latestDateStr,
                'reported_this_month' => $reportedThisMonth,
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
