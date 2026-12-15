<?php

namespace App\Enums;

enum ReportUploadStatus: string
{
    case Draft = 'draft';
    case WaitingApproval = 'waiting_approval';
    case Approved = 'approved';
    case RevisionNeeded = 'revision_needed';
    case Superseded = 'superseded';

    public function label(string $locale = 'id'): string
    {
        if ($locale === 'en') {
            return match ($this) {
                self::Draft => 'Draft',
                self::WaitingApproval => 'Waiting Approval',
                self::Approved => 'Published',
                self::RevisionNeeded => 'Revision Needed',
                self::Superseded => 'Superseded',
            };
        }

        return match ($this) {
            self::Draft => 'Draft',
            self::WaitingApproval => 'Menunggu Persetujuan',
            self::Approved => 'Terbit',
            self::RevisionNeeded => 'Perlu Revisi',
            self::Superseded => 'Digantikan Versi Baru',
        };
    }

    public function isSubmittable(): bool
    {
        return in_array($this, [self::Draft, self::RevisionNeeded], true);
    }

    public function isReviewable(): bool
    {
        return $this === self::WaitingApproval;
    }

    public function isDeletable(): bool
    {
        return in_array($this, [self::Draft, self::RevisionNeeded], true);
    }
}
