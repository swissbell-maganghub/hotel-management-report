<?php

// [RECEIVING-ANALYSIS] Feature test: akses Finance-only, payload, dan rumus Excel.

namespace Tests\Feature;

use App\Models\DepartmentReport;
use App\Models\ReceivingAllocation;
use App\Models\ReceivingBatch;
use App\Models\ReceivingDocument;
use App\Models\ReceivingItem;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReceivingAnalysisTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['hotel.legacy_receiving_tab' => true]);
        $this->seed(DatabaseSeeder::class);
    }

    public function test_it_admin_can_access_receiving_analysis_tab(): void
    {
        $admin = User::where('email', 'it.admin@swissbel.local')->firstOrFail();

        $res = $this->actingAs($admin)->get('/?tab=receiving');

        $res->assertOk();
        $res->assertSee('id="receiving-root"', false);
        $res->assertSee('id="receiving-documents-table"', false);
        $res->assertSee('id="receiving-items-table"', false);
        $res->assertSee('id="receiving-suppliers-table"', false);
        $res->assertSee('id="receiving-allocations-table"', false);
        $res->assertSee('id="receiving-chart-trend"', false);
        $res->assertSee('id="receiving-share-chart"', false);
        $res->assertSee('Receiving Analysis');
    }

    public function test_finance_staff_sees_the_module_and_the_payload(): void
    {
        $staff = User::where('email', 'staff.fin@swissbel.local')->firstOrFail();

        $res = $this->actingAs($staff)->get('/?tab=receiving');

        $res->assertOk();
        $res->assertSee('id="receiving-root"', false);
        $res->assertSee('data-input-only="1"', false);
        $res->assertDontSee('id="receiving-chart-trend"', false);
        $res->assertSee('data-tab="receiving"', false);
        $res->assertSee('data-can-review="0"', false);
        $res->assertSee('data-can-approve="0"', false);
        // Payload batch & dokumen contoh ikut terkirim ke browser.
        $res->assertSee('RCV-202610');
        $res->assertSee('62043');
        $res->assertSee('62044');
    }

    public function test_gm_has_full_receiving_access_like_it_admin(): void
    {
        $gm = User::where('email', 'gm@swissbel.local')->firstOrFail();

        $res = $this->actingAs($gm)->get('/?tab=receiving');

        $res->assertOk();
        $res->assertSee('id="receiving-root"', false);
        $res->assertSee('data-can-approve="1"', false);
        $this->assertTrue($gm->canModifyReceiving());
        $this->assertTrue($gm->canApproveReceiving());
    }

    public function test_fnb_staff_cannot_see_receiving(): void
    {
        $staffFnb = User::where('email', 'staff.fnb@swissbel.local')->firstOrFail();

        $res = $this->actingAs($staffFnb)->get('/?tab=receiving');

        $res->assertOk();
        $res->assertDontSee('id="receiving-root"', false);
        $res->assertDontSee('Receiving Analysis');
        $this->assertFalse($staffFnb->canAccessReceiving());
    }

    public function test_finance_hod_can_review_but_not_approve(): void
    {
        $hod = User::where('email', 'hod.fin@swissbel.local')->firstOrFail();

        $res = $this->actingAs($hod)->get('/?tab=receiving');

        $res->assertOk();
        $res->assertSee('id="receiving-root"', false);
        $res->assertSee('data-can-review="1"', false);
        $res->assertSee('data-can-approve="0"', false);
        $this->assertTrue($hod->canModifyReceiving());
        $this->assertFalse($hod->canApproveReceiving());
    }

    public function test_sample_document_follows_the_excel_formula(): void
    {
        $doc = ReceivingDocument::where('doc_serial', '62043')->with('items')->firstOrFail();

        $this->assertSame(3, $doc->items->count());
        $this->assertEquals(1145500, $doc->subtotal);

        $beef = $doc->items->firstWhere('part_number', 'F6010044');
        $this->assertNotNull($beef);
        $this->assertSame(3.5, $beef->quantity);
        $this->assertSame(472500.0, $beef->amount);

        // qty_f + qty_l lalu dikali harga, sama dengan file contoh.
        $this->assertSame(3.5, ReceivingItem::totalQuantity(3, 0.5));
        $this->assertSame(472500.0, ReceivingItem::amountFor(3, 0.5, 135000));
    }

    public function test_receiving_batch_status_follows_its_department_report(): void
    {
        $batch = ReceivingBatch::where('period_month', '2026-11')->firstOrFail();
        $report = $batch->report;

        $this->assertNotNull($report);
        $this->assertSame('submitted', $batch->status);

        $report->update([
            'status' => DepartmentReport::STATUS_REVIEWED,
            'reviewed_by' => User::where('email', 'hod.fin@swissbel.local')->value('id'),
            'reviewed_at' => now(),
        ]);

        $this->assertSame('reviewed', $batch->fresh()->status);
    }

    // --- Alur persetujuan: Ajukan -> Review HOD -> Approve GM -----------------

    public function test_finance_staff_can_submit_a_draft_batch(): void
    {
        $staff = User::where('email', 'staff.fin@swissbel.local')->firstOrFail();
        $batch = ReceivingBatch::where('period_month', '2026-12')->firstOrFail();

        $this->assertSame(ReceivingBatch::STATUS_DRAFT, $batch->status);

        $res = $this->actingAs($staff)->postJson("/receiving/{$batch->id}/submit");

        $res->assertOk();
        $res->assertJsonPath('batch.status', ReceivingBatch::STATUS_SUBMITTED);

        $batch->refresh();
        $this->assertSame(ReceivingBatch::STATUS_SUBMITTED, $batch->status);
        $this->assertNotNull($batch->submitted_at);
        $this->assertSame(DepartmentReport::STATUS_SUBMITTED, $batch->report->status);

        $this->assertDatabaseHas('report_histories', [
            'department_report_id' => $batch->report->id,
            'action' => 'submitted',
            'to_status' => DepartmentReport::STATUS_SUBMITTED,
        ]);
    }

    public function test_fnb_staff_cannot_submit_a_receiving_batch(): void
    {
        $staffFnb = User::where('email', 'staff.fnb@swissbel.local')->firstOrFail();
        $batch = ReceivingBatch::where('period_month', '2026-12')->firstOrFail();

        $this->actingAs($staffFnb)->postJson("/receiving/{$batch->id}/submit")->assertForbidden();

        $this->assertSame(ReceivingBatch::STATUS_DRAFT, $batch->fresh()->status);
    }

    public function test_finance_hod_can_review_a_submitted_batch(): void
    {
        $hod = User::where('email', 'hod.fin@swissbel.local')->firstOrFail();
        $batch = ReceivingBatch::where('period_month', '2026-11')->firstOrFail();

        $this->assertSame(ReceivingBatch::STATUS_SUBMITTED, $batch->status);

        $res = $this->actingAs($hod)->postJson("/receiving/{$batch->id}/review", [
            'decision' => 'reviewed',
            'note' => 'Harga satuan sudah sesuai kontrak.',
        ]);

        $res->assertOk();
        $res->assertJsonPath('batch.status', ReceivingBatch::STATUS_REVIEWED);

        $batch->refresh();
        $this->assertSame(ReceivingBatch::STATUS_REVIEWED, $batch->status);
        $this->assertSame($hod->id, $batch->reviewed_by);
        $this->assertNotNull($batch->reviewed_at);
        $this->assertSame('Harga satuan sudah sesuai kontrak.', $batch->review_note);
        $this->assertSame(DepartmentReport::STATUS_REVIEWED, $batch->report->status);
    }

    public function test_finance_hod_cannot_approve_a_batch(): void
    {
        $hod = User::where('email', 'hod.fin@swissbel.local')->firstOrFail();
        $batch = ReceivingBatch::where('period_month', '2026-11')->firstOrFail();

        $this->actingAs($hod)
            ->postJson("/receiving/{$batch->id}/approve", ['decision' => 'approved'])
            ->assertForbidden();

        $this->assertSame(ReceivingBatch::STATUS_SUBMITTED, $batch->fresh()->status);
    }

    public function test_gm_can_approve_a_reviewed_batch(): void
    {
        $gm = User::where('email', 'gm@swissbel.local')->firstOrFail();
        $batch = ReceivingBatch::where('period_month', '2026-10')->firstOrFail();

        $this->assertSame(ReceivingBatch::STATUS_REVIEWED, $batch->status);

        $res = $this->actingAs($gm)->postJson("/receiving/{$batch->id}/approve", [
            'decision' => 'approved',
        ]);

        $res->assertOk();
        $res->assertJsonPath('batch.status', ReceivingBatch::STATUS_APPROVED);

        $batch->refresh();
        $this->assertSame(ReceivingBatch::STATUS_APPROVED, $batch->status);
        $this->assertSame($gm->id, $batch->approved_by);
        $this->assertNotNull($batch->approved_at);
        $this->assertSame(DepartmentReport::STATUS_APPROVED, $batch->report->status);
    }

    public function test_gm_cannot_approve_a_batch_that_has_not_been_reviewed(): void
    {
        $gm = User::where('email', 'gm@swissbel.local')->firstOrFail();
        $batch = ReceivingBatch::where('period_month', '2026-11')->firstOrFail();

        $this->actingAs($gm)
            ->postJson("/receiving/{$batch->id}/approve", ['decision' => 'approved'])
            ->assertStatus(422);

        $this->assertSame(ReceivingBatch::STATUS_SUBMITTED, $batch->fresh()->status);
    }

    public function test_returning_a_batch_requires_a_note(): void
    {
        $hod = User::where('email', 'hod.fin@swissbel.local')->firstOrFail();
        $batch = ReceivingBatch::where('period_month', '2026-11')->firstOrFail();

        $this->actingAs($hod)
            ->postJson("/receiving/{$batch->id}/review", ['decision' => 'returned', 'note' => '  '])
            ->assertStatus(422);

        $this->assertSame(ReceivingBatch::STATUS_SUBMITTED, $batch->fresh()->status);
        $this->assertNull($batch->fresh()->reviewed_at);
    }

    public function test_gm_return_sends_the_batch_back_and_resubmitting_clears_the_review(): void
    {
        $gm = User::where('email', 'gm@swissbel.local')->firstOrFail();
        $staff = User::where('email', 'staff.fin@swissbel.local')->firstOrFail();
        $batch = ReceivingBatch::where('period_month', '2026-10')->firstOrFail();

        $this->actingAs($gm)->postJson("/receiving/{$batch->id}/approve", [
            'decision' => 'returned',
            'note' => 'Lampiran nota belum lengkap.',
        ])->assertOk()->assertJsonPath('batch.status', ReceivingBatch::STATUS_RETURNED);

        $batch->refresh();
        $this->assertSame(ReceivingBatch::STATUS_RETURNED, $batch->status);
        $this->assertSame('Lampiran nota belum lengkap.', $batch->review_note);
        $this->assertSame(DepartmentReport::STATUS_RETURNED, $batch->report->status);

        // Staf memperbaiki lalu mengajukan ulang: jejak review sebelumnya dibersihkan.
        $this->actingAs($staff)
            ->postJson("/receiving/{$batch->id}/submit")
            ->assertOk()
            ->assertJsonPath('batch.status', ReceivingBatch::STATUS_SUBMITTED);

        $batch->refresh();
        $this->assertSame(ReceivingBatch::STATUS_SUBMITTED, $batch->status);
        $this->assertNull($batch->reviewed_by);
        $this->assertNull($batch->reviewed_at);
        $this->assertNull($batch->review_note);
        $this->assertNull($batch->approved_by);
        $this->assertNull($batch->approved_at);
        $this->assertSame(DepartmentReport::STATUS_SUBMITTED, $batch->report->status);
    }

    public function test_hod_can_finish_review_after_marking_the_report_in_review(): void
    {
        $hod = User::where('email', 'hod.fin@swissbel.local')->firstOrFail();
        $batch = ReceivingBatch::where('period_month', '2026-11')->firstOrFail();

        // HOD menandai "sedang diperiksa" dari tab Laporan Departemen; batch ikut in_review.
        $this->actingAs($hod)->postJson("/reports/{$batch->department_report_id}/review", ['decision' => 'in_review'])->assertOk();
        $this->assertSame(ReceivingBatch::STATUS_IN_REVIEW, $batch->fresh()->status);

        $this->actingAs($hod)->postJson("/receiving/{$batch->id}/review", ['decision' => 'reviewed'])
            ->assertOk()
            ->assertJsonPath('batch.status', ReceivingBatch::STATUS_REVIEWED);
    }

    public function test_seeded_batches_belong_to_finance_users_and_real_group_codes(): void
    {
        $finId = User::financeDepartmentId();

        ReceivingBatch::with('report.creator')->get()->each(function (ReceivingBatch $batch) use ($finId): void {
            $this->assertSame($finId, $batch->report->creator->department_id, $batch->batch_code);
        });

        // Kode grup alokasi = prefiks part number, seperti file contoh (F601 Beef, B103 Mineral Water).
        $this->assertSame(['Beef'], ReceivingAllocation::where('group_code', 'F601')->distinct()->pluck('group_name')->all());
        $this->assertSame(['Mineral Water'], ReceivingAllocation::where('group_code', 'B103')->distinct()->pluck('group_name')->all());
    }
}
