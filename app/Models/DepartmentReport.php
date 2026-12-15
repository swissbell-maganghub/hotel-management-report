<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DepartmentReport extends Model
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_SUBMITTED = 'submitted';

    public const STATUS_IN_REVIEW = 'in_review';

    public const STATUS_RETURNED = 'returned';

    /** Disetujui HOD, menunggu persetujuan GM. */
    public const STATUS_REVIEWED = 'reviewed';

    /** Disetujui GM: laporan final. */
    public const STATUS_APPROVED = 'approved';

    /** Relasi yang dikirim ke browser. Akun hanya nama (dan peran di riwayat): email dan IP login tidak ikut. */
    public const PAGE_RELATIONS = ['department', 'template', 'creator:id,name', 'reviewer:id,name', 'approver:id,name', 'histories.user:id,name,role'];

    protected $fillable = [
        'report_code',
        'department_id',
        'report_template_id',
        'pomec_import_id',
        'wastage_report_id',
        'receiving_batch_id',
        'lost_breakage_report_id',
        'title',
        'period_type',
        'period_date',
        'status',
        'rows_data',
        'summary_notes',
        'attachment_path',
        'attachment_name',
        'created_by',
        'submitted_at',
        'reviewed_by',
        'reviewed_at',
        'review_note',
        'approved_by',
        'approved_at',
    ];

    protected static function booted(): void
    {
        // Status Laporan Departemen adalah sumber kebenaran; laporan Wastage / Lost & Breakage mencerminkannya
        // supaya kode modul yang membaca kolom status sendiri tetap benar.
        static::saved(function (DepartmentReport $report): void {
            if ($report->wastage_report_id) {
                WastageReport::whereKey($report->wastage_report_id)->update($report->only([
                    'status', 'submitted_at', 'reviewed_by', 'reviewed_at', 'review_note', 'approved_by', 'approved_at',
                ]));
            }

            // [RECEIVING-ANALYSIS] Batch Receiving mencerminkan status laporannya, sama seperti Wastage.
            if ($report->receiving_batch_id) {
                ReceivingBatch::whereKey($report->receiving_batch_id)->update($report->only([
                    'status', 'submitted_at', 'reviewed_by', 'reviewed_at', 'review_note', 'approved_by', 'approved_at',
                ]));
            }

            if ($report->lost_breakage_report_id) {
                LostBreakageReport::whereKey($report->lost_breakage_report_id)->update($report->only([
                    'status', 'submitted_at', 'reviewed_by', 'reviewed_at', 'review_note', 'approved_by', 'approved_at',
                ]));
            }
        });
    }

    protected function casts(): array
    {
        return [
            'period_date' => 'date',
            'rows_data' => 'array',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'approved_at' => 'datetime',
        ];
    }

    /** Kode berikutnya, mis. RPT-ENG-202611-004. Panggil di dalam transaksi. */
    public static function nextCode(string $deptCode, int $departmentId, string $date): string
    {
        $ym = date('Ym', strtotime($date));
        $latestCode = self::where('report_code', 'like', "RPT-{$deptCode}-{$ym}-%")
            ->lockForUpdate()
            ->orderByDesc('id')
            ->value('report_code');
        $lastSeq = $latestCode && preg_match('/(\d+)$/', $latestCode, $m) ? (int) $m[1] : 0;
        $seq = max($lastSeq, self::where('department_id', $departmentId)->count()) + 1;
        do {
            $code = sprintf('RPT-%s-%s-%03d', $deptCode, $ym, $seq);
            $seq++;
        } while (self::where('report_code', $code)->exists());

        return $code;
    }

    /** Isi laporan ini berasal dari file Excel POMEC, bukan dari form. */
    public function wastageReport(): BelongsTo
    {
        return $this->belongsTo(WastageReport::class);
    }

    // [RECEIVING-ANALYSIS] Laporan dari batch penerimaan barang Finance.
    public function receivingBatch(): BelongsTo
    {
        return $this->belongsTo(ReceivingBatch::class);
    }

    public function lostBreakageReport(): BelongsTo
    {
        return $this->belongsTo(LostBreakageReport::class);
    }

    public function pomecImport(): BelongsTo
    {
        return $this->belongsTo(PomecImport::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(ReportTemplate::class, 'report_template_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** GM yang memberi persetujuan akhir. */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function histories(): HasMany
    {
        return $this->hasMany(ReportHistory::class)->latest('created_at');
    }

    public function isEditableBy(User $user): bool
    {
        if (! in_array($this->status, [self::STATUS_DRAFT, self::STATUS_RETURNED], true)) {
            return false;
        }

        // Form manual dimatikan: laporan lama hanya bisa dilihat dan diperiksa. Laporan POMEC, Wastage, Receiving, dan Lost & Breakage tetap berjalan.
        if (! $this->pomec_import_id && ! $this->wastage_report_id && ! $this->receiving_batch_id && ! $this->lost_breakage_report_id && ! config('hotel.manual_reports')) {
            return false;
        }

        return $user->canInputDepartment($this->department_id);
    }

    public function isReviewableBy(User $user): bool
    {
        if (! in_array($this->status, [self::STATUS_SUBMITTED, self::STATUS_IN_REVIEW], true)) {
            return false;
        }

        return $user->canReviewDepartment($this->department_id);
    }

    /** Persetujuan akhir GM: hanya laporan yang sudah disetujui HOD. */
    public function isApprovableBy(User $user): bool
    {
        return $this->status === self::STATUS_REVIEWED && $user->canApproveAsGm();
    }

    public function isVisibleTo(User $user): bool
    {
        return $user->canViewDepartment($this->department_id);
    }
}
