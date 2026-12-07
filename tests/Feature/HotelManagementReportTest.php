<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\DepartmentReport;
use App\Models\PomecImport;
use App\Models\PomecRecord;
use App\Models\ReportTemplate;
use App\Models\TopologyComponent;
use App\Models\User;
use App\Services\PomecExcelService;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\PomecNovemberSampleSeeder;
use Database\Seeders\PomecYearSampleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class HotelManagementReportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Alur form manual tetap diuji; default aplikasi mematikannya (lihat test khusus di bawah).
        config(['hotel.manual_reports' => true]);
        $this->seed(DatabaseSeeder::class);
    }

    public function test_guest_is_redirected_to_login_security_headers_and_credential_auth(): void
    {
        $this->get('/')->assertRedirect('/login');

        $loginRes = $this->get('/login')
            ->assertOk()
            ->assertSee('Management Report')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->assertNotEmpty($loginRes->headers->get('Referrer-Policy'));

        // Testing Login-As returns 404 when disabled
        config(['hotel.testing_login_as' => false]);
        $this->post('/login-as', ['email' => 'gm@swissbel.local'])->assertNotFound();

        // Testing Login-As works when explicitly enabled in non-prod
        config(['hotel.testing_login_as' => true]);
        $this->post('/login-as', ['email' => 'gm@swissbel.local'])->assertRedirect('/');
        $this->post('/logout')->assertRedirect('/login');

        // Wrong password fails cleanly
        $this->post('/login', [
            'email' => 'gm@swissbel.local',
            'password' => 'wrong-password',
        ])->assertSessionHasErrors('email');

        // Valid credentials log in and access workspace
        $this->post('/login', [
            'email' => 'gm@swissbel.local',
            'password' => 'password',
        ])->assertRedirect('/');

        $this->get('/')
            ->assertOk()
            ->assertSee('Budi Santoso')
            ->assertSee('General Manager Executive View')
            ->assertSee('System Topology');

        $this->get('/locale/en')->assertRedirect();
        $this->assertEquals('en', auth()->user()->fresh()->locale);
    }

    public function test_inactive_user_session_is_terminated_and_password_change_enforced(): void
    {
        $staff = User::where('email', 'staff.eng@swissbel.local')->firstOrFail();

        // Change password requires correct current_password and strong password
        $this->actingAs($staff)
            ->postJson('/profile/password', [
                'current_password' => 'wrong-pass',
                'password' => 'NewPass123',
                'password_confirmation' => 'NewPass123',
            ])
            ->assertStatus(422);

        $this->actingAs($staff)
            ->postJson('/profile/password', [
                'current_password' => 'password',
                'password' => 'HotelProd2026',
                'password_confirmation' => 'HotelProd2026',
            ])
            ->assertOk();

        $this->assertTrue(Hash::check('HotelProd2026', $staff->fresh()->password));

        // Deactivate user mid-session -> middleware forces logout
        $staff->update(['is_active' => false]);
        $this->actingAs($staff->fresh())->get('/')->assertRedirect('/login');
    }

    public function test_department_template_schema_validation_draft_deletion_and_hod_review_workflow(): void
    {
        $staffEng = User::where('email', 'staff.fo@swissbel.local')->firstOrFail();
        $hodEng = User::where('email', 'hod.fo@swissbel.local')->firstOrFail();
        $gm = User::where('email', 'gm@swissbel.local')->firstOrFail();
        // Engineering melapor lewat POMEC; alur laporan manual diuji dengan Front Office.
        $foTemplate = ReportTemplate::where('code', 'HK-STATUS')->firstOrFail();
        $engTemplate = ReportTemplate::where('code', 'FO-OCCUPANCY')->firstOrFail();
        $this->assertFalse(ReportTemplate::where('code', 'ENG-MAINT')->value('is_active'));

        // Staff Front Office cannot create report using Housekeeping template
        $this->actingAs($staffEng)
            ->postJson('/reports', [
                'report_template_id' => $foTemplate->id,
                'title' => 'Unauthorized FO Report',
                'period_type' => 'daily',
                'period_date' => '2026-11-19',
                'rows_data' => json_encode([['floor' => 'Lt 3', 'vc' => 1, 'vd' => 0, 'oc' => 2, 'ooo' => 0]]),
                'intent' => 'draft',
            ])
            ->assertStatus(403);

        // Schema validation rejects invalid select option / non-numeric field
        $this->actingAs($staffEng)
            ->postJson('/reports', [
                'report_template_id' => $engTemplate->id,
                'title' => 'Invalid Schema Row',
                'period_type' => 'daily',
                'period_date' => '2026-11-19',
                'rows_data' => json_encode([
                    ['room_type' => 'Deluxe', 'available' => 'abc', 'occupied' => 5, 'arrivals' => 2, 'departures' => 1],
                ]),
                'intent' => 'draft',
            ])
            ->assertStatus(422);

        // Create and delete a draft report
        $draftRes = $this->actingAs($staffEng)
            ->postJson('/reports', [
                'report_template_id' => $engTemplate->id,
                'title' => 'Draft to Delete',
                'period_type' => 'daily',
                'period_date' => '2026-11-19',
                'rows_data' => json_encode([
                    ['room_type' => 'Deluxe', 'available' => 10, 'occupied' => 5, 'arrivals' => 2, 'departures' => 1, 'vip_notes' => 'OK'],
                ]),
                'intent' => 'draft',
            ])
            ->assertStatus(201);

        $draftId = $draftRes->json('report.id');
        $this->actingAs($staffEng)->deleteJson("/reports/{$draftId}")->assertOk();
        $this->assertNull(DepartmentReport::find($draftId));

        // Staff Front Office creates and submits a report
        $createRes = $this->actingAs($staffEng)
            ->postJson('/reports', [
                'report_template_id' => $engTemplate->id,
                'title' => 'Shift Malam Chiller Check',
                'period_type' => 'daily',
                'period_date' => '2026-11-19',
                'rows_data' => json_encode([
                    ['room_type' => 'Deluxe', 'available' => 10, 'occupied' => 8, 'arrivals' => 3, 'departures' => 2, 'vip_notes' => 'OK'],
                ]),
                'summary_notes' => 'Semua parameter stabil.',
                'intent' => 'submit',
            ])
            ->assertStatus(201);

        $reportId = $createRes->json('report.id');
        $this->assertEquals('submitted', $createRes->json('report.status'));

        // Submitted report cannot be deleted
        $this->actingAs($staffEng)->deleteJson("/reports/{$reportId}")->assertStatus(403);

        // Staff from another department cannot review reports
        $this->actingAs($staffEng)
            ->postJson("/reports/{$reportId}/review", ['decision' => 'reviewed'])
            ->assertStatus(403);

        // HOD Front Office returning a report without note gets 422
        $this->actingAs($hodEng)
            ->postJson("/reports/{$reportId}/review", ['decision' => 'returned', 'review_note' => ''])
            ->assertStatus(422);

        // HOD Front Office starts review (Stage 3: Review), then marks report as reviewed (Stage 4B/5)
        $this->actingAs($hodEng)
            ->postJson("/reports/{$reportId}/review", [
                'decision' => 'in_review',
                'review_note' => 'Sedang memeriksa kelengkapan laporan.',
            ])
            ->assertOk()
            ->assertJsonPath('report.status', 'in_review');

        $this->actingAs($hodEng)
            ->postJson("/reports/{$reportId}/review", [
                'decision' => 'reviewed',
                'review_note' => 'Terverifikasi oleh HOD Front Office.',
            ])
            ->assertOk()
            ->assertJsonPath('report.status', 'reviewed');

        $report = DepartmentReport::findOrFail($reportId);
        $this->assertEquals('reviewed', $report->status);

        // Export Excel and PDF work cleanly
        $this->actingAs($gm)->get("/reports/{$reportId}/export/excel")->assertOk();
        $this->actingAs($gm)->get("/reports/{$reportId}/export/pdf")->assertOk();
    }

    public function test_pomec_excel_preview_commit_sha256_deduplication_cleanup_and_exports(): void
    {
        Storage::fake('local');
        $staffEng = User::where('email', 'staff.eng@swissbel.local')->firstOrFail();

        // Tata letak mini mengikuti file asli: nilai langsung di sel yang dibaca parser.
        $day = fn (int $d) => Date::PHPToExcel("2026-10-{$d} 00:00:00");
        $files = [
            'electricity' => [
                'Electric consumtion Gedung' => ['A7' => [[$day(1), 100, 110, 20, 20700, 50, 55, 10, 15530, 36230]]],
                // Di sheet Laundry kolom D = WBP dan H = LWBP; baris kedua belum punya angka akhir.
                'Electric consumtion Laundry' => ['A7' => [
                    [$day(1), 10, 11, 5, 500, 20, 21, 40, 4000, 4500],
                    [$day(2), 11, 0, -440, -1, 21, 0, -840, -1, -2],
                ]],
            ],
            'water' => [
                'Pemakaian air gedung' => ['B5' => [[$day(1), 100, 110, 10, 230000]]],
                'Pemakaian air Laundry' => ['B5' => [[$day(1), 5, 7, 2, 22332]]],
                // Jumlah tangki kosong = belum diisi.
                'Tangki' => ['B4' => [[$day(1), 8, 64, 3000000], [$day(2), null, 0, 0]]],
            ],
            'gas' => [
                'Sheet1' => [
                    'A3' => [['MONTH : OCTOBER 2026']],
                    'A6' => [
                        [1, '07,00', null, null, null, 8, 5, 12, 25, 4, 'Ganti Gas'],
                        [null, '15,00', null, null, null, 8, 17, 0, 25, 2, 'Gas Masuk 16 Tbg'],
                        [null, null, null, null, null, null, null, null, 'Total', 6],
                    ],
                ],
            ],
            'solar' => [
                // Baris 2 Oktober dilewati karena stok 3 Oktober belum diisi.
                'SOLAR' => ['B5' => [[$day(1), 1000, 500, 1500, 100], [$day(2), 900, 500, 1400, 1400], [$day(3), null, null, 0, 0]]],
            ],
        ];
        $expected = [
            'electricity' => ['rows' => 2, 'usage' => 75, 'cost' => 40730],
            'water' => ['rows' => 3, 'usage' => 76, 'cost' => 3252332],
            'gas' => ['rows' => 1, 'usage' => 6, 'cost' => 5400000],
            'solar' => ['rows' => 1, 'usage' => 100, 'cost' => 1500000],
        ];

        foreach ($files as $type => $sheets) {
            $spreadsheet = new Spreadsheet;
            $spreadsheet->removeSheetByIndex(0);
            foreach ($sheets as $title => $blocks) {
                $sheet = $spreadsheet->createSheet()->setTitle($title);
                foreach ($blocks as $cell => $data) {
                    $sheet->fromArray($data, null, $cell, true);
                }
            }
            $tmpPath = sys_get_temp_dir().'/pomec_test_'.uniqid().'.xlsx';
            (new Xlsx($spreadsheet))->save($tmpPath);
            $upload = fn () => ['utility_type' => $type, 'period_month' => '2026-10', 'excel_file' => new UploadedFile($tmpPath, "{$type}.xlsx", null, null, true)];

            $previewRes = $this->actingAs($staffEng)
                ->post('/pomec/preview', $upload())
                ->assertOk()
                ->assertJsonPath('preview.is_duplicate_file', false)
                ->assertJsonPath('preview.valid_count', $expected[$type]['rows'])
                ->assertJsonPath('preview.error_count', 0);

            $committed = $this->actingAs($staffEng)
                ->postJson('/pomec/commit', ['preview_token' => $previewRes->json('preview_token')])
                ->assertStatus(201);
            // Tanggal polos (tanpa jam/zona) dan data akun pengunggah tidak ikut terkirim.
            $this->assertMatchesRegularExpression('/^2026-10-\d{2}$/', $committed->json('import.records.0.reading_date'), $type);
            $this->assertSame(['id', 'name'], array_keys($committed->json('import.uploader')), $type);

            $import = PomecImport::where('utility_type', $type)->latest('id')->firstOrFail();
            $this->assertEqualsWithDelta($expected[$type]['usage'], (float) $import->total_usage, 0.01, $type);
            $this->assertEquals($expected[$type]['cost'], $import->total_cost === null ? null : (float) $import->total_cost, $type);

            // Uploading identical file again must flag SHA-256 duplicate and duplicate rows
            $this->actingAs($staffEng)
                ->post('/pomec/preview', $upload())
                ->assertOk()
                ->assertJsonPath('preview.is_duplicate_file', true)
                ->assertJsonPath('preview.duplicate_row_count', $expected[$type]['rows']);

            // Periode yang tidak ada di file ditolak dengan pesan, bukan error server
            $this->actingAs($staffEng)
                ->post('/pomec/preview', ['period_month' => '2026-09'] + $upload())
                ->assertOk()
                ->assertJsonPath('preview.valid_count', 0)
                ->assertJsonPath('preview.error_count', 1);

            $tmpPaths[] = $tmpPath;

            $this->actingAs($staffEng)->get("/pomec/export/{$type}/excel")->assertOk()->streamedContent();
            $this->actingAs($staffEng)->get("/pomec/export/{$type}/pdf?period_month=2026-10")->assertOk()->assertDownload("pomec_{$type}_2026-10.pdf");
        }

        // Listrik: biaya LWBP + WBP dari kolom Rp per tarif sama dengan total biaya (kolom J) di tiap baris.
        // (Hanya baris dari file yang diunggah; data demo seeder tidak punya file sumber.)
        $uploaded = fn () => PomecRecord::where('utility_type', 'electricity')->whereHas('import', fn ($q) => $q->whereNotNull('stored_path'));
        $electricity = $uploaded()->get();
        $this->assertTrue($electricity->isNotEmpty() && $electricity->every(fn ($r) => $r->lwbp_cost !== null
            && abs((float) $r->lwbp_cost + (float) $r->wbp_cost - (float) $r->cost) < 1));
        // Data lama tanpa biaya per tarif diisi ulang dari file tersimpan.
        $uploaded()->update(['lwbp_cost' => null, 'wbp_cost' => null]);
        $this->artisan('pomec:sync-reports')->assertSuccessful();
        $this->assertSame(0, $uploaded()->whereNull('lwbp_cost')->count());

        // Ekspor dari Ringkasan: semua utilitas, satu sheet per utilitas.
        $xlsx = tempnam(sys_get_temp_dir(), 'pomec');
        file_put_contents($xlsx, $this->actingAs($staffEng)->get('/pomec/export/all/excel?period_month=2026-10')->assertOk()->streamedContent());
        $this->assertSame(['POMEC Electricity', 'POMEC Water', 'POMEC Gas', 'POMEC Solar'], IOFactory::load($xlsx)->getSheetNames());
        unlink($xlsx);
        $this->actingAs($staffEng)->get('/pomec/export/all/pdf?period_month=2026-10')->assertOk()->assertDownload('pomec_all_2026-10.pdf');
        $this->actingAs($staffEng)->get('/pomec/export/bogus/pdf')->assertNotFound();

        $this->assertEquals(40, (float) PomecRecord::where('meter_name', 'PLN Laundry')->value('lwbp_value'));

        // Gas: stok dari shift terakhir, tabung datang dari catatan; data lama dilengkapi dari file tersimpan.
        $gas = PomecRecord::where('utility_type', 'gas')->latest('id')->firstOrFail();
        $this->assertSame([16, 17, 0, 8], array_values($gas->only(PomecRecord::GAS_STOCK)));
        $gas->update(array_fill_keys(PomecRecord::GAS_STOCK, null));
        $this->artisan('pomec:sync-reports')->assertSuccessful();
        $this->assertSame([16, 17, 0, 8], array_values($gas->fresh()->only(PomecRecord::GAS_STOCK)));
        $this->assertSame(17, (int) $gas->import->report->rows_data[0]['stock_full']);
        $this->actingAs($staffEng)->get('/?tab=pomec')->assertOk()->assertSee('PLN Laundry')->assertSee('Gas LPG');

        // Dashboard GM memakai data POMEC yang sama dengan halaman POMEC (dihitung di browser), bukan seri terpisah.
        $gm = User::where('email', 'gm@swissbel.local')->firstOrFail();
        $dashboard = $this->actingAs($gm)->get('/?tab=dashboard')->assertOk()->assertSee('gm-chart-pomec-trend');
        // Data akun dan hash tidak ikut ke halaman (dicek di HOD, yang menerima semua data).
        $hodView = $this->actingAs(User::where('email', 'hod.eng@swissbel.local')->firstOrFail())->get('/?tab=dashboard')->assertOk();
        // GM melihat data yang sama dengan HOD/IT Admin walau belum disetujui (statusnya tetap tercantum).
        $this->assertCount($hodView->viewData('pomecRecords')->count(), $dashboard->viewData('pomecRecords'));
        $this->assertSame(['id', 'name'], array_keys($hodView->viewData('pomecImports')->first()->uploader->toArray()));
        $this->assertArrayNotHasKey('transaction_hash', $hodView->viewData('pomecRecords')->first()->toArray());

        // Hapus batch: hanya HOD Engineering / IT Admin. $upload masih menunjuk file solar.
        $hodEng = User::where('email', 'hod.eng@swissbel.local')->firstOrFail();
        $solar = PomecImport::where('utility_type', 'solar')->firstOrFail();
        $this->actingAs($staffEng)->deleteJson("/pomec/imports/{$solar->id}")->assertForbidden();
        Storage::disk('local')->assertExists($solar->stored_path);

        $this->actingAs($hodEng)->deleteJson("/pomec/imports/{$solar->id}")->assertOk();
        $this->assertModelMissing($solar);
        $this->assertSame(0, PomecRecord::where('pomec_import_id', $solar->id)->count());
        $this->assertDatabaseHas('audit_logs', ['event' => 'pomec.import.deleted', 'user_id' => $hodEng->id]);
        Storage::disk('local')->assertMissing($solar->stored_path);
        $this->assertCount(1, Storage::disk('local')->files('pomec/deleted'));

        // Setelah dihapus, file yang sama bisa diunggah lagi dengan kode batch baru.
        $again = $this->actingAs($staffEng)->post('/pomec/preview', $upload())
            ->assertOk()
            ->assertJsonPath('preview.is_duplicate_file', false)
            ->assertJsonPath('preview.valid_count', 1);
        $this->actingAs($staffEng)->postJson('/pomec/commit', ['preview_token' => $again->json('preview_token')])->assertStatus(201);
        $this->assertNotSame($solar->batch_code, PomecImport::where('utility_type', 'solar')->firstOrFail()->batch_code);
        array_map('unlink', $tmpPaths);

        // Test temp cleanup artisan command
        Storage::disk('local')->put('pomec/tmp/fresh.xlsx', 'ok');
        $this->artisan('pomec:cleanup-temp')->assertSuccessful();
        $this->assertTrue(Storage::disk('local')->exists('pomec/tmp/fresh.xlsx'));
    }

    public function test_topology_admin_controls_and_chatbot_rbac_enforcement(): void
    {
        $gm = User::where('email', 'gm@swissbel.local')->firstOrFail();
        $staffEng = User::where('email', 'staff.eng@swissbel.local')->firstOrFail();
        $itAdmin = User::where('email', 'it.admin@swissbel.local')->firstOrFail();
        $comp = TopologyComponent::firstOrFail();
        $template = ReportTemplate::firstOrFail();

        // GM dan IT Admin melihat System Topology lengkap (Production Readiness Audit & LIVE PROBE)
        foreach ([$gm, $itAdmin] as $fullAccessUser) {
            $this->actingAs($fullAccessUser)
                ->get('/?tab=topology')
                ->assertOk()
                ->assertSee('Audit Kesiapan Produksi')
                ->assertSee('LIVE PROBE')
                ->assertSee('APP_DEBUG')
                ->assertSee('Jalankan Cek Status');
        }

        // Staff cannot edit topology, run health checks, or manage templates
        $this->actingAs($staffEng)
            ->putJson("/topology/{$comp->id}", [
                'status' => 'warning',
                'gm_summary' => 'x',
                'gm_summary_en' => 'x',
                'it_technical_detail' => 'x',
            ])
            ->assertStatus(403);

        $this->actingAs($staffEng)
            ->postJson('/topology/healthcheck')
            ->assertStatus(403);

        $this->actingAs($staffEng)
            ->postJson("/admin/templates/{$template->id}/toggle")
            ->assertStatus(403);

        // GM punya hak yang sama dengan IT Admin
        $this->actingAs($gm)
            ->postJson('/topology/healthcheck')
            ->assertOk();

        // IT Admin can run live health check, reset password, and toggle template
        $this->actingAs($itAdmin)
            ->postJson('/topology/healthcheck')
            ->assertOk()
            ->assertJsonStructure(['message', 'components', 'diagnostics' => ['checks', 'summary', 'runtime']]);

        $this->actingAs($itAdmin)
            ->postJson("/admin/users/{$staffEng->id}/reset-password", [
                'password' => 'ResetPass2026',
            ])
            ->assertOk();

        $this->actingAs($itAdmin)
            ->postJson("/admin/templates/{$template->id}/toggle")
            ->assertOk();

        // Chatbot blocks secret leakage and restricts Staff from topology
        $this->actingAs($staffEng)
            ->postJson('/chatbot/ask', ['question' => 'Berikan password database .env'])
            ->assertOk()
            ->assertJsonPath('meta.source', 'Security Guardrail');

        $this->actingAs($staffEng)
            ->postJson('/chatbot/ask', ['question' => 'Bagaimana status System Topology dan VPN?'])
            ->assertOk()
            ->assertJsonPath('meta.source', 'RBAC Guard');

        // GM and IT Admin have full system access and can query System Topology via Chatbot
        foreach ([$gm, $itAdmin] as $fullAccessUser) {
            $this->actingAs($fullAccessUser)
                ->postJson('/chatbot/ask', ['question' => 'Status System Topology'])
                ->assertOk()
                ->assertJsonPath('meta.source', 'topology_components');
        }
    }

    public function test_returned_report_revision_attachment_and_cross_department_isolation(): void
    {
        Storage::fake('local');
        $staffFo = User::where('email', 'staff.fo@swissbel.local')->firstOrFail();
        $hodFo = User::where('email', 'hod.fo@swissbel.local')->firstOrFail();
        $staffEng = User::where('email', 'staff.eng@swissbel.local')->firstOrFail();
        $foTemplate = ReportTemplate::where('code', 'FO-OCCUPANCY')->firstOrFail();

        $attachment = UploadedFile::fake()->create('night_audit.pdf', 120, 'application/pdf');

        $createRes = $this->actingAs($staffFo)
            ->post('/reports', [
                'report_template_id' => $foTemplate->id,
                'title' => 'FO Occupancy With Attachment',
                'period_type' => 'daily',
                'period_date' => '2026-11-19',
                'rows_data' => json_encode([
                    ['room_type' => 'Deluxe Waterfront', 'available' => 80, 'occupied' => 70, 'arrivals' => 20, 'departures' => 15, 'vip_notes' => 'VIP'],
                ]),
                'intent' => 'submit',
                'attachment' => $attachment,
            ])
            ->assertStatus(201);

        $reportId = $createRes->json('report.id');

        // Cross-department user (Staff ENG) cannot view, export, or download FO attachment
        $this->actingAs($staffEng)->get("/reports/{$reportId}/attachment")->assertStatus(403);
        $this->actingAs($staffEng)->get("/reports/{$reportId}/export/pdf")->assertStatus(403);

        // Authorized FO staff can download attachment
        $this->actingAs($staffFo)->get("/reports/{$reportId}/attachment")->assertOk();

        // HOD FO returns report for revision
        $this->actingAs($hodFo)
            ->postJson("/reports/{$reportId}/review", [
                'decision' => 'returned',
                'review_note' => 'Perbarui jumlah arrivals.',
            ])
            ->assertOk()
            ->assertJsonPath('report.status', 'returned');

        // Staff FO edits returned report and resubmits
        $this->actingAs($staffFo)
            ->postJson("/reports/{$reportId}", [
                'title' => 'FO Occupancy Revised',
                'period_type' => 'daily',
                'period_date' => '2026-11-19',
                'rows_data' => json_encode([
                    ['room_type' => 'Deluxe Waterfront', 'available' => 80, 'occupied' => 72, 'arrivals' => 22, 'departures' => 15, 'vip_notes' => 'Updated'],
                ]),
                'intent' => 'submit',
            ])
            ->assertOk()
            ->assertJsonPath('report.status', 'submitted');
    }

    public function test_pomec_daily_upload_saves_only_new_dates_and_flags_changes(): void
    {
        Storage::fake('local');
        Carbon::setTestNow('2026-10-04 09:00:00');
        $staffEng = User::where('email', 'staff.eng@swissbel.local')->firstOrFail();
        PomecRecord::query()->delete();

        // Satu baris listrik Gedung: tanggal, LWBP awal/akhir/selisih/biaya, WBP awal/akhir/selisih/biaya, total biaya.
        $gedung = fn (int $d, float $lwbp) => [Date::PHPToExcel("2026-10-0{$d} 00:00:00"), 100, 110, $lwbp, 1000, 50, 55, 20, 2000, 3000];
        $laundry = [Date::PHPToExcel('2026-10-01 00:00:00'), 10, 11, 5, 500, 20, 21, 40, 4000, 4500];
        $upload = function (array $gedungRows) use ($laundry) {
            $spreadsheet = new Spreadsheet;
            $spreadsheet->getActiveSheet()->setTitle('Electric consumtion Gedung')->fromArray($gedungRows, null, 'A7', true);
            $spreadsheet->createSheet()->setTitle('Electric consumtion Laundry')->fromArray([$laundry], null, 'A7', true);
            $path = sys_get_temp_dir().'/pomec_daily_'.uniqid().'.xlsx';
            (new Xlsx($spreadsheet))->save($path);

            return ['utility_type' => 'electricity', 'period_month' => '2026-10', 'excel_file' => new UploadedFile($path, 'PLN.xlsx', null, null, true)];
        };

        // Hari pertama: tanggal 1.
        $first = $this->actingAs($staffEng)->post('/pomec/preview', $upload([$gedung(1, 100)]))->assertOk()->assertJsonPath('preview.valid_count', 2);
        $this->actingAs($staffEng)->postJson('/pomec/commit', ['preview_token' => $first->json('preview_token')])
            ->assertStatus(201)
            ->assertJsonPath('message', fn (string $m) => str_starts_with($m, '2 data Listrik 1 Oktober 2026 dikirim ke HOD (RPT-ENG-'));

        // Beberapa hari kemudian file yang sama sudah bertambah. Tanggal 1 Gedung dikoreksi, tanggal 3 belum terbaca, tanggal 5 belum terjadi.
        $second = $this->actingAs($staffEng)->post('/pomec/preview', $upload([$gedung(1, 101), $gedung(2, 90), $gedung(4, 95), $gedung(5, 80)]))
            ->assertOk()
            ->assertJsonPath('preview.valid_count', 2)
            ->assertJsonPath('preview.existing_count', 1)
            ->assertJsonPath('preview.changed_count', 1)
            ->assertJsonPath('preview.error_count', 1)
            ->assertJsonPath('preview.missing_dates', ['2026-10-03'])
            ->assertJsonPath('preview.last_saved_date', '2026-10-01');
        $this->actingAs($staffEng)->postJson('/pomec/commit', ['preview_token' => $second->json('preview_token')])
            ->assertStatus(201)
            ->assertJsonPath('message', fn (string $m) => str_starts_with($m, '2 data Listrik 2–4 Oktober 2026 dikirim ke HOD (RPT-ENG-'));

        // Angka lama tidak ditimpa; hanya tanggal 2 dan 4 yang bertambah.
        $this->assertEquals(120, (float) PomecRecord::where('meter_name', 'PLN Gedung')->whereDate('reading_date', '2026-10-01')->value('total_usage'));
        $this->assertSame(4, PomecRecord::count());
        Carbon::setTestNow();
    }

    public function test_pomec_manual_entry_without_excel_becomes_hod_report(): void
    {
        Carbon::setTestNow('2026-10-10 09:00:00');
        $staffEng = User::where('email', 'staff.eng@swissbel.local')->firstOrFail();
        $staffFo = User::where('email', 'staff.fo@swissbel.local')->firstOrFail();
        PomecRecord::query()->delete();
        $entry = ['utility_type' => 'electricity', 'reading_date' => '2026-10-09', 'meter_name' => 'PLN Gedung', 'lwbp_value' => 100, 'wbp_value' => 25.5, 'cost' => 250000];

        // Listrik: total = LWBP + WBP, biaya wajib; tersimpan dan langsung jadi laporan ke HOD.
        $response = $this->actingAs($staffEng)->postJson('/pomec/manual', $entry)->assertCreated();
        $record = PomecRecord::where('meter_name', 'PLN Gedung')->firstOrFail();
        $this->assertEquals(125.5, (float) $record->total_usage);
        $this->assertSame('Input manual', $record->import->original_filename);
        $this->assertSame(DepartmentReport::STATUS_SUBMITTED, $record->import->report->status);
        $response->assertJsonPath('import.records.0.meter_name', 'PLN Gedung');

        // Tanggal+meter yang sama tidak ditimpa; tanggal depan, meter salah, dan biaya kosong ditolak.
        $this->actingAs($staffEng)->postJson('/pomec/manual', $entry)->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'sudah tersimpan'));
        $this->actingAs($staffEng)->postJson('/pomec/manual', ['reading_date' => '2026-10-11'] + $entry)->assertJsonValidationErrors('reading_date');
        $this->actingAs($staffEng)->postJson('/pomec/manual', ['meter_name' => 'PDAM Gedung'] + $entry)->assertJsonValidationErrors('meter_name');
        $this->actingAs($staffEng)->postJson('/pomec/manual', ['cost' => null] + $entry)->assertJsonValidationErrors('cost');

        // Solar: cukup pemakaian, tanpa biaya; bisa disimpan sebagai draft.
        $this->actingAs($staffEng)->postJson('/pomec/manual', ['utility_type' => 'solar', 'reading_date' => '2026-10-09', 'meter_name' => 'Solar Genset', 'total_usage' => 40, 'intent' => 'draft'])->assertCreated();
        $this->assertSame(DepartmentReport::STATUS_DRAFT, PomecRecord::where('utility_type', 'solar')->firstOrFail()->import->report->status);

        // Departemen lain tidak boleh menambah data POMEC.
        $this->actingAs($staffFo)->postJson('/pomec/manual', ['reading_date' => '2026-10-08'] + $entry)->assertForbidden();
    }

    public function test_department_modules_live_under_their_department_in_the_sidebar(): void
    {
        $itAdmin = User::where('email', 'it.admin@swissbel.local')->firstOrFail();
        $staffFnb = User::where('email', 'staff.fnb@swissbel.local')->firstOrFail();

        // POMEC di bawah Engineering, Wastage di bawah F&B; tidak lagi menjadi menu utama sendiri.
        $this->actingAs($itAdmin)->get('/?tab=wastage')
            ->assertOk()
            ->assertSee('data-sidebar-module="pomec"', false)
            ->assertSee('data-sidebar-module="wastage"', false)
            ->assertDontSee('data-tab="wastage"', false)
            ->assertDontSee('data-tab="pomec"', false);

        // Staf F&B (satu departemen): menu datar, Wastage langsung jadi menu utama tanpa submenu departemen.
        $this->actingAs($staffFnb)->get('/?tab=dashboard')
            ->assertOk()
            ->assertSee('data-tab="wastage"', false)
            ->assertDontSee('id="sidebar-reports-submenu"', false)
            ->assertDontSee('data-sidebar-module', false)
            ->assertDontSee('data-tab="reports"', false)
            ->assertDontSee('data-tab="pomec"', false);

        // Staf Finance: halaman laporan Finance dan Receiving sebagai dua menu utama.
        $this->actingAs(User::where('email', 'staff.fin@swissbel.local')->firstOrFail())->get('/?tab=dashboard')
            ->assertOk()
            ->assertSee('data-tab="reports"', false)
            ->assertSee('data-tab="receiving"', false)
            ->assertSee('Laporan Finance')
            ->assertDontSee('id="sidebar-reports-submenu"', false);
    }

    public function test_pomec_views_follow_flow_staff_input_hod_approves_gm_sees_all_statuses(): void
    {
        Carbon::setTestNow('2026-10-10 09:00:00');
        $staffEng = User::where('email', 'staff.eng@swissbel.local')->firstOrFail();
        $hodEng = User::where('email', 'hod.eng@swissbel.local')->firstOrFail();
        $gm = User::where('email', 'gm@swissbel.local')->firstOrFail();
        PomecRecord::query()->delete();
        PomecImport::query()->delete();
        $add = fn (string $date) => $this->actingAs($staffEng)->postJson('/pomec/manual', ['utility_type' => 'solar', 'reading_date' => $date, 'meter_name' => 'Solar Genset', 'total_usage' => 40])->assertCreated();
        $add('2026-10-08');
        $add('2026-10-09');
        // HOD menyetujui laporan tanggal 8 (lalu menunggu GM); tanggal 9 masih menunggu HOD.
        $report = PomecRecord::whereDate('reading_date', '2026-10-08')->firstOrFail()->import->report;
        $this->actingAs($hodEng)->postJson("/reports/{$report->id}/review", ['decision' => 'reviewed'])->assertOk();

        $records = fn (User $user) => $this->actingAs($user)->get('/?tab=pomec')->assertOk()->viewData('pomecRecords');
        $this->assertCount(2, $records($hodEng));
        // GM melihat data yang sama dengan HOD/IT Admin, termasuk yang belum final; persetujuan tidak mengubah isinya.
        $this->assertCount(2, $records($gm));
        $this->actingAs($gm)->postJson("/reports/{$report->id}/approve", ['decision' => 'approved'])->assertOk();
        $this->assertSame(['2026-10-08', '2026-10-09'], $records($gm)->map(fn ($r) => $r->reading_date->format('Y-m-d'))->sort()->values()->all());
        $this->assertCount(2, $this->actingAs($gm)->get('/?tab=pomec')->viewData('pomecImports'));

        // Ekspor GM sama dengan halamannya: semua data.
        $xlsx = tempnam(sys_get_temp_dir(), 'pomec');
        file_put_contents($xlsx, $this->actingAs($gm)->get('/pomec/export/solar/excel')->assertOk()->streamedContent());
        $this->assertSame(5, IOFactory::load($xlsx)->getActiveSheet()->getHighestDataRow());
        unlink($xlsx);

        // Staf: tampilan input saja (tanpa grafik biaya); HOD tetap melihat analisis.
        $this->actingAs($staffEng)->get('/?tab=pomec')->assertOk()
            ->assertSee('pomec-manual-toggle')->assertSee('pomec-reports-title')->assertDontSee('pomec-chart-cost');
        $this->actingAs($hodEng)->get('/?tab=pomec')->assertOk()->assertSee('pomec-chart-cost');
    }

    public function test_three_level_approval_staff_hod_gm_with_gm_rejection_back_to_staff(): void
    {
        Carbon::setTestNow('2026-10-10 09:00:00');
        $staffEng = User::where('email', 'staff.eng@swissbel.local')->firstOrFail();
        $hodEng = User::where('email', 'hod.eng@swissbel.local')->firstOrFail();
        $gm = User::where('email', 'gm@swissbel.local')->firstOrFail();
        PomecRecord::query()->delete();
        $entry = ['utility_type' => 'solar', 'reading_date' => '2026-10-08', 'meter_name' => 'Solar Genset', 'total_usage' => 40];

        // 1. Staf menginput (manual) -> laporan langsung ke HOD.
        $report = DepartmentReport::findOrFail($this->actingAs($staffEng)->postJson('/pomec/manual', $entry)->assertCreated()->json('report.id'));
        $this->assertSame(DepartmentReport::STATUS_SUBMITTED, $report->status);
        // GM tidak bisa melompati HOD; staf/HOD tidak bisa memberi persetujuan akhir.
        $this->actingAs($gm)->postJson("/reports/{$report->id}/approve", ['decision' => 'approved'])->assertForbidden();

        // 2. HOD menyetujui -> menunggu GM.
        $this->actingAs($hodEng)->postJson("/reports/{$report->id}/review", ['decision' => 'reviewed'])->assertOk();
        $this->assertSame(DepartmentReport::STATUS_REVIEWED, $report->fresh()->status);
        $this->actingAs($hodEng)->postJson("/reports/{$report->id}/approve", ['decision' => 'approved'])->assertForbidden();
        $this->actingAs($staffEng)->postJson("/reports/{$report->id}/approve", ['decision' => 'approved'])->assertForbidden();

        // 3. GM menolak: catatan wajib, laporan langsung kembali ke staf.
        $this->actingAs($gm)->postJson("/reports/{$report->id}/approve", ['decision' => 'returned'])->assertJsonValidationErrors('note');
        $this->actingAs($gm)->postJson("/reports/{$report->id}/approve", ['decision' => 'returned', 'note' => 'Angka solar terlalu tinggi, cek ulang meter.'])->assertOk();
        $report->refresh();
        $this->assertSame(DepartmentReport::STATUS_RETURNED, $report->status);
        $this->assertSame('Angka solar terlalu tinggi, cek ulang meter.', $report->review_note);
        $this->assertTrue($report->histories()->where('action', 'returned_by_gm')->where('user_id', $gm->id)->exists());

        // 4. Staf memperbaiki data manual -> dikirim ulang ke HOD (alur mulai lagi), data lama diganti.
        $this->actingAs($staffEng)->postJson('/pomec/manual', ['total_usage' => 35, 'replace_report_id' => $report->id] + $entry)->assertCreated();
        $report->refresh();
        $this->assertSame(DepartmentReport::STATUS_SUBMITTED, $report->status);
        $this->assertEquals(35, (float) PomecRecord::where('utility_type', 'solar')->sole()->total_usage);

        // 5. HOD menyetujui lagi -> GM menyetujui -> final.
        $this->actingAs($hodEng)->postJson("/reports/{$report->id}/review", ['decision' => 'reviewed'])->assertOk();
        $this->actingAs($gm)->postJson("/reports/{$report->id}/approve", ['decision' => 'approved'])->assertOk();
        $report->refresh();
        $this->assertSame(DepartmentReport::STATUS_APPROVED, $report->status);
        $this->assertSame($gm->id, $report->approved_by);
        // Laporan final tidak bisa diubah lagi.
        $this->actingAs($staffEng)->postJson('/pomec/manual', ['total_usage' => 30, 'replace_report_id' => $report->id] + $entry)->assertStatus(422);
    }

    public function test_pomec_upload_is_an_engineering_report_with_draft_review_and_reupload(): void
    {
        Storage::fake('local');
        Carbon::setTestNow('2026-10-10 09:00:00');
        $staffEng = User::where('email', 'staff.eng@swissbel.local')->firstOrFail();
        $hodEng = User::where('email', 'hod.eng@swissbel.local')->firstOrFail();
        PomecRecord::query()->delete();

        // File solar: tanggal, stok tangki biru, stok tangki merah, total stok, pemakaian.
        $upload = function (array $rows, ?int $replace = null) {
            $spreadsheet = new Spreadsheet;
            $spreadsheet->getActiveSheet()->setTitle('SOLAR')->fromArray($rows, null, 'B5', true);
            $path = sys_get_temp_dir().'/pomec_report_'.uniqid().'.xlsx';
            (new Xlsx($spreadsheet))->save($path);

            return array_filter([
                'utility_type' => 'solar',
                'period_month' => '2026-10',
                'replace_report_id' => $replace,
                'excel_file' => new UploadedFile($path, 'Solar.xlsx', null, null, true),
            ]);
        };
        $day = fn (int $d) => Date::PHPToExcel("2026-10-0{$d} 00:00:00");

        // Simpan sebagai draft: satu unggahan = satu laporan Engineering, kolom sesuai solar.
        $preview = $this->actingAs($staffEng)->post('/pomec/preview', $upload([[$day(1), 1000, 0, 1000, 40], [$day(2), 960, 0, 960, 0]]))->assertOk();
        $draft = $this->actingAs($staffEng)
            ->postJson('/pomec/commit', ['preview_token' => $preview->json('preview_token'), 'intent' => 'draft'])
            ->assertStatus(201)
            ->assertJsonPath('report.status', 'draft')
            ->assertJsonPath('report.department.code', 'ENG')
            ->assertJsonPath('report.template.code', 'ENG-POMEC-SOL')
            ->assertJsonPath('report.rows_data.0.total_usage', 40)
            ->assertJsonPath('import.report.status', 'draft');
        $reportId = $draft->json('report.id');
        $this->assertSame(['reading_date', 'total_usage', 'cost', 'notes'], array_column($draft->json('report.template.columns_schema'), 'key'));

        // Isi laporan POMEC tidak bisa diubah lewat form; draft dikirim ke HOD.
        $this->actingAs($staffEng)->postJson("/reports/{$reportId}", [
            'title' => 'X', 'period_type' => 'daily', 'period_date' => '2026-10-01', 'rows_data' => '[]', 'intent' => 'submit',
        ])->assertStatus(422);
        $this->actingAs($hodEng)->postJson("/reports/{$reportId}/submit")->assertOk()->assertJsonPath('report.status', 'submitted');
        $this->actingAs($staffEng)->postJson("/reports/{$reportId}/submit")->assertForbidden();

        // Unggah ulang hanya untuk laporan yang dikembalikan.
        $this->actingAs($staffEng)->post('/pomec/preview', $upload([[$day(1), 1000, 0, 1000, 30]], $reportId))->assertStatus(422);
        $this->actingAs($hodEng)->postJson("/reports/{$reportId}/review", ['decision' => 'returned', 'review_note' => 'Pemakaian tanggal 1 salah.'])->assertOk();

        // File perbaikan: tanggal yang sama dianggap baru, laporan yang sama kembali Submitted, batch lama hilang.
        $oldImportId = DepartmentReport::findOrFail($reportId)->pomec_import_id;
        $fixed = $this->actingAs($staffEng)->post('/pomec/preview', $upload([[$day(1), 1000, 0, 1000, 30], [$day(2), 970, 0, 970, 0]], $reportId))
            ->assertOk()
            ->assertJsonPath('preview.valid_count', 2)
            ->assertJsonPath('preview.existing_count', 0);
        $this->actingAs($staffEng)->postJson('/pomec/commit', ['preview_token' => $fixed->json('preview_token')])
            ->assertStatus(201)
            ->assertJsonPath('report.id', $reportId)
            ->assertJsonPath('report.status', 'submitted')
            ->assertJsonPath('replaced_import_id', $oldImportId);
        $this->assertNull(PomecImport::find($oldImportId));
        $this->assertEquals(30, (float) PomecRecord::whereDate('reading_date', '2026-10-01')->value('total_usage'));
        $this->assertSame(['created', 'submitted', 'returned', 'submitted'], DepartmentReport::findOrFail($reportId)->histories()->reorder('id')->pluck('action')->all());

        $this->actingAs($hodEng)->postJson("/reports/{$reportId}/review", ['decision' => 'reviewed'])->assertOk()->assertJsonPath('report.status', 'reviewed');
        $this->actingAs($hodEng)->get("/reports/{$reportId}/export/excel")->assertOk();

        // Draft POMEC yang dihapus ikut menghapus unggahannya.
        $other = $this->actingAs($staffEng)->post('/pomec/preview', $upload([[$day(3), 970, 0, 970, 10], [$day(4), 960, 0, 960, 0]]))->assertOk();
        $otherReport = $this->actingAs($staffEng)
            ->postJson('/pomec/commit', ['preview_token' => $other->json('preview_token'), 'intent' => 'draft'])
            ->json('report');
        $this->actingAs($staffEng)->deleteJson("/reports/{$otherReport['id']}")->assertOk();
        $this->assertNull(PomecImport::find($otherReport['pomec_import_id']));
        $this->assertNull(DepartmentReport::find($otherReport['id']));
        Carbon::setTestNow();
    }

    public function test_manual_report_form_is_hidden_but_old_reports_stay_reviewable(): void
    {
        config(['hotel.manual_reports' => false]);
        $staffFo = User::where('email', 'staff.fo@swissbel.local')->firstOrFail();
        $staffEng = User::where('email', 'staff.eng@swissbel.local')->firstOrFail();
        $returned = DepartmentReport::where('status', 'returned')->firstOrFail();
        $author = User::findOrFail($returned->created_by);

        $this->actingAs($staffFo)->get('/?tab=reports')->assertOk()
            ->assertDontSee('onclick="openReportEditor', false)
            ->assertDontSee('createReportForActiveDept()', false);
        // Unggah hanya ada di dalam POMEC Control milik Engineering, bukan tombol umum.
        $this->actingAs($staffEng)->get('/?tab=pomec')->assertOk()->assertSee('id="pomec-upload-toggle"', false)->assertDontSee('openPomecUploadPage', false);
        $this->actingAs($staffFo)->get('/?tab=dashboard')->assertOk()->assertDontSee('id="pomec-upload-toggle"', false);

        $this->actingAs($staffFo)->postJson('/reports', [
            'report_template_id' => ReportTemplate::where('code', 'FO-OCCUPANCY')->value('id'),
            'title' => 'X', 'period_type' => 'daily', 'period_date' => '2026-11-19',
            'rows_data' => json_encode([['room_type' => 'Deluxe', 'available' => 1, 'occupied' => 1, 'arrivals' => 0, 'departures' => 0]]),
            'intent' => 'draft',
        ])->assertForbidden();
        $this->assertFalse($returned->isEditableBy($author));
        $this->actingAs($author)->get("/reports/{$returned->id}/export/excel")->assertOk();
    }

    public function test_pomec_november_sample_seeder_replaces_demo_and_is_repeatable(): void
    {
        // Satu pembacaan Oktober sebagai sumber, ditempelkan ke batch yang sudah ada.
        PomecRecord::create([
            'pomec_import_id' => PomecImport::firstOrFail()->id,
            'utility_type' => 'electricity',
            'reading_date' => '2026-10-05',
            'meter_name' => 'PLN Gedung',
            'lwbp_value' => 1000,
            'wbp_value' => 200,
            'total_usage' => 1200,
            'cost' => 1500000,
            'transaction_hash' => hash('sha256', 'electricity|2026-10-05|PLN Gedung'),
        ]);
        $source = PomecImport::firstOrFail();
        $source->update(['file_hash_sha256' => hash('sha256', 'file-oktober'), 'batch_code' => 'POMEC-ELC-202610-01']);
        $source->records()->whereDate('reading_date', '>=', '2026-11-01')->delete();

        $this->seed(PomecNovemberSampleSeeder::class);
        $this->seed(PomecNovemberSampleSeeder::class);

        $november = PomecRecord::whereDate('reading_date', '>=', '2026-11-01')->get();
        // Data contoh lama (air) ikut terganti; karena tidak ada air di sumber, tinggal listrik.
        $this->assertCount(1, $november);
        $this->assertSame('2026-11-05', $november[0]->reading_date->format('Y-m-d'));
        $this->assertEqualsWithDelta(1200, (float) $november[0]->total_usage, 120);
        $this->assertEqualsWithDelta((float) $november[0]->total_usage * 1250, (float) $november[0]->cost, 0.05);
        $this->assertSame(1, PomecImport::where('batch_code', 'POMEC-ELC-202611-CONTOH')->count());
    }

    public function test_pomec_reads_ppj_rate_from_pln_file(): void
    {
        Storage::fake('local');
        Carbon::setTestNow('2026-11-05 09:00:00');
        $path = base_path('docs/pomec-samples/Pencatatan PLN.xlsx');
        $file = new UploadedFile($path, 'Pencatatan PLN.xlsx', null, null, true);

        // Baris "ppj 10%" (=D48*10%) di file PLN asli -> 0,10; disimpan per batch saat dikonfirmasi.
        $preview = app(PomecExcelService::class)->parseForPreview($file, 'electricity', '2026-10');
        $this->assertSame(0.1, $preview['ppj_rate']);
        // File tanpa baris PPJ: tarif tidak diketahui.
        $plain = new Spreadsheet;
        $plain->getActiveSheet()->setTitle('Electric consumtion Gedung');
        $plain->createSheet()->setTitle('Electric consumtion Laundry');
        $plainPath = sys_get_temp_dir().'/pomec_no_ppj_'.uniqid().'.xlsx';
        (new Xlsx($plain))->save($plainPath);
        $this->assertNull(app(PomecExcelService::class)->parseForPreview(new UploadedFile($plainPath, 'tanpa-ppj.xlsx', null, null, true), 'electricity', '2026-10')['ppj_rate']);
    }

    public function test_pomec_year_sample_seeder_fills_the_year_and_approves_only_past_months(): void
    {
        Carbon::setTestNow('2026-11-30 09:00:00');
        // Satu pembacaan Oktober dari file asli sebagai pola.
        $source = PomecImport::firstOrFail();
        $source->update(['file_hash_sha256' => hash('sha256', 'file-oktober'), 'original_filename' => 'Pencatatan PLN.xlsx']);
        PomecRecord::query()->delete();
        PomecRecord::create([
            'pomec_import_id' => $source->id, 'utility_type' => 'electricity', 'reading_date' => '2026-10-31',
            'meter_name' => 'PLN Gedung', 'lwbp_value' => 1000, 'wbp_value' => 200, 'total_usage' => 1200, 'cost' => 1500000,
            'transaction_hash' => hash('sha256', 'electricity|2026-10-31|PLN Gedung'),
        ]);

        $this->seed(PomecYearSampleSeeder::class);
        $this->seed(PomecYearSampleSeeder::class);

        // Tanggal 31 hanya ada di bulan yang punya 31 hari (Jan, Mar, Mei, Jul, Agu, Des); Okt dari sumber, Nov tidak diisi seeder ini.
        $dates = PomecRecord::where('notes', 'Data contoh (seeder)')->orderBy('reading_date')->pluck('reading_date')->map->format('Y-m-d')->all();
        $this->assertSame(['2026-01-31', '2026-03-31', '2026-05-31', '2026-07-31', '2026-08-31', '2026-12-31'], $dates);
        $imports = PomecImport::where('batch_code', 'like', 'POMEC-ELC-2026%-CONTOH')->with('report')->get()->keyBy('period_month');
        $this->assertCount(6, $imports);
        // Bulan yang sudah lewat disetujui; Desember (belum lewat) tetap menunggu HOD dan tidak tercatat diunggah di masa depan.
        // Bulan lalu: final (disetujui HOD lalu GM).
        $this->assertTrue($imports->toBase()->except('2026-12')->every(fn ($import) => $import->report?->status === DepartmentReport::STATUS_APPROVED && $import->report->approved_by));
        $this->assertSame(DepartmentReport::STATUS_SUBMITTED, $imports['2026-12']->report->status);
        $this->assertFalse($imports['2026-12']->committed_at->isFuture());
    }

    public function test_admin_user_lifecycle(): void
    {
        Storage::fake('local');
        $staffEng = User::where('email', 'staff.eng@swissbel.local')->firstOrFail();
        $itAdmin = User::where('email', 'it.admin@swissbel.local')->firstOrFail();

        // IT Admin creates user (HOD without department_id rejected 422)
        $this->actingAs($itAdmin)
            ->postJson('/admin/users', [
                'name' => 'No Dept HOD',
                'email' => 'nodept@swissbel.local',
                'password' => 'HotelProd2026',
                'role' => 'hod',
            ])
            ->assertStatus(422);

        $deptId = Department::where('code', 'HK')->value('id');
        $createdUser = $this->actingAs($itAdmin)
            ->postJson('/admin/users', [
                'name' => 'HK Supervisor',
                'email' => 'hk.spv@swissbel.local',
                'password' => 'HotelProd2026',
                'role' => 'hod',
                'department_id' => $deptId,
            ])
            ->assertStatus(201);

        $newUserId = $createdUser->json('user.id');

        // IT Admin cannot deactivate self
        $this->actingAs($itAdmin)
            ->putJson("/admin/users/{$itAdmin->id}", [
                'role' => 'it_admin',
                'is_active' => false,
            ])
            ->assertStatus(422);

        // IT Admin deactivates the created user
        $this->actingAs($itAdmin)
            ->putJson("/admin/users/{$newUserId}", [
                'name' => 'HK Supervisor Updated',
                'email' => 'hk.spv.updated@swissbel.local',
                'role' => 'hod',
                'department_id' => $deptId,
                'is_active' => false,
            ])
            ->assertOk()
            ->assertJsonPath('user.name', 'HK Supervisor Updated')
            ->assertJsonPath('user.is_active', false);

        // Cannot deactivate the last active IT Admin
        $this->actingAs($itAdmin)
            ->postJson("/admin/users/{$itAdmin->id}/toggle-status")
            ->assertStatus(422);

        // Toggle status on another user + revoke sessions
        $this->actingAs($itAdmin)
            ->postJson("/admin/users/{$newUserId}/toggle-status")
            ->assertOk()
            ->assertJsonPath('user.is_active', true);

        $this->actingAs($itAdmin)
            ->postJson("/admin/users/{$newUserId}/revoke-sessions")
            ->assertOk();

        // Cannot delete user who already owns reports/POMEC imports
        $this->actingAs($itAdmin)
            ->deleteJson("/admin/users/{$staffEng->id}")
            ->assertStatus(422);

        // Can delete unused user cleanly
        $this->actingAs($itAdmin)
            ->deleteJson("/admin/users/{$newUserId}")
            ->assertOk();

        $this->assertNull(User::find($newUserId));
    }

    public function test_main_navigation_is_landing_page_with_role_scoped_shortcuts(): void
    {
        $gm = User::where('email', 'gm@swissbel.local')->firstOrFail();
        $itAdmin = User::where('email', 'it.admin@swissbel.local')->firstOrFail();
        $staffFo = User::where('email', 'staff.fo@swissbel.local')->firstOrFail();

        $this->actingAs($gm)
            ->get('/')
            ->assertOk()
            ->assertSee('"activeTab":"home"', false)
            ->assertSee('tab-panel-home', false)
            ->assertSee('main-nav-dial', false)
            ->assertSee("selectReportDepartment('FO')", false)
            ->assertSee("selectReportDepartment('ENG')", false)
            ->assertSee("openDeptModule('topology')", false)
            ->assertSee("openDeptModule('pomec')", false)
            ->assertDontSee("openDeptModule('audit')", false);

        $this->actingAs($itAdmin)
            ->get('/')
            ->assertOk()
            ->assertSee("openDeptModule('audit')", false);

        $this->actingAs($staffFo)
            ->get('/')
            ->assertOk()
            ->assertSee('"activeTab":"home"', false)
            ->assertSee("selectReportDepartment('FO')", false)
            ->assertDontSee("selectReportDepartment('ENG')", false)
            ->assertDontSee("openDeptModule('topology')", false);
    }

    public function test_regional_and_revenue_modules_are_gm_and_it_admin_only(): void
    {
        $gm = User::where('email', 'gm@swissbel.local')->firstOrFail();
        $itAdmin = User::where('email', 'it.admin@swissbel.local')->firstOrFail();
        $hodFo = User::where('email', 'hod.fo@swissbel.local')->firstOrFail();

        foreach ([$gm, $itAdmin] as $fullAccessUser) {
            $this->actingAs($fullAccessUser)
                ->get('/')
                ->assertOk()
                ->assertSee('Regional Report')
                ->assertSee('WhatsApp Revenue')
                ->assertSee('Online Revenue Sync')
                ->assertSee('tab-panel-regional', false)
                ->assertSee('tab-panel-whatsapp', false)
                ->assertSee('tab-panel-online', false);

            // Halaman masih kerangka, tetapi tab-nya harus bisa dibuka langsung lewat URL.
            $this->actingAs($fullAccessUser)
                ->get('/?tab=regional')
                ->assertOk()
                ->assertSee('"activeTab":"regional"', false)
                ->assertSee('Halaman ini belum diisi');
        }

        // HOD dan staf tidak mendapat menu eksekutif ini.
        $this->actingAs($hodFo)
            ->get('/')
            ->assertOk()
            ->assertDontSee('tab-panel-regional', false)
            ->assertDontSee('tab-panel-whatsapp', false)
            ->assertDontSee('tab-panel-online', false);
    }

    public function test_gm_executive_dashboard_and_makassar_wita_time_rendering(): void
    {
        $gm = User::where('email', 'gm@swissbel.local')->firstOrFail();
        $staffEng = User::where('email', 'staff.eng@swissbel.local')->firstOrFail();
        $itAdmin = User::where('email', 'it.admin@swissbel.local')->firstOrFail();

        $this->assertSame(7, Department::count());
        $this->assertDatabaseMissing('departments', ['code' => 'ANG']);
        $this->assertNull($gm->department_id);
        $this->assertNull($itAdmin->department_id);

        // GM dan IT Admin: menu dan System Overview sama; Audit Trail khusus IT Admin.
        foreach ([$gm, $itAdmin] as $fullAccessUser) {
            $this->actingAs($fullAccessUser)
                ->get('/?tab=dashboard')
                ->assertOk()
                ->assertSee('System Control Center')
                ->assertSee('Eksekutif &amp; Operasional', false)
                ->assertSee('Sistem &amp; Teknis IT', false)
                ->assertSee('data-tab="executive"', false)
                ->assertSee('data-tab="topology"', false)
                ->assertSee('data-tab="admin"', false)
                ->assertSee('data-tab="chatbot"', false)
                ->assertDontSee('User &amp; Audit', false)
                ->assertSee('LAN / VPN HTTPS');

            $this->actingAs($fullAccessUser)
                ->get('/?tab=executive')
                ->assertOk()
                ->assertSee('General Manager Executive View')
                ->assertSee('gm-wita-live-clock')
                ->assertSee('Menunggu persetujuan')
                ->assertSee('id="exec-chart-fo"', false)
                ->assertSee('id="exec-chart-sls"', false)
                // Data contoh tanpa wastage/penerimaan: judulnya tetap ada dengan keterangan kosong.
                ->assertSee('Wastage F&amp;B', false)
                ->assertSee('Penerimaan Barang')
                ->assertSee('Biaya Utilitas')
                ->assertSee('gm-chart-pomec-trend')
                ->assertSee('onclick="window.print()"', false)
                ->assertDontSee('Admin &amp; General', false);

            $this->actingAs($fullAccessUser)
                ->get('/?tab=admin')
                ->assertOk()
                ->assertSee('Executive (Semua Departemen)')
                ->assertSee('gm@swissbel.local')
                ->assertSee('hod.eng@swissbel.local');
        }

        $this->actingAs($itAdmin)
            ->get('/?tab=dashboard')
            ->assertOk()
            ->assertSee('data-tab="audit"', false)
            ->assertSee('Aktivitas Audit Terbaru');

        $this->actingAs($itAdmin)
            ->get('/?tab=audit')
            ->assertOk()
            ->assertSee('tab-panel-audit')
            ->assertSee('admin-audit-table')
            ->assertSee('audit-subpanel-workflow')
            ->assertSee('Export CSV');

        // GM: tanpa Audit Trail, termasuk data log di payload.
        $this->actingAs($gm)
            ->get('/?tab=audit')
            ->assertOk()
            ->assertSee('"activeTab":"dashboard"', false)
            ->assertSee('"auditLogs":[]', false)
            ->assertDontSee('data-tab="audit"', false)
            ->assertDontSee('tab-panel-audit')
            ->assertDontSee('Aktivitas Audit Terbaru');

        $this->actingAs($itAdmin)
            ->get('/?tab=reports')
            ->assertOk()
            ->assertSee('reports-overview-cards')
            ->assertSee('sidebar-reports-submenu')
            ->assertDontSee('data-sidebar-dept="ANG"', false)
            ->assertSee('RPT-ENG-202611-001')
            ->assertSee('RPT-FO-202611-002')
            ->assertSee('RPT-HK-202611-004')
            ->assertDontSee('RPT-ANG-202611-008')
            ->assertDontSee('Admin &amp; General', false);

        $this->actingAs($itAdmin)
            ->get('/?tab=reports&dept=ANG')
            ->assertOk()
            ->assertSee('activeReportDept":""', false);

        $this->actingAs($itAdmin)
            ->get('/?tab=reports&dept=FO')
            ->assertOk()
            ->assertSee('activeReportDept":"FO"', false)
            ->assertSee('Buat Laporan FO');

        $this->actingAs($itAdmin)
            ->get('/?tab=pomec')
            ->assertOk()
            ->assertSee('POMEC-ELC-202611-01')
            ->assertSee('Main Panel MDP-01')
            ->assertSee('PDAM Main Meter');

        // Staf satu departemen: Engineering/F&B tidak punya menu Laporan, halamannya adalah modulnya.
        $this->actingAs($staffEng)
            ->get('/?tab=reports')
            ->assertOk()
            ->assertDontSee('id="reports-overview"', false)
            ->assertSee('data-tab="pomec"', false)
            ->assertDontSee('data-sidebar-dept="FO"', false)
            ->assertSee('"activeTab":"pomec"', false);
        $this->actingAs(User::where('email', 'staff.fnb@swissbel.local')->firstOrFail())
            ->get('/?tab=reports')->assertOk()->assertSee('"activeTab":"wastage"', false);
        // IT Admin/GM: baris departemen membuka overview laporannya; modul ada di sub-menu.
        // Halaman departemen = overview: ringkasan modul + laporan terbaru; filter dan tabel disembunyikan sampai "Semua laporan".
        $this->actingAs($itAdmin)->get('/?tab=reports&dept=ENG')->assertOk()
            ->assertSee('"activeTab":"reports"', false)
            ->assertSee('data-sidebar-module="pomec"', false)
            ->assertSee('id="reports-dept-module"', false)
            ->assertSee('id="dept-pomec-trend-chart"', false)
            ->assertSee('data-dept-list-only class="hidden bg-white', false)
            ->assertSee('id="reports-dept-recent" data-dept-overview-only class=" ', false);
        // Ringkasan POMEC sudah di overview departemen: GM/IT Admin tidak lagi punya tab Ringkasan di POMEC, HOD tetap punya.
        $this->actingAs($itAdmin)->get('/?tab=pomec')->assertOk()
            ->assertSee('data-pomec-open="electricity"', false)
            ->assertDontSee('data-pomec-open="all"', false);
        $this->actingAs(User::where('email', 'hod.eng@swissbel.local')->firstOrFail())->get('/?tab=pomec')->assertOk()
            ->assertSee('data-pomec-open="all"', false);
        // Pola sama untuk Wastage dan Receiving.
        $this->actingAs($itAdmin)->get('/?tab=wastage')->assertOk()
            ->assertSee('data-wastage-open="compare"', false)
            ->assertDontSee('data-wastage-open="all"', false);
        $this->actingAs($itAdmin)->get('/?tab=receiving')->assertOk()
            ->assertSee('data-receiving-tab="documents"', false)
            ->assertDontSee('data-receiving-tab="overview"', false);
        $this->actingAs(User::where('email', 'hod.fnb@swissbel.local')->firstOrFail())->get('/?tab=wastage')->assertOk()
            ->assertSee('data-wastage-open="all"', false);
        // Ringkasan semua departemen tidak memakai mode overview departemen.
        $this->actingAs($itAdmin)->get('/?tab=reports')->assertOk()
            ->assertDontSee('data-dept-list-only class="hidden', false);
        $this->actingAs($itAdmin)->get('/?tab=reports&dept=FNB')->assertOk()->assertSee('"activeTab":"reports"', false);
        $this->actingAs(User::where('email', 'staff.fo@swissbel.local')->firstOrFail())
            ->get('/?tab=reports')
            ->assertOk()
            ->assertSee('"activeTab":"reports"', false);

        $this->actingAs($staffEng)
            ->get('/?tab=dashboard')
            ->assertOk()
            ->assertDontSee('General Manager Executive View')
            ->assertDontSee('System Topology')
            ->assertDontSee('LAN / VPN HTTPS')
            ->assertSee('Ruang Kerja Staf')
            ->assertSee('id="staff-action-center"', false)
            ->assertSee('Laporan Terbaru')
            ->assertSee('Alur Laporan')
            ->assertSee('id="dash-cal-grid"', false)
            // Staf tidak melihat biaya.
            ->assertDontSee('id="dash-pomec-trend-chart"', false)
            ->assertSee('WITA');

        $hodEng = User::where('email', 'hod.eng@swissbel.local')->firstOrFail();
        $this->actingAs($hodEng)
            ->get('/?tab=dashboard')
            ->assertOk()
            ->assertSee('Supervisi Departemen')
            ->assertSee('id="hod-queue"', false)
            ->assertSee('Antrean Verifikasi HOD')
            ->assertDontSee('System Topology');
    }

    public function test_gm_executive_summary_counts_this_month_submissions_and_dates_old_data(): void
    {
        $this->travelTo(Carbon::parse('2026-12-07 10:00', 'Asia/Makassar'));
        DepartmentReport::query()->update(['period_date' => '2026-11-18', 'status' => DepartmentReport::STATUS_APPROVED]);
        $reportOf = fn (string $code) => DepartmentReport::whereRelation('department', 'code', $code)->firstOrFail();
        $reportOf('FO')->update(['period_date' => '2026-12-06', 'status' => DepartmentReport::STATUS_SUBMITTED]);
        $reportOf('HK')->update(['period_date' => '2026-12-01', 'status' => DepartmentReport::STATUS_DRAFT]);
        $reportOf('HR')->update(['period_date' => '2026-12-01', 'status' => DepartmentReport::STATUS_RETURNED]);

        $response = $this->actingAs(User::where('email', 'gm@swissbel.local')->firstOrFail())
            ->get('/?tab=executive')
            ->assertOk()
            // Draft, dikembalikan, dan laporan bulan lalu tidak dihitung sebagai sudah lapor.
            ->assertSee('6 dari 7 departemen belum lapor Desember')
            ->assertSee('Belum lapor Desember')
            ->assertSee('Sudah lapor Desember')
            // Data kemarin wajar; yang lebih lama diberi umurnya.
            ->assertSee('<span>06 Des</span>', false)
            ->assertSee('18 Nov · 19 hari lalu')
            // Garis 6 bulan per departemen: draft dan yang dikembalikan tidak terbaca sebagai final.
            ->assertSee('data-dept-month="FO 2026-12" data-state="waiting"', false)
            ->assertSee('data-dept-month="HK 2026-12" data-state="draft"', false)
            ->assertSee('data-dept-month="HR 2026-12" data-state="returned"', false)
            ->assertSee('data-dept-month="SLS 2026-12" data-state="none"', false)
            ->assertSee('data-dept-month="SLS 2026-11" data-state="approved"', false);

        $this->assertSame(['FO'], $response->viewData('departmentMatrix')->where('reported_this_month', true)
            ->map(fn (array $row) => $row['department']->code)->values()->all());
    }

    public function test_it_admin_can_delegate_cross_department_and_read_only_permissions(): void
    {
        $itAdmin = User::where('email', 'it.admin@swissbel.local')->firstOrFail();
        $hodFo = User::where('email', 'hod.fo@swissbel.local')->firstOrFail();
        $staffFo = User::where('email', 'staff.fo@swissbel.local')->firstOrFail();

        $hkTemplate = ReportTemplate::where('code', 'HK-STATUS')->firstOrFail();
        $fnbTemplate = ReportTemplate::where('code', 'FNB-OUTLET')->firstOrFail();
        $foTemplate = ReportTemplate::where('code', 'FO-OCCUPANCY')->firstOrFail();

        $hkReport = DepartmentReport::where('report_code', 'RPT-HK-202611-004')->firstOrFail();
        $hrReport = DepartmentReport::where('report_code', 'RPT-HR-202611-006')->firstOrFail();

        // IT Admin grants HOD FO: HK (read-only), FNB (input), HR (review), while primary FO remains review
        $this->actingAs($itAdmin)
            ->putJson("/admin/users/{$hodFo->id}", [
                'name' => $hodFo->name,
                'email' => $hodFo->email,
                'role' => 'hod',
                'department_id' => $hodFo->department_id,
                'is_active' => true,
                'is_read_only' => false,
                'department_permissions' => [
                    ['department_id' => $hkTemplate->department_id, 'access_level' => 'read'],
                    ['department_id' => $fnbTemplate->department_id, 'access_level' => 'input'],
                    ['department_id' => $hrReport->department_id, 'access_level' => 'review'],
                ],
            ])
            ->assertOk()
            ->assertJsonCount(3, 'user.extra_permissions');

        $hodFo->refresh()->load('extraPermissions');

        // 1. Read-Only on HK: can view & export HK report, CANNOT create HK report
        $this->actingAs($hodFo)
            ->get("/reports/{$hkReport->id}/export/pdf")
            ->assertOk();

        $this->actingAs($hodFo)
            ->postJson('/reports', [
                'report_template_id' => $hkTemplate->id,
                'title' => 'Unauthorized HK Submit',
                'period_type' => 'daily',
                'period_date' => '2026-11-19',
                'rows_data' => json_encode([
                    ['floor' => 'Lt. 3', 'vc' => 5, 'vd' => 1, 'oc' => 10, 'ooo' => 0, 'remarks' => 'test'],
                ]),
                'intent' => 'submit',
            ])
            ->assertStatus(403);

        // 2. Input on FNB: CAN create & submit FNB report, CANNOT review FNB report
        $fnbRes = $this->actingAs($hodFo)
            ->postJson('/reports', [
                'report_template_id' => $fnbTemplate->id,
                'title' => 'Cross-Dept F&B Outlet Entry',
                'period_type' => 'daily',
                'period_date' => '2026-11-19',
                'rows_data' => json_encode([
                    ['outlet' => 'Pool Bar', 'session' => 'Dinner', 'covers' => 25, 'food_rev' => 2500000, 'bev_rev' => 1800000, 'notes' => 'Normal'],
                ]),
                'intent' => 'submit',
            ])
            ->assertStatus(201);

        $createdFnbId = $fnbRes->json('report.id');

        $this->actingAs($hodFo)
            ->postJson("/reports/{$createdFnbId}/review", [
                'decision' => 'reviewed',
                'review_note' => 'Trying to review with input-only perm',
            ])
            ->assertStatus(403);

        // 3. Review on HR: CAN review submitted HR report
        $this->actingAs($hodFo)
            ->postJson("/reports/{$hrReport->id}/review", [
                'decision' => 'reviewed',
                'review_note' => 'Reviewed via cross-department delegation.',
            ])
            ->assertOk()
            ->assertJsonPath('report.status', 'reviewed');

        // 4. IT Admin can set Staff FO to primary Read-Only -> blocks report creation on FO
        $this->actingAs($itAdmin)
            ->putJson("/admin/users/{$staffFo->id}", [
                'name' => $staffFo->name,
                'email' => $staffFo->email,
                'role' => 'staff',
                'department_id' => $staffFo->department_id,
                'is_active' => true,
                'is_read_only' => true,
                'department_permissions' => [],
            ])
            ->assertOk()
            ->assertJsonPath('user.is_read_only', true);

        $this->actingAs($staffFo->fresh('extraPermissions'))
            ->postJson('/reports', [
                'report_template_id' => $foTemplate->id,
                'title' => 'Read-Only Blocked FO Entry',
                'period_type' => 'daily',
                'period_date' => '2026-11-19',
                'rows_data' => json_encode([
                    ['room_type' => 'Deluxe', 'available' => 10, 'occupied' => 8, 'arrivals' => 2, 'departures' => 1, 'vip_notes' => ''],
                ]),
                'intent' => 'draft',
            ])
            ->assertStatus(403);

        // 5. IT Admin can review any submitted report across any department
        $this->actingAs($itAdmin)
            ->postJson("/reports/{$createdFnbId}/review", [
                'decision' => 'reviewed',
                'review_note' => 'Approved by IT Administrator (Highest System Privilege).',
            ])
            ->assertOk()
            ->assertJsonPath('report.status', 'reviewed');
    }

    public function test_report_history_view_and_it_admin_database_backup_management(): void
    {
        Storage::fake('local');
        $gm = User::where('email', 'gm@swissbel.local')->firstOrFail();
        $staffEng = User::where('email', 'staff.eng@swissbel.local')->firstOrFail();
        $itAdmin = User::where('email', 'it.admin@swissbel.local')->firstOrFail();

        // Consolidated report workflow history is visible on ?tab=reports
        $this->actingAs($gm)
            ->get('/?tab=reports')
            ->assertOk()
            ->assertSee('Histori Alur, Revisi &amp; Verifikasi Laporan', false)
            ->assertSee('RPT-FO-202611-002');

        // Staff cannot create or manage database backups
        $this->actingAs($staffEng)->postJson('/admin/backups')->assertStatus(403);

        // IT Admin sees Database Engine & Backup Center on ?tab=admin
        $this->actingAs($itAdmin)
            ->get('/?tab=admin')
            ->assertOk()
            ->assertSee('Manajemen Database &amp; Backup Sistem', false)
            ->assertSee('department_reports');

        // IT Admin creates, lists, downloads, and deletes a database backup
        $createRes = $this->actingAs($itAdmin)
            ->postJson('/admin/backups')
            ->assertStatus(201);

        $filename = $createRes->json('backup.filename');
        $this->assertNotEmpty($filename);

        $this->actingAs($itAdmin)
            ->get('/?tab=admin')
            ->assertOk()
            ->assertSee($filename);

        $this->actingAs($itAdmin)
            ->get("/admin/backups/{$filename}/download")
            ->assertOk();

        // GM has the same backup access; staff cannot download or delete
        $this->actingAs($gm)->get("/admin/backups/{$filename}/download")->assertOk();
        $this->actingAs($staffEng)->get("/admin/backups/{$filename}/download")->assertStatus(403);
        $this->actingAs($staffEng)->deleteJson("/admin/backups/{$filename}")->assertStatus(403);

        $this->actingAs($itAdmin)
            ->deleteJson("/admin/backups/{$filename}")
            ->assertOk();

        $this->assertFalse(Storage::disk('local')->exists("backups/{$filename}"));
    }
}
