<?php

declare(strict_types=1);

namespace RuangLulus\Core\Account;

use RuangLulus\Core\Database\Table;
use RuangLulus\Core\Support\Time;

/** Bukti persetujuan orang tua atau wali. */
final class GuardianConsents
{
    /** Dibaca orang tua di email dan di halaman persetujuan. */
    public const array BENEFITS = [
        'Latihan soal dan simulasi berbatas waktu, lengkap dengan pembahasannya',
        'Catatan kemajuan, supaya anak tahu materi mana yang perlu diulang',
        'Target harian, supaya anak terbiasa belajar sedikit demi sedikit',
        'Membuat akun gratis. Paket berbayar hanya pilihan, dan anak perlu izin Anda untuk membelinya',
    ];

    public static function request(int $userId, string $email, string $policyVersion): void
    {
        global $wpdb;

        $wpdb->insert(Table::GuardianConsents->name(), [
            'user_id' => $userId,
            'guardian_email' => $email,
            'policy_version' => $policyVersion,
            'requested_at' => Time::now(),
        ]);
    }

    public static function approve(int $userId): void
    {
        global $wpdb;

        $wpdb->update(
            Table::GuardianConsents->name(),
            ['status' => 'approved', 'decided_at' => Time::now()],
            ['user_id' => $userId],
        );
    }

    public static function isApproved(int $userId): bool
    {
        return self::find($userId)?->status === 'approved';
    }

    /** @return list<int> Akun anak yang masih menunggu persetujuan dari alamat ini, terbaru lebih dulu. */
    public static function pendingFor(string $guardianEmail): array
    {
        global $wpdb;

        return array_map(intval(...), $wpdb->get_col($wpdb->prepare(
            "SELECT user_id FROM %i WHERE guardian_email = %s AND status <> 'approved' ORDER BY requested_at DESC LIMIT 3",
            Table::GuardianConsents->name(),
            $guardianEmail,
        )));
    }

    public static function find(int $userId): ?object
    {
        global $wpdb;

        return $wpdb->get_row($wpdb->prepare(
            'SELECT * FROM %i WHERE user_id = %d',
            Table::GuardianConsents->name(),
            $userId,
        ));
    }
}
