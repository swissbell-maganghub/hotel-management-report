<?php

namespace Database\Factories;

use App\Enums\UploadBatchStatus;
use App\Models\Department;
use App\Models\ReportUploadBatch;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReportUploadBatch>
 */
class ReportUploadBatchFactory extends Factory
{
    protected $model = ReportUploadBatch::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'uploaded_by' => User::factory(),
            'department_id' => Department::query()->where('code', 'FIN')->value('id'),
            'total_files' => 1,
            'status' => UploadBatchStatus::Completed,
        ];
    }
}
