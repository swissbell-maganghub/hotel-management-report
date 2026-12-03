<?php

// [RECEIVING-ANALYSIS] Satu dokumen penerimaan (header) beserta baris item dan alokasi akunnya.
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ReceivingDocument extends Model
{
    protected $fillable = [
        'receiving_batch_id',
        'doc_serial',
        'doc_number',
        'doc_date',
        'store_code',
        'cost_center',
        'supplier_code',
        'supplier_name',
        'subtotal',
        'source_type',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'doc_date' => 'date',
            'subtotal' => 'float',
        ];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(ReceivingBatch::class, 'receiving_batch_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ReceivingItem::class)->orderBy('line_no');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(ReceivingAllocation::class);
    }

    public function toArrayPayload(): array
    {
        return [
            'id' => $this->id,
            'doc_serial' => $this->doc_serial,
            'doc_number' => $this->doc_number,
            'doc_date' => $this->doc_date?->format('Y-m-d'),
            'store_code' => $this->store_code,
            'cost_center' => $this->cost_center,
            'supplier_code' => $this->supplier_code,
            'supplier_name' => $this->supplier_name,
            'subtotal' => (float) $this->subtotal,
            'source_type' => $this->source_type,
        ];
    }
}
