<?php

namespace Tests\Feature;

use App\Enums\PowerProReportType;
use App\Enums\ReportImporter;
use App\Enums\ReportUploadStatus;
use App\Exceptions\PowerProImportException;
use App\Models\AuditLog;
use App\Models\PowerProDailyMetric;
use App\Models\PowerProReceivingLine;
use App\Models\ReportTypeSetting;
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

    public function test_it_admin_publishes_bulk_daily_revenue_files_and_reimport_supersedes_old_version(): void
    {
        $itAdmin = User::where('email', 'it.admin@swissbel.local')->firstOrFail();

        $preview = $this->service->previewFile(base_path('docs/Daily Report Revenue/DRR 1 Nov.XLS'), 'DRR 1 Nov.XLS', $itAdmin);

        $this->assertSame('DRR', $preview['report_type']);
        $this->assertSame('Daily Revenue Report', $preview['report_label']);
        $this->assertSame('FIN', $preview['department_code']);
        $this->assertSame('2026-11-01', $preview['report_date']);
        $this->assertTrue($preview['publishes_immediately']);
        $this->assertSame(1, $preview['next_version']);
        $this->assertSame(83266410.0, $preview['summary']['room_revenue_today']);

        $batch = $this->service->storeBatchFromPaths([
            ['path' => base_path('docs/Daily Report Revenue/DRR 1 Nov.XLS'), 'original_filename' => 'DRR 1 Nov.XLS'],
            ['path' => base_path('docs/Daily Report Revenue/DRR 2 Nov.XLS'), 'original_filename' => 'DRR 2 Nov.XLS'],
            ['path' => base_path('docs/Daily Report Revenue/DRR 3 Nov.XLS'), 'original_filename' => 'DRR 3 Nov.XLS'],
        ], $itAdmin);

        $this->assertSame(3, $batch->total_files);
        $this->assertNotNull($batch->department_id);

        foreach ($batch->uploads as $upload) {
            $this->assertSame(ReportUploadStatus::Approved, $upload->fresh()->status);
            Storage::disk('local')->assertExists($upload->stored_path);
            $this->assertGreaterThan(100, $upload->dailyMetrics()->count());
        }

        $rePreview = $this->service->previewFile(base_path('docs/Daily Report Revenue/DRR 1 Nov.XLS'), 'DRR 1 Nov.XLS', $itAdmin);
        $this->assertTrue($rePreview['is_revision']);
        $this->assertTrue($rePreview['has_approved_version']);
        $this->assertTrue($rePreview['duplicate_hash_warning']);
        $this->assertSame(2, $rePreview['next_version']);

        $this->service->storeBatchFromPaths([
            ['path' => base_path('docs/Daily Report Revenue/DRR 1 Nov.XLS'), 'original_filename' => 'DRR 1 Nov.XLS'],
        ], $itAdmin);

        $nov1 = ReportUpload::sameSlot(PowerProReportType::Drr, '2026-11-01')->orderBy('version')->get();
        $this->assertSame([ReportUploadStatus::Superseded, ReportUploadStatus::Approved], $nov1->pluck('status')->all());
        $this->assertSame(4, AuditLog::where('event', 'powerpro.uploaded')->count());
    }

    public function test_department_import_with_approval_waits_for_hod_and_respects_department_boundaries(): void
    {
        ReportTypeSetting::create([
            'report_type' => PowerProReportType::Drr->value,
            'importer' => ReportImporter::Department,
            'requires_approval' => true,
        ]);

        $staffFin = User::where('email', 'staff.fin@swissbel.local')->firstOrFail();
        $staffFo = User::where('email', 'staff.fo@swissbel.local')->firstOrFail();

        $preview = $this->service->previewFile(base_path('docs/Daily Report Revenue/DRR 1 Nov.XLS'), 'DRR 1 Nov.XLS', $staffFin);
        $this->assertFalse($preview['publishes_immediately']);

        $batch = $this->service->storeBatchFromPaths([
            ['path' => base_path('docs/Daily Report Revenue/DRR 1 Nov.XLS'), 'original_filename' => 'DRR 1 Nov.XLS'],
        ], $staffFin);

        $this->assertSame(ReportUploadStatus::WaitingApproval, $batch->uploads->first()->status);
        $this->assertSame(0, PowerProDailyMetric::approved()->count());

        // Room Statistic Report masih IT Admin saja; Daily Revenue Report hanya untuk staf Finance.
        foreach ([[$staffFin, 'docs/Room Static/RS 1 Nov.XLS'], [$staffFo, 'docs/Daily Report Revenue/DRR 1 Nov.XLS']] as [$user, $path]) {
            try {
                $this->service->previewFile(base_path($path), basename($path), $user);
                $this->fail("{$user->email} must not import {$path}.");
            } catch (PowerProImportException $e) {
                $this->assertSame('unauthorized_report_type', $e->errorCode);
            }
        }
    }

    public function test_mixed_batch_of_three_reports_keeps_each_report_in_its_own_fact_table(): void
    {
        $itAdmin = User::where('email', 'it.admin@swissbel.local')->firstOrFail();

        $batch = $this->service->storeBatchFromPaths([
            ['path' => base_path('docs/Daily Report Revenue/DRR 1 Nov.XLS'), 'original_filename' => 'DRR 1 Nov.XLS'],
            ['path' => base_path('docs/Room Static/RS 1 Nov.XLS'), 'original_filename' => 'RS 1 Nov.XLS'],
            ['path' => base_path('docs/Receiving/Receiving Nov26.XLS'), 'original_filename' => 'Receiving Nov26.XLS'],
        ], $itAdmin);

        // Bulk lintas departemen (FIN + FO) menyimpan batch.department_id = null.
        $this->assertNull($batch->department_id);
        $this->assertCount(3, $batch->uploads);

        $drrRoomRev = PowerProDailyMetric::approved()->ofType(PowerProReportType::Drr)->where('metric_key', 'total_room_revenue')->value('today_val');
        $rsRoomRev = PowerProDailyMetric::approved()->ofType(PowerProReportType::Rs)->where('metric_key', 'total_room_revenue')->value('today_val');

        $this->assertSame('83266410.00', (string) $drrRoomRev);
        $this->assertSame('91593051.00', (string) $rsRoomRev);

        $receiving = $batch->uploads->first(fn (ReportUpload $u): bool => $u->report_type === PowerProReportType::Receiving);
        $this->assertSame(0, PowerProDailyMetric::where('report_upload_id', $receiving->id)->count());
        $this->assertEqualsWithDelta(
            (float) $receiving->parsed_summary['total_amount'],
            (float) PowerProReceivingLine::approved()->sum('amount'),
            0.01
        );
    }
}
