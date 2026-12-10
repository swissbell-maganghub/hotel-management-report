<?php

namespace Database\Factories;

use App\Enums\PowerProReportType;
use App\Enums\ReportParseStatus;
use App\Enums\ReportUploadStatus;
use App\Models\Department;
use App\Models\ReportUpload;
use App\Models\ReportUploadBatch;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReportUpload>
 */
class ReportUploadFactory extends Factory
{
    protected $model = ReportUpload::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $reportDate = fake()->dateTimeBetween('-30 days', 'now')->format('Y-m-d');

        return [
            'batch_id' => ReportUploadBatch::factory(),
            'department_id' => fn (): int => (int) Department::query()->where('code', 'FIN')->value('id'),
            'report_type' => PowerProReportType::Drr,
            'report_date' => $reportDate,
            'period_start' => null,
            'period_end' => null,
            'original_filename' => 'DRR 1 Nov.XLS',
            'stored_path' => 'powerpro/uploads/'.fake()->uuid().'.xls',
            'file_hash' => hash('sha256', fake()->unique()->uuid()),
            'version' => 1,
            'status' => ReportUploadStatus::Draft,
            'parse_status' => ReportParseStatus::Completed,
            'parse_error' => null,
            'parsed_summary' => null,
            'uploaded_by' => User::factory(),
            'reviewed_by' => null,
            'reviewed_at' => null,
            'review_note' => null,
        ];
    }

    public function drr(): static
    {
        return $this->state(fn (): array => [
            'report_type' => PowerProReportType::Drr,
            'department_id' => (int) Department::query()->where('code', 'FIN')->value('id'),
            'original_filename' => 'DRR 1 Nov.XLS',
        ]);
    }

    public function rs(): static
    {
        return $this->state(fn (): array => [
            'report_type' => PowerProReportType::Rs,
            'department_id' => (int) Department::query()->where('code', 'FO')->value('id'),
            'original_filename' => 'RS 1 Nov.XLS',
        ]);
    }

    public function waitingApproval(): static
    {
        return $this->state(fn (): array => [
            'status' => ReportUploadStatus::WaitingApproval,
        ]);
    }

    public function approved(?User $reviewer = null): static
    {
        return $this->state(fn (): array => [
            'status' => ReportUploadStatus::Approved,
            'reviewed_by' => $reviewer?->id,
            'reviewed_at' => now(),
        ]);
    }

    public function revisionNeeded(?User $reviewer = null, string $note = 'Mohon cek ulang angka.'): static
    {
        return $this->state(fn (): array => [
            'status' => ReportUploadStatus::RevisionNeeded,
            'reviewed_by' => $reviewer?->id,
            'reviewed_at' => now(),
            'review_note' => $note,
        ]);
    }

    public function superseded(): static
    {
        return $this->state(fn (): array => [
            'status' => ReportUploadStatus::Superseded,
        ]);
    }
}
