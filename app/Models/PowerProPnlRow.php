<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PowerProPnlRow extends Model
{
    protected $table = 'powerpro_pnl_rows';

    protected $fillable = [
        'report_upload_id',
        'section',
        'metric_key',
        'description',
        'row_type',
        'value_unit',
        'sort_order',
        'mtd_actual',
        'mtd_actual_pct',
        'mtd_budget',
        'mtd_budget_pct',
        'mtd_variance',
        'mtd_variance_pct',
        'mtd_last_year',
        'mtd_last_year_pct',
        'ytd_actual',
        'ytd_actual_pct',
        'ytd_budget',
        'ytd_budget_pct',
        'ytd_variance',
        'ytd_variance_pct',
        'ytd_last_year',
        'ytd_last_year_pct',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'mtd_actual' => 'decimal:2',
            'mtd_actual_pct' => 'decimal:2',
            'mtd_budget' => 'decimal:2',
            'mtd_budget_pct' => 'decimal:2',
            'mtd_variance' => 'decimal:2',
            'mtd_variance_pct' => 'decimal:2',
            'mtd_last_year' => 'decimal:2',
            'mtd_last_year_pct' => 'decimal:2',
            'ytd_actual' => 'decimal:2',
            'ytd_actual_pct' => 'decimal:2',
            'ytd_budget' => 'decimal:2',
            'ytd_budget_pct' => 'decimal:2',
            'ytd_variance' => 'decimal:2',
            'ytd_variance_pct' => 'decimal:2',
            'ytd_last_year' => 'decimal:2',
            'ytd_last_year_pct' => 'decimal:2',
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
}
