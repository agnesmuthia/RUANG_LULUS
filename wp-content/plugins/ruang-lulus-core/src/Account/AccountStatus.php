<?php

declare(strict_types=1);

namespace RuangLulus\Core\Account;

/** Tahap aktivasi akun siswa. Hanya Active yang bisa masuk. */
enum AccountStatus: string
{
    case PendingEmail = 'pending_email';
    case PendingGuardian = 'pending_guardian';
    case Active = 'active';

    public const string META = 'rl_account_status';

    public function label(): string
    {
        return match ($this) {
            self::PendingEmail => 'Menunggu verifikasi email',
            self::PendingGuardian => 'Menunggu persetujuan wali',
            self::Active => 'Aktif',
        };
    }

    /** Akun yang dibuat admin lewat wp-admin tidak punya meta ini dan dianggap aktif. */
    public static function of(int $userId): self
    {
        return self::tryFrom((string) get_user_meta($userId, self::META, true)) ?? self::Active;
    }

    public function saveFor(int $userId): void
    {
        update_user_meta($userId, self::META, $this->value);
    }
}
