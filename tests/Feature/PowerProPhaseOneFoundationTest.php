<?php

namespace Tests\Feature;

use App\Enums\MetricRowType;
use App\Enums\PowerProReportType;
use App\Enums\ReportImporter;
use App\Enums\ReportUploadStatus;
use App\Models\Department;
use App\Models\PowerProDailyMetric;
use App\Models\ReportTypeSetting;
use App\Models\ReportUpload;
use App\Models\ReportUploadBatch;
use App\Models\User;
use App\Models\UserDepartmentPermission;
use Database\Seeders\CoreSystemSeeder;
use Database\Seeders\DemoDataSeeder;
use Database\Seeders\PowerProAccessSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use Tests\TestCase;

class PowerProPhaseOneFoundationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CoreSystemSeeder::class);
        $this->seed(DemoDataSeeder::class);
        $this->seed(PowerProAccessSeeder::class);
    }

    public function test_powerpro_models_and_relationships_persist_high_precision_drr_and_rs_metrics(): void
    {
        $fin = Department::where('code', 'FIN')->firstOrFail();
        $fo = Department::where('code', 'FO')->firstOrFail();
        $staffFin = User::where('email', 'staff.fin@swissbel.local')->firstOrFail();
        $staffFo = User::where('email', 'staff.fo@swissbel.local')->firstOrFail();

        $batch = ReportUploadBatch::factory()->create([
            'uploaded_by' => $staffFin->id,
            'department_id' => $fin->id,
            'total_files' => 1,
        ]);

        $drrUpload = ReportUpload::factory()->drr()->create([
            'batch_id' => $batch->id,
            'department_id' => $fin->id,
            'report_date' => '2026-11-01',
            'uploaded_by' => $staffFin->id,
        ]);

        $drrMetric = PowerProDailyMetric::factory()->grandTotal()->create([
            'report_upload_id' => $drrUpload->id,
            'report_type' => PowerProReportType::Drr,
            'report_date' => '2026-11-01',
            'section' => 'PAYMENT',
            'metric_key' => 'total_payment',
            'metric_label' => 'TOTAL PAYMENT',
            'today_val' => 206160710.00,
            'mtd_val' => 206160710.00,
            'mtd_budget' => 0.00,
            'mtd_var_pct' => -115.75,
            'ytd_val' => 69324590127.00,
            'ytd_budget' => 71312104894.00,
            'ytd_var_pct' => -2.79,
        ]);

        $rsUpload = ReportUpload::factory()->rs()->create([
            'department_id' => $fo->id,
            'report_date' => '2026-11-01',
            'uploaded_by' => $staffFo->id,
        ]);

        PowerProDailyMetric::factory()->create([
            'report_upload_id' => $rsUpload->id,
            'report_type' => PowerProReportType::Rs,
            'report_date' => '2026-11-01',
            'section' => 'Room Statistics',
            'metric_key' => 'total_room_revenue',
            'metric_label' => 'Total Room Revenue',
            'row_type' => MetricRowType::Detail,
            'today_val' => 91593051.00,
            'ytd_val' => 40598377818.00,
        ]);

        $this->assertCount(1, $batch->fresh()->uploads);
        $this->assertTrue($drrUpload->batch->is($batch));
        $this->assertTrue($fin->reportUploads()->whereKey($drrUpload->id)->exists());
        $this->assertTrue($fo->reportUploads()->whereKey($rsUpload->id)->exists());
        $this->assertSame('69324590127.00', $drrMetric->fresh()->ytd_val);
        $this->assertSame('-115.75', $drrMetric->fresh()->mtd_var_pct);
        $this->assertSame(MetricRowType::GrandTotal, $drrMetric->fresh()->row_type);
    }

    public function test_approved_scope_only_returns_approved_uploads_and_separates_drr_and_rs(): void
    {
        $hodFin = User::where('email', 'hod.fin@swissbel.local')->firstOrFail();
        $hodFo = User::where('email', 'hod.fo@swissbel.local')->firstOrFail();

        $draftDrr = ReportUpload::factory()->drr()->create(['report_date' => '2026-11-01']);
        $waitingDrr = ReportUpload::factory()->drr()->waitingApproval()->create(['report_date' => '2026-11-01', 'version' => 2]);
        $revisionDrr = ReportUpload::factory()->drr()->revisionNeeded($hodFin)->create(['report_date' => '2026-11-01', 'version' => 3]);
        $supersededDrr = ReportUpload::factory()->drr()->superseded()->create(['report_date' => '2026-11-01', 'version' => 4]);
        $approvedDrr = ReportUpload::factory()->drr()->approved($hodFin)->create(['report_date' => '2026-11-01', 'version' => 5]);
        $approvedRs = ReportUpload::factory()->rs()->approved($hodFo)->create(['report_date' => '2026-11-01', 'version' => 1]);

        foreach ([$draftDrr, $waitingDrr, $revisionDrr, $supersededDrr] as $nonApproved) {
            PowerProDailyMetric::factory()->subtotal()->create([
                'report_upload_id' => $nonApproved->id,
                'report_type' => PowerProReportType::Drr,
                'report_date' => '2026-11-01',
                'metric_key' => 'total_room_revenue',
                'today_val' => 11111111.00,
            ]);
        }

        // DRR nett room revenue (sebelum 10% SC)
        PowerProDailyMetric::factory()->subtotal()->create([
            'report_upload_id' => $approvedDrr->id,
            'report_type' => PowerProReportType::Drr,
            'report_date' => '2026-11-01',
            'metric_key' => 'total_room_revenue',
            'today_val' => 83266410.00,
        ]);

        // Detail baris di bawah DRR tidak boleh ikut tercampur saat filter subtotal
        PowerProDailyMetric::factory()->create([
            'report_upload_id' => $approvedDrr->id,
            'report_type' => PowerProReportType::Drr,
            'report_date' => '2026-11-01',
            'metric_key' => 'room_sales',
            'row_type' => MetricRowType::Detail,
            'today_val' => 82952360.00,
        ]);

        // RS room revenue (sudah termasuk 10% SC)
        PowerProDailyMetric::factory()->create([
            'report_upload_id' => $approvedRs->id,
            'report_type' => PowerProReportType::Rs,
            'report_date' => '2026-11-01',
            'metric_key' => 'total_room_revenue',
            'row_type' => MetricRowType::Detail,
            'today_val' => 91593051.00,
        ]);

        $this->assertSame(
            [$approvedDrr->id, $approvedRs->id],
            ReportUpload::approved()->orderBy('id')->pluck('id')->all()
        );

        $drrApprovedSubtotal = PowerProDailyMetric::approved()
            ->ofType(PowerProReportType::Drr)
            ->rowType(MetricRowType::Subtotal)
            ->where('metric_key', 'total_room_revenue')
            ->get();

        $rsApprovedRevenue = PowerProDailyMetric::approved()
            ->ofType(PowerProReportType::Rs)
            ->where('metric_key', 'total_room_revenue')
            ->get();

        $this->assertCount(1, $drrApprovedSubtotal);
        $this->assertSame('83266410.00', $drrApprovedSubtotal->first()->today_val);

        $this->assertCount(1, $rsApprovedRevenue);
        $this->assertSame('91593051.00', $rsApprovedRevenue->first()->today_val);
    }

    public function test_approving_new_version_supersedes_previous_approved_upload_for_same_type_and_date_only(): void
    {
        $hodFin = User::where('email', 'hod.fin@swissbel.local')->firstOrFail();
        $hodFo = User::where('email', 'hod.fo@swissbel.local')->firstOrFail();

        $drrNov1V1 = ReportUpload::factory()->drr()->approved($hodFin)->create([
            'report_date' => '2026-11-01',
            'version' => 1,
        ]);
        $rsNov1V1 = ReportUpload::factory()->rs()->approved($hodFo)->create([
            'report_date' => '2026-11-01',
            'version' => 1,
        ]);
        $drrNov2V1 = ReportUpload::factory()->drr()->approved($hodFin)->create([
            'report_date' => '2026-11-02',
            'version' => 1,
        ]);

        $nextVersion = ReportUpload::nextVersionFor(PowerProReportType::Drr, '2026-11-01');
        $this->assertSame(2, $nextVersion);

        $drrNov1V2 = ReportUpload::factory()->drr()->waitingApproval()->create([
            'report_date' => '2026-11-01',
            'version' => $nextVersion,
        ]);

        $drrNov1V2->approveBy($hodFin, 'Sudah sesuai rekonsiliasi night audit.');

        $this->assertSame(ReportUploadStatus::Superseded, $drrNov1V1->fresh()->status);
        $this->assertSame(ReportUploadStatus::Approved, $drrNov1V2->fresh()->status);
        $this->assertSame($hodFin->id, $drrNov1V2->fresh()->reviewed_by);
        $this->assertNotNull($drrNov1V2->fresh()->reviewed_at);
        $this->assertSame('Sudah sesuai rekonsiliasi night audit.', $drrNov1V2->fresh()->review_note);

        // Tanggal berbeda dan jenis laporan berbeda tetap approved
        $this->assertSame(ReportUploadStatus::Approved, $rsNov1V1->fresh()->status);
        $this->assertSame(ReportUploadStatus::Approved, $drrNov2V1->fresh()->status);
        $this->assertSame(3, ReportUpload::nextVersionFor(PowerProReportType::Drr, '2026-11-01'));
    }

    public function test_request_revision_requires_note_and_resubmission_clears_review_metadata(): void
    {
        $hodFin = User::where('email', 'hod.fin@swissbel.local')->firstOrFail();
        $upload = ReportUpload::factory()->drr()->waitingApproval()->create(['report_date' => '2026-11-01']);

        try {
            $upload->requestRevisionBy($hodFin, '   ');
            $this->fail('Expected InvalidArgumentException when revision note is blank.');
        } catch (InvalidArgumentException) {
            $this->assertSame(ReportUploadStatus::WaitingApproval, $upload->fresh()->status);
        }

        $upload->requestRevisionBy($hodFin, 'Angka Banquet belum cocok dengan night audit.');
        $upload->refresh();

        $this->assertSame(ReportUploadStatus::RevisionNeeded, $upload->status);
        $this->assertSame($hodFin->id, $upload->reviewed_by);
        $this->assertSame('Angka Banquet belum cocok dengan night audit.', $upload->review_note);

        $upload->submitForApproval();
        $upload->refresh();

        $this->assertSame(ReportUploadStatus::WaitingApproval, $upload->status);
        $this->assertNull($upload->reviewed_by);
        $this->assertNull($upload->reviewed_at);
        $this->assertNull($upload->review_note);
    }

    public function test_import_access_defaults_to_it_admin_only(): void
    {
        $itAdmin = User::where('email', 'it.admin@swissbel.local')->firstOrFail();
        $gm = User::where('email', 'gm@swissbel.local')->firstOrFail();

        $this->assertSame(PowerProReportType::cases(), $itAdmin->uploadablePowerProReportTypes());
        $this->assertTrue($itAdmin->canAccessDataHub());
        $this->assertTrue($itAdmin->canManageImportAccess());

        foreach (['staff.fin@swissbel.local', 'hod.fin@swissbel.local', 'staff.fo@swissbel.local', 'hod.fo@swissbel.local', 'gm@swissbel.local'] as $email) {
            $user = User::where('email', $email)->firstOrFail();
            $this->assertSame([], $user->uploadablePowerProReportTypes(), $email);
            $this->assertSame([], $user->reviewablePowerProReportTypes(), $email);
            $this->assertFalse($user->canAccessDataHub(), $email);
            $this->assertFalse($user->canManageImportAccess(), $email);
            $this->assertFalse(Gate::forUser($user)->allows('viewAny', ReportUpload::class), $email);
        }

        $this->assertFalse(Gate::forUser($gm)->allows('create', [ReportUpload::class, PowerProReportType::Drr]));
    }

    public function test_department_import_access_enforces_department_and_role_boundaries(): void
    {
        foreach ([PowerProReportType::Drr, PowerProReportType::Rs] as $type) {
            ReportTypeSetting::create(['report_type' => $type->value, 'importer' => ReportImporter::Department, 'requires_approval' => true]);
        }

        $fin = Department::where('code', 'FIN')->firstOrFail();
        $fo = Department::where('code', 'FO')->firstOrFail();

        $staffFin = User::where('email', 'staff.fin@swissbel.local')->firstOrFail();
        $hodFin = User::where('email', 'hod.fin@swissbel.local')->firstOrFail();
        $staffFo = User::where('email', 'staff.fo@swissbel.local')->firstOrFail();
        $hodFo = User::where('email', 'hod.fo@swissbel.local')->firstOrFail();
        $staffFnb = User::where('email', 'staff.fnb@swissbel.local')->firstOrFail();
        $gm = User::where('email', 'gm@swissbel.local')->firstOrFail();
        $itAdmin = User::where('email', 'it.admin@swissbel.local')->firstOrFail();

        $readOnlyFin = User::factory()->create([
            'role' => User::ROLE_STAFF,
            'department_id' => $fin->id,
            'is_read_only' => true,
        ]);

        $drrDraft = ReportUpload::factory()->drr()->create(['uploaded_by' => $staffFin->id, 'report_date' => '2026-11-01']);
        $drrWaiting = ReportUpload::factory()->drr()->waitingApproval()->create(['uploaded_by' => $staffFin->id, 'report_date' => '2026-11-02']);
        $rsWaiting = ReportUpload::factory()->rs()->waitingApproval()->create(['uploaded_by' => $staffFo->id, 'report_date' => '2026-11-01']);

        // Staf Finance: hanya Daily Revenue Report (Receiving Report tetap IT Admin saja).
        $this->assertTrue($staffFin->canAccessDataHub());
        $this->assertSame([PowerProReportType::Drr], $staffFin->uploadablePowerProReportTypes());
        $this->assertSame([], $staffFin->reviewablePowerProReportTypes());
        $this->assertFalse(Gate::forUser($staffFin)->allows('create', [ReportUpload::class, PowerProReportType::Rs]));
        $this->assertFalse(Gate::forUser($staffFin)->allows('create', [ReportUpload::class, PowerProReportType::Receiving]));
        $this->assertTrue(Gate::forUser($staffFin)->allows('submit', $drrDraft));
        $this->assertFalse(Gate::forUser($staffFin)->allows('review', $drrWaiting));
        $this->assertSame([$drrDraft->id, $drrWaiting->id], ReportUpload::visibleTo($staffFin)->orderBy('id')->pluck('id')->all());

        $this->assertSame([PowerProReportType::Rs], $staffFo->uploadablePowerProReportTypes());
        $this->assertSame([$rsWaiting->id], ReportUpload::visibleTo($staffFo)->pluck('id')->all());

        // Staf read-only: tidak bisa impor maupun submit.
        $this->assertFalse(Gate::forUser($readOnlyFin)->allows('create', [ReportUpload::class, PowerProReportType::Drr]));
        $this->assertFalse(Gate::forUser($readOnlyFin)->allows('submit', $drrDraft));

        // Staf F&B: tidak punya akses Data Hub.
        $this->assertFalse($staffFnb->canAccessDataHub());
        $this->assertSame([], ReportUpload::visibleTo($staffFnb)->pluck('id')->all());

        // HOD hanya me-review laporan departemennya sendiri.
        $this->assertTrue(Gate::forUser($hodFin)->allows('review', $drrWaiting));
        $this->assertFalse(Gate::forUser($hodFin)->allows('review', $drrDraft));
        $this->assertFalse(Gate::forUser($hodFin)->allows('review', $rsWaiting));
        $this->assertTrue(Gate::forUser($hodFo)->allows('review', $rsWaiting));
        $this->assertFalse(Gate::forUser($hodFo)->allows('review', $drrWaiting));

        // GM: approver & pembaca, bukan pengimpor. IT Admin: semuanya.
        $this->assertSame([], $gm->uploadablePowerProReportTypes());
        $this->assertSame([PowerProReportType::Drr, PowerProReportType::Rs], $gm->reviewablePowerProReportTypes());
        $this->assertTrue(Gate::forUser($gm)->allows('review', $rsWaiting));
        $this->assertCount(count(PowerProReportType::cases()), $itAdmin->uploadablePowerProReportTypes());
        $this->assertCount(3, ReportUpload::visibleTo($itAdmin)->get());

        // Izin departemen tambahan: staf F&B diberi input FO -> bisa impor Room Statistic Report.
        UserDepartmentPermission::create([
            'user_id' => $staffFnb->id,
            'department_id' => $fo->id,
            'access_level' => UserDepartmentPermission::LEVEL_INPUT,
        ]);
        $staffFnb->load('extraPermissions');

        $this->assertTrue($staffFnb->canUploadPowerPro(PowerProReportType::Rs));
        $this->assertFalse($staffFnb->canUploadPowerPro(PowerProReportType::Drr));
    }
}
