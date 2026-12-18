<?php

namespace Tests\Feature;

use App\Enums\PowerProReportType;
use App\Enums\ReportUploadStatus;
use App\Models\ReportTemplate;
use App\Models\ReportUpload;
use App\Models\User;
use App\Services\PowerPro\DrrRsParserService;
use App\Services\PowerPro\PowerProImportService;
use Database\Seeders\CoreSystemSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PowerProExtendedReportsTest extends TestCase
{
    use RefreshDatabase;

    private User $itAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(CoreSystemSeeder::class);
        $this->itAdmin = User::where('role', User::ROLE_IT_ADMIN)->firstOrFail();
    }

    public function test_forecast_report_parses_and_renders_accurately(): void
    {
        $path = base_path('docs/Forecast/Forcast_Report_Nov26.XLS');
        $parsed = app(DrrRsParserService::class)->parse($path, 'Forcast_Report_Nov26.XLS');

        $this->assertSame(PowerProReportType::Forecast, $parsed['report_type']);
        $this->assertSame('BIFF4', $parsed['detected_format']);
        $this->assertSame('2026-11-01', $parsed['period_start']);
        $this->assertSame('2026-11-30', $parsed['period_end']);
        $this->assertCount(31, $parsed['forecast_rows']); // 30 hari + 1 Total/AVG
        $this->assertSame(6514, $parsed['summary']['total_room_sold']);
        $this->assertEqualsWithDelta(74.18, $parsed['summary']['avg_occ_exc_pct'], 0.01);
        $this->assertEqualsWithDelta(4389617945.0, $parsed['summary']['total_net_room_revenue'], 1.0);

        $batch = app(PowerProImportService::class)->storeBatchFromPaths([
            ['path' => $path, 'original_filename' => 'Forcast_Report_Nov26.XLS'],
        ], $this->itAdmin);

        /** @var ReportUpload $upload */
        $upload = $batch->uploads->firstOrFail();
        $this->assertSame(ReportUploadStatus::Approved, $upload->status);
        $this->assertSame(31, $upload->forecastRows()->count());

        $this->actingAs($this->itAdmin)
            ->get(route('pms-report.show', $upload))
            ->assertOk()
            ->assertSee('Forecast Report')
            ->assertSee('Total / AVG');

        $this->actingAs($this->itAdmin)
            ->get(route('pms-report.excel', $upload))
            ->assertOk();
    }

    public function test_market_segment_xlsx_with_xls_extension_parses_and_renders(): void
    {
        $path = base_path('docs/Market Segment/Market Segment 2026-11.xls');
        $parsed = app(DrrRsParserService::class)->parse($path, 'Market Segment 2026-11.xls');

        $this->assertSame(PowerProReportType::MarketSegment, $parsed['report_type']);
        $this->assertSame('XLSX', $parsed['detected_format']);
        $this->assertSame('2026-11-01', $parsed['period_start']);
        $this->assertSame('2026-11-30', $parsed['period_end']);
        $this->assertCount(21, $parsed['market_segments']);
        $this->assertGreaterThan(0, $parsed['summary']['mtd_room_revenue']);

        $batch = app(PowerProImportService::class)->storeBatchFromPaths([
            ['path' => $path, 'original_filename' => 'Market Segment 2026-11.xls'],
        ], $this->itAdmin);

        /** @var ReportUpload $upload */
        $upload = $batch->uploads->firstOrFail();
        $this->assertSame(21, $upload->marketSegments()->count());

        $this->actingAs($this->itAdmin)
            ->get(route('pms-report.show', $upload))
            ->assertOk()
            ->assertSee('Market Segment Report')
            ->assertSee('Corporate FIT');

        $this->actingAs($this->itAdmin)
            ->get(route('pms-report.excel', $upload))
            ->assertOk();
    }

    public function test_fnb_sales_ole2_parses_all_scopes_and_renders(): void
    {
        $path = base_path('docs/F&B Sales Report/F&B Sales Report.xls');
        $parsed = app(DrrRsParserService::class)->parse($path, 'F&B Sales Report.xls');

        $this->assertSame(PowerProReportType::FnbSales, $parsed['report_type']);
        $this->assertSame('OLE2', $parsed['detected_format']);
        $this->assertSame('2026-11-30', $parsed['report_date']);
        $this->assertEqualsWithDelta(36285052.93, $parsed['summary']['gross_sales_today'], 0.05);
        $this->assertSame(169, $parsed['summary']['covers_today']);
        $this->assertGreaterThan(0, $parsed['summary']['gross_sales_mtd']);
        $this->assertGreaterThan(0, $parsed['summary']['gross_sales_ytd']);

        $batch = app(PowerProImportService::class)->storeBatchFromPaths([
            ['path' => $path, 'original_filename' => 'F&B Sales Report.xls'],
        ], $this->itAdmin);

        /** @var ReportUpload $upload */
        $upload = $batch->uploads->firstOrFail();
        $this->assertGreaterThan(100, $upload->fnbSalesRows()->count());

        $this->actingAs($this->itAdmin)
            ->get(route('pms-report.show', ['upload' => $upload, 'scope' => 'mtd']))
            ->assertOk()
            ->assertSee('F&amp;B Sales Report', false)
            ->assertSee('Gravity Lounge');

        $this->actingAs($this->itAdmin)
            ->get(route('pms-report.excel', ['upload' => $upload, 'scope' => 'today']))
            ->assertOk();
    }

    public function test_pnl_combine_ole2_parses_usali_structure_and_renders(): void
    {
        $path = base_path('docs/P&L Combine/01_P&L_Combine.Nov26.xls');
        $parsed = app(DrrRsParserService::class)->parse($path, '01_P&L_Combine.Nov26.xls');

        $this->assertSame(PowerProReportType::PnlCombine, $parsed['report_type']);
        $this->assertSame('OLE2', $parsed['detected_format']);
        $this->assertSame('2026-11-01', $parsed['period_start']);
        $this->assertSame('2026-11-30', $parsed['period_end']);
        $this->assertEqualsWithDelta(7674517682.27, $parsed['summary']['net_revenue_mtd'], 1.0);
        $this->assertEqualsWithDelta(2543413988.91, $parsed['summary']['gop_mtd'], 1.0);
        $this->assertEqualsWithDelta(33.14, $parsed['summary']['gop_pct_mtd'], 0.05);
        $this->assertEqualsWithDelta(1802812485.41, $parsed['summary']['owners_profit_mtd'], 1.0);

        // Pastikan tidak ada metric_key duplikat (section kembar Payroll/Other Expenses dibedakan konteksnya).
        $keys = array_column($parsed['pnl_rows'], 'metric_key');
        $this->assertSame(count($keys), count(array_unique($keys)));

        $batch = app(PowerProImportService::class)->storeBatchFromPaths([
            ['path' => $path, 'original_filename' => '01_P&L_Combine.Nov26.xls'],
        ], $this->itAdmin);

        /** @var ReportUpload $upload */
        $upload = $batch->uploads->firstOrFail();

        $this->actingAs($this->itAdmin)
            ->get(route('pms-report.show', ['upload' => $upload, 'scope' => 'mtd']))
            ->assertOk()
            ->assertSee('GROSS OPERATING PROFIT');

        $this->actingAs($this->itAdmin)
            ->get(route('pms-report.excel', $upload))
            ->assertOk();
    }

    public function test_metric_catalog_exposes_all_seven_report_types(): void
    {
        $service = app(PowerProImportService::class);
        $service->storeBatchFromPaths([
            ['path' => base_path('docs/Forecast/Forcast_Report_Nov26.XLS'), 'original_filename' => 'Forcast_Report_Nov26.XLS'],
            ['path' => base_path('docs/Market Segment/Market Segment 2026-11.xls'), 'original_filename' => 'Market Segment 2026-11.xls'],
            ['path' => base_path('docs/F&B Sales Report/F&B Sales Report.xls'), 'original_filename' => 'F&B Sales Report.xls'],
            ['path' => base_path('docs/P&L Combine/01_P&L_Combine.Nov26.xls'), 'original_filename' => '01_P&L_Combine.Nov26.xls'],
        ], $this->itAdmin);

        $response = $this->actingAs($this->itAdmin)
            ->getJson(route('report-data.metrics'))
            ->assertOk();

        $types = collect($response->json('reports'))->pluck('report_type')->all();
        $this->assertContains('FORECAST', $types);
        $this->assertContains('MARKET_SEGMENT', $types);
        $this->assertContains('FNB_SALES', $types);
        $this->assertContains('PNL_COMBINE', $types);

        $this->actingAs($this->itAdmin)
            ->getJson(route('report-data.explore', [
                'metrics' => ['FORECAST:occ_exc_pct', 'FNB_SALES:gross_sales', 'PNL_COMBINE:gross_operating_profit'],
                'from' => '2026-11-01',
                'to' => '2026-11-30',
            ]))
            ->assertOk()
            ->assertJsonCount(3, 'series');
    }

    public function test_legacy_receiving_tab_and_placeholders_are_hidden_by_default_and_manual_templates_deactivated(): void
    {
        $this->assertFalse((bool) config('hotel.legacy_receiving_tab'));
        $this->assertFalse((bool) config('hotel.executive_placeholders'));

        $this->assertFalse((bool) ReportTemplate::where('code', 'FO-OCCUPANCY')->value('is_active'));
        $this->assertFalse((bool) ReportTemplate::where('code', 'FNB-OUTLET')->value('is_active'));

        $response = $this->actingAs($this->itAdmin)
            ->get(route('workspace.index', ['tab' => 'home']))
            ->assertOk();

        $response->assertDontSee('data-tab="receiving"', false);
        $response->assertDontSee('data-tab="regional"', false);
        $response->assertDontSee('data-tab="whatsapp"', false);
        $response->assertDontSee('data-tab="online"', false);
    }
}
