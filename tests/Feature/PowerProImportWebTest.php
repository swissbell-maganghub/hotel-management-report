<?php

namespace Tests\Feature;

use App\Enums\PowerProReportType;
use App\Enums\ReportImporter;
use App\Enums\ReportUploadStatus;
use App\Models\AuditLog;
use App\Models\PowerProReceivingLine;
use App\Models\ReportTypeSetting;
use App\Models\ReportUpload;
use App\Models\User;
use Database\Seeders\CoreSystemSeeder;
use Database\Seeders\DemoDataSeeder;
use Database\Seeders\PowerProAccessSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use Tests\Unit\PowerProDrrRsParserTest;

class PowerProImportWebTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(CoreSystemSeeder::class);
        $this->seed(DemoDataSeeder::class);
        $this->seed(PowerProAccessSeeder::class);
    }

    public function test_data_hub_is_it_admin_only_by_default_and_shows_full_report_names(): void
    {
        $itAdmin = $this->user('it.admin@swissbel.local');

        $this->actingAs($itAdmin)->get('/?tab=data_hub')
            ->assertOk()
            ->assertSee('id="data-hub-root"', false)
            ->assertSee('data-tab="data_hub"', false)
            ->assertDontSee('data-pms-nav="access"', false)
            ->assertSee('data-pms-nav="DRR"', false)
            ->assertSee('data-pms-nav="RS"', false)
            ->assertSee('data-pms-nav="RECEIVING"', false)
            ->assertSee('id="pms-subnav-toggle"', false)
            ->assertSee('Daily Revenue Report')
            ->assertSee('Room Statistic Report')
            ->assertSee('Receiving Report')
            ->assertDontSee('data-tab="drr"', false)
            ->assertDontSee('data-tab="rs"', false);

        foreach (['staff.fin@swissbel.local', 'hod.fin@swissbel.local', 'staff.fo@swissbel.local', 'gm@swissbel.local'] as $email) {
            $user = $this->user($email);

            $this->actingAs($user)->get('/?tab=data_hub')
                ->assertOk()
                ->assertDontSee('id="data-hub-root"', false);

            $this->actingAs($user)->postJson('/powerpro/preview', [
                'files' => [$this->makeUploadedCopy('docs/Daily Report Revenue/DRR 1 Nov.XLS', 'DRR 1 Nov.XLS')],
            ])->assertForbidden();

            $this->actingAs($user)->getJson('/powerpro/uploads')->assertForbidden();
        }
    }

    public function test_report_catalog_lists_every_report_and_opens_the_latest_published_version(): void
    {
        $this->travelTo('2026-11-05 10:00:00');
        $itAdmin = $this->user('it.admin@swissbel.local');
        ReportUpload::factory()->drr()->approved($itAdmin)->create(['report_date' => '2026-11-01']);
        $latest = ReportUpload::factory()->drr()->approved($itAdmin)->create(['report_date' => '2026-11-03']);

        $page = $this->actingAs($itAdmin)->get('/?tab=data_hub')->assertOk();

        foreach (PowerProReportType::cases() as $type) {
            $page->assertSee('data-library-row="'.$type->value.'"', false)->assertSee($type->label());
        }
        $page->assertSee('laporan belum lengkap')
            ->assertSee('November 2026')
            ->assertSee('2 dari 4 hari')
            // Dashboard: tanggal terbit membuka laporannya, tanggal kosong membuka halaman unggah laporan itu.
            ->assertSee(route('pms-report.latest', ['reportType' => 'DRR', 'date' => '2026-11-01']))
            ->assertSee(route('workspace.index', ['tab' => 'data_hub', 'report' => 'DRR', 'view' => 'upload']))
            ->assertDontSee('data-pp-panel', false);

        // Halaman per laporan: hanya laporan itu, dengan tab Data, Unggah, dan Riwayat miliknya.
        $this->actingAs($itAdmin)->get('/?tab=data_hub&report=DRR')->assertOk()
            ->assertSee('data-report-type="DRR"', false)
            ->assertSee('data-library-row="DRR"', false)
            ->assertDontSee('data-library-row="RS"', false)
            ->assertSee('data-pp-subtab="data"', false)
            ->assertSee('data-pp-panel="upload"', false)
            ->assertSee('data-pp-role="filter-type" value="DRR"', false)
            ->assertSee('data-pp-open-upload="DRR"', false)
            ->assertSee('data-pms-report', false);
        $this->actingAs($itAdmin)->get('/?tab=data_hub&report=RS')->assertOk()
            ->assertSee('Belum ada data terbit untuk laporan ini.')
            ->assertDontSee('data-pms-report', false);

        $this->actingAs($itAdmin)->get('/pms-report/latest/DRR')->assertRedirect("/pms-report/{$latest->id}");
        $this->actingAs($itAdmin)->get('/pms-report/latest/RS')->assertRedirect('/?tab=data_hub&report=RS&view=upload');
    }

    public function test_upload_target_date_highlights_selected_missing_calendar_cell(): void
    {
        $this->travelTo('2026-11-06 10:00:00');
        $itAdmin = $this->user('it.admin@swissbel.local');
        ReportUpload::factory()->drr()->approved($itAdmin)->create(['report_date' => '2026-11-03']);

        // Dashboard: tanggal kosong membawa parameter date agar langsung tersorot di halaman unggah.
        $this->actingAs($itAdmin)->get('/?tab=data_hub')
            ->assertOk()
            ->assertSee(route('workspace.index', ['tab' => 'data_hub', 'report' => 'DRR', 'view' => 'upload', 'date' => '2026-11-05']));

        // Halaman laporan dengan view=upload&date=2026-11-05: tanggal 5 tersorot, bukan tanggal 3.
        $uploadHtml = $this->actingAs($itAdmin)->get('/?tab=data_hub&report=DRR&view=upload&date=2026-11-05')
            ->assertOk()
            ->assertSee('data-viewed-day="2026-11-03"', false)
            ->assertSee('data-upload-day="2026-11-05"', false)
            ->getContent();

        $this->assertMatchesRegularExpression('/data-cell="2026-11-05"[^>]*aria-current="date"/', $uploadHtml);
        $this->assertDoesNotMatchRegularExpression('/data-cell="2026-11-03"[^>]*aria-current="date"/', $uploadHtml);

        // Halaman laporan default (tab Data): tanggal 3 (data yang dibuka) tetap tersorot.
        $dataHtml = $this->actingAs($itAdmin)->get('/?tab=data_hub&report=DRR')
            ->assertOk()
            ->getContent();

        $this->assertMatchesRegularExpression('/data-cell="2026-11-03"[^>]*aria-current="date"/', $dataHtml);
        $this->assertDoesNotMatchRegularExpression('/data-cell="2026-11-05"[^>]*aria-current="date"/', $dataHtml);
    }

    public function test_upload_history_is_paginated_and_filtered_on_the_server(): void
    {
        $itAdmin = $this->user('it.admin@swissbel.local');
        ReportUpload::factory()->drr()->approved($itAdmin)->count(30)->sequence(
            fn ($sequence) => ['report_date' => now()->setDate(2026, 10, 1)->addDays($sequence->index)->toDateString()]
        )->create();
        ReportUpload::factory()->rs()->waitingApproval()->create(['report_date' => '2026-11-01']);

        $this->actingAs($itAdmin)->getJson('/powerpro/uploads')
            ->assertOk()
            ->assertJsonCount(25, 'uploads')
            ->assertJsonPath('meta.total', 31)
            ->assertJsonPath('meta.last_page', 2);
        $this->actingAs($itAdmin)->getJson('/powerpro/uploads?type=DRR&page=2')
            ->assertOk()
            ->assertJsonCount(5, 'uploads');
        $this->actingAs($itAdmin)->getJson('/powerpro/uploads?status=waiting_approval')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('uploads.0.report_type', 'RS');
        $this->actingAs($itAdmin)->getJson('/powerpro/uploads?q=2026-10-03')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('uploads.0.highlights.0.label', 'Total pendapatan hari ini');
        $this->actingAs($itAdmin)->getJson('/powerpro/uploads?type=UNKNOWN')->assertUnprocessable();
    }

    public function test_upload_access_tab_appears_only_when_department_access_is_enabled(): void
    {
        config(['powerpro.department_access' => true]);

        $this->actingAs($this->user('it.admin@swissbel.local'))->get('/?tab=data_hub&view=access')
            ->assertOk()
            ->assertSee('data-pms-nav="access"', false)
            ->assertSee('data-pp-panel="access"', false);
    }

    public function test_it_admin_publishes_mixed_batch_of_all_three_reports_directly(): void
    {
        $itAdmin = $this->user('it.admin@swissbel.local');

        $previewRes = $this->actingAs($itAdmin)->postJson('/powerpro/preview', [
            'files' => [
                $this->makeUploadedCopy('docs/Daily Report Revenue/DRR 1 Nov.XLS', 'DRR 1 Nov.XLS'),
                $this->makeUploadedCopy('docs/Room Static/RS 1 Nov.XLS', 'RS 1 Nov.XLS'),
                $this->makeUploadedCopy('docs/Receiving/Receiving Nov26.XLS', 'Receiving Nov26.XLS'),
                $this->makeTruncatedPdfUpload('Broken.XLS'),
            ],
        ]);

        $previewRes->assertOk()
            ->assertJsonPath('valid_count', 3)
            ->assertJsonPath('error_count', 1)
            ->assertJsonPath('items.0.report_label', 'Daily Revenue Report')
            ->assertJsonPath('items.0.publishes_immediately', true)
            ->assertJsonPath('items.1.report_label', 'Room Statistic Report')
            ->assertJsonPath('items.2.report_type', 'RECEIVING')
            ->assertJsonPath('items.2.report_label', 'Receiving Report')
            ->assertJsonPath('items.2.period_start', '2026-11-01')
            ->assertJsonPath('items.2.period_end', '2026-11-30')
            ->assertJsonPath('items.3.ok', false)
            ->assertJsonPath('items.3.error_code', 'magic_bytes_mismatch_pdf_as_xls');
        $this->assertStringContainsString('Page 28 of 87', (string) $previewRes->json('items.3.error'));
        $this->assertNotEmpty($previewRes->json('items.2.lines'));

        $this->actingAs($itAdmin)->postJson('/powerpro/commit', [
            'preview_token' => $previewRes->json('preview_token'),
            'selected_indices' => [0, 1, 2],
        ])->assertCreated()
            ->assertJsonCount(3, 'uploads')
            ->assertJsonPath('uploads.0.status', ReportUploadStatus::Approved->value)
            ->assertJsonPath('uploads.1.status', ReportUploadStatus::Approved->value)
            ->assertJsonPath('uploads.2.status', ReportUploadStatus::Approved->value);

        $receiving = ReportUpload::ofType(PowerProReportType::Receiving)->firstOrFail();
        Storage::disk('local')->assertExists($receiving->stored_path);
        $this->assertNull($receiving->report_date);
        $this->assertSame('2026-11-01', $receiving->period_start->toDateString());
        $this->assertGreaterThan(0, PowerProReceivingLine::approved()->count());
        $this->assertSame(
            $receiving->parsed_summary['item_count'],
            $receiving->receivingLines()->count()
        );

        // Daily Revenue Report: bulan berjalan vs budget memakai angka dan variance persis dari file.
        $revenue = ReportUpload::ofType(PowerProReportType::Drr)->firstOrFail();
        $this->actingAs($itAdmin)->get("/pms-report/{$revenue->id}")
            ->assertOk()
            ->assertSee('Bulan berjalan vs Budget')
            ->assertSee('-54,27%')
            ->assertViewHas('pmsReport.budgetRows', fn (array $rows): bool => array_column($rows, 'actual', 'label') === [
                'Total Revenue' => 139704820.0, 'Room' => 83266410.0, 'Food' => 28655083.0, 'Beverage' => 8535534.0,
            ] && array_column($rows, 'budget') === [305487656.0, 157379386.0, 92082036.0, 23351603.0]);

        // Room Statistic Report: barisnya sendiri, tanpa variance (di file berupa selisih tanpa tanda).
        $rooms = ReportUpload::ofType(PowerProReportType::Rs)->firstOrFail();
        $this->actingAs($itAdmin)->get("/pms-report/{$rooms->id}")
            ->assertOk()
            ->assertSee('Bulan berjalan vs Budget')
            ->assertSee('45,73%')
            ->assertViewHas('pmsReport.budgetRows', fn (array $rows): bool => array_column($rows, 'actual', 'label') === [
                'Occupancy' => 45.73, 'Room Sold' => 134.0, 'ADR' => 683530.0, 'RevPAR' => 311541.0,
            ] && array_column($rows, 'budget') === [82.96, 246.0, 704971.0, 584856.0]
                && array_filter(array_column($rows, 'variance')) === []);

        // Halaman baca: dipaginasi per dokumen, bisa difilter, dan bisa diunduh sebagai Excel.
        $this->actingAs($itAdmin)->get("/pms-report/{$receiving->id}")
            ->assertOk()
            ->assertDontSee('Bulan berjalan vs Budget')
            // Grafik per tanggal: hanya tanggal yang ada datanya, jumlahnya sama dengan seluruh baris item.
            ->assertSee('Nilai penerimaan per tanggal')
            ->assertViewHas('pmsReport.dailyReceiving', fn (array $days): bool => array_column($days, 'date')
                    === $receiving->receivingLines()->get()->map(fn (PowerProReceivingLine $line): string => $line->document_date->toDateString())->unique()->sort()->values()->all()
                && abs(array_sum(array_column($days, 'amount')) - (float) $receiving->receivingLines()->sum('amount')) < 1)
            ->assertSee('Receiving Report')
            ->assertSee('FA/1126/001')
            ->assertSee('Dokumen 1–25 dari 447')
            ->assertDontSee('Salmon Fillet 2nd')
            // Halaman laporan tampil di layout utama, dengan sub menunya tersorot.
            ->assertSee('id="pms-subnav"', false)
            ->assertSee('data-pp-panel="data"', false)
            ->assertSee('data-report-type="RECEIVING"', false);
        // Cetak memakai halaman tersendiri tanpa sidebar.
        $this->actingAs($itAdmin)->get("/pms-report/{$receiving->id}?print=1")
            ->assertOk()
            ->assertSee('data-print="1"', false)
            ->assertDontSee('id="pms-subnav"', false);
        $this->actingAs($itAdmin)->get("/pms-report/{$receiving->id}?q=FA%2F1126%2F001")
            ->assertOk()
            ->assertSee('Total sesuai filter')
            ->assertSee('(1 dokumen, 1 item)');
        $this->actingAs($itAdmin)->get("/pms-report/{$receiving->id}/excel")
            ->assertOk()
            ->assertDownload('receiving-report-2026-11-v1.xlsx');
        $this->actingAs($this->user('staff.fnb@swissbel.local'))->get("/pms-report/{$receiving->id}")->assertForbidden();
        $this->actingAs($this->user('staff.fnb@swissbel.local'))->get("/pms-report/{$receiving->id}/excel")->assertForbidden();

        // Impor ulang Receiving periode yang sama: versi lama digantikan.
        $rePreview = $this->actingAs($itAdmin)->postJson('/powerpro/preview', [
            'files' => [$this->makeUploadedCopy('docs/Receiving/Receiving Nov26.XLS', 'Receiving Nov26.XLS')],
        ])->assertOk()
            ->assertJsonPath('items.0.is_revision', true)
            ->assertJsonPath('items.0.next_version', 2);

        $this->actingAs($itAdmin)->postJson('/powerpro/commit', [
            'preview_token' => $rePreview->json('preview_token'),
        ])->assertCreated();

        $this->assertSame(ReportUploadStatus::Superseded, $receiving->fresh()->status);
        $this->assertSame(1, ReportUpload::approved()->ofType(PowerProReportType::Receiving)->count());
    }

    public function test_preview_rejects_file_that_is_not_the_chosen_report(): void
    {
        $itAdmin = $this->user('it.admin@swissbel.local');

        $this->actingAs($itAdmin)->postJson('/powerpro/preview', [
            'expected_type' => 'DRR',
            'files' => [$this->makeUploadedCopy('docs/Room Static/RS 1 Nov.XLS', 'RS 1 Nov.XLS')],
        ])->assertUnprocessable()
            ->assertJsonPath('valid_count', 0)
            ->assertJsonPath('items.0.error_code', 'unexpected_report_type');
    }

    public function test_only_it_admin_can_change_import_access_and_changes_are_audited(): void
    {
        $itAdmin = $this->user('it.admin@swissbel.local');

        foreach (['gm@swissbel.local', 'hod.fin@swissbel.local'] as $email) {
            $this->actingAs($this->user($email))->putJson('/data-hub/import-access/DRR', [
                'importer' => 'department',
                'requires_approval' => true,
            ])->assertForbidden();
        }

        $this->actingAs($itAdmin)->putJson('/data-hub/import-access/DRR', [
            'importer' => 'everyone',
            'requires_approval' => true,
        ])->assertUnprocessable();

        $this->actingAs($itAdmin)->putJson('/data-hub/import-access/UNKNOWN', [
            'importer' => 'department',
            'requires_approval' => true,
        ])->assertNotFound();

        $this->actingAs($itAdmin)->putJson('/data-hub/import-access/DRR', [
            'importer' => 'department',
            'requires_approval' => true,
        ])->assertOk()
            ->assertJsonPath('setting.report_label', 'Daily Revenue Report')
            ->assertJsonPath('setting.importer', 'department')
            ->assertJsonPath('setting.requires_approval', true);

        $setting = ReportTypeSetting::for(PowerProReportType::Drr);
        $this->assertSame(ReportImporter::Department, $setting->importer);
        $this->assertTrue($setting->requires_approval);
        $this->assertSame($itAdmin->id, $setting->updated_by);
        $this->assertSame(1, AuditLog::where('event', 'data_hub.import_access.updated')->count());
    }

    public function test_department_importer_without_approval_publishes_directly_and_stays_in_own_report(): void
    {
        $this->setImportAccess(PowerProReportType::Drr, ReportImporter::Department, requiresApproval: false);
        $staffFin = $this->user('staff.fin@swissbel.local');
        $staffFo = $this->user('staff.fo@swissbel.local');

        $this->actingAs($staffFin)->get('/?tab=data_hub')
            ->assertOk()
            ->assertSee('id="data-hub-root"', false)
            ->assertDontSee('data-pp-subtab="access"', false);

        $preview = $this->actingAs($staffFin)->postJson('/powerpro/preview', [
            'files' => [
                $this->makeUploadedCopy('docs/Daily Report Revenue/DRR 1 Nov.XLS', 'DRR 1 Nov.XLS'),
                $this->makeUploadedCopy('docs/Room Static/RS 1 Nov.XLS', 'RS 1 Nov.XLS'),
            ],
        ])->assertOk()
            ->assertJsonPath('valid_count', 1)
            ->assertJsonPath('items.0.publishes_immediately', true)
            ->assertJsonPath('items.1.error_code', 'unauthorized_report_type');

        $this->actingAs($staffFin)->postJson('/powerpro/commit', [
            'preview_token' => $preview->json('preview_token'),
        ])->assertCreated()
            ->assertJsonPath('uploads.0.status', ReportUploadStatus::Approved->value);

        // Staf FO tidak punya hak input Finance, jadi tetap tidak bisa impor Daily Revenue Report.
        $this->actingAs($staffFo)->postJson('/powerpro/preview', [
            'files' => [$this->makeUploadedCopy('docs/Daily Report Revenue/DRR 1 Nov.XLS', 'DRR 1 Nov.XLS')],
        ])->assertForbidden();
    }

    public function test_department_importer_with_approval_goes_through_hod_revision_and_supersede(): void
    {
        $this->setImportAccess(PowerProReportType::Rs, ReportImporter::Department, requiresApproval: true);
        $staffFo = $this->user('staff.fo@swissbel.local');
        $hodFo = $this->user('hod.fo@swissbel.local');
        $hodFin = $this->user('hod.fin@swissbel.local');

        $previewV1 = $this->actingAs($staffFo)->postJson('/powerpro/preview', [
            'files' => [$this->makeUploadedCopy('docs/Room Static/RS 1 Nov.XLS', 'RS 1 Nov.XLS')],
        ])->assertOk()
            ->assertJsonPath('items.0.publishes_immediately', false);

        $v1Id = (int) $this->actingAs($staffFo)->postJson('/powerpro/commit', [
            'preview_token' => $previewV1->json('preview_token'),
        ])->assertCreated()
            ->assertJsonPath('uploads.0.status', ReportUploadStatus::WaitingApproval->value)
            ->json('uploads.0.id');

        $this->actingAs($hodFin)->postJson("/powerpro/uploads/{$v1Id}/approve")->assertForbidden();
        $this->actingAs($staffFo)->postJson("/powerpro/uploads/{$v1Id}/approve")->assertForbidden();

        $this->actingAs($hodFo)->postJson("/powerpro/uploads/{$v1Id}/request-revision", ['note' => ''])
            ->assertStatus(422);

        $this->actingAs($hodFo)->postJson("/powerpro/uploads/{$v1Id}/request-revision", [
            'note' => 'Mohon pastikan angka Complimentary sesuai night audit.',
        ])->assertOk()
            ->assertJsonPath('upload.status', ReportUploadStatus::RevisionNeeded->value);

        $this->actingAs($staffFo)->postJson("/powerpro/uploads/{$v1Id}/submit")->assertOk();

        $this->actingAs($hodFo)->get("/pms-report/{$v1Id}")
            ->assertOk()
            ->assertSee('Room Statistic Report')
            ->assertSee('Room Statistics')
            ->assertSee('data-pms-section="room-statistics"', false)
            ->assertSee('data-pms-detail="room-statistics"', false)
            ->assertSee('data-pms-action="approve"', false);

        $this->actingAs($hodFo)->postJson("/powerpro/uploads/{$v1Id}/approve", ['note' => 'Terverifikasi.'])
            ->assertOk()
            ->assertJsonPath('upload.status', ReportUploadStatus::Approved->value);

        $previewV2 = $this->actingAs($staffFo)->postJson('/powerpro/preview', [
            'files' => [$this->makeUploadedCopy('docs/Room Static/RS 1 Nov.XLS', 'RS 1 Nov.XLS')],
        ])->assertOk()
            ->assertJsonPath('items.0.has_approved_version', true)
            ->assertJsonPath('items.0.next_version', 2);

        $v2Id = (int) $this->actingAs($staffFo)->postJson('/powerpro/commit', [
            'preview_token' => $previewV2->json('preview_token'),
        ])->assertCreated()->json('uploads.0.id');

        $this->actingAs($hodFo)->postJson("/powerpro/uploads/{$v2Id}/approve")->assertOk();

        $this->assertSame(ReportUploadStatus::Superseded, ReportUpload::findOrFail($v1Id)->status);
        $this->assertSame(ReportUploadStatus::Approved, ReportUpload::findOrFail($v2Id)->status);
    }

    public function test_it_admin_import_publishes_directly_even_when_report_requires_approval(): void
    {
        $this->setImportAccess(PowerProReportType::Rs, ReportImporter::Department, requiresApproval: true);
        $itAdmin = $this->user('it.admin@swissbel.local');

        $preview = $this->actingAs($itAdmin)->postJson('/powerpro/preview', [
            'files' => [$this->makeUploadedCopy('docs/Room Static/RS 2 Nov.XLS', 'RS 2 Nov.XLS')],
        ])->assertOk()
            ->assertJsonPath('items.0.publishes_immediately', true);

        $this->actingAs($itAdmin)->postJson('/powerpro/commit', [
            'preview_token' => $preview->json('preview_token'),
        ])->assertCreated()
            ->assertJsonPath('uploads.0.status', ReportUploadStatus::Approved->value);
    }

    public function test_published_imports_can_only_be_deleted_by_it_admin_or_reviewing_hod(): void
    {
        $this->setImportAccess(PowerProReportType::Drr, ReportImporter::Department, requiresApproval: true);
        $itAdmin = $this->user('it.admin@swissbel.local');
        $staffFin = $this->user('staff.fin@swissbel.local');
        $hodFin = $this->user('hod.fin@swissbel.local');

        $published = ReportUpload::factory()->drr()->approved($hodFin)->create([
            'uploaded_by' => $staffFin->id,
            'report_date' => '2026-11-02',
        ]);
        $other = ReportUpload::factory()->drr()->approved($hodFin)->create([
            'uploaded_by' => $staffFin->id,
            'report_date' => '2026-11-03',
        ]);

        $this->actingAs($staffFin)->deleteJson("/powerpro/uploads/{$published->id}")->assertForbidden();
        $this->actingAs($hodFin)->deleteJson("/powerpro/uploads/{$published->id}")->assertOk();
        $this->actingAs($itAdmin)->postJson('/powerpro/uploads/bulk-delete', ['ids' => [$other->id]])
            ->assertOk()
            ->assertJsonPath('deleted_ids.0', $other->id);

        $this->assertSame(0, ReportUpload::count());
    }

    private function user(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    private function setImportAccess(PowerProReportType $type, ReportImporter $importer, bool $requiresApproval): void
    {
        ReportTypeSetting::updateOrCreate(
            ['report_type' => $type->value],
            ['importer' => $importer, 'requires_approval' => $requiresApproval]
        );
    }

    private function makeUploadedCopy(string $relativePath, string $clientName): UploadedFile
    {
        $source = base_path($relativePath);
        $tmp = tempnam(sys_get_temp_dir(), 'pp_up_');
        copy($source, $tmp);

        return new UploadedFile($tmp, $clientName, 'application/vnd.ms-excel', null, true);
    }

    private function makeTruncatedPdfUpload(string $clientName): UploadedFile
    {
        $tmp = tempnam(sys_get_temp_dir(), 'pp_pdf_');
        file_put_contents($tmp, PowerProDrrRsParserTest::truncatedPdfBytes());

        return new UploadedFile($tmp, $clientName, 'application/vnd.ms-excel', null, true);
    }
}
