<?php

namespace Database\Factories;

use App\Enums\MetricRowType;
use App\Enums\PowerProReportType;
use App\Models\PowerProDailyMetric;
use App\Models\ReportUpload;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PowerProDailyMetric>
 */
class PowerProDailyMetricFactory extends Factory
{
    protected $model = PowerProDailyMetric::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'report_upload_id' => ReportUpload::factory(),
            'report_type' => PowerProReportType::Drr,
            'report_date' => '2026-11-01',
            'section' => 'Room Revenue',
            'metric_key' => 'room_sales',
            'metric_label' => 'Room Sales',
            'row_type' => MetricRowType::Detail,
            'sort_order' => 1,
            'today_val' => 82952360.00,
            'mtd_val' => 82952360.00,
            'mtd_budget' => 157379386.00,
            'mtd_var_pct' => -47.29,
            'ytd_val' => 36616187066.00,
            'ytd_budget' => 37309901501.00,
            'ytd_var_pct' => -1.86,
        ];
    }

    public function subtotal(): static
    {
        return $this->state(fn (): array => [
            'row_type' => MetricRowType::Subtotal,
        ]);
    }

    public function grandTotal(): static
    {
        return $this->state(fn (): array => [
            'row_type' => MetricRowType::GrandTotal,
        ]);
    }
}
