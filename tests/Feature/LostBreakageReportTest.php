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
            $res->assertSee('data-sidebar-dept="FNB"', false);
            $res->assertSee('data-sidebar-module="wastage"', false);
            $res->assertSee('data-sidebar-module="lost_breakage"', false);
            $res->assertSee('Lost &amp; Breakage', false);
            $res->assertSee('id="tab-panel-lost_breakage" class="workspace-panel "', false);
            $res->assertSee('id="lost_breakage-root"', false);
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
            $res->assertSee('id="report-kpi-row" class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4 hidden"', false);

            if ($user->canModifyLostBreakage()) {
                $res->assertSee('id="lb-upload-toggle"', false);
                $res->assertSee('id="lb-manual-toggle"', false);
                $res->assertSee('id="lb-manual-panel"', false);
                $res->assertSee('id="lb-import-modal"', false);
            } else {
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

        $this->actingAs($admin)->get('/?tab=reports&dept=FNB')->assertOk()->assertSee('"activeTab":"wastage"', false);
        $this->actingAs($staffFnb)->get('/?tab=reports')->assertOk()->assertSee('"activeTab":"wastage"', false);
    }

    public function test_can_download_sixteen_column_lost_and_breakage_excel_template(): void
    {
        $staffFnb = User::where('email', 'staff.fnb@swissbel.local')->firstOrFail();

        $res = $this->actingAs($staffFnb)->get('/lost-breakage/template');
        $res->assertOk();
        $this->assertStringContainsString('Template_Lost_Breakage_Report.xlsx', (string) $res->headers->get('Content-Disposition'));

        $tmp = tempnam(sys_get_temp_dir(), 'lb_tpl_') . '.xlsx';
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
            $path = tempnam(sys_get_temp_dir(), 'lb_real_') . '.csv';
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
            $path2 = tempnam(sys_get_temp_dir(), 'lb_real2_') . '.csv';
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
}
