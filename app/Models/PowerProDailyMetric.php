<?php

namespace App\Models;

use App\Enums\MetricRowType;
use App\Enums\PowerProReportType;
use Database\Factories\PowerProDailyMetricFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PowerProDailyMetric extends Model
{
    /** @use HasFactory<PowerProDailyMetricFactory> */
    use HasFactory;

    protected $table = 'powerpro_daily_metrics';

    protected $fillable = [
        'report_upload_id',
        'report_type',
        'report_date',
        'section',
        'metric_key',
        'metric_label',
        'row_type',
        'sort_order',
        'today_val',
        'mtd_val',
        'mtd_budget',
        'mtd_var_pct',
        'ytd_val',
        'ytd_budget',
        'ytd_var_pct',
    ];

    protected $attributes = [
        'row_type' => 'detail',
        'sort_order' => 0,
    ];

    protected function casts(): array
    {
        return [
            'report_type' => PowerProReportType::class,
            'report_date' => 'date',
            'row_type' => MetricRowType::class,
            'sort_order' => 'integer',
            'today_val' => 'decimal:2',
            'mtd_val' => 'decimal:2',
            'mtd_budget' => 'decimal:2',
            'mtd_var_pct' => 'decimal:2',
            'ytd_val' => 'decimal:2',
            'ytd_budget' => 'decimal:2',
            'ytd_var_pct' => 'decimal:2',
        ];
    }

    public function reportUpload(): BelongsTo
    {
        return $this->belongsTo(ReportUpload::class, 'report_upload_id');
    }

    public function scopeApproved(Builder $query): Builder
    {
        return $query->whereHas('reportUpload', fn (Builder $uploadQuery): Builder => $uploadQuery->approved());
    }

    public function scopeOfType(Builder $query, PowerProReportType|string $type): Builder
    {
        $value = $type instanceof PowerProReportType ? $type->value : strtoupper($type);

        return $query->where('report_type', $value);
    }

    public function scopeRowType(Builder $query, MetricRowType|string $rowType): Builder
    {
        $value = $rowType instanceof MetricRowType ? $rowType->value : $rowType;

        return $query->where('row_type', $value);
    }

    public function scopeForDateRange(Builder $query, string $from, string $to): Builder
    {
        return $query->whereDate('report_date', '>=', $from)
            ->whereDate('report_date', '<=', $to);
    }
}
