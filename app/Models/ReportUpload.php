<?php

namespace App\Models;

use App\Enums\PowerProReportType;
use App\Enums\ReportParseStatus;
use App\Enums\ReportUploadStatus;
use Database\Factories\ReportUploadFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ReportUpload extends Model
{
    /** @use HasFactory<ReportUploadFactory> */
    use HasFactory;

    protected $fillable = [
        'batch_id',
        'department_id',
        'report_type',
        'report_date',
        'period_start',
        'period_end',
        'original_filename',
        'stored_path',
        'file_hash',
        'version',
        'status',
        'parse_status',
        'parse_error',
        'parsed_summary',
        'uploaded_by',
        'reviewed_by',
        'reviewed_at',
        'review_note',
    ];

    protected $attributes = [
        'version' => 1,
        'status' => 'draft',
        'parse_status' => 'completed',
    ];

    protected function casts(): array
    {
        return [
            'report_type' => PowerProReportType::class,
            'report_date' => 'date',
            'period_start' => 'date',
            'period_end' => 'date',
            'version' => 'integer',
            'status' => ReportUploadStatus::class,
            'parse_status' => ReportParseStatus::class,
            'parsed_summary' => 'array',
            'reviewed_at' => 'datetime',
        ];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(ReportUploadBatch::class, 'batch_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function dailyMetrics(): HasMany
    {
        return $this->hasMany(PowerProDailyMetric::class, 'report_upload_id')
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public function receivingLines(): HasMany
    {
        return $this->hasMany(PowerProReceivingLine::class, 'report_upload_id')
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public function forecastRows(): HasMany
    {
        return $this->hasMany(PowerProForecastRow::class, 'report_upload_id')
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public function marketSegments(): HasMany
    {
        return $this->hasMany(PowerProMarketSegment::class, 'report_upload_id')
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public function fnbSalesRows(): HasMany
    {
        return $this->hasMany(PowerProFnbSalesRow::class, 'report_upload_id')
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public function pnlRows(): HasMany
    {
        return $this->hasMany(PowerProPnlRow::class, 'report_upload_id')
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    /**
     * Upload lain untuk jenis laporan dan tanggal (harian) atau periode (bulanan) yang sama.
     */
    public function scopeSameSlot(
        Builder $query,
        PowerProReportType $type,
        ?string $reportDate,
        ?string $periodStart = null,
        ?string $periodEnd = null
    ): Builder {
        $query->where('report_type', $type->value);

        if ($reportDate !== null) {
            return $query->whereDate('report_date', $reportDate);
        }

        return $query->whereDate('period_start', (string) $periodStart)
            ->whereDate('period_end', (string) $periodEnd);
    }

    /** Tanggal atau periode laporan untuk ditampilkan/dicatat. */
    public function slotLabel(): string
    {
        if ($this->report_date !== null) {
            return $this->report_date->toDateString();
        }

        return $this->period_start?->toDateString().' – '.$this->period_end?->toDateString();
    }

    public function scopeApproved(Builder $query): Builder
    {
        return $query->where('status', ReportUploadStatus::Approved->value);
    }

    public function scopeWaitingApproval(Builder $query): Builder
    {
        return $query->where('status', ReportUploadStatus::WaitingApproval->value);
    }

    public function scopeOfType(Builder $query, PowerProReportType|string $type): Builder
    {
        $value = $type instanceof PowerProReportType ? $type->value : strtoupper($type);

        return $query->where('report_type', $value);
    }

    public function scopeForDepartment(Builder $query, int $departmentId): Builder
    {
        return $query->where('department_id', $departmentId);
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->hasFullAccess()) {
            return $query;
        }

        $allowedTypeValues = array_map(
            fn (PowerProReportType $type): string => $type->value,
            $user->allowedPowerProReportTypes()
        );

        if ($allowedTypeValues === []) {
            return $query->whereRaw('1 = 0');
        }

        return $query
            ->whereIn('department_id', $user->accessibleDepartmentIds() ?: [-1])
            ->whereIn('report_type', $allowedTypeValues);
    }

    public static function nextVersionFor(
        PowerProReportType $type,
        ?string $reportDate = null,
        ?string $periodStart = null,
        ?string $periodEnd = null
    ): int {
        return ((int) self::sameSlot($type, $reportDate, $periodStart, $periodEnd)->max('version')) + 1;
    }

    public function submitForApproval(): void
    {
        $this->update([
            'status' => ReportUploadStatus::WaitingApproval,
            'reviewed_by' => null,
            'reviewed_at' => null,
            'review_note' => null,
        ]);
    }

    /**
     * Setujui unggahan ini dan otomatis ubah versi approved lama di tanggal/periode
     * serta report_type yang sama menjadi superseded agar tidak pernah double-count.
     */
    public function approveBy(User $reviewer, ?string $note = null): void
    {
        DB::transaction(function () use ($reviewer, $note): void {
            self::sameSlot(
                $this->report_type,
                $this->report_date?->toDateString(),
                $this->period_start?->toDateString(),
                $this->period_end?->toDateString()
            )
                ->where('status', ReportUploadStatus::Approved->value)
                ->whereKeyNot($this->getKey())
                ->update([
                    'status' => ReportUploadStatus::Superseded->value,
                ]);

            $trimmedNote = $note !== null ? trim($note) : null;

            $this->update([
                'status' => ReportUploadStatus::Approved,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now(),
                'review_note' => $trimmedNote !== '' ? $trimmedNote : null,
            ]);
        });
    }

    public function requestRevisionBy(User $reviewer, string $note): void
    {
        $trimmed = trim($note);
        if ($trimmed === '') {
            throw new InvalidArgumentException('Catatan revisi wajib diisi.');
        }

        $this->update([
            'status' => ReportUploadStatus::RevisionNeeded,
            'reviewed_by' => $reviewer->id,
            'reviewed_at' => now(),
            'review_note' => $trimmed,
        ]);
    }
}
