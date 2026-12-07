<?php

// [LOST-BREAKAGE] Model catatan item Lost & Breakage sesuai format 16 kolom Swiss-Belhotel

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LostBreakageRecord extends Model
{
    use HasFactory;

    public const CATEGORIES = [
        'glassware' => ['label' => 'Glassware', 'label_en' => 'Glassware'],
        'chinaware' => ['label' => 'Chinaware', 'label_en' => 'Chinaware'],
        'kitchen_equipment' => ['label' => 'Kitchen Equipment', 'label_en' => 'Kitchen Equipment'],
        'guest_room_equipment' => ['label' => 'Guest Room Equipment', 'label_en' => 'Guest Room Equipment'],
        'silverware' => ['label' => 'Silverware', 'label_en' => 'Silverware'],
        'other' => ['label' => 'Lainnya', 'label_en' => 'Other'],
    ];

    public const DEPARTMENTS = [
        'F&B',
        'Kitchen',
        'Banquet',
        'Housekeeping',
    ];

    public const CAUSES = [
        'Staff Handling',
        'Guest Damage',
        'Cleaning/Washing Process',
        'Equipment Failure',
        'Unknown',
    ];

    public const ACTIONS = [
        'Monitor',
        'Staff Briefing',
        'Replace / Order',
        'Warning Letter',
    ];

    public const INCIDENT_TYPES = [
        'breakage' => ['label' => 'Pecah / Rusak', 'label_en' => 'Breakage'],
        'lost' => ['label' => 'Hilang', 'label_en' => 'Lost'],
    ];

    protected $fillable = [
        'lost_breakage_report_id',
        'record_code',
        'record_date',
        'department_name',
        'location',
        'item_code',
        'category',
        'outlet',
        'item_name',
        'lost_qty',
        'breakage_qty',
        'total_qty',
        'unit_price',
        'total_value',
        'cause',
        'lb_by',
        'reported_by',
        'verified_by',
        'action',
        'remarks',
        'month_label',
        'row_fingerprint',
        'notes',
    ];

    protected static function booted(): void
    {
        static::creating(function (LostBreakageRecord $record): void {
            if (empty($record->record_code)) {
                $record->record_code = self::generateCode($record->record_date ?? now());
            }
        });
    }

    public static function generateCode(string|\DateTimeInterface $recordDate): string
    {
        $ymd = $recordDate instanceof \DateTimeInterface
            ? $recordDate->format('Ymd')
            : str_replace('-', '', substr((string) $recordDate, 0, 10));
        if (! preg_match('/^\d{8}$/', $ymd)) {
            $ymd = date('Ymd');
        }

        $prefix = "LB-{$ymd}-";
        $existingCodes = self::where('record_code', 'like', "{$prefix}%")
            ->pluck('record_code');

        $maxSeq = 0;
        foreach ($existingCodes as $existingCode) {
            if (preg_match('/^LB-\d{8}-(\d+)$/', (string) $existingCode, $m)) {
                $maxSeq = max($maxSeq, (int) $m[1]);
            }
        }

        $seq = $maxSeq + 1;
        $code = sprintf('%s%03d', $prefix, $seq);
        while (self::where('record_code', $code)->exists()) {
            $seq++;
            $code = sprintf('%s%03d', $prefix, $seq);
        }

        return $code;
    }

    protected function casts(): array
    {
        return [
            'record_date' => 'date:Y-m-d',
            'lost_qty' => 'integer',
            'breakage_qty' => 'integer',
            'total_qty' => 'integer',
            'unit_price' => 'decimal:2',
            'total_value' => 'decimal:2',
        ];
    }

    public function report(): BelongsTo
    {
        return $this->belongsTo(LostBreakageReport::class, 'lost_breakage_report_id');
    }
}
