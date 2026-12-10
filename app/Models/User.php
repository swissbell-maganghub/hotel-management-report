<?php

namespace App\Models;

use App\Enums\PowerProReportType;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'role', 'department_id', 'is_active', 'is_read_only', 'locale', 'last_login_at', 'last_login_ip'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const ROLE_GM = 'gm';

    public const ROLE_HOD = 'hod';

    public const ROLE_STAFF = 'staff';

    public const ROLE_IT_ADMIN = 'it_admin';

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'is_read_only' => 'boolean',
        ];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function extraPermissions(): HasMany
    {
        return $this->hasMany(UserDepartmentPermission::class);
    }

    public function isGm(): bool
    {
        return $this->role === self::ROLE_GM;
    }

    public function isHod(): bool
    {
        return $this->role === self::ROLE_HOD;
    }

    public function isStaff(): bool
    {
        return $this->role === self::ROLE_STAFF;
    }

    public function isItAdmin(): bool
    {
        return $this->role === self::ROLE_IT_ADMIN;
    }

    /** GM dan IT Admin punya menu, tampilan, dan hak yang sama; bedanya hanya Audit Trail. */
    public function hasFullAccess(): bool
    {
        return $this->isGm() || $this->isItAdmin();
    }

    /** Audit Trail: khusus IT Admin. */
    public function canViewAuditTrail(): bool
    {
        return $this->isItAdmin();
    }

    public function canViewExecutiveDashboard(): bool
    {
        return $this->isGm() || $this->isItAdmin();
    }

    public function canAccessAllDepartments(): bool
    {
        return $this->isGm() || $this->isItAdmin();
    }

    public function accessLevelForDepartment(?int $departmentId): ?string
    {
        if ($this->hasFullAccess()) {
            return UserDepartmentPermission::LEVEL_REVIEW;
        }

        if (! $departmentId) {
            return null;
        }

        if ($this->department_id === $departmentId) {
            if ($this->is_read_only) {
                return UserDepartmentPermission::LEVEL_READ;
            }

            return $this->isHod()
                ? UserDepartmentPermission::LEVEL_REVIEW
                : UserDepartmentPermission::LEVEL_INPUT;
        }

        $extra = $this->extraPermissions->firstWhere('department_id', $departmentId);

        return $extra?->access_level;
    }

    public function accessibleDepartmentIds(): array
    {
        if ($this->canAccessAllDepartments()) {
            return Department::where('is_active', true)->pluck('id')->all();
        }

        $extraIds = $this->extraPermissions->pluck('department_id')->all();

        return array_values(array_unique(array_filter(array_merge([$this->department_id], $extraIds))));
    }

    public function inputtableDepartmentIds(): array
    {
        if ($this->hasFullAccess()) {
            return Department::where('is_active', true)->pluck('id')->all();
        }

        return array_values(array_filter(
            $this->accessibleDepartmentIds(),
            fn (int $deptId): bool => $this->canInputDepartment($deptId)
        ));
    }

    public function reviewableDepartmentIds(): array
    {
        if ($this->hasFullAccess()) {
            return Department::where('is_active', true)->pluck('id')->all();
        }

        return array_values(array_filter(
            $this->accessibleDepartmentIds(),
            fn (int $deptId): bool => $this->canReviewDepartment($deptId)
        ));
    }

    public function canViewDepartment(?int $departmentId): bool
    {
        return $this->accessLevelForDepartment($departmentId) !== null;
    }

    public function canInputDepartment(?int $departmentId): bool
    {
        return in_array(
            $this->accessLevelForDepartment($departmentId),
            [UserDepartmentPermission::LEVEL_INPUT, UserDepartmentPermission::LEVEL_REVIEW],
            true
        );
    }

    public function canReviewDepartment(?int $departmentId): bool
    {
        return $this->accessLevelForDepartment($departmentId) === UserDepartmentPermission::LEVEL_REVIEW;
    }

    public function canCreateReports(): bool
    {
        if (! config('hotel.manual_reports')) {
            return false;
        }

        return $this->hasFullAccess() || count($this->inputtableDepartmentIds()) > 0;
    }

    public function canReviewReports(): bool
    {
        return $this->hasFullAccess() || count($this->reviewableDepartmentIds()) > 0;
    }

    /** System Topology menu: GM dan IT Admin. */
    public function canViewTopology(): bool
    {
        return $this->hasFullAccess();
    }

    /** Edit components & run live health checks: GM dan IT Admin. */
    public function canEditTopology(): bool
    {
        return $this->hasFullAccess();
    }

    /** Persetujuan akhir laporan (setelah HOD): GM, dan IT Admin yang punya hak penuh. */
    public function canApproveAsGm(): bool
    {
        return $this->hasFullAccess();
    }

    public function canManageUsers(): bool
    {
        return $this->hasFullAccess();
    }

    public function canAccessPomec(): bool
    {
        if ($this->canAccessAllDepartments()) {
            return true;
        }

        $engId = Department::where('code', 'ENG')->value('id');

        return $engId ? $this->canViewDepartment((int) $engId) : false;
    }

    public function canModifyPomec(): bool
    {
        if ($this->hasFullAccess()) {
            return true;
        }

        $engId = Department::where('code', 'ENG')->value('id');

        return $engId ? $this->canInputDepartment((int) $engId) : false;
    }

    // [WASTAGE-REPORT] Akses ke Wastage Report (Executive & staff F&B)
    public static function fnbDepartmentId(): ?int
    {
        return Department::where('code', 'FNB')->value('id');
    }

    public function canAccessWastage(): bool
    {
        if ($this->canAccessAllDepartments()) {
            return true;
        }

        $fnbId = self::fnbDepartmentId();

        return $fnbId ? $this->canViewDepartment((int) $fnbId) : false;
    }

    public function canModifyWastage(): bool
    {
        if ($this->hasFullAccess()) {
            return true;
        }

        $fnbId = self::fnbDepartmentId();

        return $fnbId ? $this->canInputDepartment((int) $fnbId) : false;
    }

    public function canReviewWastage(): bool
    {
        if ($this->hasFullAccess()) {
            return true;
        }

        $fnbId = self::fnbDepartmentId();

        return $fnbId ? $this->canReviewDepartment((int) $fnbId) : false;
    }

    /** Hapus batch Wastage: level review F&B (HOD F&B dan IT Admin), sama seperti POMEC. */
    public function canDeleteWastage(): bool
    {
        return $this->canReviewWastage();
    }

    // [LOST-BREAKAGE] Akses ke modul Lost & Breakage di bawah departemen F&B
    public function canAccessLostBreakage(): bool
    {
        if ($this->canAccessAllDepartments()) {
            return true;
        }

        $fnbId = self::fnbDepartmentId();

        return $fnbId ? $this->canViewDepartment((int) $fnbId) : false;
    }

    public function canModifyLostBreakage(): bool
    {
        if ($this->isItAdmin()) {
            return true;
        }

        if ($this->isGm()) {
            return false;
        }

        $fnbId = self::fnbDepartmentId();

        return $fnbId ? $this->canInputDepartment((int) $fnbId) : false;
    }

    public function canReviewLostBreakage(): bool
    {
        if ($this->isItAdmin()) {
            return true;
        }

        $fnbId = self::fnbDepartmentId();

        return $fnbId ? $this->canReviewDepartment((int) $fnbId) : false;
    }

    public function canDeleteLostBreakage(): bool
    {
        return $this->canReviewLostBreakage();
    }

    /**
     * Hapus batch impor POMEC: level review di Engineering (HOD Engineering dan IT Admin).
     */
    public function canDeletePomec(): bool
    {
        $engId = Department::where('code', 'ENG')->value('id');

        return $engId ? $this->canReviewDepartment((int) $engId) : false;
    }

    // [RECEIVING-ANALYSIS] Receiving hanya milik Finance; GM melihat & menyetujui, IT Admin mengatur.
    // F&B dan departemen lain tidak mendapat akses, walau barangnya dipakai F&B.
    public static function financeDepartmentId(): ?int
    {
        return Department::where('code', 'FIN')->value('id');
    }

    public function canAccessReceiving(): bool
    {
        if ($this->hasFullAccess()) {
            return true;
        }

        $finId = self::financeDepartmentId();

        return $finId ? $this->canViewDepartment((int) $finId) : false;
    }

    public function canModifyReceiving(): bool
    {
        if ($this->hasFullAccess()) {
            return true;
        }

        $finId = self::financeDepartmentId();

        return $finId ? $this->canInputDepartment((int) $finId) : false;
    }

    public function canReviewReceiving(): bool
    {
        if ($this->hasFullAccess()) {
            return true;
        }

        $finId = self::financeDepartmentId();

        return $finId ? $this->canReviewDepartment((int) $finId) : false;
    }

    public function canApproveReceiving(): bool
    {
        return $this->canApproveAsGm();
    }

    // [POWERPRO-IMPORT] Akses modul Daily Revenue Report (DRR -> FIN) & Room Statistic Report (RS -> FO).
    /**
     * @return list<PowerProReportType>
     */
    public function allowedPowerProReportTypes(): array
    {
        if ($this->hasFullAccess()) {
            return PowerProReportType::cases();
        }

        $deptIdsByCode = $this->powerProDepartmentIdsByCode();

        return array_values(array_filter(
            PowerProReportType::cases(),
            function (PowerProReportType $type) use ($deptIdsByCode): bool {
                $deptId = $deptIdsByCode[$type->departmentCode()] ?? null;

                return $deptId !== null && $this->canViewDepartment($deptId);
            }
        ));
    }

    /**
     * @return list<PowerProReportType>
     */
    public function uploadablePowerProReportTypes(): array
    {
        if ($this->hasFullAccess()) {
            return PowerProReportType::cases();
        }

        $deptIdsByCode = $this->powerProDepartmentIdsByCode();

        return array_values(array_filter(
            PowerProReportType::cases(),
            function (PowerProReportType $type) use ($deptIdsByCode): bool {
                $deptId = $deptIdsByCode[$type->departmentCode()] ?? null;

                return $deptId !== null && $this->canInputDepartment($deptId);
            }
        ));
    }

    /**
     * @return list<PowerProReportType>
     */
    public function reviewablePowerProReportTypes(): array
    {
        if ($this->hasFullAccess()) {
            return PowerProReportType::cases();
        }

        $deptIdsByCode = $this->powerProDepartmentIdsByCode();

        return array_values(array_filter(
            PowerProReportType::cases(),
            function (PowerProReportType $type) use ($deptIdsByCode): bool {
                $deptId = $deptIdsByCode[$type->departmentCode()] ?? null;

                return $deptId !== null && $this->canReviewDepartment($deptId);
            }
        ));
    }

    public function canAccessPowerProImport(): bool
    {
        return count($this->allowedPowerProReportTypes()) > 0;
    }

    public function canUploadPowerPro(PowerProReportType $type): bool
    {
        return in_array($type, $this->uploadablePowerProReportTypes(), true);
    }

    public function canReviewPowerPro(PowerProReportType $type): bool
    {
        return in_array($type, $this->reviewablePowerProReportTypes(), true);
    }

    /**
     * @return array<string, int>
     */
    private function powerProDepartmentIdsByCode(): array
    {
        $codes = array_values(array_unique(array_map(
            fn (PowerProReportType $type): string => $type->departmentCode(),
            PowerProReportType::cases()
        )));

        return Department::query()
            ->whereIn('code', $codes)
            ->pluck('id', 'code')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    public function roleLabel(string $locale = 'id'): string
    {
        return match ($this->role) {
            self::ROLE_GM => 'General Manager',
            self::ROLE_HOD => $locale === 'en' ? 'Head of Department' : 'Head of Department (HOD)',
            self::ROLE_STAFF => $locale === 'en' ? 'Admin / Staff' : 'Admin / Staf',
            self::ROLE_IT_ADMIN => 'IT Administrator',
            default => strtoupper($this->role),
        };
    }

    public function scopeLabel(string $locale = 'id'): string
    {
        if ($this->hasFullAccess()) {
            return $locale === 'en' ? 'System & All Depts (Full)' : 'Sistem & Semua Dept (Penuh)';
        }

        $base = $this->department?->localizedName($locale) ?? ($locale === 'en' ? 'Unassigned' : 'Belum Diatur');
        $extraCount = $this->relationLoaded('extraPermissions')
            ? $this->extraPermissions->count()
            : $this->extraPermissions()->count();

        if ($extraCount > 0) {
            return $base.' (+'.$extraCount.' Dept)';
        }

        return $base;
    }
}
