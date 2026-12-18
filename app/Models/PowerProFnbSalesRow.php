<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PowerProFnbSalesRow extends Model
{
    protected $table = 'powerpro_fnb_sales_rows';

    protected $fillable = [
        'report_upload_id',
        'report_date',
        'period_scope',
        'outlet_name',
        'meal_period',
        'row_type',
        'sort_order',
        'gross_sales',
        'food_sales',
        'beverage_sales',
        'other_sales',
        'food_discount',
        'beverage_discount',
        'other_discount',
        'service_charge',
        'tax_amount',
        'other_charge',
        'covers',
        'bills',
        'avg_food_per_cover',
        'avg_beverage_per_cover',
        'comp_food',
        'comp_beverage',
        'comp_other',
    ];

    protected function casts(): array
    {
        return [
            'report_date' => 'date',
            'sort_order' => 'integer',
            'gross_sales' => 'decimal:2',
            'food_sales' => 'decimal:2',
            'beverage_sales' => 'decimal:2',
            'other_sales' => 'decimal:2',
            'food_discount' => 'decimal:2',
            'beverage_discount' => 'decimal:2',
            'other_discount' => 'decimal:2',
            'service_charge' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'other_charge' => 'decimal:2',
            'covers' => 'integer',
            'bills' => 'integer',
            'avg_food_per_cover' => 'decimal:2',
            'avg_beverage_per_cover' => 'decimal:2',
            'comp_food' => 'decimal:2',
            'comp_beverage' => 'decimal:2',
            'comp_other' => 'decimal:2',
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

    public function scopeForDateRange(Builder $query, string $from, string $to): Builder
    {
        return $query->whereDate('report_date', '>=', $from)
            ->whereDate('report_date', '<=', $to);
    }
}
