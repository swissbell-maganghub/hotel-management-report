<?php

// [WASTAGE-REPORT] Model for Wastage Report

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class WastageReport extends Model
{
    use HasFactory;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_SUBMITTED = 'submitted';

    public const STATUS_IN_REVIEW = 'in_review';

    public const STATUS_RETURNED = 'returned';

    // Disetujui HOD, menunggu GM (sama seperti Laporan Departemen).
    public const STATUS_REVIEWED = 'reviewed';

    // Final, disetujui GM.
    public const STATUS_APPROVED = 'approved';

    protected $fillable = [
        'report_code',
        'period_month',
        'total_wastage_kg',
        'total_cover',
        'kg_per_cover',
        'ytd_kg',
        'ytd_cover',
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
            'total_wastage_kg' => 'decimal:2',
            'total_cover' => 'integer',
            'kg_per_cover' => 'decimal:4',
            'ytd_kg' => 'decimal:2',
            'ytd_cover' => 'integer',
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

    /** Laporan Departemen F&B yang membawa laporan ini ke alur Staf -> HOD -> GM. */
    public function departmentReport(): HasOne
    {
        return $this->hasOne(DepartmentReport::class);
    }

    public function records(): HasMany
    {
        return $this->hasMany(WastageRecord::class)->orderBy('record_date');
    }

    /**
     * [WASTAGE-REPORT] Generate kode batch unik (WST-YYYYMM-001) yang kebal terhadap suffix teks seperti -CONTOH.
     */
    public static function generateCode(string $periodMonth): string
    {
        $ym = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $periodMonth)
            ? str_replace('-', '', $periodMonth)
            : date('Ym');

        $prefix = "WST-{$ym}-";
        $existingCodes = self::where('report_code', 'like', "{$prefix}%")
            ->lockForUpdate()
            ->pluck('report_code');

        $maxSeq = 0;
        foreach ($existingCodes as $existingCode) {
            if (preg_match('/^WST-\d{6}-(\d+)$/', (string) $existingCode, $m)) {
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

    /**
     * Hitung ulang total laporan dari record-record yang tersimpan
     */
    public function recalculateTotals(): void
    {
        $records = $this->records()->orderBy('record_date')->get();

        $totalWastage = 0.0;
        $totalCover = 0;

        foreach ($records as $rec) {
            $totalWastage += (float) $rec->total_kg;
            $totalCover += (int) $rec->covers;
        }

        $this->total_wastage_kg = round($totalWastage, 2);
        $this->total_cover = $totalCover;
        $this->kg_per_cover = $totalCover > 0 ? round($totalWastage / $totalCover, 4) : 0;

        $lastRec = $records->last();
        if ($lastRec) {
            $this->ytd_kg = $lastRec->ytd_kg;
            $this->ytd_cover = $lastRec->ytd_cover;
        } else {
            $this->ytd_kg = 0;
            $this->ytd_cover = 0;
        }

        $this->save();
    }

    /**
     * [WASTAGE-REPORT] Hitung ulang ytd_kg & ytd_cover kumulatif seluruh record dalam satu tahun kalender,
     * serta sinkronkan total masing-masing WastageReport di tahun tersebut.
     */
    public static function recalculateYearYtd(string $year): void
    {
        if (! preg_match('/^\d{4}$/', $year)) {
            return;
        }

        $records = WastageRecord::whereBetween('record_date', ["{$year}-01-01", "{$year}-12-31"])
            ->orderBy('record_date')
            ->orderBy('id')
            ->get();

        $runningKg = 0.0;
        $runningCover = 0;
        $reportIds = [];

        foreach ($records as $rec) {
            $runningKg = round($runningKg + (float) $rec->total_kg, 2);
            $runningCover += (int) $rec->covers;
            $reportIds[] = $rec->wastage_report_id;

            if (abs((float) $rec->ytd_kg - $runningKg) >= 0.01 || (int) $rec->ytd_cover !== $runningCover) {
                $rec->ytd_kg = $runningKg;
                $rec->ytd_cover = $runningCover;
                $rec->saveQuietly();
            }
        }

        $yearReportIds = self::where('period_month', 'like', "{$year}-%")
            ->pluck('id')
            ->all();

        $allReportIds = array_values(array_unique([...$reportIds, ...$yearReportIds]));
        if ($allReportIds !== []) {
            self::whereIn('id', $allReportIds)->get()->each->recalculateTotals();
        }
    }

    /**
     * [WASTAGE-REPORT] Ringkasan laporan untuk tabel Laporan Wastage & workflow HOD di frontend.
     *
     * @return array<string, mixed>
     */
    public function toSummaryArray(): array
    {
        $records = $this->relationLoaded('records') ? $this->records : $this->records()->get();
        // Nilai mentah: cast tanggal per baris memperlambat halaman yang memuat ratusan baris.
        $dates = $records->map(fn (WastageRecord $rec): string => substr((string) ($rec->getAttributes()['record_date'] ?? ''), 0, 10))->filter();

        return [
            'id' => $this->id,
            'report_code' => $this->report_code,
            'period_month' => $this->period_month,
            'source_type' => $this->source_type,
            'original_filename' => $this->original_filename,
            'file_hash_sha256' => $this->file_hash_sha256,
            'total_wastage_kg' => round((float) $this->total_wastage_kg, 2),
            'total_cover' => (int) $this->total_cover,
            'kg_per_cover' => round((float) $this->kg_per_cover, 4),
            'status' => $this->status ?: self::STATUS_SUBMITTED,
            'submitted_at' => $this->submitted_at?->toIso8601String(),
            'imported_at' => $this->imported_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'review_note' => $this->review_note,
            'days_count' => $records->count(),
            'first_date' => $dates->min(),
            'last_date' => $dates->max(),
            'importer_name' => $this->importer?->name ?? 'Manual System',
            'reviewer_name' => $this->reviewer?->name,
            'approver_name' => $this->approver?->name,
            'approved_at' => $this->approved_at?->toIso8601String(),
            'department_report_id' => $this->relationLoaded('departmentReport') ? $this->departmentReport?->id : $this->departmentReport()->value('id'),
        ];
    }
}
