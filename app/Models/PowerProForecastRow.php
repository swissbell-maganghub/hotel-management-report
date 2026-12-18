<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PowerProForecastRow extends Model
{
    protected $table = 'powerpro_forecast_rows';

    protected $fillable = [
        'report_upload_id',
        'forecast_date',
        'is_total',
        'sort_order',
        'total_room',
        'available_room',
        'saleable_room',
        'room_sold',
        'room_sold_pax',
        'comp_room',
        'hu_room',
        'room_occ',
        'room_occ_pax',
        'occ_exc_pct',
        'occ_inc_pct',
        'avg_room_rate',
        'avg_net_room_revenue',
        'net_room_revenue',
        'mice_block',
        'exp_arrival_room',
        'exp_arrival_pax',
        'exp_depart_room',
        'exp_depart_pax',
        'last_night_room',
        'last_night_pax',
        'ooo_room',
        'oinv_room',
    ];

    protected function casts(): array
    {
        return [
            'forecast_date' => 'date',
            'is_total' => 'boolean',
            'sort_order' => 'integer',
            'total_room' => 'integer',
            'available_room' => 'integer',
            'saleable_room' => 'integer',
            'room_sold' => 'integer',
            'room_sold_pax' => 'integer',
            'comp_room' => 'integer',
            'hu_room' => 'integer',
            'room_occ' => 'integer',
            'room_occ_pax' => 'integer',
            'occ_exc_pct' => 'decimal:2',
            'occ_inc_pct' => 'decimal:2',
            'avg_room_rate' => 'decimal:2',
            'avg_net_room_revenue' => 'decimal:2',
            'net_room_revenue' => 'decimal:2',
            'mice_block' => 'integer',
            'exp_arrival_room' => 'integer',
            'exp_arrival_pax' => 'integer',
            'exp_depart_room' => 'integer',
            'exp_depart_pax' => 'integer',
            'last_night_room' => 'integer',
            'last_night_pax' => 'integer',
            'ooo_room' => 'integer',
            'oinv_room' => 'integer',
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
        return $query->where('is_total', false)
            ->whereDate('forecast_date', '>=', $from)
            ->whereDate('forecast_date', '<=', $to);
    }
}
