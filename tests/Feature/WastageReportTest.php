<?php

// [WASTAGE-REPORT] Feature test for Wastage Report

namespace Tests\Feature;

use App\Models\User;
use App\Models\WastageRecord;
use App\Models\WastageReport;
use App\Services\WastageChartService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class WastageReportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_it_admin_can_access_wastage_report_tab(): void
    {
        $admin = User::where('email', 'it.admin@swissbel.local')->firstOrFail();

        $res = $this->actingAs($admin)->get('/?tab=wastage');
        $res->assertOk();
        // Struktur sama dengan POMEC: tab per kategori / Perbandingan, tabel harian, pengaturan grafik, Export.
        // Ringkasan bulanan IT Admin ada di overview departemen F&B, jadi tab Ringkasan tidak ditampilkan di sini.
        $res->assertSee('id="wastage-root"', false);
        foreach (['Buffet', 'Preparation', 'Plate', 'Breakfast', 'compare'] as $tab) {
            $res->assertSee("data-wastage-open=\"{$tab}\"", false);
        }
        $res->assertDontSee('data-wastage-open="all"', false);
        $res->assertSee('id="wastage-records-table"', false);
        $res->assertSee('data-wst-chart="bar"', false);
        $res->assertSee('id="wastage-export-excel"', false);
        $res->assertSee('Wastage Report');
        $res->assertSee('M19 7l-.867 12.142', false);
    }

    public function test_staff_fnb_can_store_daily_manual_input(): void
    {
        $staffFnb = User::where('email', 'staff.fnb@swissbel.local')->firstOrFail();

        $response = $this->actingAs($staffFnb)->postJson('/wastage/daily', [
            'record_date' => '2026-10-01',
            'buffet_lunch' => 1,
            'buffet_dinner' => 0,
            'buffet_gravity' => 1,
            'prep_butcher' => 0,
            'prep_main_kitchen' => 6,
            'prep_pastry' => 10,
            'prep_cold_kitchen' => 2,
            'plate_waste' => 1,
            'breakfast_cafe' => 3,
            'covers' => 668,
        ]);

        $response->assertCreated();

        $this->assertDatabaseHas('wastage_reports', [
            'period_month' => '2026-10',
            'total_wastage_kg' => 24.00,
            'total_cover' => 668,
            'source_type' => 'manual',
            'status' => 'submitted',
        ]);
        // Input manual ikut alur laporan: Laporan Departemen F&B menunggu HOD.
        $this->assertDatabaseHas('department_reports', [
            'wastage_report_id' => $response->json('wastage.id'),
            'status' => 'submitted',
        ]);

        $this->assertDatabaseHas('wastage_records', [
            'total_kg' => 24.00,
            'covers' => 668,
        ]);
    }

    // [WASTAGE-REPORT] Verifikasi input manual tidak tabrakan kode laporan jika impor Excel sudah memakai -001
    public function test_manual_daily_input_does_not_collide_with_existing_excel_report_code(): void
    {
        $staffFnb = User::where('email', 'staff.fnb@swissbel.local')->firstOrFail();

        WastageReport::create([
            'report_code' => 'WST-202610-001',
            'period_month' => '2026-10',
            'total_wastage_kg' => 20.00,
            'total_cover' => 500,
            'kg_per_cover' => 0.0400,
            'ytd_kg' => 20.00,
            'ytd_cover' => 500,
            'source_type' => 'excel_import',
            'imported_by' => $staffFnb->id,
        ]);

        $response = $this->actingAs($staffFnb)->postJson('/wastage/daily', [
            'record_date' => '2026-10-02',
            'buffet_lunch' => 5,
            'covers' => 250,
        ]);

        $response->assertCreated();
        $this->assertDatabaseHas('wastage_reports', [
            'report_code' => 'WST-202610-002',
            'period_month' => '2026-10',
            'source_type' => 'manual',
        ]);
    }

    public function test_can_download_excel_template(): void
    {
        $admin = User::where('email', 'it.admin@swissbel.local')->firstOrFail();

        $response = $this->actingAs($admin)->get('/wastage/template');
        $response->assertOk();
        $this->assertStringContainsString('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $response->headers->get('Content-Type'));
    }

    // [WASTAGE-REPORT] Verifikasi payload grafik per hari & per bulan
    public function test_wastage_tab_renders_daily_and_monthly_chart_data(): void
    {
        $admin = User::where('email', 'it.admin@swissbel.local')->firstOrFail();

        $octReport1 = WastageReport::create([
            'report_code' => 'WST-202610-001',
            'period_month' => '2026-10',
            'total_wastage_kg' => 24.00,
            'total_cover' => 600,
            'kg_per_cover' => 0.0400,
            'ytd_kg' => 24.00,
            'ytd_cover' => 600,
            'source_type' => 'excel_import',
            'imported_by' => $admin->id,
        ]);
        $octReport1->records()->create([
            'record_date' => '2026-10-01',
            'buffet_lunch' => 1.00,
            'prep_main_kitchen' => 10.00,
            'prep_pastry' => 13.00,
            'total_kg' => 24.00,
            'covers' => 600,
            'ytd_kg' => 24.00,
            'ytd_cover' => 600,
            'kg_per_cover' => 0.0400,
        ]);

        $octReport2 = WastageReport::create([
            'report_code' => 'WST-202610-002',
            'period_month' => '2026-10',
            'total_wastage_kg' => 26.00,
            'total_cover' => 400,
            'kg_per_cover' => 0.0650,
            'ytd_kg' => 50.00,
            'ytd_cover' => 1000,
            'source_type' => 'excel_import',
            'imported_by' => $admin->id,
        ]);
        $octReport2->records()->create([
            'record_date' => '2026-10-02',
            'buffet_lunch' => 2.00,
            'plate_waste' => 24.00,
            'total_kg' => 26.00,
            'covers' => 400,
            'ytd_kg' => 50.00,
            'ytd_cover' => 1000,
            'kg_per_cover' => 0.0650,
        ]);

        $novReport = WastageReport::create([
            'report_code' => 'WST-202611-001',
            'period_month' => '2026-11',
            'total_wastage_kg' => 15.00,
            'total_cover' => 500,
            'kg_per_cover' => 0.0300,
            'ytd_kg' => 65.00,
            'ytd_cover' => 1500,
            'source_type' => 'manual',
            'imported_by' => $admin->id,
        ]);
        $novReport->records()->create([
            'record_date' => '2026-11-05',
            'breakfast_cafe' => 15.00,
            'total_kg' => 15.00,
            'covers' => 500,
            'ytd_kg' => 65.00,
            'ytd_cover' => 1500,
            'kg_per_cover' => 0.0300,
        ]);

        $res = $this->actingAs($admin)->get('/?tab=wastage');
        $res->assertOk();
        $res->assertSee('id="wastage-chart-trend"', false);
        $res->assertSee('id="wastage-share-group"', false);
        $res->assertSee('id="wastage-month-filter"', false);
        // Semua baris harian dikirim ke browser; bulan dan kategori dipilih di halaman tanpa memuat ulang (seperti POMEC).
        $records = collect($res->viewData('wastageRecordsPayload'))->keyBy('reading_date');
        $this->assertSame(['2026-10-01', '2026-10-02', '2026-11-05'], $records->keys()->all());
        $this->assertEquals(10.00, $records['2026-10-01']['prep_main_kitchen']);
        $this->assertEquals(24.00, $records['2026-10-02']['plate_waste']);
        $this->assertSame(500, $records['2026-11-05']['covers']);

        $charts = $res->viewData('wastageCharts');
        $this->assertIsArray($charts);
        $this->assertCount(3, $charts['daily']);
        $this->assertCount(9, $charts['categoriesMeta']);
        $this->assertArrayHasKey('day_of_week', $charts['daily'][0]);
        $this->assertArrayHasKey('is_weekend', $charts['daily'][0]);
        $this->assertArrayHasKey('is_high_cover', $charts['daily'][0]);
        $this->assertTrue($charts['daily'][0]['is_high_cover']);
        $this->assertEquals(1.00, $charts['daily'][0]['categories']['buffet_lunch']);
        $this->assertEquals(10.00, $charts['daily'][0]['categories']['prep_main_kitchen']);

        $monthlyByKey = collect($charts['monthly'])->keyBy('month');
        $this->assertEquals(50.00, $monthlyByKey['2026-10']['total_kg']);
        $this->assertEquals(1000, $monthlyByKey['2026-10']['covers']);
        $this->assertEquals(2, $monthlyByKey['2026-10']['days']);
        $this->assertEquals(3.00, $monthlyByKey['2026-10']['categories']['buffet_lunch']);
        $this->assertEquals(24.00, $monthlyByKey['2026-10']['categories']['plate_waste']);
        $this->assertEquals(3.00, $monthlyByKey['2026-10']['groups']['buffet']);
        $this->assertEquals(24.00, $monthlyByKey['2026-10']['groups']['plate_waste']);
        $this->assertEquals(50.00, $monthlyByKey['2026-10']['ytd_kg']);
        $this->assertEquals(1000, $monthlyByKey['2026-10']['ytd_cover']);
        $this->assertEquals(15.00, $monthlyByKey['2026-11']['total_kg']);
        $this->assertEquals(15.00, $monthlyByKey['2026-11']['groups']['breakfast_cafe']);
        $this->assertEquals(65.00, $monthlyByKey['2026-11']['ytd_kg']);
        $this->assertEquals(1500, $monthlyByKey['2026-11']['ytd_cover']);

        $yearlyByKey = collect($charts['yearly'])->keyBy('year');
        $this->assertTrue($yearlyByKey->has('2026'));
        $this->assertEquals(65.00, $yearlyByKey['2026']['ytd_kg']);
        $this->assertEquals(1500, $yearlyByKey['2026']['ytd_cover']);
        $this->assertEquals(0.0433, $yearlyByKey['2026']['avg_kg_per_cover']);
        $this->assertEquals(0.0390, $yearlyByKey['2026']['target_next_year_kg_per_cover']);
    }

    // [WASTAGE-REPORT] Verifikasi ekspor PDF bulanan terfilter per bulan Masehi
    public function test_can_export_monthly_wastage_pdf_filtered_by_period(): void
    {
        $admin = User::where('email', 'it.admin@swissbel.local')->firstOrFail();

        $oct1 = WastageReport::create([
            'report_code' => 'WST-202610-001',
            'period_month' => '2026-10',
            'total_wastage_kg' => 24.00,
            'total_cover' => 600,
            'kg_per_cover' => 0.0400,
            'ytd_kg' => 24.00,
            'ytd_cover' => 600,
            'source_type' => 'excel_import',
            'imported_by' => $admin->id,
        ]);
        $oct1->records()->create([
            'record_date' => '2026-10-01',
            'buffet_lunch' => 1.00,
            'prep_main_kitchen' => 10.00,
            'prep_pastry' => 13.00,
            'total_kg' => 24.00,
            'covers' => 600,
            'ytd_kg' => 24.00,
            'ytd_cover' => 600,
            'kg_per_cover' => 0.0400,
        ]);

        $oct2 = WastageReport::create([
            'report_code' => 'WST-202610-002',
            'period_month' => '2026-10',
            'total_wastage_kg' => 26.00,
            'total_cover' => 400,
            'kg_per_cover' => 0.0650,
            'ytd_kg' => 50.00,
            'ytd_cover' => 1000,
            'source_type' => 'excel_import',
            'imported_by' => $admin->id,
        ]);
        $oct2->records()->create([
            'record_date' => '2026-10-02',
            'buffet_lunch' => 2.00,
            'plate_waste' => 24.00,
            'total_kg' => 26.00,
            'covers' => 400,
            'ytd_kg' => 50.00,
            'ytd_cover' => 1000,
            'kg_per_cover' => 0.0650,
        ]);

        $sep = WastageReport::create([
            'report_code' => 'WST-202609-001',
            'period_month' => '2026-09',
            'total_wastage_kg' => 21.50,
            'total_cover' => 570,
            'kg_per_cover' => 0.0377,
            'ytd_kg' => 21.50,
            'ytd_cover' => 570,
            'source_type' => 'excel_import',
            'imported_by' => $admin->id,
        ]);
        $sep->records()->create([
            'record_date' => '2026-09-30',
            'breakfast_cafe' => 21.50,
            'total_kg' => 21.50,
            'covers' => 570,
            'ytd_kg' => 21.50,
            'ytd_cover' => 570,
            'kg_per_cover' => 0.0377,
        ]);

        // Pastikan tombol Preview di kolom Aksi tabel & modal tampil mengarah ke period=2026-10 dengan mode=preview, dan tombol hapus laporan / baris tabel sudah hilang
        $page = $this->actingAs($admin)->get('/?tab=wastage&period=2026-10');
        $page->assertOk();
        $page->assertDontSee('Hapus Laporan');
        // Hapus batch kini ada seperti POMEC (HOD F&B / IT), lewat tombol Hapus di daftar laporan.
        $this->assertTrue(Route::has('wastage.destroy'));
        $page->assertSee('id="wastage-export-pdf"', false);
        $page->assertSee('wastage-pdf-preview-modal');
        $page->assertSee('wastage-confirm-download-pdf-btn');
        $page->assertSee('data-export-pdf="'.route('wastage.export.monthly.pdf').'"', false);

        // Preview inline PDF untuk Oktober 2026
        $previewRes = $this->actingAs($admin)->get('/wastage/export/monthly/pdf?period=2026-10&mode=preview');
        $previewRes->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $previewRes->headers->get('Content-Type'));
        $this->assertStringContainsString('inline', (string) $previewRes->headers->get('Content-Disposition'));
        $this->assertStringContainsString('food_waste_report_2026-10.pdf', (string) $previewRes->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF-', $previewRes->getContent());

        // Unduh attachment PDF untuk Oktober 2026
        $pdfRes = $this->actingAs($admin)->get('/wastage/export/monthly/pdf?period=2026-10');
        $pdfRes->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfRes->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment', (string) $pdfRes->headers->get('Content-Disposition'));
        $this->assertStringContainsString('food_waste_report_2026-10.pdf', (string) $pdfRes->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF-', $pdfRes->getContent());

        // Verifikasi isi HTML template PDF hanya memuat baris Oktober 2026 dan bukan September
        $octRecords = WastageRecord::whereBetween('record_date', ['2026-10-01', '2026-10-31'])
            ->orderBy('record_date')
            ->get();
        $rendered = view('exports.wastage-monthly-pdf', [
            'period' => '2026-10',
            'periodLabel' => 'Oktober 2026',
            'records' => $octRecords,
            'totalKg' => 50.00,
            'totalCover' => 1000,
            'kgPerCover' => 0.0500,
            'generatedBy' => $admin,
        ])->render();
        $this->assertStringContainsString('Oct 1, 2026', $rendered);
        $this->assertStringContainsString('Oct 2, 2026', $rendered);
        $this->assertStringNotContainsString('Sep 30, 2026', $rendered);

        // Format period tidak valid ditolak dengan 422
        $invalidRes = $this->actingAs($admin)->get('/wastage/export/monthly/pdf?period=invalid');
        $invalidRes->assertStatus(422);
    }

    // [WASTAGE-REPORT] Verifikasi pola upload POMEC: skip tanggal lama, peringati tanggal berubah tanpa menimpa, deteksi missing_dates, blokir duplikat SHA-256
    public function test_wastage_incremental_upload_follows_pomec_pattern(): void
    {
        Carbon::setTestNow('2026-11-30 10:00:00');
        try {
            $staffFnb = User::where('email', 'staff.fnb@swissbel.local')->firstOrFail();

            $makeExcelUpload = static function (array $rows, string $filename): UploadedFile {
                $spreadsheet = new Spreadsheet;
                $ws = $spreadsheet->getActiveSheet();
                $ws->setCellValue('A1', 'FOOD WASTE SWISS-BELHOTEL WATERFRONT MAKASSAR');

                $rIdx = 4;
                foreach ($rows as $row) {
                    $ws->setCellValue("A{$rIdx}", $row['date']);
                    $ws->setCellValue("B{$rIdx}", $row['lunch']);
                    $ws->setCellValue("F{$rIdx}", $row['main']);
                    $ws->setCellValue("L{$rIdx}", $row['covers']);
                    $ws->setCellValue("M{$rIdx}", $row['ytd_kg']);
                    $ws->setCellValue("N{$rIdx}", $row['ytd_cover']);
                    $rIdx++;
                }

                $tmpPath = tempnam(sys_get_temp_dir(), 'wst_').'.xlsx';
                (new Xlsx($spreadsheet))->save($tmpPath);

                return new UploadedFile(
                    $tmpPath,
                    $filename,
                    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    null,
                    true
                );
            };

            // 1. Upload pertama (2026-10-01 dan 2026-10-02)
            $file1 = $makeExcelUpload([
                ['date' => '2026-10-01', 'lunch' => 4, 'main' => 6, 'covers' => 500, 'ytd_kg' => 10, 'ytd_cover' => 500],
                ['date' => '2026-10-02', 'lunch' => 5, 'main' => 15, 'covers' => 400, 'ytd_kg' => 30, 'ytd_cover' => 900],
            ], 'wastage_oct_v1.xlsx');

            $prev1 = $this->actingAs($staffFnb)->postJson('/wastage/preview', ['excel_file' => $file1])->assertOk();
            $this->assertEquals(2, $prev1->json('preview.valid_count'));
            $this->assertEquals(0, $prev1->json('preview.existing_count'));

            $commit1 = $this->actingAs($staffFnb)->postJson('/wastage/commit', [
                'preview_token' => $prev1->json('preview_token'),
            ])->assertCreated();
            $this->assertEquals('2026-10', $commit1->json('period_month'));
            $this->assertSame(2, WastageRecord::count());

            // 2. Upload ulang file yang sama persis -> ditandai is_duplicate_file & ditolak saat commit
            $prevDup = $this->actingAs($staffFnb)->postJson('/wastage/preview', ['excel_file' => $file1])->assertOk();
            $this->assertTrue($prevDup->json('preview.is_duplicate_file'));
            $this->actingAs($staffFnb)->postJson('/wastage/commit', [
                'preview_token' => $prevDup->json('preview_token'),
            ])->assertStatus(422);

            // 3. Upload kedua: 10-01 sama (existing/skip), 10-02 berubah (changed/warn), 10-03 hilang (missing), 10-04 baru (valid), 12-05 masa depan (error)
            $file2 = $makeExcelUpload([
                ['date' => '2026-10-01', 'lunch' => 4, 'main' => 6, 'covers' => 500, 'ytd_kg' => 10, 'ytd_cover' => 500],
                ['date' => '2026-10-02', 'lunch' => 9, 'main' => 15, 'covers' => 400, 'ytd_kg' => 34, 'ytd_cover' => 900],
                ['date' => '2026-10-04', 'lunch' => 3, 'main' => 7, 'covers' => 450, 'ytd_kg' => 44, 'ytd_cover' => 1350],
                ['date' => '2026-12-05', 'lunch' => 2, 'main' => 3, 'covers' => 300, 'ytd_kg' => 49, 'ytd_cover' => 1650],
            ], 'wastage_oct_v2.xlsx');

            $prev2 = $this->actingAs($staffFnb)->postJson('/wastage/preview', ['excel_file' => $file2])->assertOk();
            $p2 = $prev2->json('preview');
            $this->assertEquals(1, $p2['existing_count']);
            $this->assertEquals(1, $p2['changed_count']);
            $this->assertEquals(1, $p2['valid_count']);
            $this->assertEquals(1, $p2['error_count']);
            $this->assertContains('2026-10-03', $p2['missing_dates']);

            // Commit hanya menyimpan tanggal baru (2026-10-04); 2026-10-01 tidak duplikat & 2026-10-02 tidak ditimpa
            $this->actingAs($staffFnb)->postJson('/wastage/commit', [
                'preview_token' => $prev2->json('preview_token'),
            ])->assertCreated();

            $this->assertSame(3, WastageRecord::count());
            $this->assertEquals(20.00, (float) WastageRecord::whereDate('record_date', '2026-10-02')->value('total_kg'));
            $rec4 = WastageRecord::whereDate('record_date', '2026-10-04')->first();
            $this->assertNotNull($rec4);
            $this->assertEquals(10.00, (float) $rec4->total_kg);
            $this->assertSame(450, (int) $rec4->covers);
        } finally {
            Carbon::setTestNow();
        }
    }

    // [WASTAGE-REPORT] Verifikasi tombol & fitur Preview Grafik Food Waste sudah dihapus bersih
    public function test_wastage_charts_preview_feature_is_removed(): void
    {
        $admin = User::where('email', 'it.admin@swissbel.local')->firstOrFail();

        $report = WastageReport::create([
            'report_code' => 'WST-202610-001',
            'period_month' => '2026-10',
            'total_wastage_kg' => 24.00,
            'total_cover' => 600,
            'kg_per_cover' => 0.0400,
            'ytd_kg' => 24.00,
            'ytd_cover' => 600,
            'source_type' => 'excel_import',
            'imported_by' => $admin->id,
        ]);
        $report->records()->create([
            'record_date' => '2026-10-01',
            'buffet_lunch' => 6.00,
            'prep_main_kitchen' => 10.00,
            'plate_waste' => 8.00,
            'total_kg' => 24.00,
            'covers' => 600,
            'ytd_kg' => 24.00,
            'ytd_cover' => 600,
            'kg_per_cover' => 0.0400,
        ]);

        $tabRes = $this->actingAs($admin)->get('/?tab=wastage&period=2026-10');
        $tabRes->assertOk();
        $tabRes->assertDontSee('wastage-charts-preview-btn');
        $tabRes->assertDontSee('Preview Grafik');
        $tabRes->assertDontSee('/wastage/charts/preview', false);
        $this->assertFalse(Route::has('wastage.charts.preview'));
        $this->assertFalse(Route::has('wastage.export.charts.pdf'));
    }

    // [WASTAGE-REPORT] Tampilan per peran seperti POMEC: staf input saja, HOD lengkap + hapus, GM hanya data final
    public function test_wastage_role_views_staff_input_only_hod_and_gm_full_all_statuses(): void
    {
        $staffFnb = User::where('email', 'staff.fnb@swissbel.local')->firstOrFail();
        $hodFnb = User::where('email', 'hod.fnb@swissbel.local')->firstOrFail();
        $gm = User::where('email', 'gm@swissbel.local')->firstOrFail();
        foreach ([['WST-202610-001', '2026-10-01', 'submitted'], ['WST-202609-001', '2026-09-01', 'approved']] as [$code, $date, $status]) {
            WastageReport::create([
                'report_code' => $code,
                'period_month' => substr($date, 0, 7),
                'total_wastage_kg' => 20.00,
                'total_cover' => 500,
                'kg_per_cover' => 0.0400,
                'source_type' => 'excel_import',
                'status' => $status,
                'imported_by' => $staffFnb->id,
            ])->records()->create([
                'record_date' => $date,
                'buffet_lunch' => 20.00,
                'total_kg' => 20.00,
                'covers' => 500,
                'kg_per_cover' => 0.0400,
            ]);
        }
        $dates = fn ($res) => collect($res->viewData('wastageRecordsPayload'))->pluck('reading_date')->sort()->values()->all();

        $staff = $this->actingAs($staffFnb)->get('/?tab=wastage')->assertOk();
        $staff->assertSee('data-input-only="1"', false);
        $staff->assertSee('id="wastage-manual-toggle"', false);
        $staff->assertSee('id="wastage-reports-table"', false);
        $staff->assertDontSee('data-wastage-open="compare"', false);

        $hod = $this->actingAs($hodFnb)->get('/?tab=wastage')->assertOk();
        $hod->assertSee('data-input-only="0"', false);
        $hod->assertSee('data-can-delete="1"', false);
        $hod->assertSee('data-wastage-open="compare"', false);
        $this->assertSame(['2026-09-01', '2026-10-01'], $dates($hod));

        $gmRes = $this->actingAs($gm)->get('/?tab=wastage')->assertOk();
        $gmRes->assertSee('data-input-only="0"', false);
        $gmRes->assertSee('data-can-delete="1"', false);
        // GM melihat data dan kontrol yang sama dengan HOD/IT Admin.
        $this->assertSame(['2026-09-01', '2026-10-01'], $dates($gmRes));
    }

    // [WASTAGE-REPORT] Verifikasi 2 grafik pembanding (Bulan & Tahun) di bawah grafik bulanan/tahunan dan di atas tabel Food Waste
    public function test_wastage_renders_monthly_and_yearly_comparison_charts(): void
    {
        $admin = User::where('email', 'it.admin@swissbel.local')->firstOrFail();

        $sep2025 = WastageReport::create([
            'report_code' => 'WST-202509-001',
            'period_month' => '2025-09',
            'total_wastage_kg' => 30.00,
            'total_cover' => 900,
            'kg_per_cover' => 0.0333,
            'ytd_kg' => 30.00,
            'ytd_cover' => 900,
            'source_type' => 'excel_import',
            'imported_by' => $admin->id,
        ]);
        $sep2025->records()->create([
            'record_date' => '2025-09-15',
            'buffet_lunch' => 10.00,
            'prep_main_kitchen' => 12.00,
            'plate_waste' => 8.00,
            'total_kg' => 30.00,
            'covers' => 900,
            'ytd_kg' => 30.00,
            'ytd_cover' => 900,
            'kg_per_cover' => 0.0333,
        ]);

        // Tab Perbandingan seperti POMEC: dua bulan, ringkasan otomatis, tren bulanan, per tanggal, tabel per kategori.
        $tabRes = $this->actingAs($admin)->get('/?tab=wastage');
        $tabRes->assertOk();
        foreach (['wastage-compare-view', 'wastage-cmp-a', 'wastage-cmp-b', 'wastage-cmp-summary', 'wastage-cmp-chart', 'wastage-cmp-monthly', 'wastage-cmp-daily', 'wastage-cmp-rows'] as $id) {
            $tabRes->assertSee("id=\"{$id}\"", false);
        }
        $tabRes->assertSee('data-wst-cmp-group="all"', false);
        $this->assertNotEmpty($tabRes->viewData('wastageRecordsPayload'));
    }

    // [WASTAGE-REPORT] Kontrol halaman sama dengan POMEC: Grafik per Hari/Minggu, Pengaturan grafik, metrik, Export
    public function test_wastage_chart_controls_match_pomec(): void
    {
        $admin = User::where('email', 'it.admin@swissbel.local')->firstOrFail();

        $res = $this->actingAs($admin)->get('/?tab=wastage');
        $res->assertOk();
        $res->assertSee('data-wastage-view="day"', false);
        $res->assertSee('data-wastage-view="week"', false);
        $res->assertDontSee('data-wastage-view="year"', false);
        foreach (['bar', 'line', 'area', 'pie', 'doughnut'] as $type) {
            $res->assertSee("data-wst-chart=\"{$type}\"", false);
        }
        $res->assertSee('data-wst-stack="stack"', false);
        $res->assertSee('data-wastage-metric="cover"', false);
        $res->assertSee('id="wastage-export-excel-year"', false);
        $res->assertSee('id="wastage-chart-warning"', false);
    }

    // [WASTAGE-REPORT] Verifikasi otorisasi template/export untuk user non-F&B dan input read-only GM
    public function test_wastage_enforces_authorization_on_template_export_and_modify(): void
    {
        $admin = User::where('email', 'it.admin@swissbel.local')->firstOrFail();
        $staffFo = User::where('email', 'staff.fo@swissbel.local')->firstOrFail();
        $gm = User::where('email', 'gm@swissbel.local')->firstOrFail();

        $report = WastageReport::create([
            'report_code' => 'WST-202610-001',
            'period_month' => '2026-10',
            'total_wastage_kg' => 10.00,
            'total_cover' => 200,
            'kg_per_cover' => 0.0500,
            'ytd_kg' => 10.00,
            'ytd_cover' => 200,
            'source_type' => 'manual',
            'imported_by' => $admin->id,
        ]);

        // Route ekspor Excel per batch (wastage.export) sudah dihapus permanen
        $this->assertFalse(Route::has('wastage.export'));
        $this->actingAs($admin)->get("/wastage/{$report->id}/export")->assertNotFound();

        // Non-F&B tidak boleh akses template & ekspor PDF
        $this->actingAs($staffFo)->get('/wastage/template')->assertStatus(403);
        $this->actingAs($staffFo)->get('/wastage/export/monthly/pdf?period=2026-10')->assertStatus(403);

        // GM boleh lihat/unduh template & PDF; non-F&B ditolak mengubah data
        $this->actingAs($gm)->get('/wastage/template')->assertOk();
        $this->actingAs($gm)->get('/wastage/export/monthly/pdf?period=2026-10')->assertOk();
        $this->actingAs($staffFo)->post('/wastage/daily', [
            'period_month' => '2026-10',
            'record_date' => '2026-10-01',
            'covers' => 100,
        ])->assertStatus(403);
        $this->actingAs($staffFo)->postJson('/wastage/preview', [])->assertStatus(403);
        $this->actingAs($staffFo)->postJson('/wastage/commit', ['preview_token' => 'abc'])->assertStatus(403);
    }

    // [WASTAGE-REPORT] Verifikasi storeDaily tidak duplikat dengan batch Excel & YTD kumulatif terhitung ulang lintas bulan
    public function test_manual_daily_input_rejects_saved_dates_and_future_dates_and_recalculates_ytd(): void
    {
        $staffFnb = User::where('email', 'staff.fnb@swissbel.local')->firstOrFail();

        $excelReport = WastageReport::create([
            'report_code' => 'WST-202609-001',
            'period_month' => '2026-09',
            'total_wastage_kg' => 15.00,
            'total_cover' => 300,
            'kg_per_cover' => 0.0500,
            'ytd_kg' => 15.00,
            'ytd_cover' => 300,
            'source_type' => 'excel_import',
            'imported_by' => $staffFnb->id,
        ]);
        $excelReport->records()->create([
            'record_date' => '2026-09-10',
            'buffet_lunch' => 15.00,
            'total_kg' => 15.00,
            'covers' => 300,
            'ytd_kg' => 15.00,
            'ytd_cover' => 300,
            'kg_per_cover' => 0.0500,
        ]);

        // Tanggal baru di bulan berikutnya: YTD mengakumulasi data September (15 + 10 KG, 300 + 200 cover).
        $this->actingAs($staffFnb)->postJson('/wastage/daily', [
            'record_date' => '2026-10-05',
            'buffet_lunch' => 10,
            'covers' => 200,
        ])->assertCreated();
        $octRec = WastageRecord::whereDate('record_date', '2026-10-05')->firstOrFail();
        $this->assertEquals(25.00, (float) $octRec->ytd_kg);
        $this->assertSame(500, (int) $octRec->ytd_cover);

        // Tanggal yang sudah tersimpan tidak ditimpa diam-diam: koreksi lewat laporan yang dikembalikan (Perbaiki Data).
        $this->actingAs($staffFnb)->postJson('/wastage/daily', [
            'record_date' => '2026-09-10',
            'buffet_lunch' => 25,
            'covers' => 500,
        ])->assertUnprocessable()->assertJsonValidationErrors('record_date');
        $this->assertCount(1, WastageRecord::whereDate('record_date', '2026-09-10')->get());
        $this->assertEquals(15.00, (float) $excelReport->fresh()->total_wastage_kg);

        // Tanggal yang belum terjadi ditolak.
        $this->actingAs($staffFnb)->postJson('/wastage/daily', [
            'record_date' => now()->addDay()->toDateString(),
            'buffet_lunch' => 1,
            'covers' => 10,
        ])->assertUnprocessable()->assertJsonValidationErrors('record_date');
    }

    // [WASTAGE-REPORT] Verifikasi formula Excel terbaca, footer YTD PDF kumulatif, & tahun kosong di ChartService
    public function test_excel_formula_cells_pdf_ytd_footer_and_empty_selected_year_in_chart_service(): void
    {
        Carbon::setTestNow('2026-11-30 10:00:00');
        try {
            $admin = User::where('email', 'it.admin@swissbel.local')->firstOrFail();

            // 1. Seed data awal September 2026
            $sep = WastageReport::create([
                'report_code' => 'WST-202609-001',
                'period_month' => '2026-09',
                'total_wastage_kg' => 20.00,
                'total_cover' => 400,
                'kg_per_cover' => 0.0500,
                'ytd_kg' => 20.00,
                'ytd_cover' => 400,
                'source_type' => 'manual',
                'imported_by' => $admin->id,
            ]);
            $sep->records()->create([
                'record_date' => '2026-09-30',
                'buffet_lunch' => 20.00,
                'total_kg' => 20.00,
                'covers' => 400,
                'ytd_kg' => 20.00,
                'ytd_cover' => 400,
                'kg_per_cover' => 0.0500,
            ]);

            // 2. Buat file Excel Oktober 2026 dengan rumus formula & tanpa kolom YTD M/N
            $spreadsheet = new Spreadsheet;
            $ws = $spreadsheet->getActiveSheet();
            $ws->setCellValue('A4', '2026-10-01');
            $ws->setCellValue('B4', 10);
            $ws->setCellValue('F4', '=B4*2'); // formula -> 20
            $ws->setCellValue('L4', '=300+200'); // formula -> 500
            $tmpPath = tempnam(sys_get_temp_dir(), 'wst_fml_').'.xlsx';
            (new Xlsx($spreadsheet))->save($tmpPath);
            $file = new UploadedFile(
                $tmpPath,
                'wastage_formula.xlsx',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                null,
                true
            );

            $prev = $this->actingAs($admin)->postJson('/wastage/preview', ['excel_file' => $file])->assertOk();
            $this->assertEquals(30.00, (float) $prev->json('preview.rows.0.total_kg'));
            $this->assertSame(500, (int) $prev->json('preview.rows.0.covers'));

            $this->actingAs($admin)->postJson('/wastage/commit', [
                'preview_token' => $prev->json('preview_token'),
            ])->assertCreated();

            $octRec = WastageRecord::whereDate('record_date', '2026-10-01')->firstOrFail();
            $this->assertEquals(30.00, (float) $octRec->total_kg);
            $this->assertEquals(50.00, (float) $octRec->ytd_kg); // 20 (Sep) + 30 (Okt)
            $this->assertSame(900, (int) $octRec->ytd_cover); // 400 (Sep) + 500 (Okt)

            // 3. Footer PDF bulanan Oktober 2026 memakai YTD kumulatif (50,0 KG / 900 cover), bukan total bulan Okt (30,0 / 500)
            $rendered = view('exports.wastage-monthly-pdf', [
                'period' => '2026-10',
                'periodLabel' => 'Oktober 2026',
                'records' => collect([$octRec]),
                'totalKg' => 30.00,
                'totalCover' => 500,
                'kgPerCover' => 0.0600,
                'generatedBy' => $admin,
            ])->render();
            $this->assertStringContainsString('<td class="num">50,0</td>', $rendered);
            $this->assertStringContainsString('<td class="num">900</td>', $rendered);

            // 4. WastageChartService menyertakan tahun kosong (mis. 2024) ketika selectedPeriod = '2024-05'
            $charts = app(WastageChartService::class)->buildPayload(
                WastageReport::with('records')->get(),
                '2024-05'
            );
            $this->assertContains(2024, $charts['years']);
        } finally {
            Carbon::setTestNow();
        }
    }

    // [WASTAGE-REPORT] Verifikasi daftar Laporan Wastage bergaya POMEC (Semua/Draft/Menunggu HOD/Diperiksa/Dikembalikan/Disetujui) & alur verifikasi HOD
    public function test_wastage_follows_staff_hod_gm_flow_with_revision_and_gm_sees_all_statuses(): void
    {
        Carbon::setTestNow('2026-11-30 10:00:00');
        try {
            $staffFnb = User::where('email', 'staff.fnb@swissbel.local')->firstOrFail();
            $hodFnb = User::where('email', 'hod.fnb@swissbel.local')->firstOrFail();
            $gm = User::where('email', 'gm@swissbel.local')->firstOrFail();
            $excel = function (float $lunch, string $name): UploadedFile {
                $spreadsheet = new Spreadsheet;
                $ws = $spreadsheet->getActiveSheet();
                $ws->setCellValue('A4', '2026-10-01');
                $ws->setCellValue('B4', $lunch);
                $ws->setCellValue('L4', 300);
                $tmpPath = tempnam(sys_get_temp_dir(), 'wst_wf_').'.xlsx';
                (new Xlsx($spreadsheet))->save($tmpPath);

                return new UploadedFile($tmpPath, $name, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
            };

            // 1. Staf mengunggah Excel sebagai draft -> batch + Laporan Departemen F&B berstatus draft.
            $prev = $this->actingAs($staffFnb)->postJson('/wastage/preview', ['excel_file' => $excel(12, 'oktober.xlsx')])->assertOk();
            $commit = $this->actingAs($staffFnb)->postJson('/wastage/commit', [
                'preview_token' => $prev->json('preview_token'),
                'intent' => 'draft',
            ])->assertCreated();
            $wastageId = (int) $commit->json('wastage.id');
            $reportId = (int) $commit->json('report.id');
            $this->assertDatabaseHas('department_reports', ['id' => $reportId, 'wastage_report_id' => $wastageId, 'status' => 'draft']);
            $this->assertDatabaseHas('wastage_reports', ['id' => $wastageId, 'status' => 'draft']);

            // 2. Kirim ke HOD lewat alur laporan bersama; status Wastage ikut (cermin).
            $this->actingAs($staffFnb)->postJson("/reports/{$reportId}/submit")->assertOk();
            $this->assertDatabaseHas('wastage_reports', ['id' => $wastageId, 'status' => 'submitted']);
            $this->actingAs($staffFnb)->postJson("/reports/{$reportId}/review", ['decision' => 'reviewed'])->assertForbidden();

            // 3. HOD mengembalikan (catatan wajib).
            $this->actingAs($hodFnb)->postJson("/reports/{$reportId}/review", ['decision' => 'returned'])->assertUnprocessable();
            $this->actingAs($hodFnb)->postJson("/reports/{$reportId}/review", ['decision' => 'returned', 'review_note' => 'Cek angka lunch.'])->assertOk();
            $this->assertDatabaseHas('wastage_reports', ['id' => $wastageId, 'status' => 'returned', 'review_note' => 'Cek angka lunch.']);

            // 4. Staf mengunggah ulang perbaikan: tanggal yang sama tidak dianggap "sudah tersimpan", batch lama diganti.
            $prev = $this->actingAs($staffFnb)->postJson('/wastage/preview', [
                'excel_file' => $excel(15, 'oktober-revisi.xlsx'),
                'replace_report_id' => $reportId,
            ])->assertOk()->assertJsonPath('preview.valid_count', 1);
            $commit = $this->actingAs($staffFnb)->postJson('/wastage/commit', ['preview_token' => $prev->json('preview_token')])
                ->assertCreated()->assertJsonPath('replaced_wastage_id', $wastageId)->assertJsonPath('report.id', $reportId);
            $newWastageId = (int) $commit->json('wastage.id');
            $this->assertDatabaseMissing('wastage_reports', ['id' => $wastageId]);
            $this->assertDatabaseHas('department_reports', ['id' => $reportId, 'wastage_report_id' => $newWastageId, 'status' => 'submitted']);
            $this->assertSame(1, WastageRecord::whereDate('record_date', '2026-10-01')->count());
            $this->assertEquals(15.0, (float) WastageRecord::whereDate('record_date', '2026-10-01')->value('total_kg'));

            // 5. GM sudah melihat laporan ini sebelum final (sama seperti HOD/IT Admin), lengkap dengan statusnya.
            $gmSees = fn () => $this->actingAs($gm)->get('/?tab=wastage')->assertOk()->viewData('wastageReports')->contains('id', $newWastageId);
            $this->assertTrue($gmSees());

            // 6. HOD menyetujui -> menunggu GM -> GM menyetujui -> final.
            $this->actingAs($hodFnb)->postJson("/reports/{$reportId}/review", ['decision' => 'reviewed'])->assertOk();
            $this->assertDatabaseHas('wastage_reports', ['id' => $newWastageId, 'status' => 'reviewed']);
            $this->actingAs($gm)->postJson("/reports/{$reportId}/approve", ['decision' => 'approved'])->assertOk();
            $this->assertDatabaseHas('wastage_reports', ['id' => $newWastageId, 'status' => 'approved', 'approved_by' => $gm->id]);
            $this->assertTrue($gmSees());

            // 7. Data final tidak bisa diubah lewat input manual; batch hanya bisa dihapus HOD/IT.
            $this->actingAs($staffFnb)->postJson('/wastage/daily', ['record_date' => '2026-10-01', 'buffet_lunch' => 1, 'covers' => 10])
                ->assertUnprocessable()->assertJsonValidationErrors('record_date');
            $this->actingAs($staffFnb)->deleteJson("/wastage/{$newWastageId}")->assertForbidden();
            $this->actingAs($hodFnb)->deleteJson("/wastage/{$newWastageId}")->assertOk();
            $this->assertDatabaseMissing('department_reports', ['id' => $reportId]);
        } finally {
            Carbon::setTestNow();
        }
    }

    // [WASTAGE-REPORT] Verifikasi ID Laporan pada data existing, input manual/Excel, tampilan halaman, PDF bulanan, & ekspor/template Excel
    public function test_wastage_record_id_on_manual_input_existing_data_page_and_exports(): void
    {
        Carbon::setTestNow('2026-12-01 10:00:00');
        try {
            $admin = User::where('email', 'it.admin@swissbel.local')->firstOrFail();
            $staffFnb = User::where('email', 'staff.fnb@swissbel.local')->firstOrFail();

            // 1. Data lama yang dibuat tanpa record_code otomatis terisi format WST-YYYYMMDD-001
            $existingReport = WastageReport::create([
                'report_code' => 'WST-202608-001',
                'period_month' => '2026-08',
                'total_wastage_kg' => 18.00,
                'total_cover' => 450,
                'kg_per_cover' => 0.0400,
                'ytd_kg' => 18.00,
                'ytd_cover' => 450,
                'source_type' => 'excel_import',
                'imported_by' => $admin->id,
            ]);
            $existingRec = $existingReport->records()->create([
                'record_date' => '2026-08-01',
                'buffet_lunch' => 18.00,
                'total_kg' => 18.00,
                'covers' => 450,
                'ytd_kg' => 18.00,
                'ytd_cover' => 450,
                'kg_per_cover' => 0.0400,
            ]);
            $this->assertSame('WST-20260801-001', $existingRec->record_code);

            // 2. Input manual tanpa record_code otomatis dibuat; input manual dengan record_code kustom tersimpan persis
            $this->actingAs($staffFnb)->post('/wastage/daily', [
                'period_month' => '2026-08',
                'record_date' => '2026-08-02',
                'buffet_lunch' => 12,
                'covers' => 300,
            ])->assertRedirect();
            $autoRec = WastageRecord::whereDate('record_date', '2026-08-02')->firstOrFail();
            $this->assertSame('WST-20260802-001', $autoRec->record_code);

            $this->actingAs($staffFnb)->post('/wastage/daily', [
                'period_month' => '2026-08',
                'record_date' => '2026-08-03',
                'record_code' => 'WST-20260803-CUSTOM',
                'buffet_lunch' => 15,
                'covers' => 350,
            ])->assertRedirect();
            $customRec = WastageRecord::whereDate('record_date', '2026-08-03')->firstOrFail();
            $this->assertSame('WST-20260803-CUSTOM', $customRec->record_code);

            // 3. Upload Excel dengan kolom P (ID Laporan) membaca & menyimpan record_code kolom P
            $spreadsheet = new Spreadsheet;
            $ws = $spreadsheet->getActiveSheet();
            $ws->setCellValue('A4', '2026-08-04');
            $ws->setCellValue('B4', 20);
            $ws->setCellValue('L4', 400);
            $ws->setCellValue('P4', 'WST-20260804-XLS');
            $tmpUpload = tempnam(sys_get_temp_dir(), 'wst_id_').'.xlsx';
            (new Xlsx($spreadsheet))->save($tmpUpload);
            $file = new UploadedFile(
                $tmpUpload,
                'wastage_with_id.xlsx',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                null,
                true
            );

            $prev = $this->actingAs($staffFnb)->postJson('/wastage/preview', ['excel_file' => $file])->assertOk();
            $this->assertSame('WST-20260804-XLS', $prev->json('preview.rows.0.record_code'));
            $this->assertSame('WST-20260804-XLS', $prev->json('preview.rows.0.display_record_code'));

            $commit = $this->actingAs($staffFnb)->postJson('/wastage/commit', [
                'preview_token' => $prev->json('preview_token'),
            ])->assertCreated();
            $uploadedReportId = (int) $commit->json('wastage.id');
            $this->assertDatabaseHas('wastage_records', [
                'wastage_report_id' => $uploadedReportId,
                'record_code' => 'WST-20260804-XLS',
            ]);

            // 4. Halaman Wastage Report menampilkan kolom ID Laporan & input record_code serta seluruh ID baris Agustus 2026, tanpa tombol Export WST / XLSX
            $page = $this->actingAs($admin)->get('/?tab=wastage');
            $page->assertOk();
            $page->assertSee('name="record_code"', false);
            $codes = collect($page->viewData('wastageRecordsPayload'))->pluck('record_code');
            foreach (['WST-20260801-001', 'WST-20260802-001', 'WST-20260803-CUSTOM', 'WST-20260804-XLS'] as $code) {
                $this->assertContains($code, $codes);
            }

            // 5. PDF bulanan menampilkan kolom ID Laporan dan kode setiap baris
            $augRecords = WastageRecord::with('report')
                ->whereBetween('record_date', ['2026-08-01', '2026-08-31'])
                ->orderBy('record_date')
                ->get();
            $pdfHtml = view('exports.wastage-monthly-pdf', [
                'period' => '2026-08',
                'periodLabel' => 'Agustus 2026',
                'records' => $augRecords,
                'totalKg' => 65.00,
                'totalCover' => 1500,
                'kgPerCover' => 0.0433,
                'generatedBy' => $admin,
            ])->render();
            $this->assertStringContainsString('ID Laporan', $pdfHtml);
            $this->assertStringContainsString('WST-20260801-001', $pdfHtml);
            $this->assertStringContainsString('WST-20260802-001', $pdfHtml);
            $this->assertStringContainsString('WST-20260803-CUSTOM', $pdfHtml);
            $this->assertStringContainsString('WST-20260804-XLS', $pdfHtml);

            // 6. Template Excel menyertakan kolom P (ID Laporan)
            $tplRes = $this->actingAs($admin)->get('/wastage/template');
            $tplRes->assertOk();
            $tmpTpl = tempnam(sys_get_temp_dir(), 'wst_tpl_').'.xlsx';
            file_put_contents($tmpTpl, $tplRes->streamedContent());
            $tplSheet = IOFactory::load($tmpTpl)->getActiveSheet();
            $this->assertSame('ID Laporan', $tplSheet->getCell('P2')->getValue());
            $this->assertSame('WST-20261001-001', $tplSheet->getCell('P4')->getValue());
        } finally {
            Carbon::setTestNow();
        }
    }

    // [WASTAGE-REPORT] Verifikasi tombol Preview & klik ID Laporan pada tabel hanya menampilkan PDF 1 nomor/baris terkait (terisolasi dari tanggal lain)
    public function test_can_preview_and_export_single_wastage_record_pdf_isolated_per_row(): void
    {
        $admin = User::where('email', 'it.admin@swissbel.local')->firstOrFail();
        $staffFo = User::where('email', 'staff.fo@swissbel.local')->firstOrFail();

        $report = WastageReport::create([
            'report_code' => 'WST-202602-001',
            'period_month' => '2026-02',
            'total_wastage_kg' => 35.00,
            'total_cover' => 900,
            'kg_per_cover' => 0.0389,
            'ytd_kg' => 35.00,
            'ytd_cover' => 900,
            'source_type' => 'excel_import',
            'imported_by' => $admin->id,
        ]);

        $rec1 = $report->records()->create([
            'record_code' => 'WST-20260201-001',
            'record_date' => '2026-02-01',
            'buffet_lunch' => 15.00,
            'total_kg' => 15.00,
            'covers' => 400,
            'ytd_kg' => 15.00,
            'ytd_cover' => 400,
            'kg_per_cover' => 0.0375,
        ]);

        $rec2 = $report->records()->create([
            'record_code' => 'WST-20260202-001',
            'record_date' => '2026-02-02',
            'buffet_lunch' => 20.00,
            'total_kg' => 20.00,
            'covers' => 500,
            'ytd_kg' => 35.00,
            'ytd_cover' => 900,
            'kg_per_cover' => 0.0400,
        ]);

        // 1. Tombol atas tetap preview PDF bulanan, sedangkan tombol Preview & ID Laporan tiap baris mengarah ke endpoint per record
        $page = $this->actingAs($admin)->get('/?tab=wastage');
        $page->assertOk();
        $ids = collect($page->viewData('wastageRecordsPayload'))->pluck('id');
        $this->assertContains($rec1->id, $ids);
        $this->assertContains($rec2->id, $ids);

        // 2. Endpoint preview inline PDF baris 1 merespons application/pdf inline & nama file per nomor/tanggal
        $previewRes = $this->actingAs($admin)->get("/wastage/records/{$rec1->id}/pdf?mode=preview");
        $previewRes->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $previewRes->headers->get('Content-Type'));
        $this->assertStringContainsString('inline', (string) $previewRes->headers->get('Content-Disposition'));
        $this->assertStringContainsString('food_waste_WST-20260201-001_2026-02-01.pdf', (string) $previewRes->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF-', $previewRes->getContent());

        // 3. Endpoint download PDF baris 1 merespons attachment & mencatat AuditLog
        $downloadRes = $this->actingAs($admin)->get("/wastage/records/{$rec1->id}/pdf");
        $downloadRes->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $downloadRes->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment', (string) $downloadRes->headers->get('Content-Disposition'));
        $this->assertStringContainsString('food_waste_WST-20260201-001_2026-02-01.pdf', (string) $downloadRes->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF-', $downloadRes->getContent());
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $admin->id,
            'event' => 'wastage_record.export_pdf',
        ]);

        // 4. Isi HTML PDF baris 1 hanya memuat tanggal 1 Februari 2026 (WST-20260201-001) dan tidak memuat baris tanggal 2 Februari 2026
        $singleHtml = view('exports.wastage-monthly-pdf', [
            'isSingleRecord' => true,
            'recordCode' => 'WST-20260201-001',
            'dateLabel' => '1 Februari 2026',
            'period' => '2026-02',
            'periodLabel' => '1 Februari 2026',
            'records' => collect([$rec1->load('report')]),
            'totalKg' => 15.00,
            'totalCover' => 400,
            'kgPerCover' => 0.0375,
            'generatedBy' => $admin,
        ])->render();
        $this->assertStringContainsString('WST-20260201-001', $singleHtml);
        $this->assertStringContainsString('1 Februari 2026', $singleHtml);
        $this->assertStringContainsString('Feb 1, 2026', $singleHtml);
        $this->assertStringNotContainsString('WST-20260202-001', $singleHtml);
        $this->assertStringNotContainsString('Feb 2, 2026', $singleHtml);

        // 5. User non-F&B dilarang mengakses endpoint PDF per nomor
        $this->actingAs($staffFo)->get("/wastage/records/{$rec1->id}/pdf")->assertForbidden();
    }

    // [WASTAGE-REPORT] Verifikasi anti-bentrok WST-YYYYMM-CONTOH, privasi relasi user pada JSON commit, dan tampilan error validasi input harian
    public function test_wastage_report_code_avoids_collision_with_contoh_suffix_and_commit_hides_user_email_and_renders_validation_errors(): void
    {
        Carbon::setTestNow('2026-12-01 10:00:00');
        try {
            $staffFnb = User::where('email', 'staff.fnb@swissbel.local')->firstOrFail();

            // 1. Seed batch berakhiran huruf (-CONTOH) di Februari 2026
            $contohReport = WastageReport::create([
                'report_code' => 'WST-202602-CONTOH',
                'period_month' => '2026-02',
                'total_wastage_kg' => 10.00,
                'total_cover' => 250,
                'kg_per_cover' => 0.0400,
                'ytd_kg' => 10.00,
                'ytd_cover' => 250,
                'source_type' => 'excel_import',
                'imported_by' => $staffFnb->id,
            ]);
            $contohReport->records()->create([
                'record_code' => 'WST-20260201-001',
                'record_date' => '2026-02-01',
                'buffet_lunch' => 10.00,
                'total_kg' => 10.00,
                'covers' => 250,
                'ytd_kg' => 10.00,
                'ytd_cover' => 250,
                'kg_per_cover' => 0.0400,
            ]);

            $uploadDate = static function (string $date, string $filename): UploadedFile {
                $ss = new Spreadsheet;
                $ws = $ss->getActiveSheet();
                $ws->setCellValue('A4', $date);
                $ws->setCellValue('B4', 14);
                $ws->setCellValue('L4', 350);
                $tmp = tempnam(sys_get_temp_dir(), 'wst_col_').'.xlsx';
                (new Xlsx($ss))->save($tmp);

                return new UploadedFile($tmp, $filename, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
            };

            // 2. Upload ke-1 dan ke-2 menghasilkan WST-202602-001 lalu WST-202602-002 (tidak bentrok dengan -CONTOH), & email importer tidak bocor
            $p1 = $this->actingAs($staffFnb)->postJson('/wastage/preview', ['excel_file' => $uploadDate('2026-02-02', 'feb02.xlsx')])->assertOk();
            $c1 = $this->actingAs($staffFnb)->postJson('/wastage/commit', ['preview_token' => $p1->json('preview_token')])->assertCreated();
            $this->assertSame('WST-202602-001', $c1->json('wastage.report_code'));
            $this->assertStringNotContainsString($staffFnb->email, $c1->getContent());
            $this->assertSame($staffFnb->name, $c1->json('wastage.importer_name'));

            $p2 = $this->actingAs($staffFnb)->postJson('/wastage/preview', ['excel_file' => $uploadDate('2026-02-03', 'feb03.xlsx')])->assertOk();
            $c2 = $this->actingAs($staffFnb)->postJson('/wastage/commit', ['preview_token' => $p2->json('preview_token')])->assertCreated();
            $this->assertSame('WST-202602-002', $c2->json('wastage.report_code'));

            // 3. Input harian dengan record_code yang sudah dipakai di tanggal lain menampilkan error validasi di halaman
            $errRes = $this->actingAs($staffFnb)
                ->followingRedirects()
                ->from('/?tab=wastage&period=2026-02')
                ->post('/wastage/daily', [
                    'period_month' => '2026-02',
                    'record_date' => '2026-02-05',
                    'record_code' => 'WST-20260201-001',
                    'buffet_lunch' => 11,
                    'covers' => 220,
                ]);
            $errRes->assertOk();
            $errRes->assertSee('id="wastage-validation-errors"', false);
            $errRes->assertSee('sudah digunakan pada tanggal lain');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_wastage_excel_export_month_and_year_same_for_gm(): void
    {
        $admin = User::where('email', 'it.admin@swissbel.local')->firstOrFail();
        $gm = User::where('email', 'gm@swissbel.local')->firstOrFail();
        foreach ([['WST-202610-001', '2026-10-01', 'approved', 12.5], ['WST-202610-002', '2026-10-02', 'submitted', 7.0]] as [$code, $date, $status, $kg]) {
            WastageReport::create([
                'report_code' => $code,
                'period_month' => '2026-10',
                'source_type' => 'excel_import',
                'status' => $status,
                'imported_by' => $admin->id,
            ])->records()->create([
                'record_date' => $date,
                'record_code' => "{$code}-R",
                'buffet_lunch' => $kg,
                'total_kg' => $kg,
                'covers' => 100,
                'kg_per_cover' => $kg / 100,
            ]);
        }
        $sheet = function ($res) {
            $tmp = tempnam(sys_get_temp_dir(), 'wst_xls_').'.xlsx';
            file_put_contents($tmp, $res->streamedContent());

            return IOFactory::load($tmp)->getActiveSheet();
        };

        // Bulan: data harian dengan tata letak template + baris TOTAL.
        $month = $sheet($this->actingAs($admin)->get('/wastage/export/excel?period=2026-10')->assertOk());
        $this->assertSame('2026-10-01', $month->getCell('A4')->getValue());
        $this->assertSame('2026-10-02', $month->getCell('A5')->getValue());
        $this->assertSame('TOTAL', $month->getCell('A6')->getValue());
        $this->assertSame('WST-202610-001-R', $month->getCell('P4')->getValue());

        // Tahun berisi baris yang sama; GM mendapat data yang sama dengan IT Admin.
        $this->assertSame('2026-10-02', $sheet($this->actingAs($admin)->get('/wastage/export/excel?period=2026')->assertOk())->getCell('A5')->getValue());
        $gmSheet = $sheet($this->actingAs($gm)->get('/wastage/export/excel?period=2026-10')->assertOk());
        $this->assertSame('2026-10-01', $gmSheet->getCell('A4')->getValue());
        $this->assertSame('2026-10-02', $gmSheet->getCell('A5')->getValue());
        $this->assertSame('TOTAL', $gmSheet->getCell('A6')->getValue());

        $this->actingAs($admin)->get('/wastage/export/excel?period=oktober')->assertStatus(422);
    }
}
