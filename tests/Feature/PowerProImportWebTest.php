<?php

namespace Tests\Feature;

use App\Enums\ReportUploadStatus;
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

    public function test_sidebar_and_drr_rs_modules_respect_rbac_for_all_roles(): void
    {
        $staffFin = User::where('email', 'staff.fin@swissbel.local')->firstOrFail();
        $hodFin = User::where('email', 'hod.fin@swissbel.local')->firstOrFail();
        $staffFo = User::where('email', 'staff.fo@swissbel.local')->firstOrFail();
        $staffFnb = User::where('email', 'staff.fnb@swissbel.local')->firstOrFail();
        $gm = User::where('email', 'gm@swissbel.local')->firstOrFail();

        // Staff FIN membuka menu Daily Revenue Report (bukan halaman "Import Power Pro"):
        // modul DRR tampil dengan upload aktif dan approval tersembunyi.
        $this->actingAs($staffFin)->get('/?tab=drr')
            ->assertOk()
            ->assertSee('id="drr-root"', false)
            ->assertSee('data-report-type="DRR"', false)
            ->assertSee('data-can-upload="1"', false)
            ->assertSee('data-can-review="0"', false)
            ->assertSee('data-tab="drr"', false)
            ->assertSee('Daily Revenue Report')
            ->assertDontSee('Import Power Pro');

        // HOD FIN melihat antrean Menunggu Approval pada modul DRR (review=1).
        $this->actingAs($hodFin)->get('/?tab=drr')
            ->assertOk()
            ->assertSee('id="drr-root"', false)
            ->assertSee('data-can-review="1"', false)
            ->assertSee('data-pp-panel="approval"', false);

        // Staff FO membuka menu Room Statistic Report, bukan DRR.
        $this->actingAs($staffFo)->get('/?tab=rs')
            ->assertOk()
            ->assertSee('id="rs-root"', false)
            ->assertSee('data-report-type="RS"', false)
            ->assertSee('data-can-upload="1"', false)
            ->assertSee('data-tab="rs"', false)
            ->assertDontSee('id="drr-root"', false);

        // Staff F&B tidak memiliki akses ke modul maupun endpoint API Power Pro.
        $this->actingAs($staffFnb)->get('/?tab=drr')
            ->assertOk()
            ->assertDontSee('id="drr-root"', false)
            ->assertDontSee('id="rs-root"', false);

        $this->actingAs($staffFnb)->getJson('/powerpro/uploads')->assertForbidden();

        // GM melihat kedua modul dengan hak unggah & review penuh.
        $this->actingAs($gm)->get('/?tab=drr')
            ->assertOk()
            ->assertSee('id="drr-root"', false)
            ->assertSee('id="rs-root"', false)
            ->assertSee('data-can-upload="1"', false)
            ->assertSee('data-can-review="1"', false);
    }

    public function test_preview_rejects_file_that_does_not_match_the_selected_module(): void
    {
        $gm = User::where('email', 'gm@swissbel.local')->firstOrFail();

        // File RS diunggah lewat modul DRR -> ditolak dengan arahan menu yang benar.
        $this->actingAs($gm)->postJson('/powerpro/preview', [
            'expected_type' => 'DRR',
            'files' => [$this->makeUploadedCopy('docs/Room Static/RS 1 Nov.XLS', 'RS 1 Nov.XLS')],
        ])->assertStatus(422)
            ->assertJsonPath('valid_count', 0)
            ->assertJsonPath('error_count', 1)
            ->assertJsonPath('items.0.error_code', 'unexpected_report_type')
            ->assertJsonPath('items.0.details.expected_type', 'DRR')
            ->assertJsonPath('items.0.details.detected_type', 'RS');
    }

    public function test_bulk_preview_handles_mixed_valid_drr_and_disguised_pdf_and_commits_cleanly(): void
    {
        $staffFin = User::where('email', 'staff.fin@swissbel.local')->firstOrFail();

        // File PDF berkedok .XLS saja -> langsung ditolak 422 dengan detail terpotong.
        $corruptOnly = $this->actingAs($staffFin)->postJson('/powerpro/preview', [
            'files' => [$this->makeTruncatedPdfUpload('Receiving Nov26.XLS')],
        ]);

        $corruptOnly->assertStatus(422)
            ->assertJsonPath('valid_count', 0)
            ->assertJsonPath('error_count', 1)
            ->assertJsonPath('items.0.error_code', 'magic_bytes_mismatch_pdf_as_xls');
        $this->assertStringContainsString('Page 28 of 87', (string) $corruptOnly->json('items.0.error'));

        // Bulk campuran: 1 DRR valid + 1 PDF korup berkedok .XLS.
        $previewRes = $this->actingAs($staffFin)->postJson('/powerpro/preview', [
            'files' => [
                $this->makeUploadedCopy('docs/Daily Report Revenue/DRR 1 Nov.XLS', 'DRR 1 Nov.XLS'),
                $this->makeTruncatedPdfUpload('Receiving Nov26.XLS'),
            ],
        ]);

        $previewRes->assertOk()
            ->assertJsonPath('valid_count', 1)
            ->assertJsonPath('error_count', 1)
            ->assertJsonPath('items.0.ok', true)
            ->assertJsonPath('items.0.report_type', 'DRR')
            ->assertJsonPath('items.0.report_date', '2026-11-01')
            ->assertJsonPath('items.0.summary.room_revenue_today', 83266410)
            ->assertJsonPath('items.1.ok', false)
            ->assertJsonPath('items.1.error_code', 'magic_bytes_mismatch_pdf_as_xls');

        // Preview membawa seluruh baris metrik (urut sesuai file) agar staff bisa mencocokkan dengan Excel.
        $previewMetrics = collect($previewRes->json('items.0.metrics'));
        $this->assertCount((int) $previewRes->json('items.0.metrics_count'), $previewMetrics);
        $this->assertSame($previewMetrics->pluck('sort_order')->sort()->values()->all(), $previewMetrics->pluck('sort_order')->all());
        $roomTotal = $previewMetrics->firstWhere('metric_key', 'total_room_revenue');
        $this->assertSame('Room Revenue', $roomTotal['section']);
        $this->assertSame('subtotal', $roomTotal['row_type']);
        $this->assertEquals(83266410, $roomTotal['today_val']);

        $token = (string) $previewRes->json('preview_token');

        $commitRes = $this->actingAs($staffFin)->postJson('/powerpro/commit', [
            'preview_token' => $token,
            'intent' => 'submit',
            'selected_indices' => [0],
        ]);

        $commitRes->assertCreated()
            ->assertJsonCount(1, 'uploads')
            ->assertJsonPath('uploads.0.report_type', 'DRR')
            ->assertJsonPath('uploads.0.status', ReportUploadStatus::WaitingApproval->value);

        $upload = ReportUpload::firstOrFail();
        Storage::disk('local')->assertExists($upload->stored_path);
        $this->assertGreaterThan(100, $upload->dailyMetrics()->count());
    }

    public function test_full_four_step_approval_revision_and_supersede_workflow_over_http(): void
    {
        $staffFo = User::where('email', 'staff.fo@swissbel.local')->firstOrFail();
        $hodFo = User::where('email', 'hod.fo@swissbel.local')->firstOrFail();
        $hodFin = User::where('email', 'hod.fin@swissbel.local')->firstOrFail();

        // Langkah 1-3: FO staff unggah RS 1 Nov sebagai Draft, lalu Submit.
        $previewV1 = $this->actingAs($staffFo)->postJson('/powerpro/preview', [
            'files' => [$this->makeUploadedCopy('docs/Room Static/RS 1 Nov.XLS', 'RS 1 Nov.XLS')],
        ])->assertOk();

        $commitV1 = $this->actingAs($staffFo)->postJson('/powerpro/commit', [
            'preview_token' => $previewV1->json('preview_token'),
            'intent' => 'draft',
        ])->assertCreated();

        $v1Id = (int) $commitV1->json('uploads.0.id');
        $this->assertSame(ReportUploadStatus::Draft->value, $commitV1->json('uploads.0.status'));

        $this->actingAs($staffFo)->postJson("/powerpro/uploads/{$v1Id}/submit")
            ->assertOk()
            ->assertJsonPath('upload.status', ReportUploadStatus::WaitingApproval->value);

        // HOD departemen lain (FIN) & Staff FO sendiri ditolak saat mencoba approve RS.
        $this->actingAs($hodFin)->postJson("/powerpro/uploads/{$v1Id}/approve")->assertForbidden();
        $this->actingAs($staffFo)->postJson("/powerpro/uploads/{$v1Id}/approve")->assertForbidden();

        // HOD FO meminta revisi tanpa catatan -> ditolak 422.
        $this->actingAs($hodFo)->postJson("/powerpro/uploads/{$v1Id}/request-revision", ['note' => ''])
            ->assertStatus(422);

        // HOD FO meminta revisi dengan catatan -> status revision_needed.
        $this->actingAs($hodFo)->postJson("/powerpro/uploads/{$v1Id}/request-revision", [
            'note' => 'Mohon pastikan angka Complimentary sesuai night audit.',
        ])->assertOk()
            ->assertJsonPath('upload.status', ReportUploadStatus::RevisionNeeded->value)
            ->assertJsonPath('upload.review_note', 'Mohon pastikan angka Complimentary sesuai night audit.');

        // Staff FO submit ulang -> HOD FO inspeksi detail metrik -> Approve v1.
        $this->actingAs($staffFo)->postJson("/powerpro/uploads/{$v1Id}/submit")->assertOk();

        $this->actingAs($hodFo)->getJson("/powerpro/uploads/{$v1Id}")
            ->assertOk()
            ->assertJsonPath('upload.report_type', 'RS')
            ->assertJsonPath('upload.parsed_summary.room_sold_today', 134)
            ->assertJsonPath('metrics.0.sort_order', 1)
            ->assertJsonPath('metrics.0.section', 'Room Statistics');

        $this->actingAs($hodFo)->postJson("/powerpro/uploads/{$v1Id}/approve", [
            'note' => 'Terverifikasi.',
        ])->assertOk()
            ->assertJsonPath('upload.status', ReportUploadStatus::Approved->value);

        // Unggah revisi v2 di tanggal sama -> preview menampilkan peringatan revisi -> Approve v2 -> v1 otomatis Superseded.
        $previewV2 = $this->actingAs($staffFo)->postJson('/powerpro/preview', [
            'files' => [$this->makeUploadedCopy('docs/Room Static/RS 1 Nov.XLS', 'RS 1 Nov.XLS')],
        ])->assertOk()
            ->assertJsonPath('items.0.is_revision', true)
            ->assertJsonPath('items.0.has_approved_version', true)
            ->assertJsonPath('items.0.next_version', 2);

        $commitV2 = $this->actingAs($staffFo)->postJson('/powerpro/commit', [
            'preview_token' => $previewV2->json('preview_token'),
            'intent' => 'submit',
        ])->assertCreated();

        $v2Id = (int) $commitV2->json('uploads.0.id');

        $this->actingAs($hodFo)->postJson("/powerpro/uploads/{$v2Id}/approve")
            ->assertOk()
            ->assertJsonPath('upload.status', ReportUploadStatus::Approved->value);

        $this->assertSame(ReportUploadStatus::Superseded, ReportUpload::findOrFail($v1Id)->status);
        $this->assertSame(ReportUploadStatus::Approved, ReportUpload::findOrFail($v2Id)->status);
    }

    public function test_staff_can_delete_own_draft_but_cannot_delete_approved_upload(): void
    {
        $staffFin = User::where('email', 'staff.fin@swissbel.local')->firstOrFail();
        $hodFin = User::where('email', 'hod.fin@swissbel.local')->firstOrFail();

        $preview = $this->actingAs($staffFin)->postJson('/powerpro/preview', [
            'files' => [$this->makeUploadedCopy('docs/Daily Report Revenue/DRR 2 Nov.XLS', 'DRR 2 Nov.XLS')],
        ])->assertOk();

        $commit = $this->actingAs($staffFin)->postJson('/powerpro/commit', [
            'preview_token' => $preview->json('preview_token'),
            'intent' => 'draft',
        ])->assertCreated();

        $draftId = (int) $commit->json('uploads.0.id');
        $storedPath = ReportUpload::findOrFail($draftId)->stored_path;

        $this->actingAs($staffFin)->deleteJson("/powerpro/uploads/{$draftId}")->assertOk();
        $this->assertDatabaseMissing('report_uploads', ['id' => $draftId]);
        Storage::disk('local')->assertMissing($storedPath);

        // Approved upload tidak bisa dihapus oleh staff, tapi bisa dihapus oleh HOD departemennya.
        $approved = ReportUpload::factory()->drr()->approved($hodFin)->create([
            'uploaded_by' => $staffFin->id,
            'report_date' => '2026-11-02',
        ]);
        $this->actingAs($staffFin)->deleteJson("/powerpro/uploads/{$approved->id}")->assertForbidden();
        $this->actingAs($hodFin)->deleteJson("/powerpro/uploads/{$approved->id}")
            ->assertOk()
            ->assertJsonPath('deleted_ids.0', $approved->id);
        $this->assertDatabaseMissing('report_uploads', ['id' => $approved->id]);
    }

    public function test_hod_can_bulk_delete_reports_in_own_department_and_cannot_delete_other_departments(): void
    {
        $hodFin = User::where('email', 'hod.fin@swissbel.local')->firstOrFail();
        $staffFin = User::where('email', 'staff.fin@swissbel.local')->firstOrFail();
        $staffFo = User::where('email', 'staff.fo@swissbel.local')->firstOrFail();

        $drr1 = ReportUpload::factory()->drr()->waitingApproval()->create(['uploaded_by' => $staffFin->id, 'report_date' => '2026-11-01']);
        $drr2 = ReportUpload::factory()->drr()->approved($hodFin)->create(['uploaded_by' => $staffFin->id, 'report_date' => '2026-11-02']);
        $rs1 = ReportUpload::factory()->rs()->create(['uploaded_by' => $staffFo->id, 'report_date' => '2026-11-01']);

        $this->actingAs($hodFin)->postJson('/powerpro/uploads/bulk-delete', [
            'ids' => [$drr1->id, $drr2->id, $rs1->id],
        ])->assertOk()
            ->assertJsonPath('skipped_count', 1);

        $this->assertDatabaseMissing('report_uploads', ['id' => $drr1->id]);
        $this->assertDatabaseMissing('report_uploads', ['id' => $drr2->id]);
        $this->assertDatabaseHas('report_uploads', ['id' => $rs1->id]);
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
