<?php

declare(strict_types=1);

namespace RuangLulus\Core\Questions;

use RuangLulus\Core\Access\Capability;

/** Alur editorial soal. Soal hanya bisa terbit setelah diverifikasi manusia. */
enum QuestionStatus: string
{
    case Draft = 'draft';
    case InReview = 'in_review';
    case Verified = 'verified';
    case Published = 'published';
    case NeedsUpdate = 'needs_update';
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draf',
            self::InReview => 'Menunggu tinjauan',
            self::Verified => 'Terverifikasi',
            self::Published => 'Terbit',
            self::NeedsUpdate => 'Perlu diperbarui',
            self::Archived => 'Diarsipkan',
        };
    }

    public function canMoveTo(self $next): bool
    {
        return in_array($next, match ($this) {
            self::Draft => [self::InReview, self::Archived],
            self::InReview => [self::Draft, self::Verified, self::Archived],
            self::Verified => [self::InReview, self::Published, self::Archived],
            self::Published => [self::NeedsUpdate, self::Archived],
            self::NeedsUpdate => [self::InReview, self::Archived],
            self::Archived => [self::InReview],
        }, true);
    }

    /** Izin untuk memindahkan soal ke status ini. */
    public function requiredCapability(): Capability
    {
        return match ($this) {
            self::Verified, self::Published, self::Archived => Capability::VerifyContent,
            default => Capability::ManageQuestions,
        };
    }
}
