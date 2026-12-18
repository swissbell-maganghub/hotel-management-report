<?php

namespace Tests\Feature;

use App\Enums\MetricRowType;
use App\Enums\PowerProReportType;
use App\Enums\ReportParseStatus;
use App\Enums\ReportUploadStatus;
use App\Enums\UploadBatchStatus;
use App\Models\Department;
use App\Models\PomecImport;
use App\Models\PomecRecord;
use App\Models\PowerProDailyMetric;
use App\Models\PowerProReceivingLine;
use App\Models\ReportPeriodLock;
use App\Models\ReportUpload;
use App\Models\ReportUploadBatch;
use App\Models\User;
use App\Services\PowerPro\PowerProReconciliationService;
use App\Services\ReportData\MetricCatalog;
use Database\Seeders\CoreSystemSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PmsAnalyticsEnhancementsTest extends TestCase
{
    use RefreshDatabase;

    private User $itAdmin;

    private Department $foDept;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CoreSystemSeeder::class);
        $this->itAdmin = User::where('role', User::ROLE_IT_ADMIN)->firstOrFail();
        $this->foDept = Department::where('code', 'FO')->firstOrFail();
    }

    public function test_reconciliation_service_detects_matched_and_discrepant_totals(): void
    {
        $service = app(PowerProReconciliationService::class);

        $matched = $service->validate([
            'report_type' => PowerProReportType::Receiving,
            'summary' => ['total_amount' => 1500000.0, 'item_count' => 2],
            'lines' => [
                ['amount' => 1000000.0],
                ['amount' => 500000.0],
            ],
        ]);
        $this->assertSame('matched', $matched['status']);
        $this->assertSame(0, $matched['warning_count']);

        $discrepancy = $service->validate([
            'report_type' => PowerProReportType::Receiving,
            'summary' => ['total_amount' => 2000000.0, 'item_count' => 2],
            'lines' => [
                ['amount' => 1000000.0],
                ['amount' => 500000.0],
            ],
        ]);
        $this->assertSame('warning', $discrepancy['status']);
        $this->assertSame(1, $discrepancy['warning_count']);
        $this->assertSame(-500000.0, $discrepancy['checks'][0]['variance']);
    }

    public function test_period_locking_blocks_deletes_and_enforces_rbac(): void
    {
        $staff = User::create([
            'name' => 'FO Staff',
            'email' => 'staff.lock.test@swissbel.local',
            'password' => Hash::make('Password#123'),
            'role' => User::ROLE_STAFF,
            'department_id' => $this->foDept->id,
            'is_active' => true,
        ]);

        // Staff cannot lock period
        $this->actingAs($staff)
            ->postJson(route('data-hub.period-locks.lock'), ['period_month' => '2026-12'])
            ->assertForbidden();

        // IT Admin locks 2026-12
        $this->actingAs($this->itAdmin)
            ->postJson(route('data-hub.period-locks.lock'), ['period_month' => '2026-12'])
            ->assertOk()
            ->assertJsonPath('locked', true);

        $this->assertTrue(ReportPeriodLock::isLocked('2026-12-15'));

        // Deleting an upload in a locked period returns 422
        $upload = $this->createRsUpload('2026-12-15', 78.5, 850000, 667000, 290000000);
        $this->actingAs($this->itAdmin)
            ->deleteJson(route('powerpro.uploads.destroy', $upload), ['reason' => 'Testing lock guard'])
            ->assertStatus(422);

        // Unlocking allows deletion again
        $this->actingAs($this->itAdmin)
            ->deleteJson(route('data-hub.period-locks.unlock', ['month' => '2026-12']))
            ->assertOk()
            ->assertJsonPath('locked', false);

        $this->assertFalse(ReportPeriodLock::isLocked('2026-12-15'));
    }

    public function test_pms_report_shows_mom_yoy_comparison_trend_chart_switcher_validation_and_pdf_export(): void
    {
        // Seed prior year, prior month, and current month RS uploads
        $this->createRsUpload('2025-12-15', 70.0, 800000, 560000, 240000000);
        $this->createRsUpload('2026-11-15', 75.0, 820000, 615000, 260000000);
        $this->createRsUpload('2026-12-14', 76.0, 840000, 638000, 275000000);
        $current = $this->createRsUpload('2026-12-15', 78.5, 850000, 667000, 290000000);

        $response = $this->actingAs($this->itAdmin)
            ->get(route('pms-report.show', $current))
            ->assertOk();

        $response->assertSee('Total Valid');
        $response->assertSee('Unduh PDF');
        $response->assertSee('data-pms-trend-chart=', false);
        $response->assertSee('data-pms-chart-type="line"', false);
        $response->assertSee('data-pms-chart-type="area"', false);
        $response->assertSee('vs Bulan Lalu');
        $response->assertSee('vs Tahun Lalu');
        $response->assertSee('rel="prev"', false);

        // Executive Dashboard allows switching directly to a previous month/day via exec_date
        // and reflects published PMS RS in the unified Department Compliance Matrix.
        $this->actingAs($this->itAdmin)
            ->get(route('workspace.index', ['tab' => 'executive', 'exec_date' => '2026-11-15']))
            ->assertOk()
            ->assertSee('75,0%')
            ->assertSee('Terbaru')
            ->assertSee('PMS · Room Statistic')
            ->assertSee('Matriks Kepatuhan');

        // PDF Export endpoint works
        $pdfRes = $this->actingAs($this->itAdmin)
            ->get(route('pms-report.pdf', $current))
            ->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfRes->headers->get('Content-Type'));

        // MetricCatalog::explore returns MoM and YoY comparison rows
        $explored = app(MetricCatalog::class)->explore(
            [['type' => PowerProReportType::Rs, 'key' => 'occupancy_pct']],
            '2026-12-01',
            '2026-12-31',
            'id',
        );
        $this->assertArrayHasKey('mom_rows', $explored['series'][0]);
        $this->assertArrayHasKey('yoy_rows', $explored['series'][0]);
        $this->assertSame(75.0, $explored['series'][0]['mom_rows']['2026-11-15']['today_val']);
        $this->assertSame(70.0, $explored['series'][0]['yoy_rows']['2025-12-15']['today_val']);

        // Data Explorer renders Chart Type Switcher buttons
        $this->actingAs($this->itAdmin)
            ->get(route('data-explorer'))
            ->assertOk()
            ->assertSee('data-chart-type="bar"', false)
            ->assertSee('data-chart-type="line"', false)
            ->assertSee('data-chart-type="area"', false)
            ->assertSee('data-chart-type="doughnut"', false);
    }

    public function test_executive_dashboard_syncs_figures_with_date_unifies_departments_and_uses_pms_receiving(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 10:00', 'Asia/Makassar'));
        config()->set('hotel.legacy_receiving_tab', false);

        $gm = User::create([
            'name' => 'General Manager Test',
            'email' => 'gm.exec.test@swissbel.local',
            'password' => Hash::make('Password#123'),
            'role' => User::ROLE_GM,
            'department_id' => null,
            'is_active' => true,
        ]);
        $finDept = Department::where('code', 'FIN')->firstOrFail();

        // Seed RS across two months
        $this->createRsUpload('2026-11-15', 75.0, 820000, 615000, 260000000);
        $decRs = $this->createRsUpload('2026-12-15', 78.5, 850000, 667000, 290000000);

        // Pin RS occupancy figure on Executive Dashboard via IT Admin endpoint
        $this->actingAs($this->itAdmin)
            ->putJson('/report-data/executive-figures', ['metrics' => ['RS:occupancy_pct']])
            ->assertOk();

        // Seed POMEC in Dec 2026 so ENG shows reported_this_month = true without manual report
        $pomecImport = PomecImport::create([
            'batch_code' => 'POMEC-ELC-202612-01',
            'utility_type' => 'electricity',
            'period_month' => '2026-12',
            'original_filename' => 'pomec_dec.xlsx',
            'file_hash_sha256' => hash('sha256', 'pomec-dec-2026'),
            'total_rows' => 1,
            'total_usage' => 2500.0,
            'status' => 'committed',
            'uploaded_by' => $this->itAdmin->id,
            'committed_at' => now(),
        ]);
        PomecRecord::create([
            'pomec_import_id' => $pomecImport->id,
            'utility_type' => 'electricity',
            'reading_date' => '2026-12-15',
            'meter_name' => 'Main Panel',
            'lwbp_value' => 2000,
            'wbp_value' => 500,
            'total_usage' => 2500,
            'cost' => 4500000,
            'transaction_hash' => hash('sha256', 'pomec-rec-dec-15'),
        ]);

        // Seed approved PMS Receiving upload + line so Executive Receiving card reads PMS instead of legacy tab
        $recBatch = ReportUploadBatch::create([
            'uploaded_by' => $this->itAdmin->id,
            'department_id' => $finDept->id,
            'total_files' => 1,
            'status' => UploadBatchStatus::Completed,
        ]);
        $recUpload = ReportUpload::create([
            'batch_id' => $recBatch->id,
            'department_id' => $finDept->id,
            'report_type' => PowerProReportType::Receiving,
            'report_date' => '2026-12-15',
            'period_start' => '2026-12-01',
            'period_end' => '2026-12-15',
            'original_filename' => 'RECEIVING_2026-12.xls',
            'stored_path' => 'powerpro/uploads/RECEIVING/2026-12.xls',
            'file_hash' => hash('sha256', 'REC-2026-12-15'),
            'version' => 1,
            'status' => ReportUploadStatus::Approved,
            'parse_status' => ReportParseStatus::Completed,
            'parsed_summary' => ['total_amount' => 12500000.0, 'item_count' => 1],
            'uploaded_by' => $this->itAdmin->id,
            'reviewed_by' => $this->itAdmin->id,
            'reviewed_at' => now(),
        ]);
        PowerProReceivingLine::create([
            'report_upload_id' => $recUpload->id,
            'document_serial' => 'RCV-001',
            'document_number' => 'RCV-202612-001',
            'document_date' => '2026-12-15',
            'supplier_name' => 'PT Bahan Hotel',
            'part_number' => 'ITM-001',
            'item_name' => 'Beras Premium',
            'quantity' => 50,
            'price' => 250000,
            'amount' => 12500000,
            'sort_order' => 1,
        ]);

        // 1. Default latest Executive Dashboard view for GM (sidebar-free Top Bar + 0-click deltas + 1-click Last Month + direct PMS links)
        $latestRes = $this->actingAs($gm)
            ->get(route('workspace.index', ['tab' => 'executive']))
            ->assertOk()
            ->assertSee('data-nav-mode="topnav"', false)
            ->assertSee('id="gm-app-switcher-btn"', false)
            ->assertSee('id="gm-mobile-bottom-nav"', false)
            ->assertDontSee('id="app-sidebar"', false)
            ->assertSee('78,5%')
            ->assertSee('+3,5 pt vs 15 Nov')
            ->assertSee('Bulan Lalu')
            ->assertSee('Buka laporan:')
            ->assertSee('data-figure="RS:occupancy_pct"', false)
            ->assertSee(route('pms-report.show', $decRs))
            ->assertSee(route('pms-report.show', $recUpload))
            ->assertDontSee("switchWorkspaceTab('receiving')", false)
            ->assertDontSee(route('data-explorer'));

        // IT Admin retains the collapsible sidebar for full technical menus
        $this->actingAs($this->itAdmin)
            ->get(route('workspace.index', ['tab' => 'executive']))
            ->assertOk()
            ->assertSee('id="app-sidebar"', false)
            ->assertDontSee('data-nav-mode="topnav"', false);

        // Opening a PMS report from Executive Dashboard returns to Executive Dashboard in 1 click
        $this->actingAs($gm)
            ->get(route('pms-report.show', ['upload' => $decRs, 'from' => 'executive']))
            ->assertOk()
            ->assertSee('Executive Dashboard')
            ->assertSee(route('workspace.index', ['tab' => 'executive']));

        $latestFigures = $latestRes->viewData('executiveFigures');
        $this->assertSame('2026-12-15', $latestFigures[0]['date']);
        $this->assertSame(78.5, $latestFigures[0]['values']['today_val']);

        // Department matrix unifies FO (PMS RS) and ENG (POMEC) as reported in December
        $matrix = $latestRes->viewData('departmentMatrix')->keyBy(fn (array $row) => $row['department']->code);
        $this->assertTrue($matrix['FO']['reported_this_month']);
        $this->assertTrue($matrix['ENG']['reported_this_month']);
        $this->assertFalse($matrix['HK']['reported_this_month']);

        // 2. Switching exec_date to 2026-11-15 syncs BOTH gmSnapshot AND executiveFigures
        $histRes = $this->actingAs($gm)
            ->get(route('workspace.index', ['tab' => 'executive', 'exec_date' => '2026-11-15']))
            ->assertOk()
            ->assertSee('75,0%');

        $histFigures = $histRes->viewData('executiveFigures');
        $this->assertSame('2026-11-15', $histFigures[0]['date']);
        $this->assertSame(75.0, $histFigures[0]['values']['today_val']);
    }

    private function createRsUpload(string $date, float $occ, float $adr, float $revpar, float $roomRev): ReportUpload
    {
        $batch = ReportUploadBatch::create([
            'uploaded_by' => $this->itAdmin->id,
            'department_id' => $this->foDept->id,
            'total_files' => 1,
            'status' => UploadBatchStatus::Completed,
        ]);

        $upload = ReportUpload::create([
            'batch_id' => $batch->id,
            'department_id' => $this->foDept->id,
            'report_type' => PowerProReportType::Rs,
            'report_date' => $date,
            'period_start' => $date,
            'period_end' => $date,
            'original_filename' => "RS_{$date}.xls",
            'stored_path' => "powerpro/uploads/RS/{$date}.xls",
            'file_hash' => hash('sha256', "RS-{$date}-{$roomRev}"),
            'version' => 1,
            'status' => ReportUploadStatus::Approved,
            'parse_status' => ReportParseStatus::Completed,
            'parsed_summary' => [
                'occupancy_pct_today' => $occ,
                'room_sold_today' => 120,
                'adr_today' => $adr,
                'room_revenue_gross_today' => $roomRev,
                'validation' => [
                    'status' => 'matched',
                    'checked_count' => 1,
                    'warning_count' => 0,
                    'checks' => [],
                ],
            ],
            'uploaded_by' => $this->itAdmin->id,
            'reviewed_by' => $this->itAdmin->id,
            'reviewed_at' => now(),
        ]);

        $rows = [
            ['occupancy_pct', 'Occupancy %', $occ, $occ, 80.0],
            ['room_sold', 'Room Sold', 120.0, 120.0, 130.0],
            ['adr', 'ADR', $adr, $adr, 900000.0],
            ['revpar', 'RevPAR', $revpar, $revpar, 720000.0],
            ['total_room_revenue', 'Total Room Revenue', $roomRev, $roomRev, 310000000.0],
        ];

        foreach ($rows as $idx => [$key, $label, $today, $mtd, $budget]) {
            PowerProDailyMetric::create([
                'report_upload_id' => $upload->id,
                'report_type' => PowerProReportType::Rs,
                'report_date' => $date,
                'section' => 'Room Statistics',
                'metric_key' => $key,
                'metric_label' => $label,
                'row_type' => MetricRowType::Detail,
                'sort_order' => $idx + 1,
                'today_val' => $today,
                'mtd_val' => $mtd,
                'mtd_budget' => $budget,
            ]);
        }

        return $upload;
    }
}
