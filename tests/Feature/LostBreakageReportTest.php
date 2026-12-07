<?php

// [LOST-BREAKAGE] Feature test format 16-kolom Swiss-Belhotel Lost & Breakage

namespace Tests\Feature;

use App\Models\DepartmentReport;
use App\Models\LostBreakageRecord;
use App\Models\LostBreakageReport;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class LostBreakageReportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_authorized_users_see_lost_and_breakage_submenu_under_fnb_and_input_controls(): void
    {
        foreach (['it.admin@swissbel.local', 'gm@swissbel.local', 'staff.fnb@swissbel.local'] as $email) {
            $user = User::where('email', $email)->firstOrFail();

            $res = $this->actingAs($user)->get('/?tab=lost_breakage');
            $res->assertOk();
            $res->assertSee('"activeTab":"lost_breakage"', false);
            if ($user->hasFullAccess()) {
                $res->assertSee('data-sidebar-dept="FNB"', false);
                $res->assertSee('data-sidebar-module="wastage"', false);
                $res->assertSee('data-sidebar-module="lost_breakage"', false);
            } else {
                $res->assertSee('data-tab="wastage"', false);
                $res->assertSee('data-tab="lost_breakage"', false);
            }
            $res->assertSee('Lost &amp; Breakage', false);
            $res->assertSee('id="tab-panel-lost_breakage" class="workspace-panel "', false);
            $res->assertSee('id="lost_breakage-root"', false);
            $res->assertSee('id="lb-year-filter"', false);
            $res->assertSee('id="lb-chart-trend"', false);
            $res->assertSee('id="lb-share-category-chart"', false);
            $res->assertSee('id="lb-share-dept-chart"', false);
            $res->assertSee('data-lb-view="day"', false);
            $res->assertSee('data-lb-chart="bar"', false);
            $res->assertSee('data-lb-metric="value"', false);
            $res->assertSee('data-lb-category="compare"', false);
            $res->assertSee('id="lb-compare-view"', false);
            $res->assertSee('id="lb-cmp-chart"', false);
            $res->assertSee('id="lb-cmp-monthly"', false);
            $res->assertSee('id="lb-cmp-daily"', false);
            $res->assertSee('id="lb-export-excel-period"', false);
            $res->assertSee('id="lb-export-excel-year"', false);
            $res->assertSee('id="lb-export-pdf-period"', false);
            $res->assertSee('id="lb-export-pdf-year"', false);
            $res->assertSee('id="lb-top-items"', false);
            $res->assertSee('id="lb-type-filter"', false);
            $res->assertSee('id="lb-pdf-preview-modal"', false);
            $res->assertDontSee('id="lb-search-input"', false);
            $res->assertDontSee('id="lb-export-pdf-btn"', false);
            $res->assertSee('id="report-kpi-row" class="grid grid-cols-2 lg:grid-cols-4 gap-4 hidden"', false);

            if ($user->canModifyLostBreakage()) {
                $res->assertSee('id="lb-chart-status-filter"', false);
                $res->assertSee('id="lb-upload-toggle"', false);
                $res->assertSee('id="lb-manual-toggle"', false);
                $res->assertSee('id="lb-manual-panel"', false);
                $res->assertSee('id="lb-manual-add-row"', false);
                $res->assertSee('id="lb-import-modal"', false);
            } else {
                $res->assertDontSee('id="lb-chart-status-filter"', false);
                $res->assertDontSee('id="lb-upload-toggle"', false);
                $res->assertDontSee('id="lb-manual-toggle"', false);
            }
        }
    }

    public function test_lost_and_breakage_enforces_rbac_on_routes_and_keeps_fnb_default_route_intact(): void
    {
        $admin = User::where('email', 'it.admin@swissbel.local')->firstOrFail();
        $staffFnb = User::where('email', 'staff.fnb@swissbel.local')->firstOrFail();
        $gm = User::where('email', 'gm@swissbel.local')->firstOrFail();
        $staffFo = User::where('email', 'staff.fo@swissbel.local')->firstOrFail();

        $foRes = $this->actingAs($staffFo)->get('/?tab=lost_breakage');
        $foRes->assertOk();
        $foRes->assertSee('"activeTab":"dashboard"', false);
        $foRes->assertDontSee('data-sidebar-module="lost_breakage"', false);
        $this->actingAs($staffFo)->get('/lost-breakage/template')->assertForbidden();
        $this->actingAs($staffFo)->postJson('/lost-breakage/preview', [])->assertForbidden();
        $this->actingAs($staffFo)->postJson('/lost-breakage/commit', ['preview_token' => 'x'])->assertForbidden();
        $this->actingAs($staffFo)->postJson('/lost-breakage/daily', [])->assertForbidden();

        $this->actingAs($gm)->get('/lost-breakage/template')->assertOk();
        $this->actingAs($gm)->postJson('/lost-breakage/daily', [])->assertForbidden();
        $this->actingAs($gm)->postJson('/lost-breakage/preview', [])->assertForbidden();
        $this->actingAs($gm)->postJson('/lost-breakage/commit', ['preview_token' => 'x'])->assertForbidden();

        $this->actingAs($admin)->get('/?tab=reports&dept=FNB')->assertOk()->assertSee('"activeTab":"reports"', false);
        $this->actingAs($staffFnb)->get('/?tab=reports')->assertOk()->assertSee('"activeTab":"wastage"', false);
    }

    public function test_can_download_sixteen_column_lost_and_breakage_excel_template(): void
    {
        $staffFnb = User::where('email', 'staff.fnb@swissbel.local')->firstOrFail();

        $res = $this->actingAs($staffFnb)->get('/lost-breakage/template');
        $res->assertOk();
        $this->assertStringContainsString('Template_Lost_Breakage_Report.xlsx', (string) $res->headers->get('Content-Disposition'));

        $tmp = tempnam(sys_get_temp_dir(), 'lb_tpl_').'.xlsx';
        file_put_contents($tmp, $res->streamedContent());
        $sheet = IOFactory::load($tmp)->getActiveSheet();

        $expectedHeaders = [
            'A1' => 'Date',
            'B1' => 'Department',
            'C1' => 'Location',
            'D1' => 'Item Code',
            'E1' => 'Item Description',
            'F1' => 'Category',
            'G1' => 'Qty',
            'H1' => 'Unit Cost (IDR)',
            'I1' => 'Breakage Value (IDR)',
            'J1' => 'Cause',
            'K1' => 'L & B By',
            'L1' => 'Reported By',
            'M1' => 'Verified By',
            'N1' => 'Action',
            'O1' => 'Remarks',
            'P1' => 'Month',
        ];
        foreach ($expectedHeaders as $cell => $header) {
            $this->assertSame($header, $sheet->getCell($cell)->getValue());
        }
    }

    public function test_can_import_exact_swissbel_16_column_excel_csv_with_serial_dates_zero_cost_blank_cause_and_trailing_blank_rows(): void
    {
        Carbon::setTestNow('2026-12-01 10:00:00');
        try {
            $staffFnb = User::where('email', 'staff.fnb@swissbel.local')->firstOrFail();

            $csvLines = [
                'Date,Department,Location,Item Code,Item Description,Category,Qty,Unit Cost (IDR),Breakage Value (IDR),Cause,L & B By,Reported By,Verified By,Action,Remarks,Month',
                '46296.0,Banquet,Banquet,WG-0001,Water Goblet,Glassware,1.0,7040.0,7040.0,Guest Damage,Intan Casual,Enal ,Supervisor,Monitor,Ditemukan dalam keadaan pecah di Samalona Ballroom,Oct-2026',
                '46296.0,Kitchen,Kitchen,CSB-0001,Caserol Bowl,Kitchen Equipment,1.0,52000.0,52000.0,Cleaning/Washing Process,Fahrul Staff,Fahrul,Supervisor,Staff Briefing,Terjatuh pada saat dicuci,Oct-2026',
                '46297.0,F&B,Swiss Cafe,RG-0001,Rock Glass,Glassware,1.0,9600.0,9600.0,Staff Handling,Hesti Trainee,Sukirman,Supervisor,Staff Briefing,Jatuh pada saat clear up,Oct-2026',
                '46297.0,F&B,Swiss Cafe,RG-0001,Rock Glass,Glassware,1.0,9600.0,9600.0,Staff Handling,Fadlan Trainee,Sukirman,Supervisor,Monitor,Ditemukan dalam rak,Oct-2026',
                '46299.0,Housekeeping,Room 819,TC-0001,Tea Cup,Guest Room Equipment,1.0,18080.0,18080.0,Guest Damage,Guest Room 819,Ragil,Supervisor,Monitor,Dipecahkan oleh tamu,Oct-2026',
                '46304.0,F&B,Gravity Sky Lounge,RG-0002,Rock Glass Support,Glassware,1.0,0.0,0.0,Staff Handling,Fatur,Maria,Supervisor,Monitor,Jatuh,Oct-2026',
                '46308.0,Kitchen,Kitchen,SD-0001,Sauce Dish,Chinaware,1.0,20800.0,20800.0,,Tidak diketahui,Irwan,Supervisor,Monitor,Ditemukan pecah dalam rak dishwashing,Oct-2026',
                '46319.0,Kitchen,KItchen,WG-0001,Water Goblet,Glassware,1.0,7040.0,7040.0,Staff Handling,Fahrul Staff,Fahrul,Supervisor,Monitor,Jatuh pada saat clear up,Oct-2026',
                ',,,,,,,,,,,,,,,',
                ',,,,,,,,,,,,,,,',
                ',,,,,,,,,,,,,,,',
            ];
            $path = tempnam(sys_get_temp_dir(), 'lb_real_').'.csv';
            file_put_contents($path, implode("\r\n", $csvLines));
            $file = new UploadedFile($path, 'lost_breakage_oct_2026.csv', 'text/csv', null, true);

            $prev = $this->actingAs($staffFnb)->postJson('/lost-breakage/preview', ['excel_file' => $file])->assertOk();
            $this->assertSame('2026-10', $prev->json('preview.period_month'));
            $this->assertSame(8, $prev->json('preview.valid_count'));
            $this->assertSame(0, $prev->json('preview.error_count'));
            $this->assertSame(8, $prev->json('preview.total_qty'));
            $this->assertEquals(124160.0, (float) $prev->json('preview.total_value'));

            $commit = $this->actingAs($staffFnb)->postJson('/lost-breakage/commit', [
                'preview_token' => $prev->json('preview_token'),
                'intent' => 'submit',
            ])->assertCreated();

            $this->assertSame('LB-202610-001', $commit->json('lost_breakage.report_code'));
            $this->assertCount(8, $commit->json('records'));

            // Cek normalisasi KItchen -> Kitchen, Unit Cost 0, blank Cause, dan kedua baris RG-0001 tersimpan
            $this->assertDatabaseHas('lost_breakage_records', [
                'item_code' => 'WG-0001',
                'department_name' => 'Kitchen',
                'location' => 'Kitchen',
            ]);
            $this->assertDatabaseHas('lost_breakage_records', [
                'item_code' => 'RG-0002',
                'unit_price' => 0.00,
                'total_value' => 0.00,
            ]);
            $this->assertDatabaseHas('lost_breakage_records', [
                'item_code' => 'SD-0001',
                'cause' => null,
                'lb_by' => 'Tidak diketahui',
            ]);
            $this->assertSame(2, LostBreakageRecord::where('item_code', 'RG-0001')->count());

            // Upload ulang file identik diblokir (SHA-256 duplicate)
            $dupPrev = $this->actingAs($staffFnb)->postJson('/lost-breakage/preview', ['excel_file' => $file])->assertOk();
            $this->assertTrue($dupPrev->json('preview.is_duplicate_file'));

            // File incremental ke-2: baris 1 identik (existing), baris 2 berubah qty (changed), baris 3 kejadian baru (valid)
            $csv2 = [
                $csvLines[0],
                $csvLines[1],
                '46296.0,Kitchen,Kitchen,CSB-0001,Caserol Bowl,Kitchen Equipment,3.0,52000.0,156000.0,Cleaning/Washing Process,Fahrul Staff,Fahrul,Supervisor,Staff Briefing,Terjatuh pada saat dicuci,Oct-2026',
                '46324.0,F&B,Swiss Cafe,RG-0001,Rock Glass,Glassware,2.0,9600.0,19200.0,Guest Damage,Tamu KLHK,Rahmat FBS,Supervisor,Monitor,Dijatuhkan oleh tamu lunch,Oct-2026',
            ];
            $path2 = tempnam(sys_get_temp_dir(), 'lb_real2_').'.csv';
            file_put_contents($path2, implode("\r\n", $csv2));
            $file2 = new UploadedFile($path2, 'lost_breakage_oct_update.csv', 'text/csv', null, true);

            $prev2 = $this->actingAs($staffFnb)->postJson('/lost-breakage/preview', ['excel_file' => $file2])->assertOk();
            $this->assertSame(1, $prev2->json('preview.existing_count'));
            $this->assertSame(1, $prev2->json('preview.changed_count'));
            $this->assertSame(1, $prev2->json('preview.valid_count'));

            $commit2 = $this->actingAs($staffFnb)->postJson('/lost-breakage/commit', [
                'preview_token' => $prev2->json('preview_token'),
            ])->assertCreated();
            $this->assertSame('LB-202610-002', $commit2->json('lost_breakage.report_code'));
            $this->assertDatabaseHas('lost_breakage_records', [
                'lb_by' => 'Tamu KLHK',
                'total_qty' => 2,
                'total_value' => 19200.00,
            ]);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_staff_fnb_manual_entry_16_columns_three_level_workflow_and_delete(): void
    {
        Carbon::setTestNow('2026-12-01 10:00:00');
        try {
            $admin = User::where('email', 'it.admin@swissbel.local')->firstOrFail();
            $staffFnb = User::where('email', 'staff.fnb@swissbel.local')->firstOrFail();
            $hodFnb = User::where('email', 'hod.fnb@swissbel.local')->firstOrFail();
            $gm = User::where('email', 'gm@swissbel.local')->firstOrFail();

            // 1. Validasi tanggal masa depan & qty 0
            $this->actingAs($staffFnb)->postJson('/lost-breakage/daily', [
                'record_date' => '2026-12-05',
                'department_name' => 'Banquet',
                'location' => 'Samalona Ballroom',
                'item_name' => 'Water Goblet',
                'category' => 'glassware',
                'qty' => 1,
            ])->assertStatus(422)->assertJsonValidationErrors(['record_date']);

            // 2. Simpan sebagai Draft
            $draftRes = $this->actingAs($staffFnb)->postJson('/lost-breakage/daily', [
                'record_date' => '2026-10-01',
                'department_name' => 'Banquet',
                'location' => 'Samalona Ballroom',
                'item_code' => 'WG-0001',
                'item_name' => 'Water Goblet',
                'category' => 'glassware',
                'qty' => 2,
                'unit_price' => 7040,
                'cause' => 'Guest Damage',
                'lb_by' => 'Intan Casual',
                'reported_by' => 'Enal',
                'verified_by' => 'Supervisor',
                'action' => 'Monitor',
                'remarks' => 'Pecah saat event',
                'intent' => 'draft',
            ])->assertCreated();

            $this->assertSame('draft', $draftRes->json('lost_breakage.status'));
            $this->assertSame(2, $draftRes->json('lost_breakage.total_qty'));
            $this->assertEquals(14080.0, (float) $draftRes->json('lost_breakage.total_value'));
            $this->assertSame('Oct-2026', $draftRes->json('records.0.month_label'));
            $this->assertArrayNotHasKey('email', $draftRes->json('report.creator'));

            $draftDeptId = (int) $draftRes->json('report.id');
            $this->actingAs($staffFnb)->postJson("/reports/{$draftDeptId}", [
                'title' => 'Attempt overwrite',
                'period_type' => 'daily',
                'period_date' => '2026-10-01',
                'rows_data' => '[]',
                'intent' => 'draft',
            ])->assertStatus(422);

            $this->actingAs($staffFnb)->deleteJson("/reports/{$draftDeptId}")
                ->assertOk()
                ->assertJsonPath('lost_breakage_report_id', $draftRes->json('lost_breakage.id'));

            // 3. Submit laporan ke HOD -> dikembalikan -> diperbaiki -> HOD approve -> GM Final
            $submitted = $this->actingAs($staffFnb)->postJson('/lost-breakage/daily', [
                'record_date' => '2026-10-05',
                'department_name' => 'F&B',
                'location' => 'Swiss Cafe',
                'item_code' => 'RG-0001',
                'item_name' => 'Rock Glass',
                'category' => 'glassware',
                'qty' => 3,
                'unit_price' => 9600,
                'cause' => 'Staff Handling',
                'lb_by' => 'Wahyu',
                'reported_by' => 'Wahyu',
                'verified_by' => 'Supervisor',
                'action' => 'Staff Briefing',
                'remarks' => 'Jatuh saat polishing',
                'intent' => 'submit',
            ])->assertCreated();

            $batchId = (int) $submitted->json('lost_breakage.id');
            $deptReportId = (int) $submitted->json('report.id');

            // GM belum melihat yang masih submitted
            $this->assertCount(0, $this->actingAs($gm)->get('/?tab=lost_breakage')->viewData('lostBreakageReports'));

            // HOD kembalikan
            $this->actingAs($hodFnb)->postJson("/reports/{$deptReportId}/review", [
                'decision' => 'returned',
                'review_note' => 'Qty sebenarnya 4 pcs.',
            ])->assertOk();

            // Staff perbaiki
            $fixed = $this->actingAs($staffFnb)->postJson('/lost-breakage/daily', [
                'record_date' => '2026-10-05',
                'department_name' => 'F&B',
                'location' => 'Swiss Cafe',
                'item_code' => 'RG-0001',
                'item_name' => 'Rock Glass',
                'category' => 'glassware',
                'qty' => 4,
                'unit_price' => 9600,
                'cause' => 'Staff Handling',
                'lb_by' => 'Wahyu',
                'reported_by' => 'Wahyu',
                'verified_by' => 'Supervisor',
                'action' => 'Staff Briefing',
                'remarks' => 'Qty direvisi menjadi 4 pcs',
                'replace_report_id' => $deptReportId,
                'intent' => 'submit',
            ])->assertCreated();

            $newBatchId = (int) $fixed->json('lost_breakage.id');
            $this->assertDatabaseMissing('lost_breakage_reports', ['id' => $batchId]);
            $this->assertDatabaseHas('lost_breakage_reports', [
                'id' => $newBatchId,
                'total_qty' => 4,
                'total_value' => 38400.00,
                'status' => LostBreakageReport::STATUS_SUBMITTED,
            ]);

            // HOD setujui -> GM final
            $this->actingAs($hodFnb)->postJson("/reports/{$deptReportId}/review", [
                'decision' => 'reviewed',
                'review_note' => 'Sudah sesuai.',
            ])->assertOk();
            $this->actingAs($gm)->postJson("/reports/{$deptReportId}/approve", [
                'decision' => 'approved',
                'note' => 'Final disetujui.',
            ])->assertOk();

            $this->assertDatabaseHas('lost_breakage_reports', [
                'id' => $newBatchId,
                'status' => DepartmentReport::STATUS_APPROVED,
            ]);
            $this->assertCount(1, $this->actingAs($gm)->get('/?tab=lost_breakage')->viewData('lostBreakageReports'));

            // Hapus batch oleh Admin
            $this->actingAs($staffFnb)->deleteJson("/lost-breakage/{$newBatchId}")->assertForbidden();
            $this->actingAs($admin)->deleteJson("/lost-breakage/{$newBatchId}")->assertOk();
            $this->assertDatabaseMissing('lost_breakage_reports', ['id' => $newBatchId]);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_can_export_filtered_and_single_record_lost_and_breakage_pdf_with_rbac(): void
    {
        Carbon::setTestNow('2026-12-01 10:00:00');
        try {
            $staffFnb = User::where('email', 'staff.fnb@swissbel.local')->firstOrFail();
            $hodFnb = User::where('email', 'hod.fnb@swissbel.local')->firstOrFail();
            $gm = User::where('email', 'gm@swissbel.local')->firstOrFail();
            $staffFo = User::where('email', 'staff.fo@swissbel.local')->firstOrFail();

            $created = $this->actingAs($staffFnb)->postJson('/lost-breakage/daily', [
                'record_date' => '2026-10-05',
                'department_name' => 'Banquet',
                'location' => 'Samalona Ballroom',
                'item_code' => 'WG-0001',
                'item_name' => 'Water Goblet',
                'category' => 'glassware',
                'qty' => 2,
                'unit_price' => 7040,
                'cause' => 'Guest Damage',
                'lb_by' => 'Intan Casual',
                'reported_by' => 'Enal',
                'verified_by' => 'Supervisor',
                'action' => 'Monitor',
                'remarks' => 'Pecah saat banquet',
                'intent' => 'submit',
            ])->assertCreated();

            $recordId = (int) $created->json('records.0.id');
            $deptReportId = (int) $created->json('report.id');

            // 1. Staff F&B dapat preview & unduh PDF terfilter maupun per baris
            $previewRes = $this->actingAs($staffFnb)
                ->get('/lost-breakage/export/pdf?period=2026-10&category=glassware&department=Banquet&mode=preview')
                ->assertOk();
            $this->assertStringContainsString('application/pdf', (string) $previewRes->headers->get('Content-Type'));
            $this->assertStringStartsWith('%PDF-', $previewRes->getContent());

            $downloadRes = $this->actingAs($staffFnb)
                ->get('/lost-breakage/export/pdf?period=2026-10&category=glassware&department=Banquet')
                ->assertOk();
            $this->assertStringContainsString('lost_breakage_report_2026-10.pdf', (string) $downloadRes->headers->get('Content-Disposition'));
            $this->assertStringStartsWith('%PDF-', $downloadRes->getContent());

            $yearRes = $this->actingAs($staffFnb)
                ->get('/lost-breakage/export/pdf?period=2026')
                ->assertOk();
            $this->assertStringContainsString('lost_breakage_report_2026.pdf', (string) $yearRes->headers->get('Content-Disposition'));
            $this->assertStringStartsWith('%PDF-', $yearRes->getContent());

            $this->actingAs($staffFnb)->get('/lost-breakage/export/pdf?period=invalid')->assertStatus(422);

            $singleRes = $this->actingAs($staffFnb)->get("/lost-breakage/records/{$recordId}/pdf")->assertOk();
            $this->assertStringContainsString('application/pdf', (string) $singleRes->headers->get('Content-Type'));
            $this->assertStringStartsWith('%PDF-', $singleRes->getContent());

            // 2. Staff FO (non-F&B) ditolak
            $this->actingAs($staffFo)->get('/lost-breakage/export/pdf')->assertForbidden();
            $this->actingAs($staffFo)->get("/lost-breakage/records/{$recordId}/pdf")->assertForbidden();

            // 3. GM tidak dapat unduh baris yang belum Final
            $this->actingAs($gm)->get("/lost-breakage/records/{$recordId}/pdf")->assertForbidden();

            // 4. Setelah disetujui HOD & GM -> GM dapat mengekspor PDF
            $this->actingAs($hodFnb)->postJson("/reports/{$deptReportId}/review", ['decision' => 'reviewed'])->assertOk();
            $this->actingAs($gm)->postJson("/reports/{$deptReportId}/approve", ['decision' => 'approved'])->assertOk();

            $this->actingAs($gm)->get('/lost-breakage/export/pdf?period=2026-10')->assertOk();
            $this->actingAs($gm)->get("/lost-breakage/records/{$recordId}/pdf")->assertOk();
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_bugfixes_for_currency_parsing_date_serialization_manual_fingerprint_and_cross_month_title(): void
    {
        Carbon::setTestNow('2026-12-01 10:00:00');
        try {
            $staffFnb = User::where('email', 'staff.fnb@swissbel.local')->firstOrFail();

            // 1. Parsing format mata uang IDR/EN + rentang tanggal lintas bulan pada judul laporan
            $csvLines = [
                'Date,Department,Location,Item Code,Item Description,Category,Qty,Unit Cost (IDR),Breakage Value (IDR),Cause,L & B By,Reported By,Verified By,Action,Remarks,Month',
                '2026-09-28,F&B,Swiss Cafe,WG-1001,Water Goblet,Glassware,2,"Rp 9.600","Rp 19.200",Guest Damage,Budi,Sari,Supervisor,Monitor,Terjatuh,Sep-2026',
                '2026-10-02,Banquet,Ballroom,CH-1002,Chafing Dish,Kitchen Equipment,1,"Rp 1.500.000","Rp 1.500.000",Equipment Failure,Andi,Rina,Supervisor,Replace / Order,Penyok,Oct-2026',
                '2026-10-03,Kitchen,Main Kitchen,PT-1003,Induction Pot,Kitchen Equipment,1,"1,250,000","1,250,000",Staff Handling,Dina,Eka,Supervisor,Staff Briefing,Retak,Oct-2026',
                '2026-10-04,F&B,Lobby Lounge,CP-1004,Espresso Cup,Chinaware,2,"Rp 12.500,50","Rp 25.001,00",Cleaning/Washing Process,Lia,Rudi,Supervisor,Monitor,Sumbing,Oct-2026',
            ];
            $path = tempnam(sys_get_temp_dir(), 'lb_bugfix_').'.csv';
            file_put_contents($path, implode("\r\n", $csvLines));
            $file = new UploadedFile($path, 'lb_currency_cross_month.csv', 'text/csv', null, true);

            $prev = $this->actingAs($staffFnb)->postJson('/lost-breakage/preview', ['excel_file' => $file])->assertOk();
            $this->assertSame(4, $prev->json('preview.valid_count'));
            $this->assertEquals(9600.0, (float) $prev->json('preview.rows.0.unit_price'));
            $this->assertEquals(1500000.0, (float) $prev->json('preview.rows.1.unit_price'));
            $this->assertEquals(1250000.0, (float) $prev->json('preview.rows.2.unit_price'));
            $this->assertEquals(12500.5, (float) $prev->json('preview.rows.3.unit_price'));
            $this->assertEquals(2794201.0, (float) $prev->json('preview.total_value'));

            $commit = $this->actingAs($staffFnb)->postJson('/lost-breakage/commit', [
                'preview_token' => $prev->json('preview_token'),
                'intent' => 'submit',
            ])->assertCreated();
            $this->assertStringContainsString('28 Sep 2026–4 Okt 2026', (string) $commit->json('report.title'));
            $this->assertSame('2026-09-28', $commit->json('records.0.record_date'));

            // 2. Input manual menyerialkan tanggal persis YYYY-MM-DD, eager-load department_report_id, & anti-duplikat fingerprint saat impor Excel
            $manual = $this->actingAs($staffFnb)->postJson('/lost-breakage/daily', [
                'record_date' => '2026-10-15',
                'department_name' => 'Banquet',
                'location' => 'Samalona Ballroom',
                'item_code' => 'WN-0009',
                'item_name' => 'Wine Glass',
                'category' => 'glassware',
                'qty' => 2,
                'unit_price' => 15000,
                'cause' => 'Guest Damage',
                'lb_by' => 'Hasan',
                'reported_by' => 'Tono',
                'verified_by' => 'Supervisor',
                'action' => 'Monitor',
                'remarks' => 'Pecah saat gala dinner',
                'intent' => 'submit',
            ])->assertCreated();

            $this->assertSame('2026-10-15', $manual->json('records.0.record_date'));
            $this->assertNotEmpty($manual->json('records.0.row_fingerprint'));
            $this->assertNotNull($manual->json('lost_breakage.department_report_id'));

            $dupManualCsv = [
                'Date,Department,Location,Item Code,Item Description,Category,Qty,Unit Cost (IDR),Breakage Value (IDR),Cause,L & B By,Reported By,Verified By,Action,Remarks,Month',
                '2026-10-15,Banquet,Samalona Ballroom,WN-0009,Wine Glass,Glassware,2,15000,30000,Guest Damage,Hasan,Tono,Supervisor,Monitor,Pecah saat gala dinner,Oct-2026',
                '2026-10-16,F&B,Swiss Cafe,RG-0009,Rock Glass,Glassware,1,12000,12000,Staff Handling,Dina,Rudi,Supervisor,Monitor,Pecah saat clear up,Oct-2026',
            ];
            $pathDup = tempnam(sys_get_temp_dir(), 'lb_dup_manual_').'.csv';
            file_put_contents($pathDup, implode("\r\n", $dupManualCsv));
            $fileDup = new UploadedFile($pathDup, 'lb_dup_manual.csv', 'text/csv', null, true);

            $dupPrev = $this->actingAs($staffFnb)->postJson('/lost-breakage/preview', ['excel_file' => $fileDup])->assertOk();
            $this->assertSame(1, $dupPrev->json('preview.existing_count'));
            $this->assertSame(1, $dupPrev->json('preview.valid_count'));
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_excel_export_multi_item_manual_entry_lost_vs_breakage_status_filter_and_dynamic_pdf_signatures(): void
    {
        Carbon::setTestNow('2026-12-01 10:00:00');
        try {
            $staffFnb = User::where('email', 'staff.fnb@swissbel.local')->firstOrFail();
            $hodFnb = User::where('email', 'hod.fnb@swissbel.local')->firstOrFail();
            $gm = User::where('email', 'gm@swissbel.local')->firstOrFail();
            $staffFo = User::where('email', 'staff.fo@swissbel.local')->firstOrFail();

            // 1. Input manual multi-item (1 Pecah + 1 Hilang dalam satu batch/laporan)
            $multi = $this->actingAs($staffFnb)->postJson('/lost-breakage/daily', [
                'record_date' => '2026-10-20',
                'department_name' => 'Banquet',
                'location' => 'Samalona Ballroom',
                'reported_by' => 'Enal',
                'verified_by' => 'Supervisor',
                'action' => 'Monitor',
                'intent' => 'submit',
                'items' => [
                    [
                        'item_code' => 'WG-0001',
                        'item_name' => 'Water Goblet',
                        'category' => 'glassware',
                        'incident_type' => 'breakage',
                        'qty' => 3,
                        'unit_price' => 10000,
                        'cause' => 'Guest Damage',
                        'lb_by' => 'Tamu',
                        'remarks' => 'Pecah di meja VIP',
                    ],
                    [
                        'item_code' => 'SV-0010',
                        'item_name' => 'Dinner Spoon',
                        'category' => 'silverware',
                        'incident_type' => 'lost',
                        'qty' => 2,
                        'unit_price' => 15000,
                        'cause' => 'Unknown',
                        'lb_by' => 'Tidak diketahui',
                        'remarks' => 'Hilang saat clear up banquet',
                    ],
                ],
            ])->assertCreated();

            $this->assertCount(2, $multi->json('records'));
            $this->assertSame(2, (int) $multi->json('lost_breakage.total_lost_qty'));
            $this->assertSame(3, (int) $multi->json('lost_breakage.total_breakage_qty'));
            $this->assertSame(5, (int) $multi->json('lost_breakage.total_qty'));
            $this->assertEquals(60000.0, (float) $multi->json('lost_breakage.total_value'));

            $deptReportId = (int) $multi->json('report.id');
            $lostRecordId = (int) collect($multi->json('records'))->firstWhere('item_code', 'SV-0010')['id'];

            // 2. Ekspor Excel (.xlsx) bulanan, tahunan, filter status & jenis, serta RBAC
            $excelMonth = $this->actingAs($staffFnb)
                ->get('/lost-breakage/export/excel?period=2026-10&incident_type=lost&status_scope=active')
                ->assertOk();
            $this->assertStringContainsString(
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                (string) $excelMonth->headers->get('Content-Type')
            );
            $this->assertStringContainsString('lost_breakage_report_2026-10.xlsx', (string) $excelMonth->headers->get('Content-Disposition'));
            $this->assertStringStartsWith('PK', $excelMonth->streamedContent());

            $excelYear = $this->actingAs($staffFnb)
                ->get('/lost-breakage/export/excel?period=2026')
                ->assertOk();
            $this->assertStringContainsString('lost_breakage_report_2026.xlsx', (string) $excelYear->headers->get('Content-Disposition'));

            $this->actingAs($staffFnb)->get('/lost-breakage/export/excel?period=invalid')->assertStatus(422);
            $this->actingAs($staffFo)->get('/lost-breakage/export/excel?period=2026-10')->assertForbidden();

            // 3. Filter status_scope & incident_type di PDF + tanda tangan dinamis setelah ACC HOD & GM
            $this->actingAs($staffFnb)
                ->get('/lost-breakage/export/pdf?period=2026-10&status_scope=approved&incident_type=lost&mode=preview')
                ->assertOk();

            $this->actingAs($hodFnb)->postJson("/reports/{$deptReportId}/review", ['decision' => 'reviewed'])->assertOk();
            $this->actingAs($gm)->postJson("/reports/{$deptReportId}/approve", ['decision' => 'approved'])->assertOk();

            $gmExcel = $this->actingAs($gm)->get('/lost-breakage/export/excel?period=2026-10')->assertOk();
            $this->assertStringStartsWith('PK', $gmExcel->streamedContent());

            $gmPdf = $this->actingAs($gm)->get("/lost-breakage/records/{$lostRecordId}/pdf?mode=preview")->assertOk();
            $this->assertStringStartsWith('%PDF-', $gmPdf->getContent());

            // Pastikan view Blade PDF memuat nama dinamis penyusun, HOD, dan GM setelah Final
            $record = LostBreakageRecord::with(['report.importer', 'report.reviewer', 'report.approver'])->findOrFail($lostRecordId);
            $renderedHtml = view('exports.lost-breakage-pdf', [
                'isSingleRecord' => true,
                'recordCode' => $record->record_code,
                'dateLabel' => '20 Oktober 2026',
                'period' => '2026-10',
                'periodLabel' => '20 Oktober 2026',
                'filterLabel' => '',
                'records' => collect([$record]),
                'totalLostQty' => (int) $record->lost_qty,
                'totalBreakageQty' => (int) $record->breakage_qty,
                'totalQty' => (int) $record->total_qty,
                'totalValue' => (float) $record->total_value,
                'signatures' => [
                    'prepared' => ['name' => $record->report->importer->name, 'date' => '01 Dec 2026'],
                    'verified' => ['name' => $record->report->reviewer->name, 'date' => '01 Dec 2026'],
                    'approved' => ['name' => $record->report->approver->name, 'date' => '01 Dec 2026'],
                ],
                'generatedBy' => $gm,
            ])->render();

            $this->assertStringContainsString($staffFnb->name, $renderedHtml);
            $this->assertStringContainsString($hodFnb->name, $renderedHtml);
            $this->assertStringContainsString($gm->name, $renderedHtml);
            $this->assertStringContainsString('Hilang', $renderedHtml);
        } finally {
            Carbon::setTestNow();
        }
    }
}
