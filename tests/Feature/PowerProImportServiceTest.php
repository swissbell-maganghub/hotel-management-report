<?php

namespace Tests\Feature;

use App\Enums\PowerProReportType;
use App\Enums\ReportUploadStatus;
use App\Exceptions\PowerProImportException;
use App\Models\AuditLog;
use App\Models\PowerProDailyMetric;
use App\Models\ReportUpload;
use App\Models\User;
use App\Services\PowerPro\PowerProImportService;
use Database\Seeders\CoreSystemSeeder;
use Database\Seeders\DemoDataSeeder;
use Database\Seeders\PowerProAccessSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PowerProImportServiceTest extends TestCase
{
    use RefreshDatabase;

    private PowerProImportService $service;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(CoreSystemSeeder::class);
        $this->seed(DemoDataSeeder::class);
        $this->seed(PowerProAccessSeeder::class);
        $this->service = app(PowerProImportService::class);
    }

    public function test_finance_staff_can_preview_and_store_bulk_drr_files_and_detect_revisions(): void
    {
        $staffFin = User::where('email', 'staff.fin@swissbel.local')->firstOrFail();
        $hodFin = User::where('email', 'hod.fin@swissbel.local')->firstOrFail();

        $preview = $this->service->previewFile(base_path('docs/Daily Report Revenue/DRR 1 Nov.XLS'), 'DRR 1 Nov.XLS', $staffFin);

        $this->assertSame('DRR', $preview['report_type']);
        $this->assertSame('FIN', $preview['department_code']);
        $this->assertSame('2026-11-01', $preview['report_date']);
        $this->assertFalse($preview['is_revision']);
        $this->assertFalse($preview['has_approved_version']);
        $this->assertSame(1, $preview['next_version']);
        $this->assertSame(83266410.0, $preview['summary']['room_revenue_today']);

        $batch = $this->service->storeBatchFromPaths([
            ['path' => base_path('docs/Daily Report Revenue/DRR 1 Nov.XLS'), 'original_filename' => 'DRR 1 Nov.XLS'],
            ['path' => base_path('docs/Daily Report Revenue/DRR 2 Nov.XLS'), 'original_filename' => 'DRR 2 Nov.XLS'],
            ['path' => base_path('docs/Daily Report Revenue/DRR 3 Nov.XLS'), 'original_filename' => 'DRR 3 Nov.XLS'],
        ], $staffFin, submitImmediately: true);

        $this->assertSame(3, $batch->total_files);
        $this->assertNotNull($batch->department_id);
        $this->assertCount(3, $batch->uploads);

        foreach ($batch->uploads as $upload) {
            $this->assertSame(ReportUploadStatus::WaitingApproval, $upload->status);
            Storage::disk('local')->assertExists($upload->stored_path);
            $this->assertGreaterThan(100, $upload->dailyMetrics()->count());
        }

        // Data waiting_approval tidak boleh bocor ke scope approved().
        $this->assertSame(0, PowerProDailyMetric::approved()->count());

        // HOD approve DRR 1 Nov -> masuk scope approved().
        $drr1 = $batch->uploads->first(fn (ReportUpload $u): bool => $u->report_date?->toDateString() === '2026-11-01');
        $drr1->approveBy($hodFin, 'OK');

        $this->assertGreaterThan(100, PowerProDailyMetric::approved()->ofType(PowerProReportType::Drr)->count());

        // Preview ulang file tanggal yang sama memicu peringatan revisi & duplikat hash.
        $rePreview = $this->service->previewFile(base_path('docs/Daily Report Revenue/DRR 1 Nov.XLS'), 'DRR 1 Nov.XLS', $staffFin);
        $this->assertTrue($rePreview['is_revision']);
        $this->assertTrue($rePreview['has_approved_version']);
        $this->assertTrue($rePreview['duplicate_hash_warning']);
        $this->assertSame(2, $rePreview['next_version']);

        $this->assertSame(3, AuditLog::where('event', 'powerpro.uploaded')->count());
    }

    public function test_rbac_blocks_cross_department_uploads_and_allows_fo_rs_storage(): void
    {
        $staffFin = User::where('email', 'staff.fin@swissbel.local')->firstOrFail();
        $staffFo = User::where('email', 'staff.fo@swissbel.local')->firstOrFail();

        try {
            $this->service->previewFile(base_path('docs/Room Static/RS 1 Nov.XLS'), 'RS 1 Nov.XLS', $staffFin);
            $this->fail('Finance staff must not be allowed to upload RS.');
        } catch (PowerProImportException $e) {
            $this->assertSame('unauthorized_report_type', $e->errorCode);
        }

        try {
            $this->service->previewFile(base_path('docs/Daily Report Revenue/DRR 1 Nov.XLS'), 'DRR 1 Nov.XLS', $staffFo);
            $this->fail('FO staff must not be allowed to upload DRR.');
        } catch (PowerProImportException $e) {
            $this->assertSame('unauthorized_report_type', $e->errorCode);
        }

        $batch = $this->service->storeBatchFromPaths([
            ['path' => base_path('docs/Room Static/RS 1 Nov.XLS'), 'original_filename' => 'RS 1 Nov.XLS'],
            ['path' => base_path('docs/Room Static/RS 2 Nov.XLS'), 'original_filename' => 'RS 2 Nov.XLS'],
        ], $staffFo, submitImmediately: false);

        $this->assertCount(2, $batch->uploads);
        $rs2 = $batch->uploads->first(fn (ReportUpload $u): bool => $u->report_date?->toDateString() === '2026-11-02');
        $rs2Rev = $rs2->dailyMetrics()->where('metric_key', 'total_room_revenue')->firstOrFail();
        $this->assertSame('113912194.00', $rs2Rev->today_val);
        $this->assertSame('463652440.00', $rs2Rev->ytd_var_pct);
    }

    public function test_gm_can_store_mixed_drr_and_rs_batch_while_keeping_room_revenues_isolated(): void
    {
        $gm = User::where('email', 'gm@swissbel.local')->firstOrFail();

        $batch = $this->service->storeBatchFromPaths([
            ['path' => base_path('docs/Daily Report Revenue/DRR 1 Nov.XLS'), 'original_filename' => 'DRR 1 Nov.XLS'],
            ['path' => base_path('docs/Room Static/RS 1 Nov.XLS'), 'original_filename' => 'RS 1 Nov.XLS'],
        ], $gm, submitImmediately: true);

        // Bulk lintas departemen (FIN + FO) menyimpan batch.department_id = null.
        $this->assertNull($batch->department_id);
        $this->assertCount(2, $batch->uploads);

        foreach ($batch->uploads as $upload) {
            $upload->approveBy($gm);
        }

        $drrRoomRev = PowerProDailyMetric::approved()
            ->ofType(PowerProReportType::Drr)
            ->where('metric_key', 'total_room_revenue')
            ->value('today_val');

        $rsRoomRev = PowerProDailyMetric::approved()
            ->ofType(PowerProReportType::Rs)
            ->where('metric_key', 'total_room_revenue')
            ->value('today_val');

        $this->assertSame('83266410.00', (string) $drrRoomRev);
        $this->assertSame('91593051.00', (string) $rsRoomRev);
    }
}
