<?php

namespace Tests\Feature;

use App\Enums\PowerProReportType;
use App\Enums\ReportImporter;
use App\Models\PowerProReceivingLine;
use App\Models\ReportTypeSetting;
use App\Models\ReportUpload;
use App\Models\User;
use App\Services\PowerPro\PowerProImportService;
use App\Services\ReportData\MetricCatalog;
use Database\Seeders\CoreSystemSeeder;
use Database\Seeders\DemoDataSeeder;
use Database\Seeders\PowerProAccessSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MetricCatalogTest extends TestCase
{
    use RefreshDatabase;

    private MetricCatalog $catalog;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(CoreSystemSeeder::class);
        $this->seed(DemoDataSeeder::class);
        $this->seed(PowerProAccessSeeder::class);
        $this->catalog = app(MetricCatalog::class);
    }

    public function test_report_links_open_the_published_report_for_that_date(): void
    {
        $this->importAsItAdmin(['docs/Daily Report Revenue/DRR 1 Nov.XLS', 'docs/Daily Report Revenue/DRR 2 Nov.XLS', 'docs/Receiving/Receiving Nov26.XLS']);
        $gm = User::where('email', 'gm@swissbel.local')->firstOrFail();
        $firstDay = ReportUpload::approved()->ofType(PowerProReportType::Drr)->whereDate('report_date', '2026-11-01')->firstOrFail();
        $receiving = ReportUpload::approved()->ofType(PowerProReportType::Receiving)->firstOrFail();
        $supplier = PowerProReceivingLine::approved()->groupBy('supplier_name')->orderByRaw('SUM(amount) DESC')->value('supplier_name');

        $this->actingAs($gm)->get('/pms-report/latest/DRR?date=2026-11-01')
            ->assertRedirect(route('pms-report.show', $firstDay));
        $this->actingAs($gm)->get('/pms-report/latest/RECEIVING?supplier='.urlencode($supplier))
            ->assertRedirect(route('pms-report.show', ['upload' => $receiving, 'supplier' => $supplier]));
        // Klik satu tanggal: sampul dan supplier terbesar hanya menghitung hari itu, bukan sebulan.
        $day = PowerProReceivingLine::query()->where('report_upload_id', $receiving->id)->whereDate('document_date', '2026-11-02');
        $dayAmount = 'Rp '.number_format((float) (clone $day)->sum('amount'), 0, ',', '.');
        $this->actingAs($gm)->get("/pms-report/{$receiving->id}?date=2026-11-02")
            ->assertOk()
            ->assertSee('Senin, 02 November 2026')
            ->assertSee('title="'.$dayAmount.'"', false)
            ->assertSee('title="'.(clone $day)->distinct()->count('document_serial').'"', false)
            ->assertDontSee('title="447"', false)
            ->assertSee(route('pms-report.show', ['upload' => $receiving, 'date' => '2026-11-03']))
            ->assertViewHas('breakdown', fn (array $breakdown): bool => array_sum(array_column($breakdown['items'], 'value')) <= (float) (clone $day)->sum('amount'));
        $this->actingAs($gm)->get("/pms-report/{$firstDay->id}")
            ->assertOk()
            ->assertSee(route('workspace.index', ['tab' => 'executive']))
            ->assertDontSee('tab=data_hub');
    }

    public function test_series_reads_published_versions_only_and_receiving_mtd_accumulates(): void
    {
        // Impor DRR 1 Nov dua kali: versi pertama otomatis Superseded, jadi tidak boleh terhitung ganda.
        $this->importAsItAdmin(['docs/Daily Report Revenue/DRR 1 Nov.XLS', 'docs/Daily Report Revenue/DRR 2 Nov.XLS']);
        $this->importAsItAdmin(['docs/Daily Report Revenue/DRR 1 Nov.XLS', 'docs/Receiving/Receiving Nov26.XLS']);

        $series = $this->catalog->series(PowerProReportType::Drr, 'total_room_revenue', 'today_val', '2026-11-01', '2026-11-30');
        $this->assertCount(2, $series);
        $this->assertSame(['date' => '2026-11-01', 'value' => 83266410.0], $series[0]);

        $daily = $this->catalog->series(PowerProReportType::Receiving, 'total_amount', 'today_val', '2026-11-01', '2026-11-30');
        $mtd = $this->catalog->series(PowerProReportType::Receiving, 'total_amount', 'mtd_val', '2026-11-01', '2026-11-30');

        $this->assertNotEmpty($daily);
        $this->assertCount(count($daily), $mtd);
        $this->assertEqualsWithDelta(array_sum(array_column($daily, 'value')), end($mtd)['value'], 0.01);
        $this->assertSame(array_column($mtd, 'value'), collect(array_column($mtd, 'value'))->sort()->values()->all());
    }

    public function test_report_data_endpoints_are_for_executives_and_validate_input(): void
    {
        $this->importAsItAdmin(['docs/Daily Report Revenue/DRR 1 Nov.XLS']);
        $gm = User::where('email', 'gm@swissbel.local')->firstOrFail();
        $staffFin = User::where('email', 'staff.fin@swissbel.local')->firstOrFail();
        $query = ['metrics' => ['DRR:total_revenue'], 'from' => '2026-11-01', 'to' => '2026-11-30'];
        $explore = fn (array $override = []) => $this->actingAs($gm)->getJson('/report-data/explore?'.http_build_query($override + $query));

        $this->actingAs($staffFin)->getJson('/report-data/metrics')->assertForbidden();
        $this->actingAs($staffFin)->getJson('/report-data/explore?'.http_build_query($query))->assertForbidden();
        $this->actingAs($staffFin)->get('/data-explorer')->assertForbidden();
        $this->actingAs($gm)->get('/data-explorer')->assertOk()->assertSee('data-explorer-page', false);

        $reports = $this->actingAs($gm)->getJson('/report-data/metrics')
            ->assertOk()
            ->assertJsonPath('reports.0.report_label', 'Daily Revenue Report')
            ->assertJsonPath('reports.0.published_count', 1)
            ->assertJsonPath('reports.0.date_from', '2026-11-01')
            ->assertJsonPath('reports.0.dates', ['2026-11-01']);

        $receivingMeta = collect($reports->json('reports'))->firstWhere('report_type', 'RECEIVING');
        $this->assertNotNull($receivingMeta);
        $this->assertSame('Receiving Report', $receivingMeta['report_label']);
        $this->assertSame([], $receivingMeta['dates']);
        $this->assertSame(0, $receivingMeta['published_count']);

        // Master Metrik: grand total tanpa section blok terakhir, bersatuan, dan metrik utama ditandai.
        $metrics = collect($reports->json('reports.0.metrics'))->keyBy('key');
        $this->assertSame('', $metrics['total_revenue']['section']);
        $this->assertSame('Room Revenue', $metrics['total_room_revenue']['section']);
        $this->assertSame('money', $metrics['total_revenue']['unit']);
        $this->assertTrue($metrics['total_revenue']['featured']);
        $this->assertFalse($metrics['room_sales']['featured']);

        $explore()->assertOk()->assertJsonPath('series.0.rows.2026-11-01.today_val', 139704820);
        $explore(['to' => '2028-01-01'])->assertUnprocessable()->assertJsonValidationErrors('to');
        $many = fn (int $count): array => array_map(fn (int $i): string => "DRR:metric_{$i}", range(1, $count));
        $explore(['metrics' => $many(12)])->assertOk()->assertJsonCount(12, 'series');
        $explore(['metrics' => $many(13)])->assertUnprocessable()->assertJsonValidationErrors('metrics');
        $explore(['metrics' => ['UNKNOWN:total_revenue']])->assertUnprocessable()->assertJsonValidationErrors('metrics.0');
        $explore(['metrics' => ['RECEIVING:unknown']])->assertUnprocessable();
    }

    public function test_explore_returns_each_date_exactly_as_written_in_the_files(): void
    {
        $this->importAsItAdmin([
            'docs/Daily Report Revenue/DRR 1 Nov.XLS',
            'docs/Daily Report Revenue/DRR 2 Nov.XLS',
            'docs/Receiving/Receiving Nov26.XLS',
        ]);

        [$room, $balance, $received] = $this->catalog->explore([
            ['type' => PowerProReportType::Drr, 'key' => 'total_room_revenue'],
            ['type' => PowerProReportType::Drr, 'key' => 'today_balance'],
            ['type' => PowerProReportType::Receiving, 'key' => 'total_amount'],
        ], '2026-11-01', '2026-11-30')['series'];

        // Hanya tanggal yang ada datanya; tidak ada ringkasan hitungan aplikasi.
        $this->assertSame(['2026-11-01', '2026-11-02'], array_keys($room['rows']));
        $this->assertSame([
            'today_val' => 103556540.0, 'mtd_val' => 186822950.0, 'mtd_budget' => 314758773.0, 'mtd_var_pct' => -40.65,
            'ytd_val' => 37011384101.0, 'ytd_budget' => 37467280888.0, 'ytd_var_pct' => -1.22,
        ], $room['rows']['2026-11-02']);
        $this->assertArrayNotHasKey('summary', $room);
        $this->assertSame([658581908.0, 521272063.0], array_column($balance['rows'], 'today_val'));

        // Receiving: jumlah baris item per tanggal, tanpa MTD/YTD.
        $day = array_key_first($received['rows']);
        $this->assertSame((float) PowerProReceivingLine::whereDate('document_date', $day)->sum('amount'), $received['rows'][$day]['today_val']);
        $this->assertNull($received['rows'][$day]['mtd_val']);
    }

    public function test_explore_mixes_units_in_selection_order_without_extra_queries_per_metric(): void
    {
        $this->importAsItAdmin(['docs/Daily Report Revenue/DRR 1 Nov.XLS', 'docs/Room Static/RS 1 Nov.XLS']);
        $drr = fn (string $key): array => ['type' => PowerProReportType::Drr, 'key' => $key];
        $occupancy = ['type' => PowerProReportType::Rs, 'key' => 'occupancy_pct'];
        $explore = fn (array $metrics): array => $this->catalog->explore($metrics, '2026-11-01', '2026-11-01');
        $queryCount = function (array $metrics) use ($explore): int {
            DB::flushQueryLog();
            $explore($metrics);

            return count(DB::getQueryLog());
        };

        DB::enableQueryLog();
        $twoMetrics = $queryCount([$occupancy, $drr('total_room_revenue')]);
        $fourMetrics = $queryCount([$occupancy, $drr('total_room_revenue'), $drr('total_revenue'), $drr('total_food_revenue')]);
        $result = $explore([$occupancy, $drr('total_room_revenue')]);

        $this->assertSame($twoMetrics, $fourMetrics);
        $this->assertSame(['RS:occupancy_pct', 'DRR:total_room_revenue'], array_column($result['series'], 'id'));
        $this->assertSame(['percent', 'money'], array_column($result['series'], 'unit'));
        $this->assertSame([45.73, 83266410.0], array_map(fn (array $series): float => $series['rows']['2026-11-01']['today_val'], $result['series']));
    }

    public function test_completeness_shows_published_missing_and_not_yet_due_dates_per_report(): void
    {
        $this->travelTo('2026-11-05 10:00:00');
        $this->importAsItAdmin(['docs/Daily Report Revenue/DRR 1 Nov.XLS', 'docs/Receiving/Receiving Nov26.XLS']);
        $itAdmin = User::where('email', 'it.admin@swissbel.local')->firstOrFail();

        $completeness = $this->catalog->completeness($itAdmin);
        $rows = collect($completeness['rows'])->keyBy('report_label');

        $this->assertSame('2026-11', $completeness['month']);
        $this->assertCount(30, $completeness['days']);
        $this->assertSame('published', $rows['Daily Revenue Report']['cells']['2026-11-01']);
        $this->assertSame('missing', $rows['Daily Revenue Report']['cells']['2026-11-02']);
        $this->assertSame('upcoming', $rows['Daily Revenue Report']['cells']['2026-11-05']);
        $this->assertSame(3, $rows['Daily Revenue Report']['missing_count']);
        $this->assertSame(4, $rows['Room Statistic Report']['missing_count']);
        $this->assertSame('published', $rows['Receiving Report']['period_state']);
        $this->assertSame('upcoming', collect($this->catalog->completeness($itAdmin, '2026-12')['rows'])->firstWhere('periodic', true)['period_state']);

        $this->actingAs($itAdmin)->get('/?tab=data_hub&month=2026-11')
            ->assertOk()
            ->assertSee('data-cell="2026-11-02" data-state="missing"', false);
    }

    public function test_month_picker_offers_months_with_files_and_drives_what_is_shown(): void
    {
        $this->travelTo('2026-12-05 10:00:00');
        $this->importAsItAdmin(['docs/Daily Report Revenue/DRR 1 Nov.XLS', 'docs/Receiving/Receiving Nov26.XLS']);
        $itAdmin = User::where('email', 'it.admin@swissbel.local')->firstOrFail();

        $this->assertEquals(['2026-11' => ['DRR' => 1, 'RECEIVING' => 1]], $this->catalog->completeness($itAdmin)['months']);
        $this->actingAs($itAdmin)->get('/?tab=data_hub&report=DRR&month=2026-11')
            ->assertOk()
            ->assertSee('data-month="2026-11" data-has-data="1"', false)
            ->assertSee('data-month="2026-12" data-has-data="0"', false)
            ->assertDontSee('data-month="2026-10"', false)
            ->assertViewHas('pmsReport', fn (?array $report): bool => $report !== null);
        // Bulan tanpa data tidak menampilkan angka bulan lain.
        $this->actingAs($itAdmin)->get('/?tab=data_hub&report=DRR&month=2026-12')->assertOk()->assertViewHas('pmsReport', null);
        $this->actingAs($itAdmin)->get('/pms-report/latest/RECEIVING?month=2026-12')
            ->assertRedirect('/?tab=data_hub&report=RECEIVING&view=upload');
        $this->actingAs($itAdmin)->get('/pms-report/latest/RECEIVING?month=2026-11')
            ->assertRedirect(route('pms-report.show', ReportUpload::approved()->ofType(PowerProReportType::Receiving)->firstOrFail()));
    }

    public function test_it_admin_chooses_the_figures_shown_on_the_executive_dashboard(): void
    {
        $this->importAsItAdmin(['docs/Daily Report Revenue/DRR 1 Nov.XLS', 'docs/Room Static/RS 1 Nov.XLS', 'docs/Receiving/Receiving Nov26.XLS']);
        $itAdmin = User::where('email', 'it.admin@swissbel.local')->firstOrFail();
        $gm = User::where('email', 'gm@swissbel.local')->firstOrFail();
        $staffFin = User::where('email', 'staff.fin@swissbel.local')->firstOrFail();
        ReportTypeSetting::updateOrCreate(['report_type' => 'DRR'], ['importer' => ReportImporter::Department, 'requires_approval' => true]);
        $pin = fn (User $user, array $metrics) => $this->actingAs($user)->putJson('/report-data/executive-figures', ['metrics' => $metrics]);

        // Belum ada yang dipasang: GM tidak melihat blok kosong, IT Admin diajak mengatur.
        $this->actingAs($gm)->get('/?tab=executive')->assertOk()->assertDontSee('Kinerja Hotel');
        $this->actingAs($itAdmin)->get('/?tab=executive')->assertOk()->assertSee('Belum ada angka dipasang');

        $pin($gm, ['RS:room_sold'])->assertForbidden();
        $pin($staffFin, ['RS:room_sold'])->assertForbidden();
        $pin($itAdmin, ['UNKNOWN:room_sold'])->assertUnprocessable()->assertJsonValidationErrors('metrics.0');
        $pin($itAdmin, array_map(fn (int $i): string => "DRR:metric_{$i}", range(1, 13)))->assertUnprocessable()->assertJsonValidationErrors('metrics');
        $pin($itAdmin, ['RS:room_sold', 'DRR:total_revenue', 'RECEIVING:total_amount'])
            ->assertOk()
            ->assertJsonPath('metrics', ['DRR:total_revenue', 'RS:room_sold', 'RECEIVING:total_amount']);

        $drrSetting = ReportTypeSetting::for(PowerProReportType::Drr);
        $this->assertSame(ReportImporter::Department, $drrSetting->importer);
        $this->assertTrue($drrSetting->requires_approval);
        $this->assertDatabaseHas('audit_logs', ['event' => 'data_hub.executive_figures.updated', 'user_id' => $itAdmin->id]);

        $lastDay = substr((string) PowerProReceivingLine::approved()->max('document_date'), 0, 10);
        $lastDayAmount = round((float) PowerProReceivingLine::approved()->whereDate('document_date', $lastDay)->sum('amount'), 2);

        $this->actingAs($gm)->get('/?tab=executive')
            ->assertOk()
            ->assertSee('data-figure="RS:room_sold"', false)
            ->assertSee('Rp 139.704.820')
            ->assertSee(route('pms-report.latest', ['reportType' => 'RS']))
            ->assertDontSee(route('data-explorer'))
            // Tidak ada kartu tetap di luar pilihan IT Admin.
            ->assertDontSee('Total pendapatan hari ini')
            ->assertDontSee('Atur angka')
            ->assertViewHas('executiveFigures', fn (array $figures): bool => $figures[1]['date'] === '2026-11-01'
                && $figures[1]['values']['today_val'] === 134.0
                && $figures[2]['date'] === $lastDay
                && $figures[2]['values']['today_val'] === $lastDayAmount);

        // GM hanya melihat; tombol pilih dan pasang hanya ada untuk IT Admin.
        $this->actingAs($gm)->get('/data-explorer')
            ->assertOk()
            ->assertSee('data-pinned="DRR:total_revenue,RS:room_sold,RECEIVING:total_amount"', false)
            ->assertDontSee('data-explorer="open-picker"', false)
            ->assertDontSee('data-pin-url', false);
        $this->actingAs($itAdmin)->get('/data-explorer')
            ->assertOk()
            ->assertSee('data-explorer="open-picker"', false)
            ->assertSee('data-pin-url', false);

        $pin($itAdmin, [])->assertOk()->assertJsonPath('metrics', []);
        $this->actingAs($gm)->get('/?tab=executive')->assertOk()->assertDontSee('data-figure=', false);
    }

    /**
     * @param  list<string>  $paths
     */
    private function importAsItAdmin(array $paths): void
    {
        app(PowerProImportService::class)->storeBatchFromPaths(
            array_map(fn (string $path): array => ['path' => base_path($path), 'original_filename' => basename($path)], $paths),
            User::where('email', 'it.admin@swissbel.local')->firstOrFail()
        );
    }
}
