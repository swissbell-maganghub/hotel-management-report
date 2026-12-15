<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PowerProReceivingLine extends Model
{
    protected $table = 'powerpro_receiving_lines';

    protected $fillable = [
        'report_upload_id',
        'document_serial',
        'document_number',
        'document_date',
        'store_code',
        'cost_center',
        'supplier_code',
        'supplier_name',
        'part_number',
        'item_name',
        'po_number',
        'cost_group',
        'qty_f',
        'unit_f',
        'qty_l',
        'unit_l',
        'quantity',
        'price',
        'amount',
        'has_issue',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'document_date' => 'date',
            'qty_f' => 'decimal:3',
            'qty_l' => 'decimal:3',
            'quantity' => 'decimal:3',
            'price' => 'decimal:2',
            'amount' => 'decimal:2',
            'has_issue' => 'boolean',
            'sort_order' => 'integer',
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
        return $query->whereDate('document_date', '>=', $from)
            ->whereDate('document_date', '<=', $to);
    }
}
