<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\QueryException;

class ReportPeriodLock extends Model
{
    protected $fillable = [
        'period_month',
        'locked_by',
        'locked_at',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'locked_at' => 'datetime',
        ];
    }

    public function locker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'locked_by');
    }

    public static function monthFrom(?string $dateOrMonth): ?string
    {
        if (! is_string($dateOrMonth) || strlen($dateOrMonth) < 7) {
            return null;
        }

        $month = substr($dateOrMonth, 0, 7);

        return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) === 1 ? $month : null;
    }

    public static function isLocked(?string $dateOrMonth): bool
    {
        $month = self::monthFrom($dateOrMonth);
        if ($month === null) {
            return false;
        }

        try {
            return self::query()->where('period_month', $month)->exists();
        } catch (QueryException) {
            return false;
        }
    }

    public static function findFor(?string $dateOrMonth): ?self
    {
        $month = self::monthFrom($dateOrMonth);
        if ($month === null) {
            return null;
        }

        try {
            return self::with('locker:id,name')->where('period_month', $month)->first();
        } catch (QueryException) {
            return null;
        }
    }
}
