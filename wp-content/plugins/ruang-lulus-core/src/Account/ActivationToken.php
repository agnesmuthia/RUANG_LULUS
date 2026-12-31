<?php

declare(strict_types=1);

namespace RuangLulus\Core\Account;

/**
 * Token untuk tautan email. Database hanya menyimpan hash-nya.
 *
 * Tidak ada batas waktu: tautannya berlaku selama akunnya masih di tahap itu. Pendaftaran yang tidak
 * pernah diaktifkan tetap dihapus AccountCleanup, sesuai Kebijakan Privasi.
 */
enum ActivationToken: string
{
    case Email = 'email';
    case Guardian = 'wali';

    /** Email kirim ulang tidak mematikan tautan di email sebelumnya, sampai sebanyak ini. */
    private const int KEPT = 5;

    public function issue(int $userId): string
    {
        $token = bin2hex(random_bytes(32));

        update_user_meta($userId, $this->metaKey(), [
            'hashes' => array_slice([hash('sha256', $token), ...$this->hashes($userId)], 0, self::KEPT),
        ]);

        return $token;
    }

    public function isValid(int $userId, string $token): bool
    {
        $hash = hash('sha256', $token);

        return array_any($this->hashes($userId), static fn (string $known): bool => hash_equals($known, $hash));
    }

    public function revoke(int $userId): void
    {
        delete_user_meta($userId, $this->metaKey());
    }

    /** @return list<string> */
    private function hashes(int $userId): array
    {
        $stored = get_user_meta($userId, $this->metaKey(), true);

        // Versi sebelum 0.21.0 menyimpan satu 'hash'.
        return is_array($stored) ? array_values($stored['hashes'] ?? array_filter([$stored['hash'] ?? ''])) : [];
    }

    private function metaKey(): string
    {
        return '_rl_token_' . $this->value;
    }
}
