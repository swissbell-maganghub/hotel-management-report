<?php

// [LOST-BREAKAGE] Model batch laporan Lost & Breakage F&B

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class LostBreakageReport extends Model
{
    use HasFactory;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_SUBMITTED = 'submitted';

    public const STATUS_IN_REVIEW = 'in_review';

    public const STATUS_RETURNED = 'returned';

    public const STATUS_REVIEWED = 'reviewed';

    public const STATUS_APPROVED = 'approved';

    protected $fillable = [
        'report_code',
        'period_month',
        'total_lost_qty',
        'total_breakage_qty',
        'total_qty',
        'total_value',
        'original_filename',
        'file_hash_sha256',
        'source_type',
        'status',
        'imported_by',
        'imported_at',
        'submitted_at',
        'reviewed_by',
        'reviewed_at',
        'review_note',
        'approved_by',
        'approved_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'total_lost_qty' => 'integer',
            'total_breakage_qty' => 'integer',
            'total_qty' => 'integer',
            'total_value' => 'decimal:2',
            'imported_at' => 'datetime',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'approved_at' => 'datetime',
        ];
    }

    public function importer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'imported_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function records(): HasMany
    {
        return $this->hasMany(LostBreakageRecord::class)->orderBy('record_date')->orderBy('id');
    }

    public function departmentReport(): HasOne
    {
        return $this->hasOne(DepartmentReport::class);
    }

    /** Generate kode batch unik LB-YYYYMM-001 (kebal suffix non-numerik seperti -CONTOH). */
    public static function generateCode(string $periodMonth): string
    {
        $ym = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $periodMonth)
            ? str_replace('-', '', $periodMonth)
            : date('Ym');

        $prefix = "LB-{$ym}-";
        $existingCodes = self::where('report_code', 'like', "{$prefix}%")
            ->lockForUpdate()
            ->pluck('report_code');

        $maxSeq = 0;
        foreach ($existingCodes as $existingCode) {
            if (preg_match('/^LB-\d{6}-(\d+)$/', (string) $existingCode, $m)) {
                $maxSeq = max($maxSeq, (int) $m[1]);
            }
        }

        $seq = $maxSeq + 1;
        $code = sprintf('%s%03d', $prefix, $seq);
        while (self::where('report_code', $code)->exists()) {
            $seq++;
            $code = sprintf('%s%03d', $prefix, $seq);
        }

        return $code;
    }

    /** Hitung ulang total qty dan nilai kerugian dari records batch ini. */
    public function recalculateTotals(): void
    {
        $records = $this->records()->get();

        $this->total_lost_qty = (int) $records->sum('lost_qty');
        $this->total_breakage_qty = (int) $records->sum('breakage_qty');
        $this->total_qty = (int) $records->sum('total_qty');
        $this->total_value = round((float) $records->sum('total_value'), 2);
        $this->save();
    }

    /**
     * Ringkasan batch untuk tabel Laporan Lost & Breakage & workflow 3 tingkat di frontend.
     *
     * @return array<string, mixed>
     */
    public function toSummaryArray(): array
    {
        $records = $this->relationLoaded('records') ? $this->records : $this->records()->get();
        $deptReport = $this->relationLoaded('departmentReport')
            ? $this->departmentReport
            : $this->departmentReport()->first(['id', 'report_code']);
        $firstDate = $records->min('record_date');
        $lastDate = $records->max('record_date');
        $departments = $records
            ->pluck('department_name')
            ->filter(fn ($v) => trim((string) $v) !== '')
            ->unique()
            ->values()
            ->all();

        return [
            'id' => $this->id,
            'report_code' => $this->report_code,
            'period_month' => $this->period_month,
            'source_type' => $this->source_type,
            'original_filename' => $this->original_filename,
            'file_hash_sha256' => $this->file_hash_sha256,
            'total_lost_qty' => (int) $this->total_lost_qty,
            'total_breakage_qty' => (int) $this->total_breakage_qty,
            'total_qty' => (int) $this->total_qty,
            'total_value' => round((float) $this->total_value, 2),
            'departments' => $departments,
            'status' => $this->status ?: self::STATUS_SUBMITTED,
            'submitted_at' => $this->submitted_at?->toIso8601String(),
            'imported_at' => $this->imported_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'review_note' => $this->review_note,
            'items_count' => $records->count(),
            'first_date' => $firstDate ? $firstDate->format('Y-m-d') : null,
            'last_date' => $lastDate ? $lastDate->format('Y-m-d') : null,
            'importer_name' => $this->importer?->name ?? 'Manual System',
            'reviewer_name' => $this->reviewer?->name,
            'approver_name' => $this->approver?->name,
            'approved_at' => $this->approved_at?->toIso8601String(),
            'department_report_id' => $deptReport?->id,
            'department_report_code' => $deptReport?->report_code,
        ];
    }
}
