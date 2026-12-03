<?php

// [RECEIVING-ANALYSIS] Alokasi biaya penerimaan: Direct Used (biaya langsung) atau Inventory (persediaan).
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReceivingAllocation extends Model
{
    public const TYPE_DIRECT_USED = 'direct_used';

    public const TYPE_INVENTORY = 'inventory';

    protected $fillable = [
        'receiving_batch_id',
        'receiving_document_id',
        'allocation_type',
        'group_code',
        'group_name',
        'account_code',
        'account_name',
        'dept_code',
        'cost_code',
        'debit',
    ];

    protected function casts(): array
    {
        return [
            'debit' => 'float',
        ];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(ReceivingBatch::class, 'receiving_batch_id');
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(ReceivingDocument::class, 'receiving_document_id');
    }

    public function typeLabel(string $locale = 'id'): string
    {
        return match ($this->allocation_type) {
            self::TYPE_DIRECT_USED => $locale === 'en' ? 'Direct Used' : 'Direct Used',
            self::TYPE_INVENTORY => $locale === 'en' ? 'Inventory' : 'Inventory',
            default => $this->allocation_type,
        };
    }

    public function toArrayPayload(): array
    {
        return [
            'id' => $this->id,
            'receiving_document_id' => $this->receiving_document_id,
            'allocation_type' => $this->allocation_type,
            'group_code' => $this->group_code,
            'group_name' => $this->group_name,
            'account_code' => $this->account_code,
            'account_name' => $this->account_name,
            'dept_code' => $this->dept_code,
            'cost_code' => $this->cost_code,
            'debit' => (float) $this->debit,
        ];
    }
}
