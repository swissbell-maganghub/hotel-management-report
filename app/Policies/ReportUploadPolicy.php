<?php

namespace App\Policies;

use App\Enums\PowerProReportType;
use App\Models\ReportUpload;
use App\Models\User;

class ReportUploadPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canAccessDataHub();
    }

    public function view(User $user, ReportUpload $upload): bool
    {
        if ($user->hasFullAccess()) {
            return true;
        }

        return $user->canViewDepartment($upload->department_id)
            && in_array($upload->report_type, $user->allowedPowerProReportTypes(), true);
    }

    public function create(User $user, ?PowerProReportType $type = null): bool
    {
        if ($type !== null) {
            return $user->canUploadPowerPro($type);
        }

        return count($user->uploadablePowerProReportTypes()) > 0;
    }

    public function submit(User $user, ReportUpload $upload): bool
    {
        if (! $upload->status->isSubmittable()) {
            return false;
        }

        if ($user->isItAdmin()) {
            return true;
        }

        return $user->canInputDepartment($upload->department_id)
            && $user->canUploadPowerPro($upload->report_type);
    }

    public function review(User $user, ReportUpload $upload): bool
    {
        if (! $upload->status->isReviewable()) {
            return false;
        }

        if ($user->hasFullAccess()) {
            return true;
        }

        return $user->canReviewDepartment($upload->department_id)
            && $user->canReviewPowerPro($upload->report_type);
    }

    /**
     * Ketentuan khusus:
     * - Dokumen yang sudah terbit (Approved / Superseded): HANYA IT Admin yang boleh menghapus.
     * - WaitingApproval: IT Admin atau HOD departemen terkait.
     * - Draft / Perlu Revisi: IT Admin, HOD, atau pengunggah aslinya.
     */
    public function delete(User $user, ReportUpload $upload): bool
    {
        if ($user->isItAdmin()) {
            return true;
        }

        if (in_array($upload->status->value, ['approved', 'superseded'], true)) {
            return false;
        }

        if ($user->canReviewDepartment($upload->department_id) && $user->canReviewPowerPro($upload->report_type)) {
            return true;
        }

        if (! $upload->status->isDeletable()) {
            return false;
        }

        return $upload->uploaded_by === $user->id
            && $user->canInputDepartment($upload->department_id)
            && $user->canUploadPowerPro($upload->report_type);
    }
}
