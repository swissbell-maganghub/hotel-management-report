<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PowerProMarketSegment extends Model
{
    protected $table = 'powerpro_market_segments';

    protected $fillable = [
        'report_upload_id',
        'sort_order',
        'segment_code',
        'segment_name',
        'group_code',
        'group_name',
        'mtd_room_nights',
        'mtd_pax',
        'mtd_room_revenue',
        'mtd_avg_room_revenue',
        'ytd_room_nights',
        'ytd_pax',
        'ytd_avg_room_revenue',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'mtd_room_nights' => 'integer',
            'mtd_pax' => 'integer',
            'mtd_room_revenue' => 'decimal:2',
            'mtd_avg_room_revenue' => 'decimal:2',
            'ytd_room_nights' => 'integer',
            'ytd_pax' => 'integer',
            'ytd_avg_room_revenue' => 'decimal:2',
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
