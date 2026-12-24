<?php

declare(strict_types=1);

namespace RuangLulus\Core\Account;

/** Token sekali pakai untuk tautan email. Database hanya menyimpan hash-nya. */
enum ActivationToken: string
{
    case Email = 'email';
    case Guardian = 'wali';

    private const int LIFETIME = 3 * DAY_IN_SECONDS;

    /** Membuat token baru sekaligus membatalkan token sebelumnya. */
    public function issue(int $userId): string
    {
        $token = bin2hex(random_bytes(32));

        update_user_meta($userId, $this->metaKey(), [
            'hash' => hash('sha256', $token),
            'expires' => time() + self::LIFETIME,
        ]);

        return $token;
    }

    public function isValid(int $userId, string $token): bool
    {
        $stored = get_user_meta($userId, $this->metaKey(), true);

        return is_array($stored)
            && $stored['expires'] > time()
            && hash_equals($stored['hash'], hash('sha256', $token));
    }

    public function revoke(int $userId): void
    {
        delete_user_meta($userId, $this->metaKey());
    }

    private function metaKey(): string
    {
        return '_rl_token_' . $this->value;
    }
}
