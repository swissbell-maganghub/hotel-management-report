<?php

// [RECEIVING-ANALYSIS] Batch penerimaan barang per periode. Milik Finance.
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ReceivingBatch extends Model
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_SUBMITTED = 'submitted';
    public const STATUS_IN_REVIEW = 'in_review'; // diset dari tab Laporan Departemen (HOD menandai sedang diperiksa)

    public const STATUS_REVIEWED = 'reviewed';

    public const STATUS_RETURNED = 'returned';

    public const STATUS_APPROVED = 'approved';

    public const SOURCE_IMPORT = 'import';

    public const SOURCE_SAMPLE = 'sample';

    public const SOURCE_DEMO = 'demo';

    public const SOURCE_MANUAL = 'manual';

    protected $fillable = [
        'batch_code',
        'period_month',
        'status',
        'total_amount',
        'document_count',
        'item_count',
        'supplier_count',
        'source_type',
        'department_report_id',
        'original_filename',
        'file_hash_sha256',
        'notes',
        'created_by',
        'submitted_at',
        'reviewed_by',
        'reviewed_at',
        'review_note',
        'approved_by',
        'approved_at',
    ];

    protected function casts(): array
    {
        return [
            'total_amount' => 'float',
            'document_count' => 'int',
            'item_count' => 'int',
            'supplier_count' => 'int',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'approved_at' => 'datetime',
        ];
    }

    public function documents(): HasMany
    {
        return $this->hasMany(ReceivingDocument::class)->orderBy('doc_date')->orderBy('doc_serial');
    }

    public function items(): HasMany
    {
        return $this->hasManyThrough(
            ReceivingItem::class,
            ReceivingDocument::class,
            'receiving_batch_id',
            'receiving_document_id'
        );
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(ReceivingAllocation::class);
    }

    public function report(): BelongsTo
    {
        return $this->belongsTo(DepartmentReport::class, 'department_report_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function isApproved(): bool
    {
        return $this->status === self::STATUS_APPROVED;
    }

    /** Ringkasan ringan untuk payload browser (tanpa baris item). */
    public function toSummaryArray(): array
    {
        return [
            'id' => $this->id,
            'batch_code' => $this->batch_code,
            'period_month' => $this->period_month,
            'status' => $this->status,
            'total_amount' => (float) $this->total_amount,
            'document_count' => (int) $this->document_count,
            'item_count' => (int) $this->item_count,
            'supplier_count' => (int) $this->supplier_count,
            'source_type' => $this->source_type,
            'department_report_id' => $this->department_report_id,
            'submitted_at' => $this->submitted_at?->toIso8601String(),
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'approved_at' => $this->approved_at?->toIso8601String(),
            'reviewer' => $this->reviewer?->name,
            'approver' => $this->approver?->name,
            'review_note' => $this->review_note,
        ];
    }
}
