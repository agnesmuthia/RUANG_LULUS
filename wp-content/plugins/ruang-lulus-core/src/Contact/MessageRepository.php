<?php

declare(strict_types=1);

namespace RuangLulus\Core\Contact;

use RuangLulus\Core\Database\Table;
use RuangLulus\Core\Support\Time;

/** Pesan dari pengunjung dan siswa: permintaan contoh soal, keluhan, dan pertanyaan. Nama, alamat IP, dan akun pengirimnya sengaja tidak disimpan. */
final class MessageRepository
{
    /** Pesan dihapus otomatis setelah enam bulan. */
    public const int KEEP_DAYS = 180;

    public static function add(MessageKind $kind, int $termId, string $message, string $replyEmail): int
    {
        global $wpdb;

        $wpdb->insert(Table::Requests->name(), [
            'kind' => $kind->value,
            'term_id' => $termId,
            'message' => $message,
            'reply_email' => $replyEmail,
            'created_at' => Time::now(),
        ]);

        return (int) $wpdb->insert_id;
    }

    public static function markEmailed(int $id): void
    {
        global $wpdb;

        $wpdb->update(Table::Requests->name(), ['is_emailed' => 1], ['id' => $id]);
    }

    public static function setDone(int $id, bool $isDone): void
    {
        global $wpdb;

        $wpdb->update(Table::Requests->name(), ['done_at' => $isDone ? Time::now() : null], ['id' => $id]);
    }

    public static function delete(int $id): void
    {
        global $wpdb;

        $wpdb->delete(Table::Requests->name(), ['id' => $id]);
    }

    /** @return list<object> Yang belum ditangani lebih dulu, lalu yang terbaru. */
    public static function latest(int $limit = 200): array
    {
        global $wpdb;

        return $wpdb->get_results($wpdb->prepare(
            'SELECT * FROM %i ORDER BY done_at IS NOT NULL, id DESC LIMIT %d',
            Table::Requests->name(),
            $limit,
        ));
    }

    public static function countOpen(): int
    {
        global $wpdb;

        return (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE done_at IS NULL', Table::Requests->name()));
    }

    /** @return list<object> */
    public static function byEmail(string $email): array
    {
        global $wpdb;

        return $wpdb->get_results($wpdb->prepare('SELECT * FROM %i WHERE reply_email = %s', Table::Requests->name(), $email));
    }

    public static function deleteByEmail(string $email): int
    {
        global $wpdb;

        return $email === '' ? 0 : (int) $wpdb->delete(Table::Requests->name(), ['reply_email' => $email]);
    }

    public static function purgeOld(): void
    {
        global $wpdb;

        $wpdb->query($wpdb->prepare(
            'DELETE FROM %i WHERE created_at < %s',
            Table::Requests->name(),
            Time::now('-' . self::KEEP_DAYS . ' days'),
        ));
    }
}
