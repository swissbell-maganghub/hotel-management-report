<?php

// [RECEIVING-ANALYSIS] Baris item dokumen penerimaan. Amount = (qty_f + qty_l) * price, sama seperti file Excel.
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReceivingItem extends Model
{
    protected $fillable = [
        'receiving_document_id',
        'line_no',
        'part_number',
        'item_name',
        'po_number',
        'qty_f',
        'unit_f',
        'qty_l',
        'unit_l',
        'quantity',
        'price',
        'amount',
        'cost_group',
    ];

    protected function casts(): array
    {
        return [
            'line_no' => 'int',
            'qty_f' => 'float',
            'qty_l' => 'float',
            'quantity' => 'float',
            'price' => 'float',
            'amount' => 'float',
        ];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(ReceivingDocument::class, 'receiving_document_id');
    }

    /** Qty total selalu F + L (lihat verifikasi file contoh: 3 + 0,5 = 3,5). */
    public static function totalQuantity(float $qtyF, float $qtyL): float
    {
        return round($qtyF + $qtyL, 3);
    }

    public static function amountFor(float $qtyF, float $qtyL, float $price): float
    {
        return round(self::totalQuantity($qtyF, $qtyL) * $price, 2);
    }

    public function toArrayPayload(): array
    {
        return [
            'id' => $this->id,
            'receiving_document_id' => $this->receiving_document_id,
            'line_no' => $this->line_no,
            'part_number' => $this->part_number,
            'item_name' => $this->item_name,
            'po_number' => $this->po_number,
            'qty_f' => (float) $this->qty_f,
            'unit_f' => $this->unit_f,
            'qty_l' => (float) $this->qty_l,
            'unit_l' => $this->unit_l,
            'quantity' => (float) $this->quantity,
            'price' => (float) $this->price,
            'amount' => (float) $this->amount,
            'cost_group' => $this->cost_group,
        ];
    }
}
